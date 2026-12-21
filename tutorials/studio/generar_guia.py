#!/usr/bin/env python3
"""
Generador de Guía de Grabación en Markdown + Audios TTS con doble voz (Pipeline v2).

Qué genera dentro de `tutorials/<name>/output/` (ignorado por Git por defecto):
  - output/guia_grabacion.md
      -> Guía asíncrona en Markdown con cada toma atómica (`01.mkv`, `02.mkv`, ...),
         duración orientativa y rango cómodo (0.80x-1.25x), snippets `.md` necesarios,
         acciones paso a paso y dónde se intercalan las slides automáticas.
  - output/audio/toma_XX.wav, output/audio/slide_N.wav
      -> Pistas de audio limpias (1.0x) con doble voz (narrador + director) por cada ítem.
  - output/audio_final.wav
      -> Pre-escucha completa del tutorial en orden final (con el Hook ya al 00:00).
  - output/timeline.json
      -> Mapa estructurado (`mode: "clips"`, `version: 2`) para generar_slides.py y ensamblar_final.py.
  - output/slides/slide_N.mp4
      -> Si existe `slides.html`, ejecuta automáticamente `generar_slides.py`.
  - output/tomas/
      -> Carpeta vacía lista para guardar tus capturas (`01.mkv`, `02.mkv`, ... o `.mp4`).
"""

from __future__ import annotations

import argparse
import hashlib
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import time
import unicodedata
import wave
from pathlib import Path
from typing import Any

try:
    import yaml
except ImportError:
    sys.exit("Falta PyYAML. Instálalo con: pip install pyyaml")

try:
    from google import genai
    from google.genai import errors, types
except ImportError:
    sys.exit("Falta google-genai. Instálalo con: pip install google-genai")


PREFERRED_TTS_MODELS = [
    "gemini-3.8-flash-tts",
    "gemini-2.5-flash-preview-tts",
    "gemini-2.5-pro-preview-tts",
    "gemini-2.5-flash-tts",
]

SAMPLE_RATE = 24000
DEFAULT_MIN_VIDEO_SPEED = 0.80
DEFAULT_MAX_VIDEO_SPEED = 1.25
STUDIO_DIR = Path(__file__).resolve().parent
TUTORIALS_ROOT = STUDIO_DIR.parent


# ==============================================================================
# UTILIDADES GENERALES Y AUDIO
# ==============================================================================
def normalize_name(text: str) -> str:
    norm = unicodedata.normalize("NFKD", text).encode("ascii", "ignore").decode("ascii")
    cleaned = re.sub(r"[^a-zA-Z0-9]+", "_", norm.lower()).strip("_")
    return cleaned[:40] or "toma"


def run_ffmpeg(args: list[str]) -> None:
    cmd = ["ffmpeg", "-y", "-hide_banner", "-loglevel", "error", *args]
    subprocess.run(cmd, check=True)


def get_wav_duration(wav_path: Path) -> float:
    with wave.open(str(wav_path), "rb") as wf:
        return wf.getnframes() / float(wf.getframerate())


def write_silence_wav(out_wav: Path, duration_seconds: float) -> None:
    num_samples = max(1, int(round(duration_seconds * SAMPLE_RATE)))
    with wave.open(str(out_wav), "wb") as wf:
        wf.setnchannels(1)
        wf.setsampwidth(2)
        wf.setframerate(SAMPLE_RATE)
        wf.writeframes(b"\x00" * (num_samples * 2))


def concat_wavs_with_padding(items: list[tuple[Path, float]], out_wav: Path) -> float:
    """Concatena WAVs mono PCM16 @ 24kHz respetando `target_duration` exacto por ítem."""
    total_samples = 0
    with wave.open(str(out_wav), "wb") as out_wf:
        out_wf.setnchannels(1)
        out_wf.setsampwidth(2)
        out_wf.setframerate(SAMPLE_RATE)
        for clip_path, target_duration in items:
            with wave.open(str(clip_path), "rb") as in_wf:
                frames = in_wf.readframes(in_wf.getnframes())
                written_samples = in_wf.getnframes()
            target_samples = max(1, int(round(target_duration * SAMPLE_RATE)))
            if written_samples > target_samples:
                frames = frames[: target_samples * 2]
                written_samples = target_samples
            out_wf.writeframes(frames)
            pad_samples = target_samples - written_samples
            if pad_samples > 0:
                out_wf.writeframes(b"\x00" * (pad_samples * 2))
            total_samples += target_samples
    return total_samples / float(SAMPLE_RATE)


def format_mmss(seconds: float) -> str:
    s = max(0, int(round(seconds)))
    return f"{s // 60:02d}:{s % 60:02d}"


def md_cell(text: str) -> str:
    return re.sub(r"\s+", " ", (text or "").replace("|", "\\|")).strip()


# ==============================================================================
# GEMINI TTS, VARIABLES DE ENTORNO Y CACHÉ COMPARTIDA
# ==============================================================================
OUTPUT_GITIGNORE_CONTENT = """# Generado automáticamente al crear output/ (no se recrea si lo editas o eliminas).
#
# 1. Caché TTS — comenta esta línea si quieres compartirla en Git y evitar gastar tokens:
/.tts_cache_guia/

# 2. Videos, audios y artefactos generados:
/audio/
/escenas/
/slides/
/tomas/
/guia_grabacion.md
/*.mp4
/*.mkv
/*.wav
/timeline.json
"""


def load_env_var(var_name: str, cli_value: str | None, base_dir: Path) -> str | None:
    if cli_value:
        return cli_value.strip()
    env_val = os.environ.get(var_name)
    if env_val:
        return env_val.strip()

    for candidate in (
        base_dir / ".env",
        STUDIO_DIR / ".env",
        TUTORIALS_ROOT / ".env",
        Path.cwd() / ".env",
    ):
        if candidate.is_file():
            for raw_line in candidate.read_text(encoding="utf-8").splitlines():
                line = raw_line.strip()
                if not line or line.startswith("#") or "=" not in line:
                    continue
                k, v = line.split("=", 1)
                if k.strip() == var_name:
                    val = v.strip().strip('"').strip("'")
                    if val:
                        return val
    return None


def load_api_key(cli_key: str | None, base_dir: Path) -> str | None:
    return load_env_var("GEMINI_API_KEY", cli_key, base_dir)


def resolve_tts_cache_dir(cli_cache_dir: Path | None, base_dir: Path, out_dir: Path) -> tuple[Path, bool]:
    """Devuelve (cache_dir, is_shared). Prioridad: --tts-cache-dir > TTS_CACHE_DIR (.env/env) > <out_dir>/.tts_cache_guia."""
    raw = str(cli_cache_dir) if cli_cache_dir is not None else load_env_var("TTS_CACHE_DIR", None, base_dir)
    if raw:
        candidate = Path(raw).expanduser()
        if not candidate.is_absolute():
            candidate = (TUTORIALS_ROOT / candidate).resolve()
        else:
            candidate = candidate.resolve()
        return candidate, True
    return (out_dir / ".tts_cache_guia").resolve(), False


def resolve_tts_model(client: genai.Client) -> str:
    available_tts: list[str] = []
    try:
        for model in client.models.list():
            name = (model.name or "").removeprefix("models/")
            actions = getattr(model, "supported_actions", None) or []
            if "tts" in name.lower() and (not actions or "generateContent" in actions):
                available_tts.append(name)
    except Exception:
        pass

    for candidate in PREFERRED_TTS_MODELS:
        if candidate in available_tts:
            return candidate
    if available_tts:
        return available_tts[0]
    return "gemini-2.5-flash-preview-tts"


def extract_audio_from_response(response: types.GenerateContentResponse | None) -> bytes | None:
    if not response or not response.candidates:
        return None
    for candidate in response.candidates:
        content = getattr(candidate, "content", None)
        parts = getattr(content, "parts", None) if content else None
        if not parts:
            continue
        for part in parts:
            inline = getattr(part, "inline_data", None)
            if inline and getattr(inline, "data", None):
                return inline.data
    return None


def save_audio_bytes(audio_bytes: bytes, out_wav: Path) -> None:
    if audio_bytes.startswith(b"RIFF"):
        out_wav.write_bytes(audio_bytes)
    else:
        with wave.open(str(out_wav), "wb") as wf:
            wf.setnchannels(1)
            wf.setsampwidth(2)
            wf.setframerate(SAMPLE_RATE)
            wf.writeframes(audio_bytes)


def synthesize_tts(
    default_client: genai.Client,
    tts_client: genai.Client,
    tts_model: str,
    voice_name: str,
    text: str,
    raw_wav: Path,
    norm_wav: Path,
    tempo: float = 1.0,
) -> None:
    speech_cfg = types.SpeechConfig(
        voice_config=types.VoiceConfig(
            prebuilt_voice_config=types.PrebuiltVoiceConfig(voice_name=voice_name)
        )
    )
    attempts = [
        (default_client, types.GenerateContentConfig(response_modalities=["AUDIO"], speech_config=speech_cfg)),
        (tts_client, types.GenerateContentConfig(response_modalities=["AUDIO"], speech_config=speech_cfg)),
        (default_client, types.GenerateContentConfig(response_modalities=["AUDIO"])),
    ]

    clean_text = re.sub(r"\.{2,}$", ".", text.strip())
    audio_bytes: bytes | None = None
    last_err: Exception | None = None

    for client_to_use, cfg in attempts:
        for retry in range(4):
            try:
                response = client_to_use.models.generate_content(
                    model=tts_model,
                    contents=clean_text,
                    config=cfg,
                )
                audio_bytes = extract_audio_from_response(response)
                if audio_bytes:
                    break
                if retry < 2:
                    time.sleep(1.5)
                    continue
                break
            except errors.ClientError as err:
                last_err = err
                code = getattr(err, "code", None)
                if code == 429 and retry < 3:
                    wait_s = 15 * (retry + 1)
                    print(f"      [Cuota RPM] Esperando {wait_s}s antes de reintentar...")
                    time.sleep(wait_s)
                    continue
                if code in (400, 404):
                    break
                raise
        if audio_bytes:
            break

    if not audio_bytes:
        raise RuntimeError(f"No se pudo sintetizar audio para '{clean_text[:50]}': {last_err}")

    save_audio_bytes(audio_bytes, raw_wav)

    ff_args = [
        "-i", str(raw_wav),
        "-ac", "1",
        "-ar", str(SAMPLE_RATE),
    ]
    if abs(tempo - 1.0) > 0.01:
        ff_args.extend(["-filter:a", f"atempo={tempo:.3f}"])
    ff_args.extend(["-c:a", "pcm_s16le", str(norm_wav)])
    run_ffmpeg(ff_args)


# ==============================================================================
# RESOLUCIÓN DE VOCES, SNIPPETS Y AGRUPACIÓN EN ÍTEMS ATÓMICOS
# ==============================================================================
def resolve_block_voice(
    blk: dict[str, Any],
    narrator_voice: str,
    director_voice: str | None,
    director_tempo: float,
) -> tuple[str, str, float]:
    """Devuelve (voice_name, rol, tempo) para un bloque del guión."""
    rol_raw = str(blk.get("rol") or "").strip().lower()
    voz_raw = str(blk.get("voz") or "").strip()

    if rol_raw == "director" or voz_raw.lower() == "director":
        if director_voice:
            return director_voice, "director", director_tempo
        return narrator_voice, "narrador", 1.0

    if voz_raw and voz_raw.lower() != "narrador":
        return voz_raw, "narrador", 1.0

    return narrator_voice, "narrador", 1.0


def normalize_snippets(raw_snippet: Any) -> list[str]:
    if raw_snippet is None:
        return []
    if isinstance(raw_snippet, list):
        return [str(x).strip() for x in raw_snippet if str(x).strip()]
    val = str(raw_snippet).strip()
    return [val] if val else []


def resolve_etiqueta(raw_etiqueta: Any, snippet_list: list[str]) -> str | None:
    if raw_etiqueta is False:
        return None
    if isinstance(raw_etiqueta, str) and raw_etiqueta.strip() == "":
        return None
    if raw_etiqueta is None:
        return f"Snippet: {', '.join(snippet_list)}" if snippet_list else None
    return str(raw_etiqueta).strip()


def build_atomic_items(blocks: list[dict[str, Any]]) -> list[dict[str, Any]]:
    """
    Divide los bloques del YAML (en orden de grabación) en ítems atómicos:
      - `slide`: bloques consecutivos con el mismo entero `slide` y mismo `mover_al_inicio`.
      - `clip`:  bloques consecutivos sin `slide`, misma `escena` y mismo `mover_al_inicio`.
    """
    items: list[dict[str, Any]] = []
    take_idx = 0
    slide_occ: dict[int, int] = {}

    for blk in blocks:
        slide_val = blk.get("slide")
        slide_num = int(slide_val) if slide_val is not None else None
        escena = str(blk.get("escena", "Escena")).strip() or "Escena"
        move_to_start = bool(blk.get("mover_al_inicio", False))

        if slide_num is not None:
            if (
                items
                and items[-1]["kind"] == "slide"
                and items[-1]["slide"] == slide_num
                and items[-1]["mover_al_inicio"] == move_to_start
            ):
                items[-1]["blocks"].append(blk)
            else:
                occ = slide_occ.get(slide_num, 0) + 1
                slide_occ[slide_num] = occ
                slide_file = f"slide_{slide_num}.mp4" if occ == 1 else f"slide_{slide_num}_{occ}.mp4"
                items.append({
                    "kind": "slide",
                    "slide": slide_num,
                    "slide_file": slide_file,
                    "escena": escena,
                    "name": normalize_name(escena),
                    "mover_al_inicio": move_to_start,
                    "blocks": [blk],
                })
        else:
            if (
                items
                and items[-1]["kind"] == "clip"
                and items[-1]["escena"] == escena
                and items[-1]["mover_al_inicio"] == move_to_start
            ):
                items[-1]["blocks"].append(blk)
            else:
                take_idx += 1
                take_str = f"{take_idx:02d}"
                items.append({
                    "kind": "clip",
                    "take": take_str,
                    "filename": f"{take_str}.mkv",
                    "escena": escena,
                    "name": normalize_name(escena),
                    "mover_al_inicio": move_to_start,
                    "blocks": [blk],
                })
    return items


# ==============================================================================
# GENERACIÓN DE output/guia_grabacion.md
# ==============================================================================
def write_recording_guide(
    guide_path: Path,
    titulo: str,
    narrator_voice: str,
    director_voice: str | None,
    recording_items: list[dict[str, Any]],
    total_duration: float,
    min_speed: float = DEFAULT_MIN_VIDEO_SPEED,
    max_speed: float = DEFAULT_MAX_VIDEO_SPEED,
) -> None:
    clips = [it for it in recording_items if it["kind"] == "clip"]
    slides = [it for it in recording_items if it["kind"] == "slide"]
    voices_txt = (
        f"`{narrator_voice}` (narrador) + `{director_voice}` (director)"
        if director_voice
        else f"`{narrator_voice}` (narrador)"
    )

    lines: list[str] = [
        f"# Guía de Grabación — {titulo or guide_path.parent.parent.name}",
        "",
        f"- **Duración estimada final:** `{format_mmss(total_duration)}` ({total_duration:.1f}s)",
        f"- **Tomas a grabar:** `{len(clips)}` clips atómicos de pantalla",
        f"- **Slides automáticas (NO grabar):** `{len(slides)}`",
        f"- **Voces en el video final:** {voices_txt}",
        "",
        "## Reglas rápidas de grabación",
        "",
        "- **No hace falta grabar audio de escritorio** en OBS (todo el audio sale del TTS limpio).",
        "- **No hace falta clavar la duración exacta:** el ensamblador **nunca altera la voz**; ajusta solo la velocidad del video de forma suave dentro de `0.80x–1.25x` (si es muy corto congela el último frame; si es muy largo añade silencio al final).",
        "- Puedes pausar, regrabar o editar cada clip por separado (por ejemplo, para recortar errores u ocultar contraseñas).",
        "- Guarda cada archivo en `output/tomas/` con el nombre indicado (`01.mkv`, `02.mkv`, ...; también acepta `.mp4`, `.mov`, `.webm`).",
        "- Las tomas marcadas como **HOOK** se graban **al final** (con el proyecto ya terminado) y el ensamblador las mueve automáticamente al `00:00`.",
        "",
        "## Checklist de tomas",
        "",
        "| Archivo | Escena | Duración orientativa | Rango cómodo (`0.80x–1.25x`) | Snippets (`.md`) | Notas |",
        "| :--- | :--- | :---: | :---: | :--- | :--- |",
    ]

    for it in clips:
        dur = float(it["duration"])
        low = dur / max_speed
        high = dur / min_speed
        snips = ", ".join(f"`{s}`" for s in it["snippets"]) if it["snippets"] else "—"
        note = "**HOOK → se moverá al `00:00`**" if it["mover_al_inicio"] else "—"
        lines.append(
            f"| `{it['filename']}` | {md_cell(it['escena'])} | `~{dur:.1f}s` ({format_mmss(dur)}) | "
            f"`{low:.1f}s–{high:.1f}s` | {snips} | {note} |"
        )

    lines.extend(["", "---", "", "## Secuencia paso a paso (en orden de grabación)", ""])

    for it in recording_items:
        dur = float(it["duration"])
        if it["kind"] == "slide":
            lines.append(
                f"> 🎞️ **Slide {it['slide']} automática** (`{it['slide_file']}`, `{dur:.1f}s` — **NO grabar**)"
            )
            for seg in it["segments"]:
                t_range = f"`{format_mmss(seg['clip_start'])}–{format_mmss(seg['clip_end'])}`"
                lines.append(f"> - {t_range} {md_cell(seg['indicacion'] or seg['texto'][:90])}")
            lines.append("")
            continue

        low = dur / max_speed
        high = dur / min_speed
        hook_badge = " · **[HOOK → se moverá al 00:00]**" if it["mover_al_inicio"] else ""
        lines.extend([
            f"### Toma {it['take']} — `{it['filename']}` (~{dur:.1f}s){hook_badge}",
            "",
            f"- **Escena:** {it['escena']}",
            f"- **Guardar en:** `output/tomas/{it['filename']}` (o `.mp4`)",
            f"- **Duración orientativa:** `~{dur:.1f}s` (rango cómodo: `{low:.1f}s–{high:.1f}s`)",
        ])
        if it["snippets"]:
            lines.append(f"- **Snippets a mano:** {', '.join(f'`{s}`' for s in it['snippets'])}")
        else:
            lines.append("- **Snippets a mano:** Ninguno")
        lines.extend([
            "",
            "| Tiempo | Voz | Acción en pantalla | Snippet / Etiqueta | Locución de referencia |",
            "| :---: | :---: | :--- | :--- | :--- |",
        ])
        for seg in it["segments"]:
            t_col = f"`{seg['clip_start']:.1f}s–{seg['clip_end']:.1f}s`"
            rol_col = f"`{seg['rol']}` ({seg['voice']})"
            acc_col = md_cell(seg["indicacion"] or "—")
            snip_parts: list[str] = []
            if seg["snippet"]:
                snip_parts.append(f"`{seg['snippet']}`")
            if seg["etiqueta"]:
                snip_parts.append(f"Etiqueta: {md_cell(seg['etiqueta'])}")
            snip_col = "<br>".join(snip_parts) if snip_parts else "—"
            txt_col = md_cell(seg["texto"]) if seg["texto"] else "*(silencio / pausa)*"
            lines.append(f"| {t_col} | {rol_col} | {acc_col} | {snip_col} | {txt_col} |")
        lines.append("")

    guide_path.write_text("\n".join(lines).rstrip() + "\n", encoding="utf-8")


# ==============================================================================
# ORQUESTACIÓN PRINCIPAL
# ==============================================================================
def main() -> None:
    parser = argparse.ArgumentParser(
        description="Genera guia_grabacion.md, pistas TTS con doble voz y timeline.json (v2)."
    )
    parser.add_argument("guion", nargs="?", type=Path, default=None, help="Ruta a guion.yaml o a la carpeta del tutorial (opcional si usas --name)")
    parser.add_argument("--name", default=None, help="Nombre de la carpeta del tutorial dentro de tutorials/")
    parser.add_argument("--voice", default=None, help="Voz principal de narración (por defecto Charon)")
    parser.add_argument("--director-voice", default=None, help="Voz de director para indicaciones de snippets (por defecto Aoede)")
    parser.add_argument("--director-tempo", type=float, default=1.0, help="Velocidad de la voz del director (por defecto 1.0)")
    parser.add_argument("--no-director-voice", action="store_true", help="Usa la voz narradora principal también para bloques de director")
    parser.add_argument("--api-key", default=None, help="API Key de Gemini (opcional; usa GEMINI_API_KEY o tutorials/.env)")
    parser.add_argument("--slides-html", type=Path, default=None, help="Archivo HTML de slides animadas (por defecto busca slides.html en la carpeta del tutorial)")
    parser.add_argument("--no-render-slides", action="store_true", help="No renderizar automáticamente las slides HTML a MP4 al terminar")
    parser.add_argument("--out-dir", type=Path, default=None, help="Carpeta de salida (por defecto <tutorial>/output/)")
    parser.add_argument("--tts-cache-dir", type=Path, default=None, help="Carpeta compartida de caché TTS (opcional; usa TTS_CACHE_DIR o <output>/.tts_cache_guia)")
    args = parser.parse_args()

    if not shutil.which("ffmpeg"):
        sys.exit("FFmpeg no está instalado o no se encuentra en el PATH.")

    if args.guion is not None:
        raw_input = args.guion.resolve()
        yaml_path = (raw_input / "guion.yaml") if raw_input.is_dir() else raw_input
    elif args.name:
        yaml_path = (TUTORIALS_ROOT / args.name.strip() / "guion.yaml").resolve()
    else:
        sys.exit("Debes indicar --name <tutorial> o la ruta a guion.yaml (ej. python3 tutorials/studio/generar_guia.py --name mi_tutorial).")

    if not yaml_path.exists():
        sys.exit(f"No se encontró el archivo: {yaml_path}")

    tutorial_dir = yaml_path.parent
    api_key = load_api_key(args.api_key, tutorial_dir)
    if not api_key:
        sys.exit(
            "No se encontró GEMINI_API_KEY. Configúrala con:\n"
            "  Linux/macOS: export GEMINI_API_KEY='tu_api_key'\n"
            "  PowerShell:  $env:GEMINI_API_KEY='tu_api_key'\n"
            f"  O guárdala en {TUTORIALS_ROOT / '.env'} (ignorado por git): GEMINI_API_KEY=tu_api_key"
        )

    spec: dict[str, Any] = yaml.safe_load(yaml_path.read_text(encoding="utf-8"))
    blocks: list[dict[str, Any]] = spec.get("bloques", [])
    if not blocks:
        sys.exit("El YAML no contiene 'bloques'.")

    narrator_voice: str = args.voice or spec.get("voz_defecto") or "Charon"
    director_voice: str | None = (
        None
        if args.no_director_voice
        else (args.director_voice or spec.get("voz_director") or "Aoede")
    )
    director_tempo = max(0.7, min(1.3, float(args.director_tempo)))

    raw_name = args.name or spec.get("name") or tutorial_dir.name
    tutorial_name = normalize_name(str(raw_name)) if str(raw_name).strip() else ""
    titulo = str(spec.get("titulo", "")).strip()

    out_dir = (args.out_dir or (tutorial_dir / "output")).resolve()
    out_dir_was_new = not out_dir.exists()
    audio_dir = out_dir / "audio"
    tomas_dir = out_dir / "tomas"
    slides_default_out = out_dir / "slides"
    cache_dir, is_shared_cache = resolve_tts_cache_dir(args.tts_cache_dir, tutorial_dir, out_dir)
    for d in (out_dir, audio_dir, tomas_dir, slides_default_out, cache_dir):
        d.mkdir(parents=True, exist_ok=True)
    if out_dir_was_new:
        (out_dir / ".gitignore").write_text(OUTPUT_GITIGNORE_CONTENT, encoding="utf-8")
    if is_shared_cache:
        print(f"[Caché TTS compartida] {cache_dir}")

    default_client = genai.Client(api_key=api_key)
    tts_client = genai.Client(api_key=api_key, http_options=types.HttpOptions(api_version="v1alpha"))
    tts_model = resolve_tts_model(default_client)

    raw_items = build_atomic_items(blocks)
    n_clips = sum(1 for it in raw_items if it["kind"] == "clip")
    n_slides = sum(1 for it in raw_items if it["kind"] == "slide")
    dir_info = f" | director: {director_voice} ({director_tempo:.2f}x)" if director_voice else " | director: unificado"
    print(
        f"[1/3] Sintetizando {len(blocks)} bloques -> {n_clips} toma(s) + {n_slides} slide(s) "
        f"(narrador: {narrator_voice}{dir_info})..."
    )

    recording_items: list[dict[str, Any]] = []
    item_wav_map: list[tuple[dict[str, Any], Path]] = []

    with tempfile.TemporaryDirectory() as tmp:
        tmp_dir = Path(tmp)
        global_idx = 0

        for it in raw_items:
            item_audio_parts: list[tuple[Path, float]] = []
            segments_meta: list[dict[str, Any]] = []
            clip_snippets: list[str] = []
            seen_snippets: set[str] = set()
            cursor = 0.0

            tag = f"Toma {it['take']}" if it["kind"] == "clip" else f"Slide {it['slide']}"
            for blk in it["blocks"]:
                global_idx += 1
                blk_id = str(blk.get("id", f"blk_{global_idx}"))
                text = str(blk.get("texto", "")).strip()
                extra_s = max(0.0, float(blk.get("pausa_extra", 0.5)))
                voice_name, rol, tempo = resolve_block_voice(blk, narrator_voice, director_voice, director_tempo)

                snippet_list = normalize_snippets(blk.get("snippet"))
                for sn in snippet_list:
                    if sn not in seen_snippets:
                        seen_snippets.add(sn)
                        clip_snippets.append(sn)
                snippet_str = ", ".join(snippet_list) if snippet_list else None
                etiqueta = resolve_etiqueta(blk.get("etiqueta"), snippet_list)
                raw_eti_dur = blk.get("etiqueta_duracion")
                etiqueta_dur = float(raw_eti_dur) if raw_eti_dur is not None else None

                key_hash = hashlib.sha1(
                    f"{tts_model}:{voice_name}:{tempo:.2f}:{text}".encode("utf-8")
                ).hexdigest()[:12]
                cached_wav = cache_dir / f"{blk_id}_{key_hash}.wav"
                raw_wav = tmp_dir / f"raw_{global_idx:04d}.wav"

                if not text:
                    write_silence_wav(cached_wav, max(0.5, extra_s))
                    speech_dur = 0.0
                elif cached_wav.exists() and cached_wav.stat().st_size > 44:
                    speech_dur = get_wav_duration(cached_wav)
                    print(f"      [{tag}] [Caché] {blk_id} ({rol}:{voice_name} | voz:{speech_dur:.1f}s + {extra_s:.1f}s)")
                else:
                    print(f"      [{tag}] [TTS]   {blk_id} ({rol}:{voice_name}): {text[:50]}...")
                    synthesize_tts(
                        default_client,
                        tts_client,
                        tts_model,
                        voice_name,
                        text,
                        raw_wav,
                        cached_wav,
                        tempo=tempo,
                    )
                    speech_dur = get_wav_duration(cached_wav)

                seg_dur = round(max(0.5, speech_dur + extra_s), 3)
                seg_start = round(cursor, 3)
                seg_end = round(cursor + seg_dur, 3)
                cursor += seg_dur

                item_audio_parts.append((cached_wav, seg_dur))
                segments_meta.append({
                    "id": blk_id,
                    "rol": rol,
                    "voice": voice_name,
                    "indicacion": str(blk.get("indicacion", "")).strip(),
                    "texto": text,
                    "snippet": snippet_str,
                    "etiqueta": etiqueta,
                    "etiqueta_duracion": etiqueta_dur,
                    "clip_start": seg_start,
                    "clip_end": seg_end,
                    "duration": seg_dur,
                    "speech_duration": round(speech_dur, 3),
                })

            if it["kind"] == "clip":
                audio_rel = f"audio/toma_{it['take']}.wav"
            else:
                audio_rel = f"audio/{Path(it['slide_file']).stem}.wav"
            item_wav_path = out_dir / audio_rel
            actual_item_dur = round(concat_wavs_with_padding(item_audio_parts, item_wav_path), 3)

            item_entry: dict[str, Any] = {
                "kind": it["kind"],
                "escena": it["escena"],
                "name": it["name"],
                "mover_al_inicio": it["mover_al_inicio"],
                "audio_file": audio_rel,
                "duration": actual_item_dur,
                "snippets": clip_snippets,
                "segments": segments_meta,
            }
            if it["kind"] == "clip":
                item_entry["take"] = it["take"]
                item_entry["filename"] = it["filename"]
            else:
                item_entry["slide"] = it["slide"]
                item_entry["slide_file"] = it["slide_file"]

            recording_items.append(item_entry)
            item_wav_map.append((item_entry, item_wav_path))

        # Orden FINAL: primero ítems con mover_al_inicio=True (Hook), luego el resto
        ordered_pairs = (
            [(it, p) for it, p in item_wav_map if it["mover_al_inicio"]]
            + [(it, p) for it, p in item_wav_map if not it["mover_al_inicio"]]
        )

        final_audio_parts: list[tuple[Path, float]] = []
        final_items_json: list[dict[str, Any]] = []
        final_cursor = 0.0
        for it, wav_p in ordered_pairs:
            dur = float(it["duration"])
            f_start = round(final_cursor, 3)
            f_end = round(final_cursor + dur, 3)
            final_cursor += dur
            final_audio_parts.append((wav_p, dur))
            entry = dict(it)
            entry["final_start"] = f_start
            entry["final_end"] = f_end
            final_items_json.append(entry)

        audio_final_path = out_dir / "audio_final.wav"
        print(f"[2/3] Generando audio_final.wav ({format_mmss(final_cursor)}), guia_grabacion.md y timeline.json...")
        total_audio_dur = round(concat_wavs_with_padding(final_audio_parts, audio_final_path), 3)

    guide_path = out_dir / "guia_grabacion.md"
    write_recording_guide(
        guide_path=guide_path,
        titulo=titulo,
        narrator_voice=narrator_voice,
        director_voice=director_voice,
        recording_items=recording_items,
        total_duration=total_audio_dur,
    )

    timeline_path = out_dir / "timeline.json"
    timeline_payload = {
        "mode": "clips",
        "version": 2,
        "name": tutorial_name or None,
        "titulo": titulo,
        "voice": narrator_voice,
        "director_voice": director_voice,
        "tts_model": tts_model,
        "content_duration": total_audio_dur,
        "audio_final": audio_final_path.name,
        "tomas_dir": "tomas",
        "slides_dir": "slides",
        "guia_grabacion": guide_path.name,
        "items": final_items_json,
    }
    timeline_path.write_text(json.dumps(timeline_payload, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")

    print(f"[3/3] ¡Listo! Guía de grabación: {guide_path}")
    print(f"      Pre-escucha completa:        {audio_final_path}")
    print(f"      Guarda tus capturas en:      {tomas_dir}")
    print("\nTomas a grabar (en orden):")
    for it in recording_items:
        if it["kind"] != "clip":
            continue
        tag = " [HOOK -> 00:00]" if it["mover_al_inicio"] else ""
        snips = f" | snippets: {', '.join(it['snippets'])}" if it["snippets"] else ""
        print(f"  • {it['filename']}  (~{it['duration']:.1f}s)  — {it['escena']}{snips}{tag}")

    # Renderizado automático de slides animadas HTML -> MP4 si existe slides.html en la carpeta del tutorial
    if not args.no_render_slides:
        html_candidate: Path | None = args.slides_html.resolve() if args.slides_html else None
        if html_candidate is None:
            auto_candidates = [tutorial_dir / "slides.html"]
            if tutorial_name:
                auto_candidates.append(tutorial_dir / f"slides_{tutorial_name}.html")
            html_candidate = next((p for p in auto_candidates if p.exists()), None)

        render_script = STUDIO_DIR / "generar_slides.py"
        if html_candidate and html_candidate.exists() and render_script.exists():
            print(f"\n[Auto-Slides] Detectado '{html_candidate.name}'. Renderizando slides animadas (.mp4)...")
            cmd = [
                sys.executable,
                str(render_script),
                str(html_candidate),
                "--timeline", str(timeline_path),
                "--out-dir", str(slides_default_out),
            ]
            proc = subprocess.run(cmd, check=False)
            if proc.returncode != 0:
                print("[Aviso] No se pudieron renderizar las slides automáticamente. Puedes reintentar manualmente con generar_slides.py.")


if __name__ == "__main__":
    main()
