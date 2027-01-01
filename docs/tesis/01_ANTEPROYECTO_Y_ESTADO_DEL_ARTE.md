# Anteproyecto Doctoral: Metamodelo Neuro-Simbólico de Intenciones para la Síntesis y Evolución Unidireccional de Sistemas Interactivos

> **Nota de encuadre:** La **Sección 1** formula los objetivos a un nivel deliberadamente abstracto y agnóstico de tecnologías concretas, adecuado para enmarcar el plan de tesis y guiar la búsqueda sistemática de literatura. Las **Secciones 2 a 6** detallan el puente teórico interdisciplinar, el barrido de publicaciones recientes (preprints `arXiv` y grandes tecnológicas, 2025–2026), las preguntas de investigación, las métricas cuantitativas de entropía y las cadenas de búsqueda bibliográfica.

---

## 1. Objetivos del Anteproyecto (Nivel Abstracto)

### Objetivo General
Formular, formalizar y validar un **metamodelo neuro-simbólico de representación de intenciones** como artefacto primario único del ciclo de vida del software, que permita la síntesis y evolución **estrictamente unidireccional** de sistemas interactivos dirigidos por estado mediante arquitecturas multi-agente generativas, acotando la entropía estructural y preservando invariantes formales y verificabilidad a lo largo de cambios sucesivos.

### Objetivos Específicos

1. **Delimitar la brecha teórico-empírica en la frontera del conocimiento:** Analizar críticamente la literatura científica reciente, preprints e iniciativas tecnológicas industriales sobre desarrollo dirigido por especificaciones, síntesis neuro-simbólica y generación agéntica, identificando las causas formales y empíricas de la degradación de especificaciones (*spec-decay*), la deriva semántica y la erosión arquitectónica en procesos evolutivos.
2. **Formular un metamodelo componible de intenciones:** Definir la sintaxis abstracta, la semántica operacional y las reglas de composición de un formalismo híbrido capaz de representar jerarquías de alcance, entidades moduladas por estados discretos, transiciones guardadas, invariantes duros y directivas semánticas abiertas para sistemas interactivos (tanto sistemas de información centrados en datos como simulaciones discretas y mecánicas de videojuegos).
3. **Establecer operadores formales de evolución y detección temprana de conflictos:** Desarrollar mecanismos de análisis simbólico sobre el espacio de intenciones que permitan verificar la consistencia interna de nuevas modificaciones, detectar violaciones de invariantes y delimitar el radio de impacto antes de invocar la síntesis de código ejecutable.
4. **Diseñar un esquema de compilación unidireccional multi-agente con oráculos independientes:** Construir un modelo operativo donde agentes generativos sinteticen artefactos ejecutables efímeros a partir de mutaciones en las intenciones, mientras agentes verificadores desacoplados deriven y ejecuten oráculos de cumplimiento exclusivamente desde el núcleo simbólico del metamodelo.
5. **Cuantificar experimentalmente el control de entropía y la generalización inter-dominio:** Evaluar longitudinalmente el metamodelo mediante métricas formales de entropía arquitectónica, deriva intención-ejecutable y preservación de invariantes a través de múltiples ciclos evolutivos sobre sustratos ejecutables controlados.

---

## 2. Puente Conceptual: Teoría de la Información, Simulación Discreta y Gemelos Digitales

Para fundamentar rigurosamente el problema fuera de discusiones meramente idiomáticas de lenguajes de programación, el modelo propuesto se apoya en tres pilares matemáticos:

1. **Codificación de Canal sobre Procesos Generativos Ruidosos (Shannon):**
   Un agente basado en modelos de lenguaje traduciendo requisitos en código fuente actúa formalmente como un **canal estocástico ruidoso**. Cuando la evolución del software se realiza iterativamente sobre el código ($C_0 \to C_1 \to \dots \to C_T$), el ruido estructural (acoplamiento accidental, código muerto, banderas de estado inconsistentes) se realimenta en el contexto del modelo en cada ciclo, provocando divergencia entrópica. El metamodelo neuro-simbólico introduce **redundancia formal estructurada** (estados discretos explícitos, pre/postcondiciones $\Phi$ e invariantes constitucionales $\mathcal{I}_{\text{inv}}$) que actúa como un mecanismo de decodificación restringida y rechazo de secuencias inválidas.
2. **El Grafo de Intenciones como Gemelo Normativo (*Normative Digital Twin*):**
   En la ingeniería de software tradicional (UML, MDA), los modelos fracasan durante el mantenimiento porque la edición manual del código rompe la sincronización con el modelo. Al imponer **unidireccionalidad estricta** (el código como binario efímero de solo lectura), el Grafo de Intenciones $G_I$ pasa a operar como un **gemelo normativo vivo**: toda transición evolutiva se simula, valida contra leyes de conservación/seguridad y acota en $G_I$ antes de proyectar su materialización ejecutable.
3. **Abstracción Unificada de Sistemas Interactivos Basados en Estado:**
   Tanto las aplicaciones empresariales interactivas como los videojuegos autoritativos basados en reglas (excluyendo *shaders*, *assets* artísticos y física continua sub-milisegundo) son instancias de **Sistemas Reactivos de Transición de Estados con Persistencia por Alcance**: entidades tipadas que transitan por estados discretos, donde cada estado habilita o inhibe capacidades operativas ante eventos externos y proyecta vistas observables hacia clientes agnósticos.

---

## 3. Barrido de Frontera (2025–2026): Preprints (`arXiv`) e Industria IA

Dada la velocidad de transformación del área, el análisis preliminar abarca preprints recientes de `arXiv` (`cs.SE`, `cs.PL`, `cs.AI`, `cs.MA`) y desarrollos de laboratorios líderes en IA entre 2025 y finales de 2026.

### 3.1 Literatura Científica y Preprints Recientes

| Referencia / Filiación | Identificador | Hallazgo Científico Clave | Implicación Directa para la Tesis |
| :--- | :--- | :--- | :--- |
| **Lahiri (Microsoft Research, mar. 2026)** — *Intent Formalization: A Grand Challenge for Reliable Coding in the Age of AI Agents* | `arXiv:2603.17150` | Define el **"intent gap"**: el código generado por IA es *plausible por construcción, pero no correcto por construcción*. Señala la falla crítica actual: cuando un agente genera código y tests unitarios simultáneamente, **controla su propio oráculo** y valida sus propios malentendidos. | Fundamenta directamente el problema doctoral y justifica **RQ3** (derivación independiente de oráculos desde el metamodelo sin acceso al código sintetizado). |
| **Agarwal, Singhal, Macvean, Vasilescu & Breaux (CMU & Google, ago. 2026)** — *Spec-Driven Development as Prescribed and as Practiced* (`SpecMine`) | `arXiv:2608.25202` | Estudia **470,795 archivos de especificación en 73,030 repositorios de GitHub**. Demuestra empíricamente que las especificaciones en Markdown sufren **`spec-decay`** (degradación), mezclan intención con detalles de implementación y se abandonan tras la creación inicial, fracasando en la evolución continua. | **Evidencia empírica de la brecha central:** explica por qué el *Spec-Driven Development* textual actual no basta y por qué se requiere un **metamodelo formalizable** con compilación unidireccional. |
| **Zhu, Tsantalis & Rigby (Concordia Univ., ASE '26 / may. 2026)** — *AI-Generated Smells: An Analysis of Code and Architecture in LLM and Agent-Driven Development* | `arXiv:2605.02741` | Identifica la *Volume-Quality Inverse Law* y la degradación multi-turno: modelos más potentes tienden a producir código inflado y altamente acoplado (*God Components*, dependencias cíclicas), y las iteraciones sucesivas de prompting degradan sistemáticamente la arquitectura. | Respalda empíricamente la premisa del anteproyecto: la evolución iterativa centrada en código mediante agentes induce entropía estructural creciente. |
| **Sharma (Univ. of Washington, mar. 2026)** — *ContextCov: Deriving and Enforcing Executable Constraints from Agent Instruction Files* | `arXiv:2603.00822` | Documenta el fenómeno de *Context Drift* (los agentes violan directivas en `AGENTS.md` a medida que crece el historial/repositorio) y demuestra la necesidad de compilar intenciones pasivas en restricciones ejecutables (consultas AST y validadores dinámicos). | Antecedente directo para compilar invariantes del metamodelo hacia verificadores estáticos y dinámicos automáticos. |
| **Zhu, Fang et al. (dic. 2026)** — *Software Engineering 3.0: A Specification-Driven Agentic Engineering Paradigm* *(y Alenezi, jul. 2026)* | `arXiv:2612.25996` / `arXiv:2607.16680` | Estructuran el paradigma "SE 3.0" en tres pilares (*Spec Engineering*, *Harness Engineering*, *Quality Engineering*) y reportan reducciones del 73% en defectos de seguridad bajo restricciones formales constitucionales. | Marco taxonómico actualizado para situar la contribución dentro de *Spec Engineering* + *Harness Engineering*. |
| **Real-Time World Crafting (oct. 2025)** — *Generating Structured Game Behaviors from Natural Language with LLMs* | `arXiv:2510.16952` | Evita que el LLM genere scripts libres propensos a errores traduciendo lenguaje natural a un **DSL restringido** que configura dinámicamente una arquitectura **ECS (*Entity-Component-System*)**. | Antecedente clave en videojuegos que valida la superioridad de compilar hacia estructuras restringidas de entidades/componentes frente a código imperativo libre. |
| **Zhang et al. (jul. 2025)** — *Think Like an Engineer: Neuro-Symbolic Collaboration Agent for Requirements Elicitation (RequireCEG)* | Preprint `arXiv` (2025) | Combina árboles jerárquicos de características con **Grafos Causa-Efecto (CEG)** simbólicos para verificar consistencia causal entre precondiciones y acciones antes de generar código. | Antecedente neuro-simbólico relevante, aunque restringido a la fase de elicitación inicial sin abordar evolución longitudinal unidireccional. |

### 3.2 Iniciativas de Grandes Tecnológicas e Industria IA (2025–2026)

- **AWS Kiro (`kiro.dev` / Amazon):** IDE agéntico estructurado en fases (`requirements.md` $\to$ `design.md` $\to$ `tasks.md`) con soporte de *property-based testing* y reglas de gobernanza. *Limitación:* Las especificaciones siguen siendo prosa Markdown acoplada a repositorios cuyo código fuente es editado tanto por humanos como por agentes, reintroduciendo *spec-code drift*.
- **GitHub Spec Kit (Microsoft / GitHub):** Toolkit open-source agnóstico de agente (`/specify`, `/clarify`, `/plan`, `/tasks`) basado en plantillas y una "constitución" textual del proyecto. *Limitación:* Carece de semántica formal componible y de verificación matemática de conflictos entre requisitos a lo largo del tiempo.
- **Tessl (Guy Podjarny — *"Spec-as-Source"*):** Propuesta industrial pionera en tratar el código como salida descartable (`// GENERATED FROM SPEC - DO NOT EDIT`) apoyada en registros MCP de especificaciones de librerías. *Limitación:* Sus especificaciones de aplicación ("vibe-specs") siguen siendo predominantemente textuales y verificadas solo a posteriori mediante tests, sin un metamodelo formal de estados, alcances e invariantes.
- **Google DeepMind (*AlphaProof Code*) y Anthropic + Theorem (Rocq / Lean):** Lograron en 2026 escalar la generación agéntica de pruebas formales verificadas por máquina sobre millones de líneas (protocolos criptográficos en Lean y binarios RISC-V en Rocq). *Limitación:* Requieren asistentes de demostración de teoremas de altísima complejidad, inviables para el ciclo evolutivo ágil de sistemas de información interactivos o videojuegos.

---

## 4. Formulación Precisa de la Brecha Científica

```mermaid
flowchart LR
    subgraph Informal["SDD Textual Industrial (AWS Kiro, Spec Kit, Tessl)"]
        A1["Especificaciones en Markdown / Prosa estructurada"]
        A2["Baja fricción inicial, pero sufre Spec-Decay y deriva en evolución (SpecMine, 2026)"]
        A1 --> A2
    end

    subgraph Gap["BRECHA DOCTORAL IDENTIFICADA"]
        G1["Metamodelo Neuro-Simbólico Ligero (Estados + Alcances + Invariantes)"]
        G2["Compilación Estrictamente Unidireccional con Oráculos Independientes"]
        G3["Acotación Demostrable de Entropía en Evolución Longitudinal (t = 1..T)"]
        G1 --> G2 --> G3
    end

    subgraph FormalPesado["Verificación Formal Pesada (AlphaProof Code, Rocq/Lean)"]
        F1["Teoremas de orden superior / Proof Assistants"]
        F2["Garantía matemática total, pero prohibitiva para sistemas interactivos y juegos"]
        F1 --> F2
    end

    Informal -. "Carece de semántica formal y control evolutivo" .-> Gap
    FormalPesado -. "Exceso de rigidez y costo de especificación" .-> Gap
```

**Síntesis de la brecha:**
> *No existe actualmente un metamodelo neuro-simbólico ligero y componible que eleve los estados del ciclo de vida, los alcances contextuales de persistencia y los invariantes de dominio a primitivas formales de primera clase para gobernar, bajo compilación estrictamente unidireccional y oráculos desacoplados, la evolución continua multi-agente de sistemas interactivos con cotas cuantificables de entropía estructural.*

---

## 5. Preguntas de Investigación (`RQ1`–`RQ3`) e Hipótesis

- **RQ1 (Diseño y Expresividad del Metamodelo — *Contribución Primaria*):**
  *¿Qué estructura formal mínima en un metamodelo neuro-simbólico basado en alcances jerárquicos, estados moduladores de capacidades e invariantes permite representar sistemas interactivos centrados en datos y lógicas de videojuegos, maximizando la detección de contradicciones en tiempo de especificación sin sacrificar la flexibilidad generativa en aspectos sub-especificados?*
  - **Hipótesis $H_1$:** Separar un núcleo simbólico verificable (esquemas con alcance, máquinas de estado que activan capacidades, pre/postcondiciones e invariantes) de una envoltura semántica pragmática reduce drásticamente las ambigüedades críticas respecto a especificaciones Markdown, manteniendo un esfuerzo de autoría significativamente inferior al de métodos formales exhaustivos.

- **RQ2 (Dinámica Longitudinal de la Entropía Estructural):**
  *¿Cómo evoluciona la entropía arquitectónica y la erosión estructural a lo largo de $T$ ciclos sucesivos de cambio de requisitos cuando el sistema evoluciona unidireccionalmente desde el metamodelo de intenciones frente a cuando los agentes modifican iterativamente el código fuente o especificaciones textuales?*
  - **Hipótesis $H_2$:** Mientras que la edición agéntica multi-turno sobre código exhibe un crecimiento superlineal de acoplamiento, código huérfano y violaciones arquitectónicas, la regeneración unidireccional acotada por el radio de impacto en el grafo de intenciones estabiliza asintóticamente la entropía estructural.

- **RQ3 (Independencia de Oráculos y Preservación de Invariantes):**
  *¿En qué medida la síntesis independiente de oráculos ejecutables a partir exclusivamente del núcleo simbólico del metamodelo previene la deriva intención-ejecutable (`intent-code drift`) y las regresiones silenciosas frente a esquemas donde el agente sintetizador co-genera sus propias pruebas?*
  - **Hipótesis $H_3$:** El aislamiento informacional entre el agente sintetizador de código y el agente generador de oráculos elimina el sesgo de auto-confirmación descrito por Lahiri (2026), incrementando significativamente la tasa de preservación de invariantes históricos ($R_{\text{inv}}(t)$).

---

## 6. Marco Cuantitativo de Métricas ($t = 1 \dots T$)

1. **Entropía Arquitectónica Estructural ($H_{\text{arch}}(t)$):**
   Dado el grafo estático de dependencias AST $G_C^{(t)} = (M, E_C^{(t)})$ con distribución de grado de acoplamiento $p(m) = \frac{\deg(m)}{\sum_{k \in M}\deg(k)}$ y conjunto de violaciones de reglas de capas/fronteras $E_{\text{viol}}^{(t)}$:
   $$H_{\text{arch}}(t) = -\frac{1}{\log_2 |M|} \sum_{m \in M} p(m) \log_2 p(m) + \lambda \cdot \frac{|E_{\text{viol}}^{(t)}|}{\max(1, |E_C^{(t)}|)}$$
   Se evalúa especialmente la tasa de degradación longitudinal $\frac{\Delta H_{\text{arch}}}{\Delta t}$.

2. **Deriva Intención–Ejecutable y Código Huérfano ($D_{\text{drift}}(t)$):**
   Combina la proporción de intenciones activas $V_I(t)$ cuyos oráculos fallan ($1 - \frac{|V_I^{\text{sat}}(t)|}{|V_I(t)|}$) con la fracción de unidades de código ejecutable sin trazabilidad hacia ninguna intención vigente ($U_C^{\text{untraced}}(t)$, midiendo *bloat* y residuos evolutivos):
   $$D_{\text{drift}}(t) = \alpha \left( 1 - \frac{|V_I^{\text{sat}}(t)|}{|V_I(t)|} \right) + (1 - \alpha) \frac{|U_C^{\text{untraced}}(t)|}{|C_{\text{total}}(t)|}, \quad \alpha \in (0,1)$$

3. **Tasa de Preservación Longitudinal de Invariantes ($R_{\text{inv}}(t)$):**
   Fracción del conjunto acumulado de invariantes vigentes $\mathcal{I}_{\text{active}}(t) = \left(\bigcup_{k=1}^{t} \mathcal{I}_{\text{inv}}^{(k)}\right) \setminus \mathcal{I}_{\text{revoked}}(t)$ satisfechos tras aplicar la transición evolutiva $\Delta_t$:
   $$R_{\text{inv}}(t) = \frac{|\{ \iota \in \mathcal{I}_{\text{active}}(t) \mid \text{sat}(\iota, \text{System}_t) = \text{true} \}|}{|\mathcal{I}_{\text{active}}(t)|}$$

4. **Tasa de Detección Pre-Síntesis ($\kappa_{\text{spec}}(t)$) y Costo de Convergencia ($C_{\text{conv}}(t)$):**
   - $\kappa_{\text{spec}}(t)$: Fracción de mutaciones contradictorias con invariantes previos que son interceptadas simbólicamente en $G_I$ **antes** de ejecutar síntesis de código.
   - $C_{\text{conv}}(t)$: Iteraciones del bucle `(Sintetizador ↔ Verificador)` y consumo de tokens requeridos para converger a $R_{\text{inv}}(t) = 1$ y cero errores estáticos.

---

## 7. Protocolo Inicial de Búsqueda Bibliográfica

### 7.1 Cadenas Booleanas para Bases Indexadas (Scopus / IEEE Xplore / ACM DL)

```text
# Query 1: Especificaciones / Intenciones + Sistemas Agénticos y Evolución
("intent-driven" OR "intent-based" OR "intent formalization" OR "spec-driven" OR "specification-driven" OR "goal-oriented")
AND ("large language model*" OR "coding agent*" OR "multi-agent" OR "agentic")
AND ("software evolution" OR "program synthesis" OR "code generation" OR "software maintenance")

# Query 2: Entropía, Erosión Arquitectónica y Deriva en Código Generado por IA
("software entropy" OR "architectural erosion" OR "architectural smell*" OR "spec-decay" OR "code drift" OR "technical debt")
AND ("LLM*" OR "AI-generated code" OR "autonomous agent*" OR "iterative prompting")

# Query 3: Enfoques Neuro-Simbólicos, Contratos e Invariantes en Sistemas Interactivos y Juegos
("neuro-symbolic" OR "neurosymbolic" OR "formal contract*" OR "design by contract" OR "state machine*" OR "entity-component-system")
AND ("large language model*" OR "generative AI")
AND ("verification" OR "invariant*" OR "oracle*" OR "game*" OR "interactive system*")
```

### 7.2 Fuentes de Literatura Gris y Preprints de Monitoreo Continuo
- **Repositorios de Preprints:** `arXiv` (`cs.SE`, `cs.PL`, `cs.AI`, `cs.MA`).
- **Laboratorios Industriales:** *Microsoft Research (RiSE)*, *Anthropic Research & Engineering*, *Google DeepMind*, *AWS Kiro Engineering*, *GitHub Next*, y análisis empíricos de *Thoughtworks Technology Radar* sobre *Spec-Driven Development*.
