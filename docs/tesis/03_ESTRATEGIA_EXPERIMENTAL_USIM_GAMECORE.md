# Estrategia Experimental: Evaluación Crítica de `USIM` y `GameCore` como Bancos de Prueba Científicos

Este documento establece con rigor metodológico **cómo utilizar los frameworks `USIM` y `GameCore` en los experimentos del doctorado**, cuáles son sus ventajas competitivas reales frente a stacks convencionales para medir generación agéntica, y qué precauciones estrictas deben tomarse para blindar la tesis ante un tribunal doctoral o revisores de conferencias/revistas de primer nivel (*ICSE, FSE, ASE, TOSEM, TSE*).

---

## 1. Principio Metodológico Fundamental: Separar la Tesis del Sustrato

El error más frecuente en tesis doctorales desarrolladas en grupos que poseen frameworks propios es confundir **el instrumento experimental** con **la contribución científica** ("la trampa del constructor de herramientas").

Para que la tesis tenga validez universal en Ciencias de la Computación:
1. **La contribución científica primaria** es el **Metamodelo Neuro-Simbólico de Intenciones ($G_I$)** y el protocolo de **compilación y verificación unidireccional multi-agente**, formulados de manera 100% independiente de PHP, Laravel, `USIM` o `GameCore`.
2. **`USIM` y `GameCore` ocupan estrictamente el rol de sustratos de ejecución y medición (*Target Runtimes & Automated Oracles*)** —o, en el caso de `USIM`, infraestructura auxiliar para construir el *workbench* visual del prototipo—. La tesis debe seguir siendo conceptualmente válida si mañana ambos sustratos fueran reemplazados por cualquier otro entorno ejecutable.

---

## 2. Diagnóstico Técnico Honesto de Ambos Sustratos

`GameCore` y `USIM` no son equivalentes ni fueron creados con el mismo fin: `GameCore` nació como un motor backend autoritativo para videojuegos y simulaciones centradas en estados persistentes, mientras que `USIM` surgió posteriormente para facilitar la construcción de interfaces interactivas complejas tipo IDE desde el backend. Esa diferencia define con exactitud para qué experimento sirve cada uno.

### 2.1 Activos Científicos de `USIM` (Sistemas de Información Interactivos y Tooling)

1. **Oráculos de UI deterministas y ultrarrápidos sin navegador (`uiScenario`):**
   Evaluar agentes que generan aplicaciones web suele depender de tests E2E en navegador (Playwright/Selenium) lentos e inestables (*flaky*). Gracias al protocolo JSON formal (EBNF) e IDs deterministas de `USIM`, Pest valida estructura visual, acciones, diffs de estado y meta-contratos (`toast`, `modal`, `redirect`, `abort`) en ~0.5 s por escenario.
2. **Medición automatizada de entropía arquitectónica ($H_{\text{arch}}(t)$):**
   `USIM` ya cuenta con `PHPStan` nivel 9 y un analizador AST (`nikic/php-parser` en el Architecture Map `/design`) que extrae grafos reales de dependencias entre capas (`Presentation -> Boundary -> Application -> Persistence -> Data Stores`) y contabiliza automáticamente violaciones arquitectónicas (*layer skips*).
3. **Ausencia de contaminación de datos (*Zero Data Contamination*):**
   En benchmarks sobre React, Express o Django, es difícil distinguir si un LLM razona sobre las restricciones formales o reproduce plantillas memorizadas durante su preentrenamiento. Al ser `USIM` un sustrato *out-of-distribution*, toda ganancia observada entre el grupo control y el grupo experimental se atribuye limpiamente a la estructura del metamodelo.
4. **Acelerador del prototipo doctoral ("Intent Workbench"):**
   Por contar con `workbench-layout`, paneles `Split` redimensionables y renderizado interactivo de grafos en `/design`, `USIM` permite construir la herramienta visual de edición e inspección del Grafo de Intenciones $G_I$ con una fracción mínima de esfuerzo de ingeniería.

### 2.2 Activos Científicos de `GameCore` (Videojuegos por Turnos y Simulaciones Discretas)

1. **Verificabilidad total del estado del mundo sin motor gráfico ni GPU:**
   Verificar automáticamente si un agente generó bien la lógica de un videojuego en Unity o Godot es notoriamente costoso. En `GameCore`, cada `GameObject` y cada `PersistentComponent` persiste su estado exacto en tablas estructuradas y el `Render System` proyecta JSON puro vía REST. Un oráculo automatizado puede comprobar cualquier invariante del juego tras cada evento con precisión matemática.
2. **Soporte nativo de `State Components` (`onEnter` / `onExit` + composición de `view()`):**
   El hecho de que cada `GameObject` actúe como contexto de máquina de estados habilitando/deshabilitando automáticamente sus `State Components` ofrece un laboratorio ideal para medir empíricamente cuánto cae la entropía generada por agentes cuando el sustrato soporta estados nativos frente a cuando se compila a clases OO convencionales con condicionales `if/else` dispersos.
3. **Aislamiento de la generación multimedia mediante `Resource Def` placeholders:**
   La generación automática de descriptores JSON de reemplazo para recursos visuales inexistentes permite sintetizar y evaluar juegos completos de extremo a extremo sin introducir ruido experimental derivado de modelos generadores de imágenes o audio.

### 2.3 Limitaciones y Riesgos Metodológicos a Controlar

| Amenaza a la Validez | Causa Concreta en `USIM` / `GameCore` | Estrategia de Mitigación Experimental |
| :--- | :--- | :--- |
| **Fricción idiosincrática del sustrato (*Target Confounding*)** | Reglas particulares de memoria compartida en Octane (`USIM`) o fontanería manual Eloquent como `findGameObject()`, `updateQuietly()` y `updateView()` (`GameCore`). | Proveer exactamente la misma documentación técnica base (*system prompt* de contexto del runtime) a **todos** los grupos experimentales (tanto baselines como tratamiento) y clasificar por separado errores de sintaxis/runtime vs. violaciones de intención/invariantes. |
| **Tentación de reingeniería previa de `GameCore`** | Querer invertir meses en refactorizar `GameCore` para igualar la madurez actual de `USIM` v5.4. | **No reescribir `GameCore`.** Añadir únicamente un helper ligero de pruebas en Pest (`gameScenario`, análogo a `uiScenario`) que invoque los endpoints REST de eventos y verifique estado en BD + JSON de vista. Las asperezas imperativas de `GameCore` son incluso útiles para probar que el compilador unidireccional evita errores (`updateView()` olvidados) que la edición agéntica libre sí comete. |
| **Validez externa (Generalización más allá de PHP/Laravel)** | Ambos sustratos pertenecen al ecosistema PHP/Laravel y fueron desarrollados por el propio grupo/autor. | Ejecutar la experimentación longitudinal profunda en `USIM` y/o `GameCore`, e incluir en la etapa final un **experimento acotado de transferibilidad** compilando el *mismo* conjunto de módulos $G_I$ hacia un tercer stack estándar externo (p. ej., Python/FastAPI o TypeScript). |
| **Confusión con evaluación de DX en humanos** | El repositorio `USIM` incluye un kit de evaluación humana (`docs/evaluation/` con SUS y NASA-TLX). | Mantener ambas líneas estrictamente separadas: los experimentos de la tesis doctoral evalúan propiedades formales y evolución autónoma multi-agente, no usabilidad percibida por programadores PHP. |

---

## 3. Diseño del Experimento Longitudinal ($T$ Ciclos Evolutivos)

La frontera del conocimiento ya no se decide en generación *one-shot* ("un prompt $\to$ una app inicial"), sino en **evolución sostenida** a través de $t = 1, 2, \dots, T$ requerimientos de cambio sucesivos (p. ej., $T = 12$ a $15$ mutaciones por caso de estudio, incluyendo nuevas reglas, cambios de permisos/estados, refactors relacionales y al menos 2 mutaciones deliberadamente contradictorias con invariantes previos).

```mermaid
flowchart TD
    B["Benchmark de Caso de Estudio: Secuencia de Cambios Evolutivos (Delta_1 ... Delta_T)"]

    subgraph CondicionA["Baseline 1: Agentes Code-Centric (Vibe / Direct Code Editing)"]
        A1["Prompt de cambio en lenguaje natural + Contexto técnico del runtime"]
        A2["Agentes editan directamente código fuente y sus propios tests"]
        A1 --> A2
    end

    subgraph CondicionB["Baseline 2: Spec-Driven Textual (Estilo Markdown SDD: Kiro / Spec Kit)"]
        M1["Actualización de especificación Markdown semi-estructurada"]
        M2["Agentes sincronizan código fuente y tests desde el Markdown"]
        M1 --> M2
    end

    subgraph CondicionC["Tratamiento: Metamodelo Neuro-Simbólico (G_I) Unidireccional"]
        T1["Mutación formal Delta_t sobre G_I + Chequeo simbólico de conflictos"]
        T2["Agente Sintetizador regenera módulos en el radio de impacto (Código Efímero)"]
        T3["Agente de Oráculos Independiente deriva tests desde G_I (sin ver el código)"]
        T1 --> T2
        T1 --> T3
    end

    O["Evaluación Objetiva Externa en cada paso t = 1..T: H_arch(t), D_drift(t), R_inv(t), kappa_spec(t), C_conv(t)"]

    B --> CondicionA --> O
    B --> CondicionB --> O
    B --> CondicionC --> O
```

### Controles de Rigor Científico
- **Paridad de modelo y presupuesto:** Todas las condiciones utilizan exactamente el mismo LLM base, temperatura y límite máximo de iteraciones/tokens por ciclo $t$.
- **Oráculo maestro oculto (*Held-out Golden Suite*):** Además de los tests internos que cada condición utilice para iterar, un conjunto externo inmutable de propiedades e invariantes evalúa de forma ciega el artefacto resultante al cierre de cada paso $t$ para medir $R_{\text{inv}}(t)$ y $D_{\text{drift}}(t)$ sin sesgo.
- **Experimento de ablación adicional para `RQ1`:** Comparar en `GameCore` (o un micro-runtime equivalente) la síntesis hacia `State Components` nativos frente a síntesis sin soporte nativo de estados en el sustrato, aislando cuantitativamente cuánto aporta la primitiva de estado modulador a la reducción de entropía.

---

## 4. Hoja de Ruta Sugerida por Etapas Doctorales

1. **Fase 1 — Revisión Sistemática y Posicionamiento (Meses 1–6):**
   Ejecutar las búsquedas definidas en [`01_ANTEPROYECTO_Y_ESTADO_DEL_ARTE.md`](./01_ANTEPROYECTO_Y_ESTADO_DEL_ARTE.md) (literatura indexada + preprints `arXiv` + herramientas SDD industriales) y publicar un primer artículo de revisión/posicionamiento caracterizando formalmente el problema de `spec-decay` y entropía multi-turno.
2. **Fase 2 — Formalización del Metamodelo $G_I$ y Verificador Pre-Síntesis (Meses 7–15):**
   Cerrar la gramática y semántica de $G_I$ ([`02_METAMODELO_INTENCIONES_Y_EJEMPLO.md`](./02_METAMODELO_INTENCIONES_Y_EJEMPLO.md)) e integrarle validación simbólica ligera (p. ej., traducción automática de pre/postcondiciones e invariantes a SMT/Z3 o Alloy) para responder `RQ1`. Opcionalmente montar el inspector visual ligero sobre `USIM`.
3. **Fase 3 — Compilador Multi-Agente Unidireccional y Oráculos Desacoplados (Meses 16–24):**
   Implementar el pipeline de síntesis unidireccional y el generador aislado de oráculos sobre `USIM` (sistemas de información) y `GameCore` con `gameScenario` (simulaciones discretas/juegos), respondiendo `RQ2` y `RQ3` en benchmarks longitudinales de $T$ pasos.
4. **Fase 4 — Estudio de Transferibilidad Externa y Escritura de Tesis (Meses 25–36):**
   Replicar un subconjunto del benchmark compilando el mismo $G_I$ hacia un stack externo convencional (Python/TypeScript) para sellar la validez externa y consolidar la memoria doctoral.
