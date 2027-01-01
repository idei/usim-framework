# Documentación de Exploración Doctoral: Ingeniería de Software Dirigida por Intenciones

Este directorio reúne la propuesta conceptual, formal, bibliográfica y experimental para una tesis doctoral en la intersección de **Ciencias de la Computación, Ingeniería de Software Automatizada, Inteligencia Artificial y Modelos Generativos**.

## Tesis Central

> *Los paradigmas tradicionales de ingeniería de software (lenguajes imperativos/orientados a objetos, modelado UML pasivo y procesos centrados en la edición manual de código) resultan estructuralmente subóptimos cuando sistemas multi-agente basados en modelos generativos asumen la construcción y evolución del software. Sin embargo, la ausencia de estructuras formales ("vibe coding" o especificaciones puramente textuales) induce entropía arquitectónica, degradación de especificaciones (`spec-decay`), inconsistencia regresiva y pérdida de verificabilidad. Esta investigación propone un **metamodelo neuro-simbólico de intenciones** como artefacto primario único y un esquema de **compilación estrictamente unidireccional** (el código fuente como artefacto derivado efímero), permitiendo la evolución continua y verificable de sistemas interactivos dirigidos por estado.*

---

## Decisiones Estratégicas de Diseño Doctoral

1. **Foco primario de contribución (Lenguajes / Métodos Formales Ligeros para IA):**
   La contribución científica central reside en el **metamodelo neuro-simbólico de intenciones ($G_I$)** —su sintaxis abstracta, semántica de composición de estados/alcances y verificación de invariantes pre-síntesis—, utilizando la arquitectura multi-agente como mecanismo operativo de compilación y verificación desacoplada.
2. **Compilación estrictamente unidireccional (*Code-as-Binary*):**
   Ningún humano edita el código fuente generado. Toda creación, mantenimiento y evolución ocurre exclusivamente como transformaciones formales $\Delta_t: G_I^{(t)} \to G_I^{(t+1)}$ sobre el espacio de intenciones, evitando el problema clásico e irresoluble del *round-trip engineering*.
3. **Dominio formal acotado y unificado:**
   **Sistemas interactivos discretos dirigidos por estado y eventos** (*Stateful Event-Driven Interactive Systems*), abarcando tanto **sistemas de información centrados en datos** como **lógica, reglas, economía y simulaciones discretas de videojuegos autoritativos** (excluyendo explícitamente generación de *assets* multimedia, *shaders* y física continua en tiempo real).

---

## Índice de Documentos

| Documento | Propósito Principal | Destinatario Recomendado |
| :--- | :--- | :--- |
| [`01_ANTEPROYECTO_Y_ESTADO_DEL_ARTE.md`](./01_ANTEPROYECTO_Y_ESTADO_DEL_ARTE.md) | Objetivos (General y Específicos) a nivel abstracto, puente teórico con Teoría de la Información y Gemelos Digitales, barrido de frontera (preprints `arXiv` e industria IA 2025–2026), preguntas de investigación (`RQ1`–`RQ3`), métricas matemáticas de entropía y cadenas de búsqueda bibliográfica. | **Director de Tesis** / Comisión de Doctorado / Revisión Sistemática (SLR) |
| [`02_METAMODELO_INTENCIONES_Y_EJEMPLO.md`](./02_METAMODELO_INTENCIONES_Y_EJEMPLO.md) | Fundamentación ontológica (estados nativos que modulan capacidades y persistencia por alcance), formalización matemática del Grafo de Intenciones ($G_I$) y dos ejemplos concretos en miniatura (contraste con el caso `Counter` y caso completo de custodia/adjudicación con detección temprana de conflictos). | **Director de Tesis** / Diseño técnico del formalismo |
| [`03_ESTRATEGIA_EXPERIMENTAL_USIM_GAMECORE.md`](./03_ESTRATEGIA_EXPERIMENTAL_USIM_GAMECORE.md) | Evaluación crítica y honesta del rol experimental de **USIM** y **GameCore**: ventajas reales como oráculos deterministas, cicatrices imperativas detectadas, amenazas a la validez científica y protocolo experimental longitudinal en $T$ ciclos evolutivos. | **Doctorando** / Diseño metodológico de experimentos |

---

## Síntesis Rápida para Conversar con el Director de Tesis

Dado un perfil de dirección con formación en **Ingeniería en Telecomunicaciones, Computación de Alto Rendimiento (HPC) y Gemelos Digitales**, la propuesta conecta directamente con tres marcos formales rigurosos:

1. **Teoría de la Información (Canal Estocástico Ruidoso):** La traducción iterativa `Intención -> Agente LLM -> Código` opera como un canal ruidoso; editar código en múltiples turnos realimenta el ruido sin corrección. El núcleo simbólico del metamodelo (estados discretos, pre/postcondiciones e invariantes) actúa como un **código corrector de errores con decodificación restringida**.
2. **Gemelos Digitales Normativos (*Normative Digital Twins*):** En el esquema unidireccional estricto, el grafo de intenciones $G_I$ no es documentación pasiva (como UML tradicional), sino el **modelo vivo normativo** donde se simulan y verifican conflictos de estado *antes* de proyectar el artefacto ejecutable.
3. **Brecha verificada en la frontera 2025–2026:** Se ubica exactamente en el vacío entre las herramientas industriales basadas en especificaciones Markdown informales (AWS Kiro, GitHub Spec Kit, Tessl —que sufren *spec-decay* severo según el estudio empírico `SpecMine`, `arXiv:2608.25202`) y los verificadores formales pesados orientados a criptografía/sistemas (DeepMind `AlphaProof Code`, Anthropic/Rocq).
