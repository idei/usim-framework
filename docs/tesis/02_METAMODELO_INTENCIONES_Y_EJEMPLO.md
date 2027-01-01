# Formalismo Candidato: Metamodelo Neuro-Simbólico de Intenciones ($G_I$) y Ejemplos en Miniatura

Este documento aterriza la estructura formal candidata del **Grafo Híbrido Neuro-Simbólico de Intenciones ($G_I$)** y demuestra su funcionamiento mediante dos ejemplos concretos:
1. **Un micro-contraste directo** sobre el caso `Counter` de `GameCore`, evidenciando las "cicatrices imperativas" que desaparecen bajo compilación unidireccional.
2. **Un módulo completo en miniatura** de adjudicación autoritativa con custodia (*escrow*), máquinas de estado que modulan capacidades, invariantes de conservación y detección formal de conflictos evolutivos antes de tocar código fuente.

---

## 1. Fundamentación Ontológica: Por qué el Código OO Tradicional Induce Entropía en Agentes

El análisis comparado de sistemas interactivos y motores de simulación/videojuegos revela dos deficiencias estructurales en los lenguajes orientados a objetos convencionales cuando son mantenidos por modelos generativos:

1. **Estado implícito disperso (*Implicit State Soup*):**
   Conceptualmente, toda entidad que modela un proceso real o simulado existe en cada instante en un **estado discreto** que determina qué comportamientos son válidos. En programación tradicional, ese ciclo de vida no es nativo: se fragmenta en banderas booleanas sueltas (`isActive`, `isLocked`, `isSettled`) e instrucciones `if/else` dispersas en múltiples archivos. Tras varias rondas de modificación, los agentes olvidan sincronizar guardias condicionales y habilitan transiciones ilegales.
2. **Fontanería manual de alcance, persistencia y sincronización de vistas (*Scope & View Plumbing*):**
   Incluso en frameworks modulares, una fracción alta del código escrito manualmente consiste en resolver a qué ámbito pertenece un dato (`global`, `instancia/partida`, `grupo/equipo`, `actor/jugador`), buscar referencias cruzadas por cadenas mágicas e invalidar vistas manualmente.

### Cómo se manifiesta esta fricción en código real (Micro-contraste con `Counter` en GameCore)

En la documentación de `GameCore`, una funcionalidad elemental —un contador entero acotado entre `min` y `max` con botones de incremento/decremento— requiere en PHP imperativo código como el siguiente:

```php
private function updateLabel(): void
{
    $numberLabelGO = $this->findGameObject('number');
    $label = $numberLabelGO->getComponent('label');
    $label->updateQuietly(['text' => $this->value]);
    $numberLabelGO->updateView();
}
```

Aunque el diseño general del framework sea limpio, un agente LLM que evolucione directamente decenas de componentes similares enfrenta tres puntos frágiles de entropía:
- **Acoplamiento topológico oculto por strings:** `findGameObject('number')` y `getComponent('label')` se rompen en tiempo de ejecución si otro agente refactoriza la jerarquía visual del `Prefab`.
- **Efectos colaterales del ORM:** el agente debe recordar usar `updateQuietly` / `incrementQuietly` en lugar de `save()` para no disparar cascadas de eventos internos.
- **Sincronización manual de vista:** olvidar `$numberLabelGO->updateView()` desincroniza silenciosamente el estado persistido en base de datos respecto a la vista JSON enviada al cliente.

En el **Metamodelo de Intenciones**, toda esa fontanería desaparece del artefacto primario: se declara únicamente el estado acotado (`value: Int [0..100]`), las dos transiciones y la proyección declarativa `text <- value`, delegando al compilador unidireccional la emisión determinista del código del sustrato.

---

## 2. Estructura Formal del Metamodelo ($G_I$)

El sistema en la revisión evolutiva $t$ se define como un grafo dirigido y tipado $G_I^{(t)} = (V_I^{(t)}, E_I^{(t)})$ cuyas primitivas separan estrictamente **invariancia simbólica** y **flexibilidad semántica**:

```mermaid
flowchart TD
    subgraph Metamodelo["Artefacto Primario Único: Grafo de Intenciones (G_I)"]
        S1["1. Jerarquía de Alcances (K): Global > Instancia > Grupo > Actor"]
        S2["2. Esquemas y FSM Moduladora (E, Q): Estados activan/desactivan Capacidades"]
        S3["3. Transiciones Guardadas (T): Precondiciones, Postcondiciones y Eventos con Alcance"]
        S4["4. Invariantes Constitucionales (I_inv): Leyes globales inviolables"]
        S5["5. Envoltura Semántica Blanda (S_sem): Directivas pragmáticas abiertas para el LLM"]
        S1 --> S2 --> S3 --> S4
        S3 --- S5
    end

    subgraph VerificacionPre["Verificación Simbólica Pre-Síntesis"]
        V1["Chequeo de Consistencia y Conflictos en G_I (SMT / Model Checking Ligero)"]
    end

    subgraph Compilacion["Compilación Unidireccional Desacoplada (Sin edición humana de código)"]
        C1["Agente Sintetizador -> Código Efímero (Target USIM / Target GameCore / Otro)"]
        C2["Agente de Oráculos -> Suite Ejecutable Independiente (Sin leer código generado)"]
        C3["Ejecución Determinista de Oráculos + Medición AST de Entropía"]
        C1 --> C3
        C2 --> C3
    end

    Metamodelo ==> V1 ==> Compilacion
```

Cada nodo de capacidad o entidad modulada en $V_I^{(t)}$ se expresa formalmente mediante la tupla:

$$v = \langle \text{id}, \kappa, Q, \text{Act}_Q, \Sigma, \Phi_{\text{pre}}, \Phi_{\text{post}}, \mathcal{I}_{\text{inv}}, \mathcal{S}_{\text{sem}} \rangle$$

- $\kappa \in \mathcal{K}$: **Alcance contextual** con semántica de persistencia e inyección implícita 1:1 (`global`, `instance`, `group`, `actor`, `ephemeral`).
- $Q$ y $\text{Act}_Q: Q \to 2^{\mathcal{T}}$: **Conjunto finito de estados** y función estructural que determina qué capacidades/componentes están activos en cada estado $q \in Q$.
- $\Sigma$: **Firma tipada** de entradas, entidades leídas/mutadas y eventos emitidos.
- $\Phi_{\text{pre}}, \Phi_{\text{post}}$: **Contratos formales** verificables antes y después de la transición.
- $\mathcal{I}_{\text{inv}}$: **Invariantes constitucionales** que deben cumplirse en todo estado alcanzable y a lo largo de toda evolución futura $t' > t$ (salvo revocación explícita auditada).
- $\mathcal{S}_{\text{sem}}$: **Directivas semánticas abiertas** en lenguaje natural estructurado donde los agentes generativos resuelven ergonomía visual, composición de layout y retroalimentación al usuario sin comprometer la correctitud formal.

---

## 3. Ejemplo Completo en Miniatura: Adjudicación Autoritativa con Custodia (*Escrow*)

Este módulo modela un mecanismo clásico presente tanto en **sistemas de información** (reserva/licitación de cupos o presupuesto entre unidades organizativas) como en **videojuegos multijugador por equipos o simulaciones** (puja táctica de recursos energéticos por un nodo estratégico durante una ventana activa de la partida).

### 3.1 Especificación en el DSL Candidato del Metamodelo

```yaml
intent_module: authoritative_resource_allocation
version: 1.0.0

# =====================================================================
# A. NÚCLEO SIMBÓLICO DURO (Determinista, Componible y Verificable)
# =====================================================================
scopes:
  hierarchy: [global, instance, group, actor]
  # Mapeo conceptual:
  # - instance : Proceso/Expediente (SI) | Partida / Match (Simulación / Juego)
  # - group    : Unidad Organizativa (SI) | Equipo / Facción (Simulación / Juego)
  # - actor    : Usuario Operador (SI)    | Jugador (Simulación / Juego)

state_schemas:
  GroupWallet:
    scope: group # Persistencia 1:1 por grupo e inyección contextual automática
    fields:
      available_balance: Int { min: 0 }
      locked_escrow:     Int { min: 0 }

  AllocationNode:
    scope: instance
    fields:
      current_leader: Optional<Ref<group>>
      highest_stake:  Int { min: 0, default: 0 }

    # Máquina de estados de primera clase: modula estructuralmente qué capacidades existen
    lifecycle_fsm:
      initial: Idle
      states:
        Idle:
          active_capabilities: [OpenWindow]
        ActiveWindow:
          active_capabilities: [PlaceCommitment, CloseAndSettle, CancelNode]
        LockedSettlement:
          active_capabilities: [] # Bloqueo estructural total durante liquidación
        Archived:
          active_capabilities: [InspectAudit]

capabilities:
  PlaceCommitment:
    actor_scope: actor (member_of: group)
    requires_state: AllocationNode.ActiveWindow
    inputs:
      amount: Int { min: 1 }

    preconditions:
      - "group.GroupWallet.available_balance >= inputs.amount"
      - "inputs.amount > instance.AllocationNode.highest_stake"
      - "instance.AllocationNode.current_leader != group.id"

    postconditions:
      - "group.GroupWallet.available_balance' == group.GroupWallet.available_balance - inputs.amount"
      - "group.GroupWallet.locked_escrow' == group.GroupWallet.locked_escrow + inputs.amount"
      - "if prev_leader != null: prev_leader.GroupWallet.available_balance' == prev_leader.GroupWallet.available_balance + prev_stake"
      - "if prev_leader != null: prev_leader.GroupWallet.locked_escrow' == prev_leader.GroupWallet.locked_escrow - prev_stake"
      - "instance.AllocationNode.highest_stake' == inputs.amount"
      - "instance.AllocationNode.current_leader' == group.id"
      - "emits ScopedEvent(CommitmentUpdated, scope: instance)"

constitutional_invariants:
  INV_CONSERVATION:
    scope: instance
    formula: "sum(g in groups: g.available_balance + g.locked_escrow) + settled_total == INITIAL_INSTANCE_POOL"
    rationale: "Conservación estricta: ninguna transición ni colisión concurrente crea o destruye recursos."

  INV_STATE_CAPABILITY_ISOLATION:
    scope: instance
    formula: "AllocationNode.state != ActiveWindow => forbidden(PlaceCommitment)"
    rationale: "Aislamiento estructural: una capacidad inactiva en el estado actual jamás muta datos."

  INV_NO_SELF_OUTBID:
    scope: group
    formula: "not exists transition PlaceCommitment where prev_leader == group.id"

# =====================================================================
# B. ENVOLTURA SEMÁNTICA BLANDA (Libertad Generativa Controlada para LLMs)
# =====================================================================
semantic_directives:
  interaction_projection: >
    Mostrar en tiempo real a todos los actores de la instancia quién lidera la adjudicación,
    el umbral mínimo para superarlo y el desglose claro entre saldo disponible y saldo en custodia.
  ergonomics_and_safety: >
    Inhabilitar visualmente la acción cuando el nodo salga de ActiveWindow o el saldo no alcance,
    y solicitar confirmación explícita si el compromiso supera el 50% del saldo disponible del grupo.
  concurrency_feedback: >
    Si dos grupos envían ofertas casi simultáneas y una es rechazada por cambio de umbral,
    informar al actor sin cerrar ni reiniciar su contexto visual, actualizando el nuevo monto requerido.
```

```mermaid
stateDiagram-v2
    [*] --> Idle
    Idle --> ActiveWindow : "OpenWindow"
    ActiveWindow --> ActiveWindow : "PlaceCommitment (libera custodia del líder previo)"
    ActiveWindow --> LockedSettlement : "CloseAndSettle"
    ActiveWindow --> Archived : "CancelNode (reintegra custodia activa)"
    LockedSettlement --> Archived : "FinalizeLedger (registra en alcance Global)"
```

---

## 4. Materialización Unidireccional hacia Distintos Sustratos Ejecutables

Dado que el código destino jamás se edita manualmente:

1. **Si el compilador apunta a `USIM` (Sistema de Información Interactivo):**
   - Genera DTOs `readonly`, `Service` transaccional por `Unit`, validaciones en `UIRequest`, un `.layout.yaml` declarativo guiado por `semantic_directives` (con tarjetas de saldo/custodia, `ConfirmDialog` para montos $> 50\%$ y `toast` ante carrera concurrente) y sincronización mediante `UsimEvent('commitment_updated')`.
2. **Si el compilador apunta a `GameCore` (Videojuego por Turnos / Simulación Discreta):**
   - Genera el `Prefab` jerárquico del nodo en la partida, modela cada estado de `lifecycle_fsm` mediante `State Components` nativos (`ActiveWindowStateComponent` con `onEnter`/`onExit` que el `GameObject` habilita/deshabilita automáticamente), persiste `GroupWallet` como servicio/componente asociado al equipo y gestiona automáticamente las actualizaciones de vista JSON (`updateView()`) sin riesgo de olvido humano o alucinación en refactors posteriores.
3. **Derivación Independiente del Oráculo ($\Pi_{\Omega}(G_I)$):**
   - Un agente verificador aislado lee **únicamente** el bloque `A. NÚCLEO SIMBÓLICO DURO` y sintetiza pruebas deterministas (p. ej., secuencias aleatorias de 50 eventos válidos, inválidos y fuera de estado comprobando `INV_CONSERVATION` e `INV_STATE_CAPABILITY_ISOLATION` tras cada evento).

---

## 5. Cómo Frena la Entropía ante una Evolución Contradictoria ($\Delta_5$)

Supongamos que en la quinta iteración evolutiva ($t = 5$) se introduce el siguiente cambio de requisitos:

> **Mutación solicitada ($\Delta_5$):** *"Agregar en `ActiveWindow` la capacidad `WithdrawWithCompensation` para que el líder actual pueda retirar su compromiso recuperando su custodia más una bonificación del 5% por liquidez."*

- **Fallo en flujos centrados en código o Markdown SDD:** El agente modifica el código sumando `1.05 * stake` al saldo disponible del grupo y genera un test unitario que comprueba que efectivamente recibió `1.05 * stake` (el agente controla su propio oráculo). Se introduce en producción una vulnerabilidad crítica de creación infinita de recursos.
- **Intercepción pre-síntesis en el Metamodelo ($G_I$):** Antes de sintetizar una sola línea de código ejecutable, el verificador simbólico comprueba $\Phi_{\text{post}}(\text{WithdrawWithCompensation})$ contra `INV_CONSERVATION`:
  $$\sum_{g} (\text{available}_g' + \text{escrow}_g') + \text{settled}' = \text{INITIAL\_INSTANCE\_POOL} + 0.05 \cdot \text{stake} \neq \text{INITIAL\_INSTANCE\_POOL}$$
  La transacción evolutiva $\Delta_5$ es **rechazada formalmente en el espacio de intenciones** con un contraejemplo matemático exacto, obligando a explicitar de qué fondo finito proviene ese $5\%$ o si se trata de una penalización ($-5\%$) antes de permitir la recompilación.
