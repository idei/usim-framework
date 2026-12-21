# Fábrica de Tutoriales de YouTube (v2) — Guía Paso a Paso (Ejemplo: `mi_tutorial`)

Este flujo automatiza la producción completa de tutoriales técnicos de forma **asíncrona y sin estrés**: **guión declarativo en YAML → guía de grabación en Markdown (`guia_grabacion.md`) + audios con doble voz (`Charon` + `Aoede`) + slides animadas HTML/CSS a `.mp4` → grabación libre en OBS (sin audio de escritorio obligatorio) → ensamblaje automático con ajuste flexible (cero "voz de ardilla"), etiquetas discretas de snippets y Hook movido al `00:00`**.

---

## Estructura de carpetas

El motor reutilizable vive en `tutorials/studio/` y **cada tutorial vive en su propia subcarpeta** `tutorials/<name>/` (todo lo generado en `output/` está ignorado por Git por defecto):

```text
tutorials/
├── .env                              # Tu GEMINI_API_KEY (ignorado por Git)
├── .env.example
├── README.md
├── studio/                           # Motor Python reutilizable (v2)
│   ├── generar_guia.py
│   ├── generar_slides.py
│   ├── ensamblar_final.py
│   ├── prompt-nuevo-tutorial.md
│   └── requirements.txt
└── mi_tutorial/
    ├── guion.yaml                    # Guión declarativo (narrador + director + snippets)
    ├── slides.html                   # Slides animadas HTML/CSS (Slide 1 ... Slide N)
    └── snippets-mi_tutorial.zip      # Snippets atómicos en .md (Unix + Windows)
```

---

## Requisitos previos (una sola vez)

Si usas el **Dev Container** del repositorio, `ffmpeg`, `python3`, `google-genai`, `pyyaml`, `pillow`, `playwright` y Chromium **ya vienen instalados**.
Si corres fuera del contenedor:
```bash
pip install -r tutorials/studio/requirements.txt
playwright install --with-deps chromium
```

Configura tu API Key de Gemini (`https://aistudio.google.com/apikey`) en `tutorials/.env` (ignorado por Git):
```env
GEMINI_API_KEY=AIzaSy...tu_clave...
# Opcional: carpeta compartida entre repos/máquinas para reutilizar la caché TTS sin subirla a Git:
# TTS_CACHE_DIR=/ruta/a/carpeta/compartida/usim_tts_cache
```

> **Control de Git por tutorial (`output/.gitignore`):** Al crear `tutorials/<name>/output/`, `generar_guia.py` genera automáticamente `output/.gitignore` (y **no vuelve a crearlo** si lo editas o eliminas). Por defecto ignora todo; si deseas versionar la caché TTS, comenta `/.tts_cache_guia/` dentro de `output/.gitignore`. También puedes pasar `--tts-cache-dir /ruta/compartida`.

---

## Paso 1 — Crear el guión, las slides y los snippets `.md` atómicos con IA

1. Abre una nueva conversación con tu IA y pega el contenido de [studio/prompt-nuevo-tutorial.md](studio/prompt-nuevo-tutorial.md).
2. Responde las preguntas iniciales indicando el nombre (`name`) de tu tutorial (ej. `mi_tutorial`).
3. Guarda los tres artefactos dentro de `tutorials/mi_tutorial/`:
   - `guion.yaml`: con locución natural (sin deletrear rutas ni símbolos), contextualización guiada en el IDE, bloques `rol: "director"` para indicar qué snippet copiar y `snippet` / `etiqueta` para los toasts discretos.
   - `slides.html`: slides animadas HTML/CSS/SVG autocontenidas (`1920x1080`). Puedes previsualizarlas en tu navegador usando las flechas `←`/`→` (slides) y `↑`/`↓` (pasos).
   - `snippets-mi_tutorial.zip`: archivos **`.md` atómicos** (uno por acción, nunca un único script bash monolítico), con versiones **Unix (Bash/Zsh)** y **Windows (PowerShell)** para los comandos de terminal.

---

## Paso 2 — Generar la guía de grabación, audios TTS y slides animadas `.mp4`

Ejecuta desde la raíz del repositorio:

```bash
python3 tutorials/studio/generar_guia.py --name mi_tutorial --voice Charon
```

Este comando:
1. Separa automáticamente el guión en **tomas atómicas de pantalla** (`01.mkv`, `02.mkv`, …) y **slides automáticas** (`slide_1.mp4`, …), dejando el Hook al final para grabarlo con el proyecto terminado.
2. Sintetiza ambas voces en caché local (`output/.tts_cache_guia/`):
   - **`Charon`** (`rol: "narrador"`): explicación principal.
   - **`Aoede`** (`rol: "director"`, a velocidad natural `1.0x`): indicaciones en el video final sobre qué snippet `.md` copiar y dónde pegarlo, para amenizar con voces distintas.
3. Genera `output/guia_grabacion.md` (tu hoja de ruta completa para grabar sin apuros) y `output/audio_final.wav` (para pre-escuchar el tutorial completo).
4. Detecta automáticamente `slides.html` y ejecuta `generar_slides.py` para renderizar cada slide animada a `1920x1080 @ 30fps`.

### Archivos generados:
```text
tutorials/mi_tutorial/output/
├── guia_grabacion.md                 # Checklist, duraciones orientativas, snippets y secuencia por toma
├── timeline.json                     # Mapa v2 (mode: "clips") para slides y ensamblador
├── audio_final.wav                   # Pre-escucha completa (Hook ya al 00:00)
├── audio/
│   ├── toma_01.wav                   # Audio limpio de la toma 01
│   ├── slide_1.wav                   # Audio limpio de la slide 1
│   └── ...
├── slides/
│   ├── slide_1.mp4                   # Slide 1 animada (1920x1080 @ 30fps)
│   └── ...
└── tomas/                            # Carpeta vacía lista para tus capturas de OBS
```

---

## Paso 3 — Grabar a tu ritmo siguiendo `guia_grabacion.md`

Abre `tutorials/mi_tutorial/output/guia_grabacion.md` y descomprime `snippets-mi_tutorial.zip`.

1. **No hace falta grabar audio de escritorio** en OBS (ni esperar mientras corren las slides).
2. **No hace falta clavar la duración exacta:** cada toma indica una duración orientativa y un rango cómodo (`0.80x–1.25x`). El ensamblador **nunca altera la voz**:
   - Dentro de `0.80x–1.25x`: ajusta suavemente solo la velocidad del video.
   - Si tu clip quedó más corto: desacelera hasta `0.80x` y **congela el último frame** hasta terminar la locución.
   - Si tu clip quedó más largo: acelera hasta `1.25x` y **agrega silencio natural al final** del audio de ese clip.
3. Puedes pausar, regrabar o editar cualquier clip individual (por ejemplo, para recortar un error u ocultar una contraseña).
4. Guarda cada captura en `tutorials/mi_tutorial/output/tomas/` con el nombre exacto de la guía:

```text
tutorials/mi_tutorial/output/tomas/
├── 01.mkv   (o .mp4, .mov, .webm)
├── 02.mkv
├── ...
└── 08.mkv   # Hook (grabado al final con el proyecto ya terminado)
```

---

## Paso 4 — Probar tomas puntuales y ensamblar el video final

### Previsualizar una o varias tomas apenas las grabes:
```bash
python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --toma 01
# Genera: tutorials/mi_tutorial/output/preview_mi_tutorial_toma_01.mp4

python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --toma 01,02
```

### Ensamblaje final completo:
```bash
python3 tutorials/studio/ensamblar_final.py --name mi_tutorial
```

Esto genera:
```text
tutorials/mi_tutorial/output/tutorial_final_mi_tutorial.mp4
```

Con:
- Hook movido automáticamente al `00:00`.
- Slides animadas intercaladas con *fade-in/fade-out* suaves (`0.35s`).
- Etiquetas discretas en pantalla durante los bloques con `snippet` / `etiqueta`.
- Video H.264 (`yuv420p @ 30fps`) y audio continuo **AAC 48 kHz estéreo** listo para YouTube.

---

## Comandos útiles de ajuste fino

```bash
# Re-renderizar solo la Slide 3 después de editar tutorials/mi_tutorial/slides.html
python3 tutorials/studio/generar_slides.py --name mi_tutorial --slide 3

# Regenerar solo guia_grabacion.md y audios sin volver a renderizar slides
python3 tutorials/studio/generar_guia.py --name mi_tutorial --no-render-slides

# Cambiar la voz de director o unificar todo con la voz narradora
python3 tutorials/studio/generar_guia.py --name mi_tutorial --director-voice Kore
python3 tutorials/studio/generar_guia.py --name mi_tutorial --no-director-voice

# Ajustar el rango de velocidad flexible, fades o etiquetas discretas
python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --min-video-speed 0.75 --max-video-speed 1.30
python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --badge-position bottom-right --badge-duration 7
python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --no-badges --fade 0.5
```

Si quieres recortar el inicio o final de una toma puntual sin abrir un editor, crea opcionalmente `tutorials/mi_tutorial/output/tomas/offsets.yaml`:
```yaml
"03": { start_offset: 1.5, end_trim: 2.0 }
```
