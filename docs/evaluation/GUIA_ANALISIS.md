# Guía de Tabulación y Análisis Científico — Evaluación USIM

Esta guía permite procesar los datos recogidos con [`CUESTIONARIO_EVALUACION.md`](./CUESTIONARIO_EVALUACION.md) y los commits de Git entregados por los participantes para producir resultados rigurosos y reproducibles.

---

## 1. Fórmulas de Puntuación de Instrumentos

### 1.1 SUS (*System Usability Scale*, Sección 6) — Rango 0 a 100
Para cada participante $i$ con respuestas $x_1, \dots, x_{10} \in \{1, 2, 3, 4, 5\}$:

* **Ítems impares** ($1, 3, 5, 7, 9$ — positivos): $s_k = x_k - 1$
* **Ítems pares** ($2, 4, 6, 8, 10$ — negativos): $s_k = 5 - x_k$
* **Puntaje SUS:**
  $$\text{SUS}_i = 2.5 \times \sum_{k=1}^{10} s_k$$

**Referencia de interpretación (Bangor et al., 2009):**
* `< 50`: Inaceptable (problemas graves de DX).
* `50 – 67.9`: Marginal (requiere mejoras importantes).
* `68 – 79.9`: Aceptable / Bueno (por encima del promedio industrial de 68).
* `>= 80`: Excelente (grado A).

### 1.2 Raw NASA-TLX (Sección 7) — Rango 0 a 100
Para las 5 escalas $t_1, \dots, t_5 \in \{1, \dots, 20\}$ (recordando que en *Rendimiento Percibido* `1 = Excelente` y `20 = Fallo`, por lo que todos los ítems están orientados en la misma dirección: **menor valor = menor carga/esfuerzo**):

* Normalizar cada subescala a 0–100: $n_k = \frac{t_k - 1}{19} \times 100$
* **Puntaje Global Raw NASA-TLX:**
  $$\text{TLX}_i = \frac{1}{5} \sum_{k=1}^{5} n_k$$

> Reporta **siempre** el puntaje global **y** el promedio/mediana de cada subescala por separado (es muy informativo distinguir si la carga viene de *Demanda Mental* por aprender conceptos nuevos o de *Frustración* por errores del CLI/documentación).

### 1.3 SEQ (*Single Ease Question*, Secciones 2, 3 y 5) — Rango 1 a 7
* Reportar media, mediana e intervalo intercuartílico (IQR) por bloque: `SEQ-Setup`, `SEQ-B1` (scaffolding) y `SEQ-B3` (modificaciones puntuales).
* Como referencia empírica en usabilidad (Sauro & Lewis), el promedio típico de tareas bien diseñadas ronda **5.3 – 5.5** sobre 7. Valores `< 4.5` señalan fricción prioritaria.

### 1.4 Check de Comprensión Objetiva (Sección 4) — Rango 0 a 5 (0% a 100%)
Cada respuesta correcta suma **1 punto**:

| Pregunta | Criterio de respuesta correcta (1 punto) |
| :--- | :--- |
| **P4.1** | Identifica el DTO generado (ej. `TaskData` / `TaskDto` en `app/Data/` o `app/DTOs/` según estructura del proyecto) con propiedades tipadas `readonly` / atributos `#[CrudField]`. |
| **P4.2** | *"La Screen coordina la UI, eventos y estado visual; el Service expone las operaciones de dominio/CRUD apoyándose en un RepositoryInterface."* |
| **P4.3** | *"La implementación del RepositoryInterface (enlazada en el contenedor de dependencias)."* |
| **P4.4** | *"El cliente envía el evento al backend (`/api/ui-event`), el servidor ejecuta el handler, calcula el diff de estado y devuelve solo los cambios en JSON."* |
| **P4.5** | `php artisan usim:discover` (aceptar `usim:discover`). |

$$\text{Comprensión}_i (\%) = \frac{\text{Aciertos}_i}{5} \times 100$$

---

## 2. Verificación Objetiva desde Git (Triangulación)

Para cada rama `eval/<codigo>` recibida:
1. Verificar que existan los commits del Bloque 1 y Bloque 3 (y el tiempo transcurrido entre ambos como referencia adicional).
2. Ejecutar `php artisan test --filter=TaskManager` y revisar el `git diff` del Bloque 3 para clasificar cada modificación (3.1, 3.2, 3.3) como:
   * **Correcta (1)** / **Parcial (0.5)** / **No lograda (0)**.
3. Contar **archivos modificados** y **líneas añadidas/editadas** en el Bloque 3 (`git diff --stat HEAD~1 HEAD`). Esto valida objetivamente la hipótesis de *baja viscosidad* (cuántos archivos hizo falta tocar para 3 cambios puntuales).

---

## 3. Cruces Analíticos Recomendados

Incluso con una muestra pequeña ($n = 8\text{–}15$), estos 4 cruces generan hallazgos muy valiosos:

1. **Comprensión objetiva vs. Uso de IA:**
   * Comparar el puntaje de Comprensión (P4.1–P4.5) y la tasa de éxito en Bloque 3 entre quienes **no usaron IA / solo consultaron** vs. quienes **delegaron código a la IA**.
   * *Pregunta clave:* ¿El código generado por USIM sigue siendo comprensible y modificable incluso cuando el desarrollador se apoya en IA?
2. **Perfil Backend vs. Full-stack:**
   * Comparar `SUS`, `NASA-TLX` y `TAM` (ítem 4: reducción de esfuerzo percibido) entre desarrolladores predominantemente backend Laravel y perfiles full-stack con experiencia en React/Vue.
3. **Separación Setup vs. Framework:**
   * Revisar correlación entre `SEQ-Setup` y `SUS`. Si el setup fue duro pero `SEQ-B1` y `SEQ-B3` fueron altos, el problema está en el onboarding/instalación, no en la arquitectura de USIM.
4. **Calibración Percepción vs. Realidad:**
   * Cruzar P4.6 (*Confianza percibida de comprensión*) con el puntaje objetivo del Check de Comprensión. Si la confianza es alta pero los aciertos son bajos, existe una "ilusión de comprensión" que la documentación debería corregir.

---

## 4. Análisis Cualitativo Rápido (Preguntas Abiertas)

Agrupa las respuestas de P2.4, P3.5, P5.7 y P9.1–P9.3 en una tabla de frecuencias por categoría (*codificación temática simple*):

* **Categorías sugeridas:**
  1. *Entorno / Setup (`usim.sh` / `usim.ps1`, Octane, dependencias)*
  2. *CLI / Scaffolding (`usim:crud`, flags, mensajes de salida)*
  3. *Arquitectura y ubicación de archivos (DTO, Service, Repository, Screen)*
  4. *Layout / Componentes / i18n*
  5. *Debugging y mensajes de error*
  6. *Documentación y ejemplos*

Prioriza el backlog de mejoras de USIM ordenando las fricciones por **Frecuencia × Severidad** (si causó bloqueo total o solo retraso).

---

## 5. Amenazas a la Validez (Para Documentar en Informes o Papers)

Al reportar los resultados de un estudio asíncrono exploratorio, incluye explícitamente estas limitaciones (esto **aumenta** la credibilidad científica del informe):

* **Validez interna:** Al ser no moderado, los tiempos auto-reportados pueden incluir interrupciones externas; por ello se triangulan con timestamps de commits y métricas de percepción.
* **Efecto de novedad (*Novelty effect*):** Es el primer contacto de los participantes con USIM; la curva de aprendizaje inicial puede inflar la *Demanda Mental* respecto al uso sostenido.
* **Validez de constructo:** El uso libre de IA introduce variabilidad entre participantes, mitigada registrando explícitamente el nivel de asistencia por bloque y aplicando el Check de Comprensión.
* **Validez externa:** Las tareas evalúan un escenario administrativo/CRUD (`Master-Detail`); los resultados no deben extrapolarse sin más a aplicaciones de interacción en tiempo real de altísima frecuencia (ej. editores gráficos colaborativos).
