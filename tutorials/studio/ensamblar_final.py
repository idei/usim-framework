#!/usr/bin/env python3
"""
Ensamblador final v2 — Tomas atómicas + Slides automáticas + Etiquetas discretas + Ajuste flexible.

Características principales:
  - NO requiere audio de escritorio ni marcas acústicas en las grabaciones de OBS.
  - El audio TTS (narrador + director) SIEMPRE se reproduce a 1.0x (cero "voz de ardilla").
  - Ajuste flexible de duración por clip:
      * Dentro de [min_video_speed, max_video_speed] (defecto 0.80x–1.25x): ajuste suave del video.
      * Clip más corto que el audio: desacelera hasta min_video_speed + congela último frame.
      * Clip más largo que el audio: acelera hasta max_video_speed + silencio natural al final del audio.
  - Intercala automáticamente `output/slides/slide_N.mp4` con fade-in/fade-out.
  - Mueve las tomas del Hook (`mover_al_inicio: true`) al `00:00`.
  - Superpone etiquetas discretas (PNG transparente con fade) en los bloques con `snippet` / `etiqueta`.
  - Exporta video H.264 @ 30fps (yuv420p) y audio continuo AAC @ 48kHz estéreo (estándar YouTube).

Uso:
  python3 tutorials/studio/ensamblar_final.py --name mi_tutorial
  python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --toma 01
  python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --toma 01,02
"""

from __future__ import annotations

import argparse
import json
import os
import shutil
import subprocess
import sys
import tempfile
import textwrap
import wave
from pathlib import Path
from typing import Any

STUDIO_DIR = Path(__file__).resolve().parent
TUTORIALS_ROOT = STUDIO_DIR.parent

try:
    import yaml
except ImportError:
    yaml = None

try:
    from PIL import Image, ImageDraw, ImageFont
except ImportError:
    sys.exit("Falta Pillow. Instálalo con: pip install pillow")


VIDEO_EXTS = (".mkv", ".mp4", ".mov", ".webm")
TARGET_FPS = 30
TARGET_SR = 48000
TARGET_CH = 2
SAMPLES_PER_FRAME = TARGET_SR // TARGET_FPS  # 1600 samples exactos por frame a 30 fps
BG_HEX = "#0b1120"


# ==============================================================================
# UTILIDADES DE VIDEO, AUDIO Y ARCHIVOS
# ==============================================================================
def probe_video_info(video_path: Path) -> tuple[float, int, int]:
    """Devuelve (duration_seconds, width, height)."""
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
    return duration, int(v_stream["width"]), int(v_stream["height"])


def run_ffmpeg(args: list[str], loglevel: str = "error") -> None:
    cmd = ["ffmpeg", "-y", "-hide_banner", "-loglevel", loglevel, *args]
    subprocess.run(cmd, check=True)


def get_wav_duration(wav_path: Path) -> float:
    with wave.open(str(wav_path), "rb") as wf:
        return wf.getnframes() / float(wf.getframerate())


def find_take_file(tomas_dir: Path, take_num: str, scene_name: str) -> Path | None:
    for ext in VIDEO_EXTS:
        direct = tomas_dir / f"{take_num}{ext}"
        if direct.exists():
            return direct
        named = tomas_dir / f"{take_num}_{scene_name}{ext}"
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


def prepare_item_audio(src_wav: Path, out_wav: Path, target_samples: int, tmp_wav: Path) -> None:
    """
    Convierte `src_wav` a 48kHz estéreo PCM16 SIN alterar velocidad ni pitch,
    y rellena con silencio (o recorta excedente sub-frame) hasta `target_samples` exactos.
    """
    run_ffmpeg([
        "-i", str(src_wav),
        "-ac", str(TARGET_CH),
        "-ar", str(TARGET_SR),
        "-c:a", "pcm_s16le",
        str(tmp_wav),
    ])
    bytes_per_frame = TARGET_CH * 2
    target_bytes = target_samples * bytes_per_frame
    with wave.open(str(tmp_wav), "rb") as in_wf:
        frames = in_wf.readframes(in_wf.getnframes())

    if len(frames) > target_bytes:
        frames = frames[:target_bytes]
    elif len(frames) < target_bytes:
        frames += b"\x00" * (target_bytes - len(frames))

    with wave.open(str(out_wav), "wb") as out_wf:
        out_wf.setnchannels(TARGET_CH)
        out_wf.setsampwidth(2)
        out_wf.setframerate(TARGET_SR)
        out_wf.writeframes(frames)


def concat_wav_files(wav_paths: list[Path], out_wav: Path) -> None:
    with wave.open(str(out_wav), "wb") as out_wf:
        out_wf.setnchannels(TARGET_CH)
        out_wf.setsampwidth(2)
        out_wf.setframerate(TARGET_SR)
        for p in wav_paths:
            with wave.open(str(p), "rb") as in_wf:
                out_wf.writeframes(in_wf.readframes(in_wf.getnframes()))


# ==============================================================================
# ETIQUETAS DISCRETAS EN PANTALLA (PILLOW -> PNG TRANSPARENTE)
# ==============================================================================
def load_font(size: int, bold: bool = False) -> ImageFont.FreeTypeFont | ImageFont.ImageFont:
    candidates = (
        [
            "/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf",
            "/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf",
            "C:/Windows/Fonts/segoeuib.ttf",
            "/System/Library/Fonts/Supplemental/Arial Bold.ttf",
        ]
        if bold
        else [
            "/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf",
            "/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf",
            "C:/Windows/Fonts/segoeui.ttf",
            "/System/Library/Fonts/Supplemental/Arial.ttf",
        ]
    )
    for path in candidates:
        if os.path.exists(path):
            return ImageFont.truetype(path, size=size)
    return ImageFont.load_default()


def split_badge_lines(text: str) -> tuple[str, str | None]:
    clean = " ".join(text.strip().split())
    if "→" in clean:
        left, right = clean.split("→", 1)
        return left.strip(), f"→ {right.strip()}"
    if "|" in clean:
        left, right = clean.split("|", 1)
        return left.strip(), right.strip()
    return clean, None


def render_badge_png(
    out_png: Path,
    width: int,
    height: int,
    text: str,
    rol: str,
    position: str,
    has_snippet: bool,
) -> None:
    """Genera un overlay RGBA transparente con un pill/toast discreto."""
    img = Image.new("RGBA", (width, height), (0, 0, 0, 0))
    draw = ImageDraw.Draw(img)

    scale = max(0.65, height / 1080.0)
    margin = int(round(36 * scale))
    pad_x = int(round(20 * scale))
    pad_y = int(round(14 * scale))
    gap_x = int(round(14 * scale))
    max_card_w = int(round(width * 0.44))

    is_director = rol == "director"
    accent_rgba = (192, 132, 252, 235) if is_director else (56, 189, 248, 235)
    chip_text = "SNIPPET" if (is_director or has_snippet or "snippet" in text.lower()) else "NOTA"

    font_chip = load_font(max(11, int(round(15 * scale))), bold=True)
    font_main = load_font(max(13, int(round(21 * scale))), bold=True)
    font_sub = load_font(max(12, int(round(18 * scale))), bold=False)

    chip_bbox = draw.textbbox((0, 0), chip_text, font=font_chip)
    chip_w = (chip_bbox[2] - chip_bbox[0]) + int(round(20 * scale))
    chip_h = (chip_bbox[3] - chip_bbox[1]) + int(round(12 * scale))

    max_text_w = max(120, max_card_w - pad_x * 2 - chip_w - gap_x)
    line1_raw, line2_raw = split_badge_lines(text)

    def wrap_to_width(raw: str, font: ImageFont.FreeTypeFont | ImageFont.ImageFont, max_lines: int) -> list[str]:
        chars = max(18, int(max_text_w / max(6.0, font.size * 0.56 if hasattr(font, "size") else 9.0)))
        wrapped = textwrap.wrap(raw, width=chars) or [raw]
        while len(wrapped) > 1 and max(draw.textbbox((0, 0), ln, font=font)[2] for ln in wrapped) > max_text_w and chars > 12:
            chars -= 2
            wrapped = textwrap.wrap(raw, width=chars) or [raw]
        if len(wrapped) > max_lines:
            wrapped = wrapped[:max_lines]
            if len(wrapped[-1]) > 3:
                wrapped[-1] = wrapped[-1][:-1].rstrip() + "…"
        return wrapped

    main_lines = wrap_to_width(line1_raw, font_main, max_lines=2)
    sub_lines = wrap_to_width(line2_raw, font_sub, max_lines=2) if line2_raw else []

    line_gap = int(round(5 * scale))
    main_line_h = int(round(26 * scale))
    sub_line_h = int(round(22 * scale))

    all_w = [draw.textbbox((0, 0), ln, font=font_main)[2] for ln in main_lines]
    all_w.extend(draw.textbbox((0, 0), ln, font=font_sub)[2] for ln in sub_lines)
    text_block_w = max(all_w, default=80)
    text_block_h = (
        len(main_lines) * main_line_h
        + max(0, len(main_lines) - 1) * line_gap
        + (len(sub_lines) * sub_line_h + line_gap if sub_lines else 0)
    )

    card_w = min(max_card_w, pad_x * 2 + chip_w + gap_x + text_block_w)
    card_h = max(chip_h + pad_y * 2, text_block_h + pad_y * 2)

    if "right" in position:
        x0 = width - margin - card_w
    else:
        x0 = margin
    if "bottom" in position:
        y0 = height - margin - card_h
    else:
        y0 = margin
    x1 = x0 + card_w
    y1 = y0 + card_h

    radius = int(round(14 * scale))
    border_w = max(1, int(round(2 * scale)))

    # Sombra muy sutil + tarjeta glass oscuro
    shadow_offset = max(2, int(round(4 * scale)))
    draw.rounded_rectangle(
        [x0, y0 + shadow_offset, x1, y1 + shadow_offset],
        radius=radius,
        fill=(2, 6, 23, 120),
    )
    draw.rounded_rectangle(
        [x0, y0, x1, y1],
        radius=radius,
        fill=(15, 23, 42, 224),
        outline=accent_rgba,
        width=border_w,
    )

    # Chip lateral
    cx0 = x0 + pad_x
    cy0 = y0 + pad_y + max(0, (text_block_h - chip_h) // 2)
    draw.rounded_rectangle(
        [cx0, cy0, cx0 + chip_w, cy0 + chip_h],
        radius=int(round(8 * scale)),
        fill=accent_rgba,
    )
    draw.text(
        (cx0 + chip_w / 2.0, cy0 + chip_h / 2.0),
        chip_text,
        fill=(15, 23, 42, 255),
        font=font_chip,
        anchor="mm",
    )

    # Texto principal + secundaria opcional
    tx = cx0 + chip_w + gap_x
    ty = y0 + pad_y + max(0, (card_h - pad_y * 2 - text_block_h) // 2)
    for ln in main_lines:
        draw.text((tx, ty), ln, fill=(248, 250, 252, 255), font=font_main, anchor="la")
        ty += main_line_h + line_gap
    for ln in sub_lines:
        draw.text((tx, ty), ln, fill=(203, 213, 225, 255), font=font_sub, anchor="la")
        ty += sub_line_h + line_gap

    img.save(out_png)


# ==============================================================================
# RENDER DE ÍTEMS ATÓMICOS (CLIPS Y SLIDES)
# ==============================================================================
def build_badge_overlays(
    item: dict[str, Any],
    final_dur: float,
    width: int,
    height: int,
    default_badge_dur: float,
    badge_position: str,
    item_tmp_dir: Path,
) -> list[tuple[Path, float, float]]:
    overlays: list[tuple[Path, float, float]] = []
    for idx, seg in enumerate(item.get("segments", [])):
        label = seg.get("etiqueta")
        if not label:
            continue
        start = float(seg.get("clip_start", 0.0))
        if start >= final_dur - 0.15:
            continue
        seg_dur = float(seg.get("duration", default_badge_dur))
        raw_dur = seg.get("etiqueta_duracion")
        badge_dur = float(raw_dur) if raw_dur is not None else min(default_badge_dur, max(2.0, seg_dur))
        end = min(final_dur, start + max(0.8, badge_dur))
        if end - start < 0.5:
            continue
        png_path = item_tmp_dir / f"badge_{idx:02d}.png"
        render_badge_png(
            out_png=png_path,
            width=width,
            height=height,
            text=str(label),
            rol=str(seg.get("rol", "narrador")),
            position=badge_position,
            has_snippet=bool(seg.get("snippet")),
        )
        overlays.append((png_path, round(start, 3), round(end, 3)))
    return overlays


def render_clip_item(
    item: dict[str, Any],
    take_path: Path,
    audio_src_wav: Path,
    out_mp4: Path,
    out_wav: Path,
    target_w: int,
    target_h: int,
    min_speed: float,
    max_speed: float,
    offsets: dict[str, float],
    show_badges: bool,
    badge_duration: float,
    badge_position: str,
    item_tmp_dir: Path,
) -> None:
    obs_dur, _, _ = probe_video_info(take_path)
    start_off = max(0.0, float(offsets.get("start_offset", 0.0)))
    end_trim = max(0.0, float(offsets.get("end_trim", 0.0)))
    raw_dur = max(0.1, obs_dur - start_off - end_trim)
    audio_dur = max(0.1, get_wav_duration(audio_src_wav))

    ideal_speed = raw_dur / audio_dur
    if ideal_speed < min_speed:
        video_speed = min_speed
        raw_final_dur = audio_dur
        mode_desc = f"lento->clamp {video_speed:.2f}x + freeze"
    elif ideal_speed > max_speed:
        video_speed = max_speed
        raw_final_dur = raw_dur / max_speed
        mode_desc = f"largo->clamp {video_speed:.2f}x + silencio"
    else:
        video_speed = ideal_speed
        raw_final_dur = audio_dur
        mode_desc = f"ajuste suave {video_speed:.2f}x"

    n_frames = max(1, int(round(raw_final_dur * TARGET_FPS)))
    final_dur = n_frames / float(TARGET_FPS)
    target_samples = n_frames * SAMPLES_PER_FRAME
    scaled_dur = raw_dur / video_speed
    freeze_s = max(0.0, final_dur - scaled_dur)

    hook_tag = " [HOOK->00:00]" if item.get("mover_al_inicio") else ""
    extra_note = f" (freeze {freeze_s:.2f}s)" if freeze_s >= 0.05 else ""
    if raw_final_dur > audio_dur + 0.05:
        extra_note += f" (silencio +{final_dur - audio_dur:.2f}s)"

    print(
        f"  • Toma {item['take']} ({take_path.name}): video {raw_dur:.2f}s vs audio {audio_dur:.2f}s "
        f"-> {mode_desc}{extra_note}, salida {final_dur:.2f}s{hook_tag}"
    )

    ff_inputs: list[str] = []
    if start_off > 0.0:
        ff_inputs.extend(["-ss", f"{start_off:.3f}"])
    if end_trim > 0.0:
        ff_inputs.extend(["-t", f"{raw_dur:.3f}"])
    ff_inputs.extend(["-i", str(take_path)])

    tpad_dur = freeze_s + 1.0
    filter_parts: list[str] = [
        (
            f"[0:v]scale={target_w}:{target_h}:force_original_aspect_ratio=decrease,"
            f"pad={target_w}:{target_h}:(ow-iw)/2:(oh-ih)/2:color={BG_HEX},"
            f"setsar=1,setpts=({1.0 / video_speed:.6f})*(PTS-STARTPTS),"
            f"fps={TARGET_FPS},tpad=stop_mode=clone:stop_duration={tpad_dur:.3f},"
            f"trim=duration={final_dur:.6f},setpts=PTS-STARTPTS,format=yuv420p[v0]"
        )
    ]
    last_lbl = "v0"

    overlays: list[tuple[Path, float, float]] = []
    if show_badges:
        overlays = build_badge_overlays(
            item=item,
            final_dur=final_dur,
            width=target_w,
            height=target_h,
            default_badge_dur=badge_duration,
            badge_position=badge_position,
            item_tmp_dir=item_tmp_dir,
        )
    for b_idx, (png_path, st, en) in enumerate(overlays):
        b_dur = en - st
        fade_in = min(0.30, b_dur * 0.25)
        fade_out = min(0.35, b_dur * 0.25)
        fade_out_st = max(0.0, b_dur - fade_out)
        in_idx = b_idx + 1
        ff_inputs.extend(["-loop", "1", "-framerate", str(TARGET_FPS), "-t", f"{b_dur:.3f}", "-i", str(png_path)])
        b_lbl = f"b{b_idx}"
        out_lbl = f"v{b_idx + 1}"
        filter_parts.append(
            f"[{in_idx}:v]format=rgba,"
            f"fade=t=in:st=0:d={fade_in:.3f}:alpha=1,"
            f"fade=t=out:st={fade_out_st:.3f}:d={fade_out:.3f}:alpha=1,"
            f"setpts=PTS+{st:.3f}/TB[{b_lbl}]"
        )
        filter_parts.append(
            f"[{last_lbl}][{b_lbl}]overlay=0:0:eof_action=pass:format=yuv420:"
            f"enable='between(t,{st:.3f},{en:.3f})'[{out_lbl}]"
        )
        last_lbl = out_lbl

    if overlays:
        print(f"      ↳ {len(overlays)} etiqueta(s) discreta(s) superpuesta(s) ({badge_position})")

    run_ffmpeg([
        *ff_inputs,
        "-filter_complex", ";".join(filter_parts),
        "-map", f"[{last_lbl}]",
        "-an",
        "-c:v", "libx264",
        "-preset", "medium",
        "-crf", "18",
        "-pix_fmt", "yuv420p",
        "-r", str(TARGET_FPS),
        "-video_track_timescale", "30000",
        "-g", "60",
        "-frames:v", str(n_frames),
        str(out_mp4),
    ])

    prepare_item_audio(audio_src_wav, out_wav, target_samples, item_tmp_dir / "audio_conv.wav")


def render_slide_item(
    item: dict[str, Any],
    slide_path: Path,
    audio_src_wav: Path,
    out_mp4: Path,
    out_wav: Path,
    target_w: int,
    target_h: int,
    fade_s: float,
    item_tmp_dir: Path,
) -> None:
    audio_dur = max(0.1, get_wav_duration(audio_src_wav))
    n_frames = max(1, int(round(audio_dur * TARGET_FPS)))
    final_dur = n_frames / float(TARGET_FPS)
    target_samples = n_frames * SAMPLES_PER_FRAME
    fade_d = min(max(0.0, fade_s), final_dur / 3.0)

    print(f"  • Slide {item['slide']} ({slide_path.name}): salida {final_dur:.2f}s (fade {fade_d:.2f}s)")

    vf_parts = [
        f"scale={target_w}:{target_h}:force_original_aspect_ratio=decrease",
        f"pad={target_w}:{target_h}:(ow-iw)/2:(oh-ih)/2:color={BG_HEX}",
        "setsar=1",
        f"fps={TARGET_FPS}",
        "tpad=stop_mode=clone:stop_duration=2",
        f"trim=duration={final_dur:.6f}",
        "setpts=PTS-STARTPTS",
    ]
    if fade_d > 0.01:
        fade_out_st = max(0.0, final_dur - fade_d)
        vf_parts.append(f"fade=t=in:st=0:d={fade_d:.3f}:color={BG_HEX}")
        vf_parts.append(f"fade=t=out:st={fade_out_st:.3f}:d={fade_d:.3f}:color={BG_HEX}")
    vf_parts.append("format=yuv420p")

    run_ffmpeg([
        "-i", str(slide_path),
        "-vf", ",".join(vf_parts),
        "-an",
        "-c:v", "libx264",
        "-preset", "medium",
        "-crf", "18",
        "-pix_fmt", "yuv420p",
        "-r", str(TARGET_FPS),
        "-video_track_timescale", "30000",
        "-g", "60",
        "-frames:v", str(n_frames),
        str(out_mp4),
    ])

    prepare_item_audio(audio_src_wav, out_wav, target_samples, item_tmp_dir / "audio_conv.wav")


# ==============================================================================
# ORQUESTACIÓN PRINCIPAL
# ==============================================================================
def main() -> None:
    parser = argparse.ArgumentParser(
        description="Ensambla tomas atómicas + slides automáticas con ajuste flexible (v2)."
    )
    parser.add_argument("--name", type=str, default=None, help="Nombre de la carpeta del tutorial dentro de tutorials/")
    parser.add_argument("--timeline", type=Path, default=None, help="Ruta explícita a timeline.json (opcional si usas --name)")
    parser.add_argument("--toma", "--escena", dest="toma", type=str, default=None, help="Prueba solo una o varias tomas separadas por coma (ej. --toma 01 o --toma 01,02)")
    parser.add_argument("--tomas-dir", type=Path, default=None, help="Carpeta con 01.mkv, 02.mkv, ... (por defecto <tutorial>/output/tomas)")
    parser.add_argument("--slides-dir", type=Path, default=None, help="Carpeta con slide_1.mp4 ... slide_N.mp4 (por defecto <tutorial>/output/slides)")
    parser.add_argument("--output", type=Path, default=None, help="Ruta del video final (.mp4)")
    parser.add_argument("--min-video-speed", type=float, default=0.80, help="Velocidad mínima del video si la captura es corta (defecto 0.80)")
    parser.add_argument("--max-video-speed", type=float, default=1.25, help="Velocidad máxima del video si la captura es larga (defecto 1.25)")
    parser.add_argument("--fade", type=float, default=0.35, help="Duración en segundos del fade-in / fade-out en las slides (0 para corte seco)")
    parser.add_argument("--no-slides", action="store_true", help="Omitir los ítems de slides en el ensamblaje")
    parser.add_argument("--no-badges", action="store_true", help="Desactivar las etiquetas discretas en pantalla")
    parser.add_argument("--badge-duration", type=float, default=6.0, help="Duración por defecto de cada etiqueta discreta en segundos (defecto 6.0)")
    parser.add_argument(
        "--badge-position",
        choices=("top-right", "bottom-right", "top-left", "bottom-left"),
        default="top-right",
        help="Esquina donde mostrar las etiquetas discretas (defecto top-right)",
    )
    args = parser.parse_args()

    if not shutil.which("ffmpeg") or not shutil.which("ffprobe"):
        sys.exit("FFmpeg/FFprobe no están instalados o no se encuentran en el PATH.")

    if not (0.2 <= args.min_video_speed <= 1.0 <= args.max_video_speed <= 3.0):
        sys.exit("Rango inválido: se requiere 0.2 <= --min-video-speed <= 1.0 <= --max-video-speed <= 3.0.")

    if args.timeline:
        timeline_path = args.timeline.resolve()
    elif args.name:
        timeline_path = (TUTORIALS_ROOT / args.name.strip() / "output" / "timeline.json").resolve()
    else:
        timeline_path = Path("output/timeline.json").resolve()

    if not timeline_path.exists():
        hint = f"--name {args.name.strip()}" if args.name else "--name <tutorial>"
        sys.exit(f"No se encontró timeline en: {timeline_path}\nEjecuta primero: python3 tutorials/studio/generar_guia.py {hint}")

    timeline: dict[str, Any] = json.loads(timeline_path.read_text(encoding="utf-8"))
    if timeline.get("mode") != "clips":
        sys.exit("Este timeline.json no corresponde al flujo v2 (`mode: \"clips\"`). Vuelve a ejecutar `generar_guia.py`.")

    tutorial_name = str(args.name or timeline.get("name") or "").strip()
    all_items: list[dict[str, Any]] = timeline.get("items", [])
    if not all_items:
        sys.exit("El timeline.json no contiene ítems.")

    tomas_dir = (args.tomas_dir or (timeline_path.parent / timeline.get("tomas_dir", "tomas"))).resolve()
    slides_dir = (args.slides_dir or (timeline_path.parent / timeline.get("slides_dir", "slides"))).resolve()

    selected_takes: list[str] | None = None
    if args.toma:
        selected_takes = [tok.strip().zfill(2) for tok in args.toma.split(",") if tok.strip()]
        clips_by_take = {str(it["take"]): it for it in all_items if it["kind"] == "clip"}
        missing_ids = [tk for tk in selected_takes if tk not in clips_by_take]
        if missing_ids:
            valid = ", ".join(sorted(clips_by_take.keys()))
            sys.exit(f"Tomas no encontradas en timeline: {', '.join(missing_ids)}. Tomas válidas: {valid}")
        items = [clips_by_take[tk] for tk in selected_takes]
    else:
        items = [it for it in all_items if not (args.no_slides and it["kind"] == "slide")]
        if args.no_slides:
            skipped = sum(1 for it in all_items if it["kind"] == "slide")
            if skipped:
                print(f"[Aviso] --no-slides activo: se omitirán {skipped} slide(s).")

    if not items:
        sys.exit("No hay ítems para ensamblar.")

    name_prefix = f"{tutorial_name}_" if tutorial_name else ""
    if args.output:
        output_path = args.output.resolve()
    elif selected_takes:
        suffix = "_".join(selected_takes)
        output_path = (timeline_path.parent / f"preview_{name_prefix}toma_{suffix}.mp4").resolve()
    else:
        out_name = f"tutorial_final_{tutorial_name}.mp4" if tutorial_name else "tutorial_final.mp4"
        output_path = (timeline_path.parent / out_name).resolve()

    # Verificar que existan todos los archivos requeridos antes de renderizar
    missing_files: list[str] = []
    resolved_paths: list[Path] = []
    first_clip_dims: tuple[int, int] | None = None

    for it in items:
        audio_p = (timeline_path.parent / it["audio_file"]).resolve()
        if not audio_p.exists():
            missing_files.append(f"  • Audio faltante: {audio_p}")
        if it["kind"] == "clip":
            if not tomas_dir.exists():
                missing_files.append(f"  • Carpeta de tomas inexistente: {tomas_dir}")
                resolved_paths.append(tomas_dir / it["filename"])
                continue
            take_p = find_take_file(tomas_dir, str(it["take"]), str(it["name"]))
            if take_p is None:
                missing_files.append(f"  • Toma {it['take']}: {tomas_dir / it['filename']} ({it['escena']})")
                resolved_paths.append(tomas_dir / it["filename"])
            else:
                if first_clip_dims is None:
                    _, w, h = probe_video_info(take_p)
                    first_clip_dims = (w, h)
                resolved_paths.append(take_p)
        else:
            slide_p = (slides_dir / it["slide_file"]).resolve()
            if not slide_p.exists():
                missing_files.append(
                    f"  • Slide {it['slide']}: {slide_p} (genera con `generar_slides.py --name {tutorial_name or '<tutorial>'}`)"
                )
            resolved_paths.append(slide_p)

    if missing_files:
        sys.exit("Faltan archivos necesarios para ensamblar:\n" + "\n".join(missing_files))

    target_w, target_h = first_clip_dims if first_clip_dims is not None else (1920, 1080)
    # H.264 yuv420p exige dimensiones pares
    target_w -= target_w % 2
    target_h -= target_h % 2

    per_take_offsets = load_per_take_offsets(tomas_dir) if tomas_dir.exists() else {}

    print(
        f"[1/2] Procesando {len(items)} ítem(s) a {target_w}x{target_h} @ {TARGET_FPS}fps "
        f"(ajuste flexible {args.min_video_speed:.2f}x–{args.max_video_speed:.2f}x, voz siempre 1.0x)..."
    )

    with tempfile.TemporaryDirectory() as tmp:
        tmp_dir = Path(tmp)
        item_mp4s: list[Path] = []
        item_wavs: list[Path] = []

        for idx, (it, media_path) in enumerate(zip(items, resolved_paths)):
            item_tmp = tmp_dir / f"work_{idx:03d}"
            item_tmp.mkdir(parents=True, exist_ok=True)
            out_mp4 = tmp_dir / f"item_{idx:03d}.mp4"
            out_wav = tmp_dir / f"item_{idx:03d}.wav"
            audio_src = (timeline_path.parent / it["audio_file"]).resolve()

            if it["kind"] == "clip":
                ov = per_take_offsets.get(str(it["take"]), {})
                render_clip_item(
                    item=it,
                    take_path=media_path,
                    audio_src_wav=audio_src,
                    out_mp4=out_mp4,
                    out_wav=out_wav,
                    target_w=target_w,
                    target_h=target_h,
                    min_speed=args.min_video_speed,
                    max_speed=args.max_video_speed,
                    offsets=ov,
                    show_badges=not args.no_badges,
                    badge_duration=args.badge_duration,
                    badge_position=args.badge_position,
                    item_tmp_dir=item_tmp,
                )
            else:
                render_slide_item(
                    item=it,
                    slide_path=media_path,
                    audio_src_wav=audio_src,
                    out_mp4=out_mp4,
                    out_wav=out_wav,
                    target_w=target_w,
                    target_h=target_h,
                    fade_s=args.fade,
                    item_tmp_dir=item_tmp,
                )

            item_mp4s.append(out_mp4)
            item_wavs.append(out_wav)

        assembled_wav = tmp_dir / "assembled_audio.wav"
        concat_wav_files(item_wavs, assembled_wav)

        concat_list = tmp_dir / "concat_list.txt"
        concat_lines = [f"file '{p.as_posix().replace(chr(39), chr(39) + chr(92) + chr(39) + chr(39))}'" for p in item_mp4s]
        concat_list.write_text("\n".join(concat_lines) + "\n", encoding="utf-8")

        output_path.parent.mkdir(parents=True, exist_ok=True)
        print(f"\n[2/2] Concatenando en '{output_path.name}' (H.264 copy + AAC 48kHz estéreo)...")
        run_ffmpeg(
            [
                "-f", "concat",
                "-safe", "0",
                "-i", str(concat_list),
                "-i", str(assembled_wav),
                "-map", "0:v:0",
                "-map", "1:a:0",
                "-c:v", "copy",
                "-c:a", "aac",
                "-b:a", "192k",
                "-ar", str(TARGET_SR),
                "-ac", str(TARGET_CH),
                "-movflags", "+faststart",
                str(output_path),
            ],
            loglevel="warning",
        )

    print(f"\n¡Listo! Video final guardado en: {output_path}")


if __name__ == "__main__":
    main()
