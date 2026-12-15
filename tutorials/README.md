# Fábrica de Tutoriales de YouTube — Guía Paso a Paso (Ejemplo: `mi_tutorial`)

Este flujo automatiza la producción completa de tutoriales técnicos: **guión declarativo en YAML → videos guía con doble voz (`Charon` + `Aoede`) y marcas acústicas → slides animadas HTML/CSS a `.mp4` → grabación tranquila en OBS por escenas → ensamblaje automático con *fade-in/fade-out* y Hook movido al `00:00`**.

---

## Estructura de carpetas

El motor reutilizable vive en `tutorials/studio/` y **cada tutorial vive en su propia subcarpeta** `tutorials/<name>/` (todo lo que se genera en `output/` está ignorado por Git):

```text
tutorials/
├── .env                              # Tu GEMINI_API_KEY (ignorado por Git)
├── .env.example
├── README.md
├── studio/                           # Motor Python reutilizable
│   ├── generar_guia.py
│   ├── generar_slides.py
│   ├── ensamblar_final.py
│   ├── prompt-nuevo-tutorial.md
│   └── requirements.txt
├── usim_screen_basica/               # Tutorial 1
│   ├── guion.yaml
│   ├── slides.html
│   └── snippets-quick-quote.zip
└── input_component/                  # Tutorial 2
    ├── guion.yaml
    ├── slides.html
    └── snippets-input_component.zip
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
# Opcional: carpeta compartida entre repos/máquinas (ej. Drive/OneDrive) para reutilizar la caché TTS sin subirla a Git:
# TTS_CACHE_DIR=/ruta/a/carpeta/compartida/usim_tts_cache
```

> **Control de Git por tutorial (`output/.gitignore`):** Al crear `tutorials/<name>/output/`, `generar_guia.py` genera automáticamente un archivo `output/.gitignore` (y **no vuelve a crearlo** si lo editas o eliminas). Por defecto ignora todo; si deseas subir solo la caché TTS a GitHub para ahorrar tokens en otro equipo, simplemente comenta la línea `.tts_cache_guia/` dentro de `output/.gitignore` (o elimínalo por completo si también quieres versionar las salidas). También puedes pasar `--tts-cache-dir /ruta/compartida` por CLI.

---

## Paso 1 — Crear el guión, las slides animadas y los snippets con IA

1. Abre una nueva conversación con tu IA y pega el contenido de [studio/prompt-nuevo-tutorial.md](studio/prompt-nuevo-tutorial.md).
2. Cuando te pregunte el nombre (`name`) del tutorial, responde **`mi_tutorial`** (junto con el tema, ejemplo y detalles del entorno).
3. Guarda los archivos que genere la IA dentro de `tutorials/mi_tutorial/`:

```text
tutorials/mi_tutorial/
├── guion.yaml                        # Guión declarativo (con name: "mi_tutorial")
├── slides.html                       # Slides animadas HTML/CSS (Slide 1 resumen ... Slide N conclusión)
└── snippets-mi_tutorial.zip          # Snippets numerados en orden cronológico para copiar/pegar
```

> **Tip:** puedes abrir `tutorials/mi_tutorial/slides.html` directamente en tu navegador y usar las flechas `←` / `→` para previsualizar el diseño y las animaciones antes de renderizar.

---

## Paso 2 — Generar videos guía + audio TTS + slides animadas `.mp4` (en un solo comando)

Puedes ejecutar los comandos **desde la raíz del repositorio** (o desde cualquier carpeta):

```bash
python3 tutorials/studio/generar_guia.py --name mi_tutorial --voice Charon
```

Este único comando:
1. Sintetiza la narración principal con **`Charon`** y las indicaciones de preparación con la voz pausada de director **`Aoede`** (`0.90x`, nunca incluida en el video final), usando caché local en `tutorials/mi_tutorial/output/.tts_cache_guia/`.
2. Genera 1 video guía corto por escena con briefing inicial (voz de `Aoede` + tiempo libre garantizado), HUD en los **300px inferiores**, y marcas acústicas únicas de inicio (`C6 → E6 → G6`) y fin (`G6 → E6 → C6`).
3. Detecta automáticamente `tutorials/mi_tutorial/slides.html` y ejecuta `generar_slides.py` para renderizar cada slide animada a `1920x1080 @ 30fps`.

### Archivos y carpetas generados automáticamente:
```text
tutorials/mi_tutorial/output/
├── audio_final.wav                   # Audio limpio (solo Charon, sin prep, Hook ya al 00:00)
├── timeline.json                     # Mapa exacto de escenas, slides y marcas acústicas
├── escenas/
│   ├── 01_escena_2_introduccion.mp4  # Mini-video guía toma 01
│   ├── 02_escena_3_ejemplo.mp4       # Mini-video guía toma 02
│   ├── ...
│   └── 08_hook_se_movera_al_00_00.mp4 # Toma final (Hook, cuando la app ya funciona)
├── slides/
│   ├── slide_1.mp4                   # Slide 1 animada (1920x1080 @ 30fps)
│   ├── ...
│   └── slide_N.mp4                   # Slide final de conclusión animada
└── tomas/                            # Carpeta vacía lista para tus grabaciones de OBS
```

---

## Paso 3 — Grabar con OBS escena por escena

Descomprime `snippets-mi_tutorial.zip` para tener tus bloques de código a mano. Luego, para cada escena (`01` hasta `08`):

1. Verifica que OBS tenga **Audio del escritorio activado** (necesario para capturar las marcas acústicas; en el montaje final ese audio se reemplaza al 100% por `audio_final.wav`).
2. Abre `tutorials/mi_tutorial/output/escenas/0X_....mp4` y ubica **VS Code / navegador cubriendo la parte superior**, dejando visible solo la franja inferior de 300px.
3. Dale **Iniciar grabación** en OBS en cualquier momento y luego dale **Play** al video guía:
   * **Briefing inicial (azul/rojo):** escucha a `Aoede` indicándote qué preparar.
   * **3 tonos ascendentes:** arranca la toma en vivo (**verde**).
   * **Bloques morados (`PREPARACIÓN`):** `Aoede` te indica qué copiar o abrir; **todo ese tramo se recorta automáticamente** del video final.
   * **Bloques azules (`SLIDE N`):** la slide animada tapará tu pantalla a pantalla completa.
   * **3 tonos descendentes:** fin de la toma; detén OBS cuando quieras.
4. Guarda el clip en `tutorials/mi_tutorial/output/tomas/` con el número de toma:

```text
tutorials/mi_tutorial/output/tomas/
├── 01.mkv   (o 01.mp4)
├── 02.mkv
├── ...
└── 08.mkv   # Hook (grabado al final con el proyecto ya terminado)
```

> **Si te equivocas en una toma** (ej. la `04`), solo vuelves a grabar ese clip corto y sobrescribes `tutorials/mi_tutorial/output/tomas/04.mkv`.

---

## Paso 4 — Probar escena por escena y ensamblar el video final

### Probar una sola escena apenas terminas de grabarla:
```bash
python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --escena 01
# Genera: tutorials/mi_tutorial/output/preview_mi_tutorial_escena_01.mp4

# También puedes probar varias juntas:
python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --escena 01,02
# Genera: tutorials/mi_tutorial/output/preview_mi_tutorial_escena_01_02.mp4
```

### Ensamblaje final completo (cuando ya tienes todas las tomas):
```bash
python3 tutorials/studio/ensamblar_final.py --name mi_tutorial
```

Esto genera el video final listo para subir a YouTube:
```text
tutorials/mi_tutorial/output/tutorial_final_mi_tutorial.mp4
```

Automáticamente habrá hecho todo:
* Detección acústica de inicio y fin de cada toma (±20 ms, sin offsets manuales).
* Recorte de briefings y bloques morados de `PREPARACIÓN`.
* Movimiento de la última toma (Hook) al segundo `00:00`.
* Incrustación a pantalla completa de `output/slides/slide_1.mp4` … `slide_N.mp4` con *fade-in* y *fade-out* suaves (`0.45s`).
* Reemplazo total del audio por `output/audio_final.wav`.

---

## Comandos útiles de ajuste fino

```bash
# Re-renderizar solo la Slide 3 después de editar tutorials/mi_tutorial/slides.html
python3 tutorials/studio/generar_slides.py --name mi_tutorial --slide 3

# Regenerar solo los videos guía sin volver a renderizar las slides .mp4
python3 tutorials/studio/generar_guia.py --name mi_tutorial --no-render-slides

# Cambiar la duración del fade-in / fade-out de las slides (0 = corte seco)
python3 tutorials/studio/ensamblar_final.py --name mi_tutorial --fade 0.6

# Cambiar la voz del director o desactivarla
python3 tutorials/studio/generar_guia.py --name mi_tutorial --director-voice Kore
python3 tutorials/studio/generar_guia.py --name mi_tutorial --no-director-voice
```

Si alguna toma puntual no grabó audio de escritorio y necesitas ajustar su recorte manualmente, crea `tutorials/mi_tutorial/output/tomas/offsets.yaml`:
```yaml
"03": { start_offset: 22.5, end_trim: 1.5 }
```
