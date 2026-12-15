#!/usr/bin/env python3
"""
Generador de Videos Guía POR ESCENA (Modo Tomas / Takes) desde guion.yaml usando Gemini TTS + Pillow + FFmpeg.

Qué genera dentro de `output/` (ignorado por git):
  - output/escenas/01_....mp4 ... 09_....mp4
      -> 1 mini-video guía por escena (30–60s) con cuenta regresiva 3-2-1, HUD en los 300px inferiores,
         temporizador decreciente y preparación interna solo donde hace falta (ej. levantar ./usim.sh).
  - output/tomas/
      -> Carpeta lista para guardar tus clips cortos de OBS: `01.mkv`, `02.mkv`, ..., `09.mkv` (o .mp4).
         Si te equivocas en una escena, SOLO vuelves a grabar ese archivo.
  - output/audio_final.wav
      -> Pista de audio limpia completa (SIN 3-2-1, SIN preparación, y con el Hook ya al inicio).
  - output/timeline.json
      -> Mapa exacto por escena (cortes, reordenamiento del Hook y timestamps de slides) para ensamblar_final.py.
"""

from __future__ import annotations

import argparse
import hashlib
import json
import math
import os
import re
import shutil
import struct
import subprocess
import sys
import tempfile
import textwrap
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
    from PIL import Image, ImageDraw, ImageFont
except ImportError:
    sys.exit("Falta Pillow. Instálalo con: pip install pillow")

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
GUIDE_FPS = 1
STUDIO_DIR = Path(__file__).resolve().parent
TUTORIALS_ROOT = STUDIO_DIR.parent


# ==============================================================================
# UTILIDADES GENERALES Y AUDIO
# ==============================================================================
def normalize_name(text: str) -> str:
    norm = unicodedata.normalize("NFKD", text).encode("ascii", "ignore").decode("ascii")
    cleaned = re.sub(r"[^a-zA-Z0-9]+", "_", norm.lower()).strip("_")
    return cleaned[:40] or "escena"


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


def make_beep_frames(duration_s: float, freq_hz: float, volume: float = 0.22) -> bytes:
    total_samples = int(round(duration_s * SAMPLE_RATE))
    fade_samples = min(int(0.015 * SAMPLE_RATE), total_samples // 4)
    buf = bytearray()
    for i in range(total_samples):
        env = 1.0
        if i < fade_samples:
            env = i / float(max(1, fade_samples))
        elif i > total_samples - fade_samples:
            env = (total_samples - i) / float(max(1, fade_samples))
        sample = int(32767 * volume * env * math.sin(2.0 * math.pi * freq_hz * i / SAMPLE_RATE))
        buf.extend(struct.pack("<h", max(-32768, min(32767, sample))))
    return bytes(buf)


# Firma acústica única de sincronización (tríada C6-E6-G6) para detección automática en OBS
# Inicio (ascendente): C6 -> E6 -> G6 (termina exactamente en t=0 del contenido)
# Fin   (descendente): G6 -> E6 -> C6 (comienza exactamente al terminar el contenido)
SYNC_START_FREQS = (1046.5, 1318.5, 1568.0)
SYNC_END_FREQS = (1568.0, 1318.5, 1046.5)
SYNC_TONE_DUR = 0.12
SYNC_GAP_DUR = 0.04
SYNC_TOTAL_DUR = 3 * SYNC_TONE_DUR + 2 * SYNC_GAP_DUR  # 0.44s


def make_sync_chime_frames(freqs: tuple[float, float, float], volume: float = 0.35) -> bytes:
    """Genera una marca acústica única de 3 tonos puros (0.44s) inmune a falsos positivos."""
    gap_bytes = b"\x00" * (int(round(SYNC_GAP_DUR * SAMPLE_RATE)) * 2)
    parts: list[bytes] = []
    for idx, freq in enumerate(freqs):
        parts.append(make_beep_frames(SYNC_TONE_DUR, freq, volume=volume))
        if idx < len(freqs) - 1:
            parts.append(gap_bytes)
    return b"".join(parts)


def build_briefing_wav(out_wav: Path, seconds: int, voice_wav: Path | None = None) -> int:
    """
    Construye el audio del briefing inicial:
      - Opcionalmente reproduce primero `voice_wav` (voz pausada del director indicando qué preparar).
      - Garantiza `seconds` completos (y al menos 8s) de tiempo libre DESPUÉS de que termina la voz.
      - Termina exactamente con la marca acústica ascendente (C6 -> E6 -> G6).
    Devuelve la duración entera final en segundos.
    """
    chime = make_sync_chime_frames(SYNC_START_FREQS)
    chime_samples = len(chime) // 2

    voice_frames = b""
    voice_samples = 0
    if voice_wav and voice_wav.exists() and voice_wav.stat().st_size > 44:
        with wave.open(str(voice_wav), "rb") as vf:
            voice_frames = vf.readframes(vf.getnframes())
            voice_samples = vf.getnframes()

    if voice_samples > 0:
        free_s = max(seconds, 8)
        final_seconds = math.ceil((voice_samples / float(SAMPLE_RATE)) + free_s + SYNC_TOTAL_DUR)
    else:
        final_seconds = seconds
    total_samples = max(chime_samples + voice_samples, int(round(final_seconds * SAMPLE_RATE)))
    mid_silence = max(0, total_samples - voice_samples - chime_samples)

    with wave.open(str(out_wav), "wb") as wf:
        wf.setnchannels(1)
        wf.setsampwidth(2)
        wf.setframerate(SAMPLE_RATE)
        if voice_frames:
            wf.writeframes(voice_frames)
        if mid_silence > 0:
            wf.writeframes(b"\x00" * (mid_silence * 2))
        wf.writeframes(chime)
    return final_seconds


def build_prep_wav_with_voice(out_wav: Path, seconds: int, voice_wav: Path | None = None, beep_last_n: int = 3) -> int:
    """
    Construye el audio de un bloque interno de PREPARACIÓN (morado):
      - Reproduce la indicación con la voz pausada del director (si existe).
      - Garantiza `seconds` completos (y al menos 8s) de tiempo libre DESPUÉS de que termina la voz.
      - Emite beeps suaves en los últimos 3 segundos (3-2-1).
    Devuelve la duración entera final en segundos.
    """
    voice_frames = b""
    voice_samples = 0
    if voice_wav and voice_wav.exists() and voice_wav.stat().st_size > 44:
        with wave.open(str(voice_wav), "rb") as vf:
            voice_frames = vf.readframes(vf.getnframes())
            voice_samples = vf.getnframes()

    if voice_samples > 0:
        free_s = max(seconds, 8)
        final_seconds = math.ceil((voice_samples / float(SAMPLE_RATE)) + free_s)
    else:
        final_seconds = seconds

    tail_buf = bytearray()
    for sec in range(min(beep_last_n, final_seconds), 0, -1):
        beep = make_beep_frames(0.12, 880.0 if sec > 1 else 1320.0)
        tail_buf.extend(beep)
        rem = SAMPLE_RATE - (len(beep) // 2)
        if rem > 0:
            tail_buf.extend(b"\x00" * (rem * 2))
    tail_samples = len(tail_buf) // 2

    total_samples = max(voice_samples + tail_samples, int(round(final_seconds * SAMPLE_RATE)))
    mid_silence = max(0, total_samples - voice_samples - tail_samples)

    with wave.open(str(out_wav), "wb") as wf:
        wf.setnchannels(1)
        wf.setsampwidth(2)
        wf.setframerate(SAMPLE_RATE)
        if voice_frames:
            wf.writeframes(voice_frames)
        if mid_silence > 0:
            wf.writeframes(b"\x00" * (mid_silence * 2))
        wf.writeframes(bytes(tail_buf))
    return final_seconds


def build_end_chime_wav(out_wav: Path, tail_seconds: float = 1.0) -> float:
    """Construye la marca acústica de fin (descendente) seguida de un breve silencio."""
    chime = make_sync_chime_frames(SYNC_END_FREQS)
    chime_samples = len(chime) // 2
    total_samples = max(chime_samples, int(round(tail_seconds * SAMPLE_RATE)))
    tail_silence = total_samples - chime_samples
    with wave.open(str(out_wav), "wb") as wf:
        wf.setnchannels(1)
        wf.setsampwidth(2)
        wf.setframerate(SAMPLE_RATE)
        wf.writeframes(chime)
        if tail_silence > 0:
            wf.writeframes(b"\x00" * (tail_silence * 2))
    return total_samples / float(SAMPLE_RATE)


def concat_wavs_with_padding(items: list[tuple[Path, float]], out_wav: Path) -> None:
    with wave.open(str(out_wav), "wb") as out_wf:
        out_wf.setnchannels(1)
        out_wf.setsampwidth(2)
        out_wf.setframerate(SAMPLE_RATE)
        for clip_path, target_duration in items:
            with wave.open(str(clip_path), "rb") as in_wf:
                frames = in_wf.readframes(in_wf.getnframes())
                written_samples = in_wf.getnframes()
                out_wf.writeframes(frames)
            target_samples = int(round(target_duration * SAMPLE_RATE))
            pad_samples = target_samples - written_samples
            if pad_samples > 0:
                out_wf.writeframes(b"\x00" * (pad_samples * 2))


# ==============================================================================
# GEMINI TTS, VARIABLES DE ENTORNO Y CACHÉ COMPARTIDA
# ==============================================================================
OUTPUT_GITIGNORE_CONTENT = """# Generado automáticamente al crear output/ (no se recrea si lo editas o eliminas).
#
# 1. Caché TTS — comenta esta línea si quieres compartirla en Git y evitar gastar tokens:
/.tts_cache_guia/

# 2. Videos y artefactos pesados — mantener ignorados (GitHub rechaza archivos >100 MB):
/escenas/
/slides/
/tomas/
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
# HUD INFERIOR (300px) — PILLOW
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


def format_mmss(seconds: float) -> str:
    s = max(0, int(round(seconds)))
    return f"{s // 60:02d}:{s % 60:02d}"


def render_briefing_frame(width: int, height: int, sec_left: int, total_sec: int, take_label: str, scene_name: str, prep_hint: str) -> Image.Image:
    """Renderiza el briefing inicial (ej. 15s) en la franja inferior indicando qué tener a mano."""
    img = Image.new("RGB", (width, height), "#090E1A")
    draw = ImageDraw.Draw(img)

    strip_top = height - 300
    accent = "#38BDF8" if sec_left > 3 else "#F43F5E"
    draw.rectangle([0, strip_top, width, height], fill="#0F172A")
    draw.line([(0, strip_top), (width, strip_top)], fill=accent, width=5)

    font_badge = load_font(20, bold=True)
    font_scene = load_font(22, bold=True)
    font_small = load_font(18, bold=False)
    font_main = load_font(30, bold=True)
    font_timer = load_font(68, bold=True)

    # Barra de progreso
    bar_y = strip_top + 10
    bar_w = width - 64
    progress = 1.0 - (sec_left / float(max(1, total_sec)))
    draw.rounded_rectangle([32, bar_y, 32 + bar_w, bar_y + 12], radius=6, fill="#1E293B")
    draw.rounded_rectangle([32, bar_y, 32 + max(14, int(bar_w * progress)), bar_y + 12], radius=6, fill=accent)

    meta_y = strip_top + 48
    badge = f"TOMA {take_label} — TEN A MANO ANTES DE EMPEZAR"
    draw.rounded_rectangle([32, meta_y - 18, 560, meta_y + 18], radius=8, fill=accent)
    draw.text((296, meta_y), badge, fill="#0F172A", font=font_badge, anchor="mm")
    draw.text((582, meta_y), scene_name, fill="#E2E8F0", font=font_scene, anchor="lm")

    wrapped = textwrap.fill(prep_hint, width=48)
    draw.multiline_text((32, strip_top + 84), wrapped, fill="#F8FAFC", font=font_main, spacing=8)

    timer_left = width - 255
    timer_right = width - 32
    draw.rounded_rectangle([timer_left, strip_top + 78, timer_right, strip_top + 206], radius=14, fill="#1E293B", outline=accent, width=3)
    draw.text(((timer_left + timer_right) // 2, strip_top + 102), "SYNC EN", fill="#94A3B8", font=font_small, anchor="mm")
    draw.text(((timer_left + timer_right) // 2, strip_top + 158), format_mmss(sec_left), fill=accent, font=font_timer, anchor="mm")

    next_top = height - 74
    draw.rectangle([0, next_top, width, height], fill="#162033")
    draw.line([(0, next_top), (width, next_top)], fill="#334155", width=2)
    draw.text((32, next_top + 26), "OBS debe estar grabando con 'Audio del escritorio' activo.", fill="#38BDF8", font=font_badge, anchor="lm")
    draw.text((32, next_top + 54), "Al sonar los 3 tonos ascendentes (00:00) arranca la toma y Python detectará el corte exacto.", fill="#94A3B8", font=font_small, anchor="lm")
    return img


def render_end_frame(width: int, height: int, take_label: str) -> Image.Image:
    img = Image.new("RGB", (width, height), "#090E1A")
    draw = ImageDraw.Draw(img)
    strip_top = height - 300
    draw.rectangle([0, strip_top, width, height], fill="#0F172A")
    draw.line([(0, strip_top), (width, strip_top)], fill="#34D399", width=5)
    font_big = load_font(42, bold=True)
    font_sub = load_font(24, bold=False)
    draw.text((width // 2, strip_top + 120), f"FIN DE TOMA {take_label} — PUEDES DETENER OBS", fill="#34D399", font=font_big, anchor="mm")
    draw.text((width // 2, strip_top + 185), "Marca acústica de fin emitida (3 tonos descendentes).", fill="#94A3B8", font=font_sub, anchor="mm")
    return img


def render_bottom_hud(
    width: int,
    height: int,
    mode: str,
    badge_text: str,
    accent: str,
    scene: str,
    main_text: str,
    next_label: str,
    next_text: str,
    sec_remaining: int,
    seg_duration: int,
    scene_elapsed: int,
    scene_total: int,
) -> Image.Image:
    img = Image.new("RGB", (width, height), "#090E1A")
    draw = ImageDraw.Draw(img)

    strip_top = height - 300

    panel_bg = "#1D1030" if mode == "prep" else "#0F172A"
    draw.rectangle([0, strip_top, width, height], fill=panel_bg)
    draw.line([(0, strip_top), (width, strip_top)], fill=accent, width=5)

    font_badge = load_font(20, bold=True)
    font_scene = load_font(22, bold=True)
    font_small = load_font(18, bold=False)
    font_main = load_font(32, bold=True)
    font_timer = load_font(68, bold=True)
    font_next_lbl = load_font(19, bold=True)
    font_next = load_font(22, bold=False)

    # 1) Barra de progreso del bloque
    bar_y = strip_top + 10
    bar_w = width - 64
    progress = 1.0 - (sec_remaining / float(max(1, seg_duration)))
    draw.rounded_rectangle([32, bar_y, 32 + bar_w, bar_y + 12], radius=6, fill="#1E293B")
    fill_w = max(14, int(bar_w * progress))
    draw.rounded_rectangle([32, bar_y, 32 + fill_w, bar_y + 12], radius=6, fill=accent)

    # 2) Estado + Escena + Tiempo de esta escena
    meta_y = strip_top + 48
    badge_w = min(490, max(330, len(badge_text) * 14))
    draw.rounded_rectangle([32, meta_y - 18, 32 + badge_w, meta_y + 18], radius=8, fill=accent)
    draw.text((32 + badge_w // 2, meta_y), badge_text, fill="#0F172A", font=font_badge, anchor="mm")
    draw.text((54 + badge_w, meta_y), scene, fill="#E2E8F0", font=font_scene, anchor="lm")
    draw.text((width - 32, meta_y), f"Toma {format_mmss(scene_elapsed)} / {format_mmss(scene_total)}", fill="#94A3B8", font=font_small, anchor="rm")

    # 3) Indicación principal (izq) + Temporizador grande (der)
    wrapped = textwrap.fill(main_text, width=46)
    draw.multiline_text((32, strip_top + 82), wrapped, fill="#F8FAFC", font=font_main, spacing=8)

    timer_left = width - 255
    timer_right = width - 32
    draw.rounded_rectangle([timer_left, strip_top + 78, timer_right, strip_top + 206], radius=14, fill="#1E293B", outline=accent, width=3)
    draw.text(((timer_left + timer_right) // 2, strip_top + 102), "EN AIRE EN" if mode == "prep" else "RESTANTE", fill="#94A3B8", font=font_small, anchor="mm")
    draw.text(((timer_left + timer_right) // 2, strip_top + 158), format_mmss(sec_remaining), fill=accent, font=font_timer, anchor="mm")

    # 4) Franja inferior: SIGUIENTE
    next_top = height - 74
    draw.rectangle([0, next_top, width, height], fill="#162033")
    draw.line([(0, next_top), (width, next_top)], fill="#334155", width=2)
    draw.text((32, next_top + 24), next_label, fill=accent, font=font_next_lbl, anchor="lm")
    next_short = textwrap.shorten(next_text, width=88, placeholder="...")
    draw.text((195, next_top + 24), next_short, fill="#CBD5E1", font=font_next, anchor="lm")
    footer_note = (
        "Este bloque MORADO se recorta automáticamente del video final (tómate tu tiempo)."
        if mode == "prep"
        else "Si te equivocas en esta toma, solo vuelve a grabar este archivo corto."
    )
    draw.text((32, next_top + 54), footer_note, fill="#94A3B8", font=font_small, anchor="lm")
    return img


# ==============================================================================
# AGRUPACIÓN POR ESCENAS Y RENDER DE CADA TOMA
# ==============================================================================
def group_blocks_by_scene(blocks: list[dict[str, Any]]) -> list[tuple[str, list[dict[str, Any]]]]:
    groups: list[tuple[str, list[dict[str, Any]]]] = []
    for blk in blocks:
        scene_name = str(blk.get("escena", "Escena"))
        if groups and groups[-1][0] == scene_name:
            groups[-1][1].append(blk)
        else:
            groups.append((scene_name, [blk]))
    return groups


def render_scene_video(
    scene_name: str,
    prep_hint: str,
    briefing_voice_wav: Path | None,
    scene_events: list[dict[str, Any]],
    scene_audio_items: list[tuple[Path, float]],
    scene_guide_duration: float,
    briefing_s: int,
    width: int,
    height: int,
    take_label: str,
    out_mp4: Path,
    tmp_dir: Path,
) -> int:
    scene_dir = tmp_dir / f"scene_{take_label}"
    frames_dir = scene_dir / "frames"
    frames_dir.mkdir(parents=True, exist_ok=True)

    guide_audio_wav = scene_dir / "guide_audio.wav"
    brief_wav = scene_dir / "briefing.wav"
    end_wav = scene_dir / "end_chime.wav"
    actual_briefing_s = build_briefing_wav(brief_wav, max(1, briefing_s), voice_wav=briefing_voice_wav)
    end_dur = build_end_chime_wav(end_wav, tail_seconds=1.0)

    concat_wavs_with_padding(
        [(brief_wav, float(actual_briefing_s)), *scene_audio_items, (end_wav, end_dur)],
        guide_audio_wav,
    )

    frame_idx = 0
    for sec in range(actual_briefing_s, 0, -1):
        img = render_briefing_frame(width, height, sec, actual_briefing_s, take_label, scene_name, prep_hint)
        img.save(frames_dir / f"frame_{frame_idx:06d}.png")
        frame_idx += 1

    total_int = int(round(scene_guide_duration))
    for ev_idx, ev in enumerate(scene_events):
        dur_int = int(round(ev["duration"]))
        start_int = int(round(ev["start"]))

        if ev["kind"] == "prep":
            for local_sec in range(dur_int):
                img = render_bottom_hud(
                    width=width,
                    height=height,
                    mode="prep",
                    badge_text="PREPARACIÓN (SE RECORTA)",
                    accent="#C084FC",
                    scene=ev["escena"],
                    main_text=ev["main_text"],
                    next_label="LUEGO EN VIVO:",
                    next_text=ev["next_text"],
                    sec_remaining=dur_int - local_sec,
                    seg_duration=dur_int,
                    scene_elapsed=start_int + local_sec,
                    scene_total=total_int,
                )
                img.save(frames_dir / f"frame_{frame_idx:06d}.png")
                frame_idx += 1
        else:
            next_ev_text = (
                scene_events[ev_idx + 1]["main_text"]
                if ev_idx + 1 < len(scene_events)
                else "FIN DE ESTA TOMA — DETÉN OBS"
            )
            is_slide = ev["slide"] is not None
            speech_dur = float(ev["speech_duration"])
            for local_sec in range(dur_int):
                in_pause = (not is_slide) and (local_sec >= speech_dur)
                mode = "slide" if is_slide else ("pause" if in_pause else "live")
                accent = "#38BDF8" if is_slide else ("#FBBF24" if in_pause else "#34D399")
                badge = (
                    f"SLIDE {ev['slide']} EN VIDEO FINAL"
                    if is_slide
                    else ("PAUSA EXTRA" if in_pause else "EN VIVO — GRABANDO")
                )
                img = render_bottom_hud(
                    width=width,
                    height=height,
                    mode=mode,
                    badge_text=badge,
                    accent=accent,
                    scene=ev["escena"],
                    main_text=ev["main_text"],
                    next_label="SIGUIENTE:",
                    next_text=next_ev_text,
                    sec_remaining=dur_int - local_sec,
                    seg_duration=dur_int,
                    scene_elapsed=start_int + local_sec,
                    scene_total=total_int,
                )
                img.save(frames_dir / f"frame_{frame_idx:06d}.png")
                frame_idx += 1

    # Frame final durante la marca acústica de cierre (1s)
    end_img = render_end_frame(width, height, take_label)
    end_img.save(frames_dir / f"frame_{frame_idx:06d}.png")

    run_ffmpeg([
        "-framerate", str(GUIDE_FPS),
        "-i", str(frames_dir / "frame_%06d.png"),
        "-i", str(guide_audio_wav),
        "-c:v", "libx264",
        "-pix_fmt", "yuv420p",
        "-r", "30",
        "-c:a", "libmp3lame",
        "-ar", "44100",
        "-b:a", "192k",
        "-movflags", "+faststart",
        "-shortest",
        str(out_mp4),
    ])
    return actual_briefing_s


# ==============================================================================
# ORQUESTACIÓN PRINCIPAL
# ==============================================================================
def main() -> None:
    parser = argparse.ArgumentParser(description="Genera 1 video guía corto por escena + audio_final.wav + timeline.json.")
    parser.add_argument("guion", nargs="?", type=Path, default=None, help="Ruta a guion.yaml o a la carpeta del tutorial (opcional si usas --name)")
    parser.add_argument("--name", default=None, help="Nombre de la carpeta del tutorial dentro de tutorials/ (ej. --name input_component)")
    parser.add_argument("--voice", default=None, help="Voz principal del tutorial (por defecto Charon)")
    parser.add_argument("--director-voice", default=None, help="Voz pausada que lee las indicaciones de preparación (por defecto Aoede)")
    parser.add_argument("--no-director-voice", action="store_true", help="Desactiva la voz hablada en los bloques de preparación")
    parser.add_argument("--api-key", default=None, help="API Key de Gemini (opcional; usa GEMINI_API_KEY o tutorials/.env)")
    parser.add_argument("--slides-html", type=Path, default=None, help="Archivo HTML de slides animadas (por defecto busca slides.html en la carpeta del tutorial)")
    parser.add_argument("--no-render-slides", action="store_true", help="No renderizar automáticamente las slides HTML a MP4 al terminar")
    parser.add_argument("--out-dir", type=Path, default=None, help="Carpeta de salida (por defecto <tutorial>/output/)")
    parser.add_argument("--tts-cache-dir", type=Path, default=None, help="Carpeta compartida de caché TTS (opcional; usa TTS_CACHE_DIR o <output>/.tts_cache_guia)")
    parser.add_argument("--briefing", type=int, default=None, help="Segundos de briefing inicial con marca acústica (por defecto 22)")
    parser.add_argument("--con-prep-inicial", action="store_true", help="Mantiene la preparación también en el primer bloque de cada escena")
    args = parser.parse_args()

    if not shutil.which("ffmpeg"):
        sys.exit("FFmpeg no está instalado o no se encuentra en el PATH.")

    if args.guion is not None:
        raw_input = args.guion.resolve()
        yaml_path = (raw_input / "guion.yaml") if raw_input.is_dir() else raw_input
    elif args.name:
        yaml_path = (TUTORIALS_ROOT / args.name.strip() / "guion.yaml").resolve()
    else:
        sys.exit("Debes indicar --name <tutorial> o la ruta a guion.yaml (ej. python3 tutorials/studio/generar_guia.py --name input_component).")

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

    voice_name: str = args.voice or spec.get("voz_defecto") or "Charon"
    director_voice: str | None = (
        None
        if args.no_director_voice
        else (args.director_voice or spec.get("voz_director") or "Aoede")
    )
    briefing_s: int = int(args.briefing if args.briefing is not None else spec.get("briefing_inicial_segundos", 22))
    res_str: str = str(spec.get("resolucion_guia", "1280x720"))
    width, height = (int(x) for x in res_str.lower().split("x"))

    raw_name = args.name or spec.get("name") or tutorial_dir.name
    tutorial_name = normalize_name(str(raw_name)) if str(raw_name).strip() else ""

    out_dir = (args.out_dir or (tutorial_dir / "output")).resolve()
    out_dir_was_new = not out_dir.exists()
    scenes_dir = out_dir / "escenas"
    tomas_dir = out_dir / "tomas"
    slides_default_out = out_dir / "slides"
    cache_dir, is_shared_cache = resolve_tts_cache_dir(args.tts_cache_dir, tutorial_dir, out_dir)
    for d in (out_dir, scenes_dir, tomas_dir, slides_default_out, cache_dir):
        d.mkdir(parents=True, exist_ok=True)
    if out_dir_was_new:
        (out_dir / ".gitignore").write_text(OUTPUT_GITIGNORE_CONTENT, encoding="utf-8")
    if is_shared_cache:
        print(f"[Caché TTS compartida] {cache_dir}")

    default_client = genai.Client(api_key=api_key)
    tts_client = genai.Client(api_key=api_key, http_options=types.HttpOptions(api_version="v1alpha"))
    tts_model = resolve_tts_model(default_client)

    scene_groups = group_blocks_by_scene(blocks)
    dir_info = f" | director: {director_voice} (0.90x)" if director_voice else " | director: desactivado"
    print(f"[1/3] Sintetizando {len(blocks)} bloques agrupados en {len(scene_groups)} escenas (voz: {voice_name}{dir_info})...")

    def get_director_wav(label: str, spoken_text: str, tmp_dir_local: Path) -> Path | None:
        if not director_voice or not spoken_text.strip():
            return None
        clean_dir = re.sub(r"[`*_]", "", spoken_text.strip())
        d_hash = hashlib.sha1(f"dir:{tts_model}:{director_voice}:0.90:{clean_dir}".encode("utf-8")).hexdigest()[:12]
        d_wav = cache_dir / f"dir_{label}_{d_hash}.wav"
        if not (d_wav.exists() and d_wav.stat().st_size > 44):
            print(f"      [Director:{director_voice}] {label}: {clean_dir[:50]}...")
            synthesize_tts(
                default_client,
                tts_client,
                tts_model,
                director_voice,
                clean_dir,
                tmp_dir_local / f"raw_dir_{label}.wav",
                d_wav,
                tempo=0.90,
            )
        return d_wav

    scenes_meta: list[dict[str, Any]] = []

    with tempfile.TemporaryDirectory() as tmp:
        tmp_dir = Path(tmp)
        global_blk_idx = 0

        for s_idx, (scene_name, scene_blocks) in enumerate(scene_groups, start=1):
            take_num = f"{s_idx:02d}"
            scene_key = normalize_name(scene_name)
            guide_filename = f"{take_num}_{scene_key}.mp4"
            move_to_start = any(bool(b.get("mover_al_inicio", False)) for b in scene_blocks)

            scene_audio_items: list[tuple[Path, float]] = []
            scene_events: list[dict[str, Any]] = []
            scene_live_segments: list[dict[str, Any]] = []
            scene_cursor = 0.0

            for local_idx, blk in enumerate(scene_blocks):
                global_blk_idx += 1
                blk_id = str(blk.get("id", f"blk_{global_blk_idx}"))
                text = str(blk.get("texto", "")).strip()
                extra_s = float(blk.get("pausa_extra", 0.5))
                raw_prep = int(blk.get("preparacion", 0))
                # El primer bloque de cada escena no necesita preparación previa porque preparas antes de darle Rec a OBS
                prep_s = raw_prep if (local_idx > 0 or args.con_prep_inicial) else 0
                prep_text = str(blk.get("preparacion_texto") or blk.get("indicacion", "")).strip()
                slide_num = blk.get("slide")

                if prep_s > 0:
                    prep_wav = tmp_dir / f"prep_{global_blk_idx:04d}.wav"
                    dir_prep_wav = get_director_wav(
                        f"prep_{blk_id}",
                        f"Preparación. {prep_text}",
                        tmp_dir,
                    )
                    actual_prep_s = build_prep_wav_with_voice(prep_wav, prep_s, voice_wav=dir_prep_wav, beep_last_n=3)
                    p_start = scene_cursor
                    scene_cursor += float(actual_prep_s)
                    scene_audio_items.append((prep_wav, float(actual_prep_s)))
                    scene_events.append({
                        "kind": "prep",
                        "id": f"{blk_id}_prep",
                        "escena": scene_name,
                        "main_text": prep_text,
                        "next_text": str(blk.get("indicacion", "")),
                        "start": p_start,
                        "duration": float(actual_prep_s),
                        "slide": int(slide_num) if slide_num is not None else None,
                    })

                key_hash = hashlib.sha1(f"{tts_model}:{voice_name}:{text}".encode("utf-8")).hexdigest()[:12]
                cached_wav = cache_dir / f"{blk_id}_{key_hash}.wav"
                raw_wav = tmp_dir / f"raw_{global_blk_idx:04d}.wav"

                if not text:
                    write_silence_wav(cached_wav, max(0.5, extra_s))
                    speech_dur = 0.0
                elif cached_wav.exists() and cached_wav.stat().st_size > 44:
                    speech_dur = get_wav_duration(cached_wav)
                    print(f"      [{take_num}] [Caché] {blk_id} (prep:{prep_s}s | voz:{speech_dur:.1f}s + {extra_s:.1f}s)")
                else:
                    print(f"      [{take_num}] [TTS]   {blk_id}: {text[:50]}...")
                    synthesize_tts(default_client, tts_client, tts_model, voice_name, text, raw_wav, cached_wav)
                    speech_dur = get_wav_duration(cached_wav)

                seg_dur = float(max(1, math.ceil(speech_dur + extra_s)))
                sg_start = scene_cursor
                sg_end = sg_start + seg_dur
                scene_cursor = sg_end

                scene_audio_items.append((cached_wav, seg_dur))
                scene_events.append({
                    "kind": "live",
                    "id": blk_id,
                    "escena": scene_name,
                    "main_text": str(blk.get("indicacion", "")),
                    "start": sg_start,
                    "duration": seg_dur,
                    "speech_duration": speech_dur,
                    "slide": int(slide_num) if slide_num is not None else None,
                })
                scene_live_segments.append({
                    "id": blk_id,
                    "indicacion": str(blk.get("indicacion", "")),
                    "slide": int(slide_num) if slide_num is not None else None,
                    "scene_guide_start": round(sg_start, 3),
                    "scene_guide_end": round(sg_end, 3),
                    "duration": round(seg_dur, 3),
                    "speech_duration": round(speech_dur, 3),
                    "wav_path": cached_wav,
                })

            first_prep_hint = str(scene_blocks[0].get("preparacion_texto") or scene_blocks[0].get("indicacion", "")).strip()
            briefing_dir_wav = get_director_wav(
                f"brief_{take_num}",
                f"Toma {int(take_num)}. Prepara lo siguiente: {first_prep_hint}",
                tmp_dir,
            )
            out_scene_mp4 = scenes_dir / guide_filename
            print(f"[2/3] Renderizando toma {take_num}/{len(scene_groups)}: {guide_filename}...")
            actual_brief_s = render_scene_video(
                scene_name=scene_name,
                prep_hint=first_prep_hint,
                briefing_voice_wav=briefing_dir_wav,
                scene_events=scene_events,
                scene_audio_items=scene_audio_items,
                scene_guide_duration=scene_cursor,
                briefing_s=briefing_s,
                width=width,
                height=height,
                take_label=take_num,
                out_mp4=out_scene_mp4,
                tmp_dir=tmp_dir,
            )
            print(f"      -> {guide_filename} listo ({actual_brief_s}s briefing + {format_mmss(scene_cursor)} toma).")

            scenes_meta.append({
                "take": take_num,
                "escena": scene_name,
                "name": scene_key,
                "guide_file": f"escenas/{guide_filename}",
                "briefing_seconds": actual_brief_s,
                "mover_al_inicio": move_to_start,
                "prepara_antes_de_grabar": first_prep_hint,
                "guide_content_duration": round(scene_cursor, 3),
                "segments": scene_live_segments,
            })

        # Orden FINAL: primero escenas con mover_al_inicio=True (Hook), luego el resto
        ordered_scenes = (
            [s for s in scenes_meta if s["mover_al_inicio"]]
            + [s for s in scenes_meta if not s["mover_al_inicio"]]
        )

        final_audio_items: list[tuple[Path, float]] = []
        final_cursor = 0.0
        final_scenes_json: list[dict[str, Any]] = []

        for sc in ordered_scenes:
            sc_final_start = final_cursor
            segs_json: list[dict[str, Any]] = []
            for seg in sc["segments"]:
                f_start = final_cursor
                f_end = f_start + seg["duration"]
                final_cursor = f_end
                final_audio_items.append((seg["wav_path"], seg["duration"]))
                segs_json.append({
                    "id": seg["id"],
                    "indicacion": seg["indicacion"],
                    "slide": seg["slide"],
                    "scene_guide_start": seg["scene_guide_start"],
                    "scene_guide_end": seg["scene_guide_end"],
                    "final_start": round(f_start, 3),
                    "final_end": round(f_end, 3),
                    "duration": seg["duration"],
                    "speech_duration": seg["speech_duration"],
                })
            final_scenes_json.append({
                "take": sc["take"],
                "escena": sc["escena"],
                "name": sc["name"],
                "guide_file": sc["guide_file"],
                "briefing_seconds": sc["briefing_seconds"],
                "mover_al_inicio": sc["mover_al_inicio"],
                "prepara_antes_de_grabar": sc["prepara_antes_de_grabar"],
                "guide_content_duration": sc["guide_content_duration"],
                "final_start": round(sc_final_start, 3),
                "final_end": round(final_cursor, 3),
                "final_duration": round(final_cursor - sc_final_start, 3),
                "segments": segs_json,
            })

        audio_filename = "audio_final.wav"
        final_audio_wav = out_dir / audio_filename
        print(f"[3/3] Generando {audio_filename} ({format_mmss(final_cursor)}) y timeline...")
        concat_wavs_with_padding(final_audio_items, final_audio_wav)

    timeline_path = out_dir / "timeline.json"
    timeline_payload = {
        "mode": "scenes",
        "name": tutorial_name or None,
        "titulo": spec.get("titulo", ""),
        "voice": voice_name,
        "tts_model": tts_model,
        "briefing_seconds": briefing_s,
        "sync_markers": {
            "start_freqs": list(SYNC_START_FREQS),
            "end_freqs": list(SYNC_END_FREQS),
            "tone_dur": SYNC_TONE_DUR,
            "gap_dur": SYNC_GAP_DUR,
        },
        "content_duration": round(final_cursor, 3),
        "audio_final": final_audio_wav.name,
        "tomas_dir": "tomas",
        "slides_dir": "slides",
        "scenes": final_scenes_json,
    }
    timeline_path.write_text(json.dumps(timeline_payload, indent=2, ensure_ascii=False) + "\n", encoding="utf-8")

    print("\n¡Listo! Videos guía por escena generados en:", scenes_dir)
    print("Carpeta de slides animadas (.mp4):          ", slides_default_out)
    print("Guarda cada clip corto de OBS en:           ", tomas_dir)
    print("\nLista de tomas (en orden de grabación):")
    for sc in scenes_meta:
        tag = " [SE MOVERÁ AL 00:00]" if sc["mover_al_inicio"] else ""
        print(f"  • {sc['take']}.mkv  ←  {sc['guide_file']}  ({format_mmss(sc['guide_content_duration'])}){tag}")
        print(f"      Antes de dar Rec: {sc['prepara_antes_de_grabar']}")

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
