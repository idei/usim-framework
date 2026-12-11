# Evaluación Práctica del Framework USIM (Modalidad Asíncrona)

¡Gracias por participar en esta evaluación! El objetivo es medir la **usabilidad de las herramientas de USIM**, qué tan claro resulta **entender el código que genera** y cuánto **esfuerzo** requiere hacer **modificaciones puntuales** sobre él.

> **Importante:** Estamos evaluando **el framework y sus herramientas**, no a ti. Si algo resulta confuso, falla o te toma más tiempo del esperado, reportarlo con total honestidad es exactamente lo que más valor aporta al estudio.

---

## Información General

* **Modalidad:** Asíncrona / off-line (a tu ritmo, en 1 o 2 sesiones).
* **Tiempo estimado total:** 60 a 90 minutos.
* **Fecha límite de entrega:** `[FECHA_LIMITE]`
* **Formulario de evaluación:** `[URL_FORMULARIO]`
* **Contacto ante bloqueos técnicos de entorno:** `[CONTACTO]`

### Regla sobre uso de Asistentes de IA (Copilot, ChatGPT, Claude, etc.)

**Puedes usar asistentes de IA libremente**, tal como lo harías en tu trabajo diario.
Sin embargo, el foco de la evaluación es **comprobar qué tan bien se entiende qué generó USIM y cómo modificar un aspecto puntual**. En el formulario te pediremos indicar de forma honesta cuánto usaste IA en cada bloque (no suma ni resta puntos; es una variable del estudio).

---

## Paso 0 — Preparación y Pre-test (10 min)

1. Abre el formulario (`[URL_FORMULARIO]`) y completa la **Sección 0 (Consentimiento)** y la **Sección 1 (Perfil del Desarrollador)** antes de tocar el código.
2. Clona el repositorio (o utiliza el DevContainer provisto) y crea una rama propia con tu código de participante:
   ```bash
   git checkout -b eval/<tu-codigo-participante>
   ```
3. Levanta el entorno de ejecución del proyecto:
   ```bash
   ./usim.sh
   ```
   *(En Windows: `.\usim.ps1`. Alternativamente, si tu entorno usa Laravel Octane / RoadRunner manualmente, sigue las instrucciones de `README.md`.)*
4. Verifica que la aplicación abre en tu navegador local (por defecto `http://127.0.0.1:8000` o el puerto que indique `usim.sh` / `usim.ps1`) y que puedes iniciar sesión con el usuario administrador configurado en `.env`.
5. Completa la **Sección 2 (Setup y Arranque)** del formulario.

---

## Bloque 1 — Generación / Scaffolding de un Módulo Completo (15–20 min)

En este bloque probarás las herramientas CLI de USIM para generar un módulo funcional de gestión de tareas (*Master-Detail CRUD*) sin necesidad de crear tablas SQL nuevas (usando el driver `json`).

### Actividad

1. Ejecuta el comando de scaffolding de USIM para generar el módulo `Eval/TaskManager`:
   ```bash
   php artisan usim:crud Eval/TaskManager \
     --with-stack=json \
     --fields="code:string,title:string,description:text?,priority:string,completed:bool" \
     --discover
   ```
2. Observa la salida de la consola: qué archivos fueron creados y qué rutas/menús se descubrieron.
3. Abre la aplicación en el navegador, ubica la nueva pantalla **Task Manager** en el menú (o accede a su ruta) y prueba el flujo básico:
   * Crear al menos **2 tareas**.
   * Editar una tarea existente.
   * Eliminar una tarea.
4. Ejecuta el test automatizado generado para este módulo (si se generó en `tests/Feature/`):
   ```bash
   php artisan test --filter=TaskManager
   ```
5. Guarda un commit marcando el cierre del Bloque 1:
   ```bash
   git add .
   git commit -m "eval: bloque 1 - scaffolding TaskManager"
   ```
6. Completa la **Sección 3 (Evaluación del Bloque 1)** en el formulario.

---

## Bloque 2 — Inspección y Comprensión de lo Generado (10 min)

**Antes de modificar el código**, tómate unos minutos para explorar los archivos generados por `usim:crud` (Screen, `.layout.yaml` si aplica, Service, DTO, Repository, archivos de idioma y test).

1. Revisa la estructura generada y trata de responder mentalmente:
   * ¿Dónde se definen los campos del dominio y sus tipos?
   * ¿Qué separa la lógica de UI (`Screen`) de la lógica de negocio/datos (`Service` / `Repository`)?
   * ¿Dónde se define la estructura visual (componentes/layout)?
   * ¿Cómo sabe el framework quién puede acceder a la pantalla y cómo aparece en el menú?
2. Completa la **Sección 4 (Check de Comprensión)** del formulario.
   * *Nota:* Puedes mirar el código del repositorio mientras respondes; el objetivo es medir qué tan rastreable y legible es la arquitectura generada, no memorizar nombres.

---

## Bloque 3 — Modificaciones Puntuales (*Targeted Edits*) (25–35 min)

Ahora deberás realizar **3 modificaciones concretas** sobre el módulo `Eval/TaskManager` generado en el Bloque 1. Puedes apoyarte en la documentación en `packages/idei/usim/docs/` y/o en asistentes de IA, pero verifica manualmente cada cambio en el navegador.

### Modificación 3.1 — Regla de validación de negocio
* Agrega una regla de validación para que el campo `title` tenga **al menos 5 caracteres** (y no pueda guardarse vacío) y el campo `code` se guarde siempre en **mayúsculas** (o valide formato).
* Verifica en el navegador que, al intentar guardar un título de 3 caracteres, el sistema rechaza el guardado y muestra un mensaje de error claro al usuario.

### Modificación 3.2 — Comportamiento interactivo puntual en la UI
* Agrega una acción o ajuste puntual en la pantalla de detalle/listado:
  * **Opción A (Acción rápida):** Agrega un botón en la pantalla (ej. *"Marcar como completada"* o *"Duplicar"*) que ejecute un handler en backend, actualice el estado del registro seleccionado y muestre una notificación `toast` de confirmación.
  * **Opción B (Ajuste de lista/interfaz):** Cambia la presentación del listado maestro (por ejemplo, qué campos se muestran o el modo de visualización/orden) y agrega una etiqueta o indicador visual del estado `completed`.
* *(Elige la opción que te resulte más clara; en el formulario indicarás cuál implementaste.)*

### Modificación 3.3 — Ajuste de navegación, visibilidad o internacionalización (i18n)
* Realiza **al menos uno** de los siguientes ajustes:
  * Cambiar la etiqueta e ícono con que `TaskManager` aparece en el menú lateral (y verificar que se refleje tras `php artisan usim:discover` si corresponde), **o**
  * Personalizar las traducciones en español (`lang/es/...`) de los títulos/campos del módulo para que toda la interfaz se vea en español consistente.

### Cierre del Bloque 3

1. Verifica que la pantalla funciona sin errores en el navegador y corre nuevamente los tests:
   ```bash
   php artisan test --filter=TaskManager
   ```
2. Registra tu commit de cierre:
   ```bash
   git add .
   git commit -m "eval: bloque 3 - modificaciones puntuales"
   ```
3. Completa la **Sección 5 (Evaluación del Bloque 3)** del formulario.

---

## Paso Final — Encuesta de Usabilidad y Esfuerzo Percibido (10 min)

1. Completa las **Secciones 6, 7, 8 y 9** del formulario (SUS, NASA-TLX, Comprensibilidad/Modificabilidad y 3 preguntas abiertas).
2. Sube tu rama (o envía el patch/zip según se haya acordado):
   ```bash
   git push origin eval/<tu-codigo-participante>
   ```

¡Muchas gracias por tu tiempo y tu feedback! Tus respuestas ayudarán directamente a mejorar la arquitectura, las herramientas CLI y la documentación de USIM.
