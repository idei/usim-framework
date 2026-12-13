# Flujo de producción — Video Guía (Teleprompter) + OBS + Slides automáticas

Esta carpeta contiene todo lo necesario para grabar el tutorial de `Sales/QuickQuote` sin hablar frente al micrófono y con sincronización exacta.

## Archivos incluidos
* `guion.yaml` — Guión declarativo con locución, indicaciones visuales, slides (`1..7`) y `pausa_extra`.
* `generar_guia.py` — Genera `guia.mp4` (teleprompter con voz `Charon`, temporizador y vista previa de la siguiente acción), `audio_final.wav` (sin 3-2-1) y `timeline.json`.
* `ensamblar_final.py` — Toma tu grabación de OBS, la ajusta a la duración exacta del audio, conserva tus capturas de pantalla en las demos y superpone automáticamente `slides/slide_N.png` solo en los tramos de slides.
* `prompt-slides.md` — Prompt listo para generar las 7 slides (`slides/slide_1.png` … `slides/slide_7.png`).
* `lang/` — Diccionarios ES/EN listos para copiar durante la grabación.

---

## Paso a paso

### 1. Instalar dependencias y configurar `GEMINI_API_KEY` (una sola vez)
```bash
pip install google-genai pyyaml pillow
```
Obtén tu API key gratuita o de pago en **Google AI Studio** (`https://aistudio.google.com/apikey`) y configúrala de cualquiera de estas 3 formas:
* **Opción A — Archivo `.env` local (la más cómoda, ignorada por git):**
  Crea un archivo `.env` dentro de esta misma carpeta (`docs/tutorials/usim-screen-basica/.env`) con:
  ```env
  GEMINI_API_KEY=AIzaSy...tu_clave...
  ```
* **Opción B — Variable de entorno en Linux/macOS:**
  ```bash
  export GEMINI_API_KEY="AIzaSy...tu_clave..."
  ```
* **Opción C — Variable de entorno en Windows PowerShell:**
  ```powershell
  $env:GEMINI_API_KEY="AIzaSy...tu_clave..."
  ```

> Todos los videos, audios, cachés y el archivo `.env` se guardan en `output/` (o están listados en `.gitignore`), así que **git nunca los trackeará**.

### 2. Generar las slides (opcional, recomendado)
Usa el prompt de `prompt-slides.md` y exporta las 7 imágenes PNG en:
```text
slides/slide_1.png
slides/slide_2.png
...
slides/slide_7.png
```

### 3. Generar los videos guía por escena (con briefing de 15s + marca acústica)
```bash
python generar_guia.py guion.yaml --voice Charon
```
Esto crea dentro de `output/` (ignorado por git):
* `output/escenas/01_....mp4` … `09_....mp4` — **1 video guía corto por escena**, cada uno con:
  * **15s de briefing inicial** mostrando qué tener preparado y a mano.
  * **Marca acústica de inicio** (3 tonos ascendentes `C6 → E6 → G6`) justo en el segundo `15.0`.
  * **Marca acústica de fin** (3 tonos descendentes `G6 → E6 → C6`) al terminar la escena.
* `output/tomas/` — Carpeta donde guardarás cada clip corto de OBS (`01.mkv` … `09.mkv` o `.mp4`).
* `output/audio_final.wav` y `output/timeline.json`.

### 4. Grabar con OBS escena por escena (con "Audio del escritorio" activado)
Para cada escena (`01` a `09`):
1. Asegúrate de tener **Audio del escritorio** activo en OBS (para que grabe las marcas acústicas; ese audio luego se reemplaza 100% por `audio_final.wav`).
2. Dale **Iniciar grabación** en OBS en cualquier momento → dale **Play** a `output/escenas/0X_....mp4`.
3. Tienes **15 segundos** leyendo en la franja inferior qué tener preparado y a mano.
4. Cuando suenen los **3 tonos ascendentes**, arranca la escena. Al terminar y sonar los **3 tonos descendentes**, detén OBS cuando quieras y guarda el clip como `output/tomas/0X.mkv`.
5. **Si te equivocas en una escena**, solo vuelves a grabar ese único archivo `0X.mkv`.

### 5. Probar escena por escena y ensamblar el video final
Puedes probar cada escena apenas termines de grabarla (sin esperar a tener las 9):
```bash
# Prueba solo la toma 01 -> genera output/preview_escena_01.mp4
python ensamblar_final.py --escena 01

# También puedes probar varias juntas -> output/preview_escena_01_02.mp4
python ensamblar_final.py --escena 01,02

# Cuando tengas las 9 tomas listas -> genera output/tutorial_final.mp4
python ensamblar_final.py
```
El script busca automáticamente las marcas acústicas de inicio y fin en el audio de escritorio de cada toma (inmune a sonidos de error del sistema o voz), recorta todo al milisegundo, elimina preparaciones internas, mueve el Hook (`09`) al `00:00`, incrusta `slides/slide_1.png` … `slide_7.png` a pantalla completa y reemplaza el audio por `output/audio_final.wav` limpio.
* Ajusta `--start-offset` al segundo exacto en que terminó el `3-2-1` en tu grabación de OBS (y `--end-trim` si dejaste segundos extra al final antes de detener OBS).
* Si aún no tienes la carpeta `slides/`, puedes pasar `--no-slides` o simplemente ejecutarlo así y conservará tu video OBS en todo el recorrido.
