#!/usr/bin/env python3
"""
Ensamblador final POR ESCENAS con DETECCIÓN ACÚSTICA AUTOMÁTICA (cero offsets manuales).

Qué hace automáticamente:
  1. Lee cada clip corto de OBS en `output/tomas/01.mkv ... 09.mkv` (o .mp4).
  2. Analiza el audio de escritorio capturado por OBS buscando las marcas acústicas únicas:
       - Inicio (3 tonos ascendentes C6 -> E6 -> G6): detecta el instante exacto donde arranca la toma.
       - Fin    (3 tonos descendentes G6 -> E6 -> C6): detecta el instante exacto donde termina la toma.
     Inmune a sonidos de error del sistema, clics o voz (usa filtro Goertzel en 3 frecuencias puras
     + verificación de relación señal/ruido).
  3. Recorta automáticamente inicio, fin y cualquier bloque interno de PREPARACIÓN.
  4. Mueve el Hook (`09`) al `00:00`, superpone `slides/slide_N.png` a pantalla completa y
     reemplaza todo el audio por `output/audio_final.wav` (limpio, sin marcas de sync).

Uso:
  # Ensamblar todo el tutorial completo (tomas 01..09):
  python ensamblar_final.py

  # Probar el ensamblaje de UNA sola escena (o varias) apenas termines de grabarla:
  python ensamblar_final.py --escena 01
  python ensamblar_final.py --escena 01,02,03
"""

from __future__ import annotations

import argparse
import array
import json
import math
import shutil
import subprocess
import sys
import tempfile
import wave
from pathlib import Path
from typing import Any

try:
    import yaml
except ImportError:
    yaml = None


VIDEO_EXTS = (".mkv", ".mp4", ".mov", ".webm")

# Parámetros de detección acústica (Goertzel en 8 kHz mono)
DETECT_SR = 8000
HOP_S = 0.02       # paso de 20 ms (±20 ms de precisión, mejor que 1 frame a 30 fps)
WIN_S = 0.04       # ventana de 40 ms
SYNC_START_FREQS = (1046.5, 1318.5, 1568.0)
SYNC_END_FREQS = (1568.0, 1318.5, 1046.5)
CONTROL_FREQ = 720.0  # banda de control para rechazar ruido de banda ancha / clics
SYNC_TONE_DUR = 0.12
SYNC_GAP_DUR = 0.04
SYNC_STEP_HOPS = int(round((SYNC_TONE_DUR + SYNC_GAP_DUR) / HOP_S))  # 0.16s -> 8 hops
SYNC_TOTAL_DUR = 3 * SYNC_TONE_DUR + 2 * SYNC_GAP_DUR  # 0.44s


def probe_video_info(video_path: Path) -> tuple[float, int, int, bool]:
    """Devuelve (duration_seconds, width, height, has_audio)."""
    cmd = [
        "ffprobe",
        "-v", "error",
        "-show_entries", "stream=codec_type,width,height:format=duration",
        "-of", "json",
        str(video_path),
    ]
    out = subprocess.check_output(cmd, text=True)
    data = json.loads(out)
    duration = float(data["format"]["duration"])
    streams = data.get("streams", [])
    v_stream = next(s for s in streams if s.get("codec_type") == "video")
    has_audio = any(s.get("codec_type") == "audio" for s in streams)
    return duration, int(v_stream["width"]), int(v_stream["height"]), has_audio


def goertzel_power(samples: array.array, start: int, length: int, coeff: float) -> float:
    s0 = 0.0
    s1 = 0.0
    s2 = 0.0
    end = start + length
    for i in range(start, end):
        s0 = samples[i] + coeff * s1 - s2
        s2 = s1
        s1 = s0
    return s1 * s1 + s2 * s2 - coeff * s1 * s2


def detect_sync_markers(
    video_path: Path,
    expected_guide_dur: float,
    tmp_dir: Path,
) -> tuple[float | None, float | None]:
    """
    Extrae el audio de escritorio del video OBS a 8 kHz mono y detecta:
      - start_time: instante exacto en que TERMINA la marca ascendente (C6 -> E6 -> G6)
      - end_time:   instante exacto en que COMIENZA la marca descendente (G6 -> E6 -> C6)
    """
    wav_path = tmp_dir / f"{video_path.stem}_8k.wav"
    cmd = [
        "ffmpeg", "-y", "-hide_banner", "-loglevel", "error",
        "-i", str(video_path),
        "-vn", "-ac", "1", "-ar", str(DETECT_SR), "-c:a", "pcm_s16le",
        str(wav_path),
    ]
    proc = subprocess.run(cmd, check=False)
    if proc.returncode != 0 or not wav_path.exists():
        return None, None

    with wave.open(str(wav_path), "rb") as wf:
        raw = wf.readframes(wf.getnframes())

    samples = array.array("h")
    samples.frombytes(raw)
    if sys.byteorder != "little":
        samples.byteswap()

    hop_n = int(round(HOP_S * DETECT_SR))
    win_n = int(round(WIN_S * DETECT_SR))
    n_frames = (len(samples) - win_n) // hop_n
    if n_frames < SYNC_STEP_HOPS * 3:
        return None, None

    freqs = (1046.5, 1318.5, 1568.0, CONTROL_FREQ)
    coeffs = [2.0 * math.cos(2.0 * math.pi * f / DETECT_SR) for f in freqs]

    # Calculamos pureza tonal por frame para las 3 frecuencias clave (f0=C6, f1=E6, f2=G6)
    p0: list[float] = [0.0] * n_frames
    p1: list[float] = [0.0] * n_frames
    p2: list[float] = [0.0] * n_frames
    pc: list[float] = [0.0] * n_frames
    tot: list[float] = [0.0] * n_frames

    for idx in range(n_frames):
        st = idx * hop_n
        e0 = goertzel_power(samples, st, win_n, coeffs[0])
        e1 = goertzel_power(samples, st, win_n, coeffs[1])
        e2 = goertzel_power(samples, st, win_n, coeffs[2])
        ec = goertzel_power(samples, st, win_n, coeffs[3])
        p0[idx] = e0
        p1[idx] = e1
        p2[idx] = e2
        pc[idx] = ec
        tot[idx] = e0 + e1 + e2 + ec + 1e6  # piso de ruido para ignorar silencio puro

    def triad_score(i: int, a: list[float], b: list[float], c: list[float]) -> float:
        j = i + SYNC_STEP_HOPS
        k = i + 2 * SYNC_STEP_HOPS
        if k >= n_frames:
            return 0.0
        # Cada tono debe dominar claramente sobre las otras frecuencias y la banda de control
        r_a = a[i] / tot[i]
        r_b = b[j] / tot[j]
        r_c = c[k] / tot[k]
        if r_a < 0.55 or r_b < 0.55 or r_c < 0.55:
            return 0.0
        # Exigimos también energía real mínima (no micro-ruido)
        min_energy = min(a[i], b[j], c[k])
        if min_energy < 1e9:
            return 0.0
        return r_a * r_b * r_c * math.log10(min_energy)

    # 1) Buscar marca de INICIO (C6 -> E6 -> G6)
    best_start_idx = -1
    best_start_score = 0.0
    for i in range(n_frames - 2 * SYNC_STEP_HOPS):
        sc = triad_score(i, p0, p1, p2)
        if sc > best_start_score:
            best_start_score = sc
            best_start_idx = i

    if best_start_idx < 0:
        return None, None

    # La ventana del primer tono está centrada aprox en best_start_idx*HOP_S + WIN_S/2;
    # el primer tono dura 0.12s (centro en 0.06s), así que el inicio del chime está ~0.04s antes
    chime_start_s = max(0.0, best_start_idx * HOP_S - 0.04)
    detected_start = chime_start_s + SYNC_TOTAL_DUR

    # 2) Buscar marca de FIN (G6 -> E6 -> C6) después de detected_start + 50% de duración esperada
    min_end_idx = int((detected_start + expected_guide_dur * 0.5) / HOP_S)
    best_end_idx = -1
    best_end_score = 0.0
    for i in range(max(0, min_end_idx), n_frames - 2 * SYNC_STEP_HOPS):
        sc = triad_score(i, p2, p1, p0)
        if sc > best_end_score:
            best_end_score = sc
            best_end_idx = i

    detected_end = max(detected_start + 0.5, best_end_idx * HOP_S - 0.04) if best_end_idx >= 0 else None
    return round(detected_start, 3), (round(detected_end, 3) if detected_end is not None else None)


def find_take_file(tomas_dir: Path, take_num: str, slug: str) -> Path | None:
    for ext in VIDEO_EXTS:
        direct = tomas_dir / f"{take_num}{ext}"
        if direct.exists():
            return direct
        named = tomas_dir / f"{take_num}_{slug}{ext}"
        if named.exists():
            return named
    for p in sorted(tomas_dir.glob(f"{take_num}*")):
        if p.suffix.lower() in VIDEO_EXTS:
            return p
    return None


def load_per_take_offsets(tomas_dir: Path) -> dict[str, dict[str, float]]:
    cfg_path = tomas_dir / "offsets.yaml"
    if not cfg_path.exists():
        return {}
    if yaml is None:
        print("[Aviso] Existe offsets.yaml pero falta PyYAML (`pip install pyyaml`). Se ignorará.")
        return {}
    raw = yaml.safe_load(cfg_path.read_text(encoding="utf-8")) or {}
    return {str(k).zfill(2): v for k, v in raw.items() if isinstance(v, dict)}


def merge_contiguous_slide_intervals(scenes: list[dict[str, Any]]) -> list[tuple[int, float, float]]:
    merged: list[tuple[int, float, float]] = []
    for sc in scenes:
        for seg in sc.get("segments", []):
            slide = seg.get("slide")
            if slide is None:
                continue
            slide_num = int(slide)
            start = float(seg["final_start"])
            end = float(seg["final_end"])
            if merged and merged[-1][0] == slide_num and abs(merged[-1][2] - start) < 0.05:
                prev_slide, prev_start, _ = merged[-1]
                merged[-1] = (prev_slide, prev_start, end)
            else:
                merged.append((slide_num, start, end))
    return merged


def main() -> None:
    parser = argparse.ArgumentParser(description="Ensambla tomas OBS por escena con detección automática de marca acústica.")
    parser.add_argument("--slug", type=str, default=None, help="Slug del tutorial (resuelve output/timeline_<slug>.json, output/tomas/<slug>, output/slides/<slug>)")
    parser.add_argument("--timeline", type=Path, default=None, help="Ruta a timeline.json (opcional si usas --slug)")
    parser.add_argument("--escena", type=str, default=None, help="Prueba solo una o varias tomas separadas por coma (ej. --escena 01 o --escena 01,02)")
    parser.add_argument("--tomas-dir", type=Path, default=None, help="Carpeta con 01.mkv, 02.mkv, ... (por defecto output/tomas)")
    parser.add_argument("--slides-dir", type=Path, default=None, help="Carpeta con slide_1.png ... slide_7.png")
    parser.add_argument("--start-offset", type=float, default=None, help="Fallback manual si una toma no tiene audio de escritorio")
    parser.add_argument("--end-trim", type=float, default=0.0, help="Fallback manual de recorte final si no se detecta marca de fin")
    parser.add_argument("--no-auto-sync", action="store_true", help="Desactiva la detección acústica y usa solo offsets manuales")
    parser.add_argument("--no-slides", action="store_true", help="No incrustar slides aunque exista slides/")
    parser.add_argument("--fade", type=float, default=0.45, help="Duración en segundos del fade-in / fade-out de cada slide (0 para corte seco)")
    parser.add_argument("--output", type=Path, default=None, help="Ruta del video final (.mp4)")
    args = parser.parse_args()

    if not shutil.which("ffmpeg") or not shutil.which("ffprobe"):
        sys.exit("FFmpeg/FFprobe no están instalados o no se encuentran en el PATH.")

    if args.timeline:
        timeline_path = args.timeline.resolve()
    elif args.slug:
        timeline_path = (Path("output") / f"timeline_{args.slug.strip()}.json").resolve()
    else:
        timeline_path = Path("output/timeline.json").resolve()

    if not timeline_path.exists():
        sys.exit(f"No se encontró timeline en: {timeline_path}\nEjecuta primero: python generar_guia.py <tu_guion.yaml>")

    timeline: dict[str, Any] = json.loads(timeline_path.read_text(encoding="utf-8"))
    if timeline.get("mode") != "scenes":
        sys.exit("Este timeline.json fue generado con una versión anterior. Vuelve a ejecutar `python generar_guia.py <tu_guion.yaml>`.")

    tutorial_slug = str(args.slug or timeline.get("slug") or "").strip()
    all_scenes: list[dict[str, Any]] = timeline.get("scenes", [])
    default_briefing = float(timeline.get("briefing_seconds", 15.0))
    audio_path = (timeline_path.parent / timeline["audio_final"]).resolve()
    if not audio_path.exists():
        sys.exit(f"No se encontró el audio final: {audio_path}")

    # Filtrado opcional por --escena (ej. --escena 01 o --escena 01,02)
    selected_takes: list[str] | None = None
    if args.escena:
        selected_takes = [tok.strip().zfill(2) for tok in args.escena.split(",") if tok.strip()]
        scenes = [sc for sc in all_scenes if str(sc["take"]) in selected_takes]
        if not scenes:
            valid = ", ".join(str(sc["take"]) for sc in all_scenes)
            sys.exit(f"No se encontraron las escenas '{args.escena}'. Tomas válidas: {valid}")
    else:
        scenes = all_scenes

    tomas_dir = (args.tomas_dir or (timeline_path.parent / timeline.get("tomas_dir", "tomas"))).resolve()
    if args.slides_dir:
        slides_dir = args.slides_dir.resolve()
    else:
        slides_rel = timeline.get("slides_dir", f"slides/{tutorial_slug}" if tutorial_slug else "slides")
        candidates = [
            (timeline_path.parent / slides_rel).resolve(),
            (Path(__file__).resolve().parent / slides_rel).resolve(),
            (Path(__file__).resolve().parent / "slides").resolve(),
            (timeline_path.parent / "slides").resolve(),
        ]
        slides_dir = next((c for c in candidates if c.exists()), candidates[0])

    slug_prefix = f"{tutorial_slug}_" if tutorial_slug else ""
    if args.output:
        output_path = args.output.resolve()
    elif selected_takes:
        suffix = "_".join(selected_takes)
        output_path = (timeline_path.parent / f"preview_{slug_prefix}escena_{suffix}.mp4").resolve()
    else:
        out_name = f"tutorial_final_{tutorial_slug}.mp4" if tutorial_slug else "tutorial_final.mp4"
        output_path = (timeline_path.parent / out_name).resolve()

    if not tomas_dir.exists():
        sys.exit(f"No existe la carpeta de tomas: {tomas_dir}")

    # Recalculamos timestamps locales (desde 0.0s) para que --escena funcione idéntico al montaje completo
    local_cursor = 0.0
    local_slide_intervals_raw: list[tuple[int, float, float]] = []
    audio_slices: list[tuple[float, float]] = []
    for sc in scenes:
        sc_a_start = float(sc["final_start"])
        sc_a_end = float(sc["final_end"])
        audio_slices.append((sc_a_start, sc_a_end))
        for seg in sc.get("segments", []):
            seg_dur = float(seg["duration"])
            if seg.get("slide") is not None:
                local_slide_intervals_raw.append((int(seg["slide"]), local_cursor, local_cursor + seg_dur))
            local_cursor += seg_dur

    final_content_duration = local_cursor

    # Fusionar slides contiguas en la línea de tiempo local
    slide_intervals: list[tuple[int, float, float]] = []
    for s_num, st, en in local_slide_intervals_raw:
        if slide_intervals and slide_intervals[-1][0] == s_num and abs(slide_intervals[-1][2] - st) < 0.05:
            prev_s, prev_st, _ = slide_intervals[-1]
            slide_intervals[-1] = (prev_s, prev_st, en)
        else:
            slide_intervals.append((s_num, st, en))

    per_take_offsets = load_per_take_offsets(tomas_dir)
    resolved_takes: list[tuple[dict[str, Any], Path, float, float, float, int, int, str]] = []
    missing: list[str] = []

    with tempfile.TemporaryDirectory() as tmp:
        tmp_dir = Path(tmp)

        print("[1/2] Analizando tomas de OBS y detectando marcas acústicas...")
        for sc in scenes:
            take_num = str(sc["take"])
            slug = str(sc["slug"])
            take_path = find_take_file(tomas_dir, take_num, slug)
            if take_path is None:
                missing.append(f"  • {tomas_dir / f'{take_num}.mkv'}  ({sc['escena']})")
                continue

            obs_dur, w, h, has_audio = probe_video_info(take_path)
            expected_guide_dur = float(sc["guide_content_duration"])
            ov = per_take_offsets.get(take_num, {})

            st_off: float | None = float(ov["start_offset"]) if "start_offset" in ov else None
            end_ts: float | None = (obs_dur - float(ov["end_trim"])) if "end_trim" in ov else None
            sync_mode = "MANUAL(offsets.yaml)"

            if st_off is None and not args.no_auto_sync and has_audio:
                auto_start, auto_end = detect_sync_markers(take_path, expected_guide_dur, tmp_dir)
                if auto_start is not None:
                    st_off = auto_start
                    if end_ts is None:
                        end_ts = auto_end if auto_end is not None else min(obs_dur, auto_start + expected_guide_dur)
                    sync_mode = "AUTO-SYNC(inicio+fin)" if auto_end is not None else "AUTO-SYNC(inicio)"

            if st_off is None:
                st_off = args.start_offset if args.start_offset is not None else default_briefing
                end_ts = obs_dur - args.end_trim
                sync_mode = "FALLBACK(manual)"

            if end_ts is None:
                end_ts = obs_dur - args.end_trim

            effective_dur = max(0.5, end_ts - st_off)
            resolved_takes.append((sc, take_path, effective_dur, st_off, end_ts, w, h, sync_mode))

        if missing:
            sys.exit("Faltan las siguientes tomas de OBS:\n" + "\n".join(missing))

        target_w = resolved_takes[0][5]
        target_h = resolved_takes[0][6]
        print(f"[Info] Resolución objetivo: {target_w}x{target_h} | Tomas encontradas: {len(resolved_takes)}")

        active_slides: list[tuple[int, float, float, Path, bool]] = []
        if not args.no_slides:
            if not slides_dir.exists():
                print(f"       [Aviso] No se encontró carpeta de slides (busqué en '{slides_dir}').")
            else:
                print(f"[Info] Usando slides desde: {slides_dir}")
                for slide_num, start, end in slide_intervals:
                    mp4_path = slides_dir / f"slide_{slide_num}.mp4"
                    png_path = slides_dir / f"slide_{slide_num}.png"
                    if mp4_path.exists():
                        active_slides.append((slide_num, start, end, mp4_path, True))
                    elif png_path.exists():
                        active_slides.append((slide_num, start, end, png_path, False))
                    else:
                        print(f"       [Aviso] Falta 'slide_{slide_num}.mp4' o '.png'; se conservará el video OBS en [{start:.1f}s-{end:.1f}s].")
                n_mp4 = sum(1 for s in active_slides if s[4])
                n_png = len(active_slides) - n_mp4
                print(f"[Info] Slides cargadas: {n_mp4} animada(s) (.mp4) | {n_png} estática(s) (.png)")

        ffmpeg_inputs: list[str] = []
        filter_parts: list[str] = []
        concat_labels: list[str] = []
        seg_counter = 0

        for idx, (sc, take_path, effective_dur, st_off, end_ts, _, _, sync_mode) in enumerate(resolved_takes):
            expected_guide_dur = float(sc["guide_content_duration"])
            scale = effective_dur / expected_guide_dur
            drift_pct = (scale - 1.0) * 100.0
            tag = " [HOOK -> 00:00]" if sc.get("mover_al_inicio") else ""
            print(
                f"  • Toma {sc['take']} ({take_path.name}) [{sync_mode}]: "
                f"{st_off:.2f}s -> {end_ts:.2f}s (útil {effective_dur:.2f}s vs guía {expected_guide_dur:.2f}s, {drift_pct:+.2f}%){tag}"
            )

            ffmpeg_inputs.extend(["-ss", f"{st_off:.3f}", "-t", f"{effective_dur:.3f}", "-i", str(take_path)])

            sc_segs: list[dict[str, Any]] = sc["segments"]
            n_sub = len(sc_segs)
            norm_base = (
                f"[{idx}:v]scale={target_w}:{target_h}:force_original_aspect_ratio=decrease,"
                f"pad={target_w}:{target_h}:(ow-iw)/2:(oh-ih)/2:color=#0F172A,"
                f"fps=30,format=yuv420p,setsar=1"
            )
            if n_sub == 1:
                filter_parts.append(f"{norm_base}[t{idx}_0]")
            else:
                split_out = "".join(f"[t{idx}_{j}]" for j in range(n_sub))
                filter_parts.append(f"{norm_base},split={n_sub}{split_out}")

            for j, seg in enumerate(sc_segs):
                g_start = float(seg["scene_guide_start"]) * scale
                g_end = float(seg["scene_guide_end"]) * scale
                target_dur = float(seg["duration"])
                slice_dur = max(0.05, g_end - g_start)
                pts_adj = target_dur / slice_dur
                lbl = f"seg{seg_counter}"
                seg_counter += 1
                filter_parts.append(
                    f"[t{idx}_{j}]trim=start={g_start:.3f}:end={g_end:.3f},"
                    f"setpts=({pts_adj:.6f})*(PTS-STARTPTS)[{lbl}]"
                )
                concat_labels.append(f"[{lbl}]")

        audio_input_idx = len(resolved_takes)
        ffmpeg_inputs.extend(["-i", str(audio_path)])

        for _, _, _, slide_path, is_video in active_slides:
            if is_video:
                ffmpeg_inputs.extend(["-i", str(slide_path)])
            else:
                ffmpeg_inputs.extend(["-loop", "1", "-i", str(slide_path)])

        filter_parts.append(f"{''.join(concat_labels)}concat=n={len(concat_labels)}:v=1:a=0[v0]")

        # Audio: si es modo --escena, recortamos y concatenamos solo las porciones de audio correspondientes
        if selected_takes:
            n_aud = len(audio_slices)
            if n_aud == 1:
                a_st, a_en = audio_slices[0]
                filter_parts.append(f"[{audio_input_idx}:a]atrim=start={a_st:.3f}:end={a_en:.3f},asetpts=PTS-STARTPTS[a_out]")
            else:
                asplit = "".join(f"[asrc{i}]" for i in range(n_aud))
                filter_parts.append(f"[{audio_input_idx}:a]asplit={n_aud}{asplit}")
                aconcat: list[str] = []
                for i, (a_st, a_en) in enumerate(audio_slices):
                    filter_parts.append(f"[asrc{i}]atrim=start={a_st:.3f}:end={a_en:.3f},asetpts=PTS-STARTPTS[aseg{i}]")
                    aconcat.append(f"[aseg{i}]")
                filter_parts.append(f"{''.join(aconcat)}concat=n={n_aud}:v=0:a=1[a_out]")
            audio_map = "[a_out]"
        else:
            audio_map = f"{audio_input_idx}:a:0"

        last_label = "v0"
        for s_idx, (slide_num, start, end, _, is_video) in enumerate(active_slides):
            in_idx = audio_input_idx + 1 + s_idx
            scaled_lbl = f"s{s_idx}"
            out_lbl = f"v{s_idx + 1}"
            slide_dur = max(0.1, end - start)
            fade_d = min(max(0.0, float(args.fade)), slide_dur / 3.0)

            fade_chain = ""
            if fade_d > 0.01:
                fade_out_st = max(0.0, slide_dur - fade_d)
                fade_chain = (
                    f",fade=t=in:st=0:d={fade_d:.3f}:alpha=1"
                    f",fade=t=out:st={fade_out_st:.3f}:d={fade_d:.3f}:alpha=1"
                )

            # Para .mp4 animado usamos tpad=stop_mode=clone por si falta algún milisegundo al final
            pad_tail = ",tpad=stop_mode=clone:stop_duration=2" if is_video else ""
            filter_parts.append(
                f"[{in_idx}:v]fps=30,"
                f"scale={target_w}:{target_h}:force_original_aspect_ratio=decrease,"
                f"pad={target_w}:{target_h}:(ow-iw)/2:(oh-ih)/2:color=#0F172A,setsar=1"
                f"{pad_tail},format=rgba,trim=duration={slide_dur:.3f},setpts=PTS-STARTPTS"
                f"{fade_chain},setpts=PTS+{start:.3f}/TB[{scaled_lbl}]"
            )
            filter_parts.append(
                f"[{last_label}][{scaled_lbl}]overlay=0:0:eof_action=pass:format=yuv420:"
                f"enable='between(t,{start:.3f},{end:.3f})'[{out_lbl}]"
            )
            last_label = out_lbl

        filter_complex = ";".join(filter_parts)

        print(f"\n[2/2] Ensamblando '{output_path.name}' ({len(concat_labels)} bloques, {len(active_slides)} slide(s) a pantalla completa)...")
        cmd = [
            "ffmpeg", "-y", "-hide_banner", "-loglevel", "warning",
            *ffmpeg_inputs,
            "-filter_complex", filter_complex,
            "-map", f"[{last_label}]",
            "-map", audio_map,
            "-c:v", "libx264",
            "-preset", "medium",
            "-crf", "18",
            "-pix_fmt", "yuv420p",
            "-c:a", "aac",
            "-b:a", "192k",
            "-t", f"{final_content_duration:.3f}",
            str(output_path),
        ]
        subprocess.run(cmd, check=True)

    print(f"\n¡Listo! Video final guardado en: {output_path}")


if __name__ == "__main__":
    main()
