# Kit de Evaluación Empírica Asíncrona — USIM Framework

Este directorio contiene el protocolo completo para ejecutar una **Evaluación Formativa de Experiencia del Desarrollador (DX)** de forma **remota, off-line y asíncrona** con un grupo de desarrolladores.

## Objetivo Científico

Evaluar de manera rápida y metodológicamente rigurosa:

1. **Usabilidad de las herramientas del framework** (CLI `usim:crud` / `usim:screen` / `usim:discover`, estructura de archivos generados y API fluida).
2. **Comprensión del código generado (*Program Comprehension*)**: verificar si los desarrolladores —incluso apoyándose libremente en asistentes de IA— comprenden *qué se generó* y *dónde vive cada responsabilidad*.
3. **Esfuerzo percibido y facilidad de modificación puntual (*Change Effort / Viscosity*)**: medir la carga cognitiva y fricción al realizar cambios quirúrgicos sobre una funcionalidad generada, en comparación con el stack habitual del desarrollador.

## Contenido del Kit

| Archivo | Destinatario | Propósito |
| :--- | :--- | :--- |
| [`INSTRUCCIONES_PARTICIPANTE.md`](./INSTRUCCIONES_PARTICIPANTE.md) | Desarrollador participante | Guía autocontenida con el contexto, preparación del entorno, tareas paso a paso y reglas de entrega. |
| [`CUESTIONARIO_EVALUACION.md`](./CUESTIONARIO_EVALUACION.md) | Coordinador → Google Forms / Tally | Cuestionario completo validado (Pre-test, SEQ, Check de Comprensión, SUS, Raw NASA-TLX, Comprensibilidad/TAM y preguntas abiertas). |
| [`GUIA_ANALISIS.md`](./GUIA_ANALISIS.md) | Investigador / Coordinador | Clave de corrección, fórmulas de puntuación (SUS, NASA-TLX), cruces analíticos recomendados y amenazas a la validez. |
| [`PROMPT_CONTEXTO_LLM.md`](./PROMPT_CONTEXTO_LLM.md) | Otro LLM / Nueva sesión de IA | Prompt autocontenido con el objetivo científico, los artefactos creados y las restricciones metodológicas para continuar el estudio. |

## Diseño Metodológico Resumido

* **Modalidad:** Remota, no moderada y asíncrona (plazo recomendado: **5 a 7 días**).
* **Duración estimada por participante:** 60 a 90 minutos (puede realizarse en 1 o 2 sesiones).
* **Tamaño de muestra sugerido:**
  * *Mínimo cualitativo/formativo:* 5–8 desarrolladores.
  * *Recomendado para estadística descriptiva y cruces por perfil:* 12–20 desarrolladores.
* **Política de IA:** **Uso libre y transparente** (realista). Se registra el nivel de uso de IA por bloque para cruzarlo con la comprensión objetiva del código generado y el esfuerzo en modificaciones puntuales.
* **Instrumentos validados incluidos:**
  * **SUS** (*System Usability Scale*) — Usabilidad general (0–100).
  * **Raw NASA-TLX** (5 escalas) — Carga cognitiva y esfuerzo percibido (0–100).
  * **SEQ** (*Single Ease Question*) — Dificultad percibida por tarea (1–7).
  * **Cognitive Dimensions + TAM reducido** — Comprensibilidad, modificabilidad y utilidad percibida frente al stack habitual.
  * **Check de Comprensión** — Medición objetiva (5 ítems) sobre el código efectivamente generado.

## Checklist del Coordinador (Antes de Enviar)

- [ ] **Definir rama base de evaluación:** Crear una rama limpia (ej. `eval/usim-study`) con el proyecto funcionando y probado con `./usim.sh` en Linux/macOS/WSL o `.\usim.ps1` en Windows (o DevContainer).
- [ ] **Cargar el formulario:** Copiar [`CUESTIONARIO_EVALUACION.md`](./CUESTIONARIO_EVALUACION.md) a Google Forms, Microsoft Forms o Tally respetando la división por secciones.
- [ ] **Completar enlaces y fecha límite:** Reemplazar los marcadores `[URL_FORMULARIO]`, `[FECHA_LIMITE]` y `[CONTACTO]` en [`INSTRUCCIONES_PARTICIPANTE.md`](./INSTRUCCIONES_PARTICIPANTE.md).
- [ ] **Ejecutar prueba piloto (crítico):** Enviar el kit a **1 o 2 desarrolladores de prueba** en modo asíncrono para validar que no haya ambigüedades ni fallos de entorno antes del envío masivo.
- [ ] **Enviar invitación:** Compartir repositorio/rama, instrucciones y enlace al formulario indicando el tiempo estimado y la fecha límite.
