# Cuestionario de Evaluación Empírica — USIM Framework

> **Nota para el coordinador:** Este documento está estructurado por secciones para trasladarse directamente a **Google Forms**, **Microsoft Forms** o **Tally**. Se recomienda activar la paginación por sección para que el participante responda cada bloque inmediatamente después de terminar la actividad correspondiente.

---

## Sección 0 — Identificación Anónima y Consentimiento

* **P0.1. Código de participante** *(texto corto, obligatorio)*
  * *Instrucción:* Usa el mismo código que pusiste en tu rama Git (ej. `DEV-01` o tus iniciales + 2 dígitos).
* **P0.2. Consentimiento** *(casilla obligatoria)*
  * `[ ]` Acepto participar voluntariamente en esta evaluación de USIM. Comprendo que mis respuestas y el código entregado serán analizados de forma agregada/anonimizada con fines académicos y de mejora del framework.

---

## Sección 1 — Perfil del Desarrollador (Pre-test)

* **P1.1. Años de experiencia en desarrollo de software:** *(opción única)*
  * Menos de 1 año / 1–2 años / 3–5 años / Más de 5 años
* **P1.2. Rol principal actual:** *(opción única)*
  * Estudiante / Backend / Full-stack / Frontend / Tech Lead - Arquitecto
* **P1.3. Nivel de experiencia con PHP / Laravel:** *(escala 1–5)*
  * `1 = Nula` … `5 = Experto (uso diario en producción)`
* **P1.4. Nivel de experiencia con frameworks frontend SPA (React, Vue, Angular, etc.):** *(escala 1–5)*
  * `1 = Nula` … `5 = Experto`
* **P1.5. Experiencia previa con frameworks Server-Driven / HTML-over-the-wire (Livewire, Inertia, HTMX, LiveView):** *(opción única)*
  * Ninguna / He probado tutoriales / He desarrollado proyectos reales
* **P1.6. ¿Con qué frecuencia usas asistentes de IA (Copilot, ChatGPT, Claude, Cursor, etc.) al programar?** *(opción única)*
  * Nunca / Ocasionalmente / Frecuentemente / En casi todo mi código
* **P1.7. ¿Cuál es tu stack web habitual de referencia?** *(texto corto — ej. "Laravel + React", "Laravel + Blade/Livewire", "Node + Next.js")*

---

## Sección 2 — Setup y Arranque del Entorno (Separado de la evaluación del framework)

* **P2.1. Sistema operativo / entorno utilizado:** *(opción única)*
  * Linux nativo / macOS / Windows (WSL2) / Windows nativo / Docker - DevContainer
* **P2.2. Tiempo aproximado que tomó levantar el proyecto funcionando:** *(opción única)*
  * < 5 min / 5–15 min / 15–30 min / > 30 min / No logré levantarlo
* **P2.3. [SEQ-Setup] En general, ¿qué tan fácil o difícil te resultó poner en marcha el entorno?** *(escala 1–7)*
  * `1 = Muy difícil` … `7 = Muy fácil`
* **P2.4. Si tuviste algún inconveniente al levantar el entorno, descríbelo brevemente:** *(párrafo, opcional)*

---

## Sección 3 — Evaluación del Bloque 1 (Scaffolding y Herramientas CLI)

*Responder inmediatamente después de terminar el Bloque 1.*

* **P3.1. Estado de completitud del Bloque 1:** *(opción única)*
  * Completado totalmente (generación + prueba CRUD + test)
  * Completado parcialmente (el CRUD funciona pero falló o no corrí el test)
  * No completado
* **P3.2. Tiempo aproximado invertido en el Bloque 1 (minutos):** *(número)*
* **P3.3. [SEQ-B1] En general, ¿qué tan fácil o difícil te resultó completar el Bloque 1?** *(escala 1–7)*
  * `1 = Muy difícil` … `7 = Muy fácil`
* **P3.4. Nivel de uso de asistentes de IA en el Bloque 1:** *(opción única)*
  * No usé IA
  * Solo consultas conceptuales o de errores
  * Generó o editó código/comandos por mí
* **P3.5. ¿Qué te resultó más claro y qué te generó dudas o bloqueos en las herramientas CLI / salida generada?** *(párrafo, obligatorio)*

---

## Sección 4 — Check de Comprensión del Código Generado (Bloque 2)

*Responder tras inspeccionar los archivos generados por `usim:crud`, **antes** de realizar el Bloque 3. Puedes consultar el código del repositorio.*

* **P4.1. ¿En qué clase/archivo se definen los campos y tipos inmutables de la entidad `Task` generada?** *(texto corto — ej. nombre de la clase o ruta)*
* **P4.2. ¿Cuál es la responsabilidad del `Service` generado frente a la `Screen`?** *(opción única)*
  * El `Service` renderiza el HTML/JSON y la `Screen` consulta la base de datos.
  * La `Screen` coordina la UI, eventos y estado visual; el `Service` expone las operaciones de dominio/CRUD apoyándose en un `RepositoryInterface`.
  * Ambos hacen lo mismo y el `Service` es opcional.
  * No estoy seguro / no logré identificarlo.
* **P4.3. Si quisieras cambiar la persistencia de JSON a MySQL/Eloquent sin reescribir la `Screen`, ¿qué componente deberías reemplazar o implementar?** *(opción única)*
  * El archivo `.layout.yaml` o `buildBaseUI()`.
  * La implementación del `RepositoryInterface` (enlazada en el contenedor de dependencias).
  * El renderizador JavaScript del cliente (`ui-renderer.js`).
  * No estoy seguro / no logré identificarlo.
* **P4.4. ¿Cómo actualiza USIM la interfaz en el navegador cuando ocurre una acción (por ejemplo, guardar o eliminar una tarea)?** *(opción única)*
  * Recarga la página HTML completa desde el servidor.
  * El cliente ejecuta toda la lógica de estado en React/Vue sin consultar al servidor.
  * El cliente envía el evento al backend (`/api/ui-event`), el servidor ejecuta el handler, calcula el *diff* de estado y devuelve solo los cambios en JSON.
  * No estoy seguro / no logré identificarlo.
* **P4.5. ¿Qué comando debes ejecutar para que USIM registre/actualice el catálogo de pantallas descubiertas y navegación?** *(texto corto)*
* **P4.6. Confianza percibida de comprensión:** *"Siento que entendí con claridad qué generó USIM y dónde buscar cada parte si necesito modificarla."* *(escala Likert 1–5)*
  * `1 = Totalmente en desacuerdo` … `5 = Totalmente de acuerdo`

---

## Sección 5 — Evaluación del Bloque 3 (Modificaciones Puntuales)

*Responder inmediatamente después de terminar el Bloque 3.*

* **P5.1. Estado de completitud de cada modificación:** *(cuadrícula: Completada / Parcial / No completada)*
  * Modificación 3.1 (Validación de negocio)
  * Modificación 3.2 (Comportamiento interactivo / UI)
  * Modificación 3.3 (Navegación / Visibilidad / i18n)
* **P5.2. En la Modificación 3.2, ¿qué opción implementaste?** *(opción única)*
  * Opción A (Botón / acción rápida con handler + toast) / Opción B (Ajuste de listado / indicador visual) / Otra / Ninguna
* **P5.3. Tiempo aproximado invertido en todo el Bloque 3 (minutos):** *(número)*
* **P5.4. [SEQ-B3] ¿Qué tan fácil o difícil te resultó hacer las modificaciones puntuales sobre el código generado?** *(escala 1–7)*
  * `1 = Muy difícil` … `7 = Muy fácil`
* **P5.5. Nivel de uso de asistentes de IA en el Bloque 3:** *(opción única)*
  * No usé IA
  * Solo consultas conceptuales o de debugging
  * La IA propuso o escribió la mayor parte de los cambios
* **P5.6. Si usaste IA en el Bloque 3, ¿qué tan fácil te resultó revisar y verificar que lo que propuso la IA era correcto en USIM?** *(escala 1–5 + opción "No usé IA")*
  * `1 = Muy difícil` … `5 = Muy fácil`
* **P5.7. ¿Qué error, duda o fricción concreta te frenó más durante las modificaciones?** *(párrafo, obligatorio)*

---

## Sección 6 — Usabilidad del Framework y Herramientas (SUS — *System Usability Scale*)

*Indica tu grado de acuerdo con cada afirmación respecto al framework USIM y sus herramientas CLI (`1 = Totalmente en desacuerdo`, `5 = Totalmente de acuerdo`).*

1. Creo que me gustaría utilizar USIM con frecuencia en proyectos adecuados.
2. Encontré USIM innecesariamente complejo.
3. Pensé que USIM y sus herramientas eran fáciles de usar.
4. Creo que necesitaría el apoyo de una persona técnica experta para poder utilizar USIM.
5. Encontré que las diversas funciones y herramientas de USIM estaban bien integradas.
6. Pensé que había demasiada inconsistencia en el diseño o las herramientas de USIM.
7. Imagino que la mayoría de los desarrolladores aprenderían a usar USIM muy rápidamente.
8. Encontré USIM muy engorroso o incómodo de usar.
9. Me sentí muy seguro/a utilizando USIM y modificando su código.
10. Necesité aprender muchas cosas antes de poder empezar a trabajar con USIM.

---

## Sección 7 — Esfuerzo Percibido y Carga Cognitiva (Raw NASA-TLX)

*Evalúa tu experiencia global al **entender el código generado y realizar las modificaciones puntuales** en USIM. Escala de `1` (Muy bajo) a `20` (Muy alto).*

1. **Demanda Mental:** ¿Cuánta actividad mental y perceptiva requirió la tarea (pensar, decidir, rastrear código, recordar)? *(1 = Muy baja … 20 = Muy alta)*
2. **Demanda Temporal:** ¿Cuánta presión de tiempo sentiste debido al ritmo o complejidad de las tareas? *(1 = Muy baja … 20 = Muy alta)*
3. **Rendimiento Percibido:** ¿Qué tan satisfecho/a estás con el resultado técnico que lograste? *(1 = Excelente/Muy satisfecho … 20 = Fallo/Muy insatisfecho — atención a la inversión estándar de NASA-TLX)*
4. **Esfuerzo:** ¿Cuánto esfuerzo mental/técnico tuviste que invertir para alcanzar tu nivel de resultado? *(1 = Muy poco … 20 = Muchísimo)*
5. **Frustración:** ¿Qué tan inseguro/a, desanimado/a, irritado/a o estresado/a te sentiste durante la evaluación? *(1 = Muy poco … 20 = Muchísimo)*

---

## Sección 8 — Comprensibilidad, Modificabilidad y Comparación con Stack Habitual (CDN + TAM)

*Escala Likert `1 = Totalmente en desacuerdo` a `5 = Totalmente de acuerdo`.*

1. **[Transparencia]** Fue fácil rastrear qué archivo controlaba cada parte de la pantalla generada.
2. **[Baja viscosidad]** Hacer un cambio puntual en USIM requirió tocar menos archivos y menos "cableado" que en mi stack habitual.
3. **[Confianza al editar]** Sentí confianza de que mis modificaciones puntuales no rompían otras partes de la aplicación.
4. **[Utilidad percibida — TAM]** Usar USIM reduciría mi esfuerzo de desarrollo en aplicaciones administrativas/CRUD comparado con mi stack habitual.
5. **[Facilidad percibida — TAM]** La curva de aprendizaje para ser productivo con USIM me pareció razonable.
6. **[Intención de adopción — TAM]** Consideraría adoptar USIM en un proyecto real futuro.

---

## Sección 9 — Feedback Cualitativo (Preguntas Abiertas)

* **P9.1.** ¿Qué herramienta o característica de USIM te ahorró más tiempo o te resultó más valiosa? *(párrafo)*
* **P9.2.** ¿Cuál fue el principal punto de fricción (CLI, documentación, mensajes de error, estructura de archivos, conceptos de estado/layout)? *(párrafo)*
* **P9.3.** Si pudieras mejorar **una sola cosa** del framework o sus herramientas hoy mismo, ¿qué cambiarías? *(párrafo)*
