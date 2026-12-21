#!/usr/bin/env python3
"""
Renderizador de Slides Animadas (HTML/CSS -> MP4 1920x1080 @ 30fps) sincronizadas con timeline.json.

Cómo funciona:
  1. Lee `tutorials/<name>/output/timeline.json` para conocer la duración exacta de cada slide y sus pasos
     (si una misma slide abarca varios bloques consecutivos en el YAML, cada bloque dispara `setStep(k)`
     en el segundo exacto en que Charon empieza a hablar de ese punto).
  2. Abre `tutorials/<name>/slides.html` en Chromium headless (Playwright) a 1920x1080, ejecuta `showSlide(N, 0)` y
     avanza los pasos en tiempo real grabando video WebM.
  3. Convierte cada grabación a `tutorials/<name>/output/slides/slide_N.mp4` (H.264 30fps exacto) listo para
     que `ensamblar_final.py` lo incruste automáticamente con fade-in y fade-out.

Requisitos (una sola vez):
  pip install playwright
  playwright install chromium

Uso:
  python3 tutorials/studio/generar_slides.py --name input_component
  python3 tutorials/studio/generar_slides.py --name input_component --slide 2   # re-renderiza solo la Slide 2
  python3 tutorials/studio/generar_slides.py tutorials/input_component/slides.html
"""

from __future__ import annotations

import argparse
import json
import shutil
import subprocess
import sys
import tempfile
import time
from pathlib import Path
from typing import Any

STUDIO_DIR = Path(__file__).resolve().parent
TUTORIALS_ROOT = STUDIO_DIR.parent

try:
    from playwright.sync_api import sync_playwright
except ImportError:
    sys.exit(
        "Falta Playwright. Instálalo una sola vez con:\n"
        "  pip install playwright\n"
        "  playwright install chromium"
    )


def run_ffmpeg(args: list[str]) -> None:
    cmd = ["ffmpeg", "-y", "-hide_banner", "-loglevel", "error", *args]
    subprocess.run(cmd, check=True)


def collect_slide_plans(timeline: dict[str, Any]) -> list[dict[str, Any]]:
    """
    Obtiene el plan de renderizado de cada slide desde `timeline.json`:
      - mode "clips" (v2): lee `timeline["items"]` donde `kind == "slide"`.
      - mode "scenes" (legacy): agrupa bloques consecutivos que comparten `slide: N`.
    Devuelve dicts con `slide`, `slide_file`, `start`, `end`, `duration` y `steps`.
    """
    plans: list[dict[str, Any]] = []
    if timeline.get("mode") == "clips":
        for item in timeline.get("items", []):
            if item.get("kind") != "slide":
                continue
            s_num = int(item["slide"])
            slide_file = str(item.get("slide_file") or f"slide_{s_num}.mp4")
            segs = item.get("segments", [])
            steps = [float(seg["duration"]) for seg in segs] or [float(item["duration"])]
            plans.append({
                "slide": s_num,
                "slide_file": slide_file,
                "start": float(item.get("final_start", 0.0)),
                "end": float(item.get("final_end", item["duration"])),
                "duration": round(float(item["duration"]), 3),
                "steps": steps,
            })
        return plans

    for sc in timeline.get("scenes", []):
        for seg in sc.get("segments", []):
            slide = seg.get("slide")
            if slide is None:
                continue
            s_num = int(slide)
            dur = float(seg["duration"])
            start = float(seg["final_start"])
            end = float(seg["final_end"])

            if plans and plans[-1]["slide"] == s_num and abs(plans[-1]["end"] - start) < 0.05:
                plans[-1]["end"] = end
                plans[-1]["duration"] = round(plans[-1]["duration"] + dur, 3)
                plans[-1]["steps"].append(dur)
            else:
                plans.append({
                    "slide": s_num,
                    "slide_file": f"slide_{s_num}.mp4",
                    "start": start,
                    "end": end,
                    "duration": round(dur, 3),
                    "steps": [dur],
                })
    return plans


def render_single_slide(
    browser: Any,
    html_url: str,
    slide_num: int,
    steps: list[float],
    total_dur: float,
    out_mp4: Path,
    width: int,
    height: int,
    tmp_dir: Path,
) -> None:
    rec_dir = tmp_dir / f"rec_slide_{slide_num}"
    rec_dir.mkdir(parents=True, exist_ok=True)

    context = browser.new_context(
        viewport={"width": width, "height": height},
        record_video_dir=str(rec_dir),
        record_video_size={"width": width, "height": height},
        device_scale_factor=1,
    )
    page = context.new_page()

    # Cargamos el HTML y esperamos fuentes listas antes de empezar a contar
    page.goto(html_url, wait_until="networkidle")
    page.evaluate("() => document.fonts ? document.fonts.ready : Promise.resolve()")

    # Registramos el instante en que activamos la slide (para recortar el pequeño tiempo de carga inicial)
    t_record_start = time.monotonic()
    page.evaluate(
        "([n, totalSteps]) => { if (window.showSlide) window.showSlide(n, 0, totalSteps); }",
        [slide_num, len(steps)],
    )

    # Avanzamos paso a paso exactamente según las duraciones de cada bloque hablado
    elapsed_target = 0.0
    for step_idx, step_dur in enumerate(steps):
        if step_idx > 0:
            page.evaluate("(k) => { if (window.setStep) window.setStep(k); }", step_idx)
        elapsed_target += step_dur
        remaining = (t_record_start + elapsed_target) - time.monotonic()
        if remaining > 0:
            time.sleep(remaining)

    # Pequeño margen de 0.3s para evitar cortes prematuros al transcodificar
    time.sleep(0.35)
    video_path = Path(page.video.path())
    context.close()

    # Transcodificar desde el final hacia atrás (los últimos `total_dur + 0.35s` son exactos desde showSlide)
    # Medimos la duración real del webm grabado para recortar el pequeño tiempo de carga de `page.goto()`
    probe_out = subprocess.check_output(
        [
            "ffprobe", "-v", "error",
            "-show_entries", "format=duration",
            "-of", "default=noprint_wrappers=1:nokey=1",
            str(video_path),
        ],
        text=True,
    ).strip()
    webm_dur = float(probe_out)
    trim_start = max(0.0, webm_dur - total_dur - 0.35)

    run_ffmpeg([
        "-ss", f"{trim_start:.3f}",
        "-i", str(video_path),
        "-t", f"{total_dur:.3f}",
        "-vf", f"fps=30,scale={width}:{height},format=yuv420p",
        "-an",
        "-c:v", "libx264",
        "-preset", "medium",
        "-crf", "17",
        "-pix_fmt", "yuv420p",
        str(out_mp4),
    ])


def main() -> None:
    parser = argparse.ArgumentParser(description="Renderiza slides HTML/CSS animadas a MP4 sincronizadas con timeline.json.")
    parser.add_argument("slides_html", nargs="?", type=Path, default=None, help="Ruta a slides.html o a la carpeta del tutorial (opcional si usas --name)")
    parser.add_argument("--name", type=str, default=None, help="Nombre de la carpeta del tutorial dentro de tutorials/ (ej. --name input_component)")
    parser.add_argument("--timeline", type=Path, default=None, help="Ruta a timeline.json (por defecto <tutorial>/output/timeline.json)")
    parser.add_argument("--out-dir", type=Path, default=None, help="Carpeta de salida (por defecto <tutorial>/output/slides/)")
    parser.add_argument("--slide", type=str, default=None, help="Renderiza solo ciertas slides separadas por coma (ej. --slide 2 o --slide 1,2)")
    parser.add_argument("--resolution", default="1920x1080", help="Resolución de salida (por defecto 1920x1080)")
    args = parser.parse_args()

    if not shutil.which("ffmpeg") or not shutil.which("ffprobe"):
        sys.exit("FFmpeg/FFprobe no están instalados o no se encuentran en el PATH.")

    if args.slides_html is not None:
        raw_input = args.slides_html.resolve()
        html_path = (raw_input / "slides.html") if raw_input.is_dir() else raw_input
    elif args.name:
        html_path = (TUTORIALS_ROOT / args.name.strip() / "slides.html").resolve()
    else:
        sys.exit("Debes indicar --name <tutorial> o la ruta a slides.html (ej. python3 tutorials/studio/generar_slides.py --name input_component).")

    if not html_path.exists():
        sys.exit(f"No se encontró el archivo HTML: {html_path}")

    if args.timeline:
        timeline_path = args.timeline.resolve()
    else:
        timeline_path = (html_path.parent / "output" / "timeline.json").resolve()

    if not timeline_path.exists():
        sys.exit(f"No se encontró timeline en: {timeline_path}\nEjecuta primero: python3 tutorials/studio/generar_guia.py --name {html_path.parent.name}")

    timeline: dict[str, Any] = json.loads(timeline_path.read_text(encoding="utf-8"))
    plans = collect_slide_plans(timeline)
    if not plans:
        sys.exit("El timeline no contiene ninguna slide.")

    if args.slide:
        wanted = {int(x.strip()) for x in args.slide.split(",") if x.strip()}
        plans = [p for p in plans if p["slide"] in wanted]
        if not plans:
            sys.exit(f"Ninguna slide coincide con --slide {args.slide}")

    slides_rel = timeline.get("slides_dir", "slides")
    out_dir = (args.out_dir or (timeline_path.parent / slides_rel)).resolve()
    out_dir.mkdir(parents=True, exist_ok=True)

    width, height = (int(x) for x in args.resolution.lower().split("x"))
    html_url = html_path.as_uri()

    print(f"[Slides] Renderizando {len(plans)} slide(s) animada(s) a {width}x{height} @ 30fps en: {out_dir}")
    with tempfile.TemporaryDirectory() as tmp:
        tmp_dir = Path(tmp)
        with sync_playwright() as p:
            browser = p.chromium.launch(headless=True)
            try:
                for plan in plans:
                    s_num = plan["slide"]
                    dur = plan["duration"]
                    steps = plan["steps"]
                    slide_file = str(plan.get("slide_file") or f"slide_{s_num}.mp4")
                    out_mp4 = out_dir / slide_file
                    print(f"  • Slide {s_num}: {dur:.1f}s ({len(steps)} paso(s): {[round(x, 1) for x in steps]}) -> {out_mp4.name}")
                    render_single_slide(
                        browser=browser,
                        html_url=html_url,
                        slide_num=s_num,
                        steps=steps,
                        total_dur=dur,
                        out_mp4=out_mp4,
                        width=width,
                        height=height,
                        tmp_dir=tmp_dir,
                    )
            finally:
                browser.close()

    print(f"\n¡Listo! Slides animadas guardadas en: {out_dir}")
    print(f"Sigue `output/guia_grabacion.md` para grabar tus tomas y luego ejecuta:")
    print(f"  python3 tutorials/studio/ensamblar_final.py --name {html_path.parent.name}")


if __name__ == "__main__":
    main()
