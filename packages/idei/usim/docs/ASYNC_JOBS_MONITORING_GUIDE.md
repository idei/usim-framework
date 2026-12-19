# ⚙️ Monitoreo de Jobs Asíncronos (`v3.9.0+`) — Guía y Getting Started

USIM estandariza de extremo a extremo la ejecución y el monitoreo visual de **tareas pesadas en segundo plano** (generación de imágenes/texto con IA de Laravel 13, renderizado de video, exportaciones, cálculos intensivos o agentes conversacionales) **sin bloquear los workers HTTP de Octane** y respetando estrictamente la política **Vendor-First** (cero copias de migraciones, traits o modelos en tu aplicación).

---

## 1. Visión General: Modo B (Estado Inline) + *Signal-then-Sync*

Cada ejecución asíncrona se registra en `usim_jobs` asociada a un **sujeto polimórfico liviano** (`subject_type` + `subject_id` y opcionalmente `correlation_id`):

- **En grillas y CRUDs Master-Detail (ej. `Blog`):** cada fila de `Table`, tarjeta de `CardGrid` o elemento de `ItemList` consulta en lote (`latestBySubjects()`, sin N+1) y muestra su estado inline (`⏳ En cola`, `⚙️ 60% · Generando portada...`, `✅ Lista`, `❌ Falló`).
- **En pantallas libres o Chatbots con IA:** cada turno del asistente se vincula con `correlation_id`, mostrando el progreso dentro de la burbuja sin bloquear al usuario (`latestByCorrelations()`), con opción de reintento (`retry_tracked_job`) y cancelación (`cancel_tracked_job`).
- **Reactividad progresiva sin infraestructura extra:**
  - `UsimJobTracker` emite señales livianas *Signal-then-Sync* (`UsimTopicChanged` llevando **únicamente** `{topic, version}`) sobre `jobs.<subject>`.
  - `tmr_auto_refresh` activa **polling adaptativo** (`2000ms`) únicamente mientras exista al menos un job `queued` o `running` para esa pantalla, y vuelve automáticamente a `interval: 0` (reposo pasivo) al completarse.
- **Notificación por email opt-in:** desactivada por defecto (`notify_email = false`). La pantalla incluye el switch `chk_notify_job_email` (*"Notificarme por email al finalizar"*); si el usuario lo activa, al completarse o fallar se envía una única `TrackedJobFinishedNotification` (idempotente vía `notified_at`).

---

## 2. Getting Started para Humanos (en 2 Minutos)

### Prerrequisitos

Con el driver `eloquent` (por defecto):

1. Ejecuta `php artisan migrate` (USIM carga la tabla `usim_jobs` directamente desde `vendor/idei/usim/database/migrations/jobs/`, sin copiar nada a `database/migrations/`).
2. Asegúrate de tener el worker de colas corriendo: `./usim.sh` (o `.\usim.ps1` en Windows) ya levanta `queue:work` junto a Octane. Si trabajas manualmente, corre `php artisan queue:work`.

---

### Receta A — Grilla / Master-Detail CRUD (ej. `Blog` con portada IA)

#### Opción 1: Crear el CRUD desde cero con `--jobs`

```bash
php artisan usim:crud Editorial/BlogManager \
  --model=Blog \
  --list=table \
  --jobs \
  --discover

# Generar el Job compatible con la configuración de IA de Laravel 13
php artisan usim:jobs --job=Editorial/GenerateBlogCoverJob --ai
```

#### Opción 2: Instrumentar una Screen CRUD ya existente

```bash
php artisan usim:jobs Editorial/BlogManager \
  --job=Editorial/GenerateBlogCoverJob \
  --ai \
  --test
```

`usim:jobs` parchea de forma segura (inspección AST + edición que preserva tu formato) tanto la clase PHP como el `.layout.yaml` hermano:

1. Añade `use InteractsWithTrackedJobs;` y las propiedades `lbl_job_status`, `chk_notify_job_email`, `btn_run_job` y `tmr_auto_refresh`.
2. Detecta el `service:` declarado en `tbl_items` / `grd_items` / `lst_items`, agrega `job_subject: <topic>` para enriquecer automáticamente la columna/badge inline y suscribe el bloque `refresh.topics` a `jobs.<topic>`.
3. Inserta `cnt_job_controls` antes de `cnt_form_actions` dentro de `cnt_detail_form`.
4. Genera `app/Jobs/Editorial/GenerateBlogCoverJob.php` usando `TracksUsimJob`.

#### Código del Job (`app/Jobs/Editorial/GenerateBlogCoverJob.php`)

```php
<?php

declare(strict_types=1);

namespace App\Jobs\Editorial;

use Idei\Usim\Jobs\Concerns\TracksUsimJob;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateBlogCoverJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TracksUsimJob;

    /**
     * @param  array<string, mixed>  $context
     */
    public function __construct(
        public readonly int|string|null $subjectId = null,
        public readonly string $prompt = '',
        public readonly array $context = [],
    ) {}

    public function handle(): void
    {
        $this->startTrackedJob('Preparando prompt...', 10);

        if ($this->isTrackedJobCancelled()) {
            return;
        }

        $rawProvider = config('ai.default');
        $provider = is_string($rawProvider) && trim($rawProvider) !== '' ? trim($rawProvider) : 'default';

        $this->reportProgress(50, 'Invocando modelo de IA...');

        // Aquí invocas tu SDK / modelo configurado en Laravel 13 AI
        $output = $this->executeAiTask($provider);

        if ($this->isTrackedJobCancelled()) {
            return;
        }

        $this->reportProgress(85, 'Guardando imagen...');

        $this->completeTrackedJob([
            'subject_id' => $this->subjectId,
            'provider' => $provider,
            'output' => $output,
        ], 'Portada lista');
    }

    /**
     * @return array<string, mixed>
     */
    protected function executeAiTask(string $provider): array
    {
        return [
            'provider' => $provider,
            'prompt' => $this->prompt,
            'status' => 'generated',
        ];
    }
}
```

> **¿Qué pasa automáticamente en la UI?**
> - En `Table` aparece la columna `job_status` (`Job Status` / `Estado del trabajo`). En `CardGrid` y `ItemList` se actualiza el `badge` y `badge_style` de cada tarjeta/fila.
> - Mientras el job del registro seleccionado esté `queued` o `running`, `btn_run_job` se deshabilita automáticamente.
> - Si el job termina mientras el usuario está editando el formulario (`editing`), la **protección de formularios sucios** de `InteractsWithMasterDetail` evita sobrescribir sus cambios sin confirmar.
> - Si el job lanza una excepción no capturada, `TracksUsimJob::failed()` marca el registro como `failed`, guarda `error_message`, emite la señal de tópico y envía el email solo si `notify_email === true`.

---

### Receta B — Chatbot con Soporte de IA (No Bloqueante en Octane)

Nunca esperes la respuesta del LLM dentro de `onSendMessage()`. Encola el turno con un `correlationId` y deja que la Screen pinte el estado inline de cada burbuja:

```bash
php artisan usim:screen Support/AiChat --jobs --i18n --discover
php artisan usim:jobs --job=Ai/GenerateChatReplyJob --ai
```

```php
use App\Jobs\Ai\GenerateChatReplyJob;
use Idei\Usim\Concerns\InteractsWithTrackedJobs;
use Idei\Usim\Enums\JobStatus;
use Idei\Usim\Screen;

class AiChat extends Screen
{
    use InteractsWithTrackedJobs;

    /** @var list<array{id: string, role: string, text: string}> */
    protected array $state_messages = [];

    protected function trackedJobSubjectType(): string
    {
        return 'chat_session';
    }

    /** @param array<string, mixed> $params */
    public function onSendMessage(array $params = []): void
    {
        $prompt = is_string($params['prompt'] ?? null) ? trim($params['prompt']) : '';
        if ($prompt === '') {
            return;
        }

        $turnId = 'turn-'.(count($this->state_messages) + 1);
        $this->state_messages[] = ['id' => $turnId, 'role' => 'assistant', 'text' => ''];

        // Retorna en milisegundos sin bloquear el worker de Octane
        $this->dispatchTrackedJob(
            queueJob: new GenerateChatReplyJob(subjectId: 'session-42', prompt: $prompt),
            subjectId: 'session-42',
            correlationId: $turnId,
            stageLabel: 'Pensando...',
        );

        $this->syncChatMessages();
    }

    public function onRefresh(): void
    {
        $this->syncChatMessages();
    }

    protected function syncChatMessages(): void
    {
        $turnIds = array_column($this->state_messages, 'id');
        $jobs = $this->trackedJobsForCorrelationIds('session-42', $turnIds);

        foreach ($this->state_messages as $msg) {
            $job = $jobs[$msg['id']] ?? null;
            if ($job === null) {
                continue;
            }

            if ($job->status === JobStatus::COMPLETED) {
                $reply = $job->result['output'] ?? $job->inlineBadgeText();
                // Renderiza la respuesta final en la burbuja del asistente
            } else {
                // Muestra "⏳ Pensando...", "⚙️ 50% · Consultando contexto..." o "❌ Falló" (con acción retry_tracked_job)
                $statusBadge = $job->inlineBadgeText();
            }
        }
    }
}
```

El usuario también dispone del switch `chk_notify_job_email` para recibir un correo si se trata de un análisis largo y decide cambiar de pantalla o cerrar el navegador.

---

## 3. Drivers de Persistencia Hexagonal (`USIM_JOBS_REPOSITORY`)

Al igual que los otros 7 agregados de USIM, el historial de jobs se resuelve mediante `Idei\Usim\Contracts\Repositories\JobRepositoryInterface`:

| Driver | Variable `.env` | Almacenamiento | Uso recomendado |
|---|---|---|---|
| `eloquent` *(default)* | `USIM_JOBS_REPOSITORY=eloquent` | Tabla SQL `usim_jobs` (`UsimJob`) | Producción y desarrollo estándar |
| `file` | `USIM_JOBS_REPOSITORY=file` | `storage/app/usim/usim_jobs.json` | Apps sin base de datos SQL |
| `memory` | `USIM_JOBS_REPOSITORY=memory` | Array en memoria (por request/instancia) | Tests rápidos con Pest |
| Custom FQCN | `USIM_JOBS_REPOSITORY=App\...\MyRepo` | Tu adaptador | Redis, DynamoDB, API externa, etc. |

Para limpiar registros terminales antiguos desde un comando o el scheduler:

```php
use Idei\Usim\Contracts\Repositories\JobRepositoryInterface;

$deleted = app(JobRepositoryInterface::class)->pruneTerminalOlderThan(now()->subDays(30));
```

---

## 4. Referencia Completa del CLI

### `php artisan usim:jobs`

```bash
# Instrumentar Screen existente + generar Job Laravel 13 AI + test Pest
php artisan usim:jobs Editorial/BlogManager --job=GenerateBlogCoverJob --ai --test --no-interaction

# Generar solo un Job rastreable (sin tocar ninguna Screen)
php artisan usim:jobs --job=RenderVideoJob --no-interaction
php artisan usim:jobs --job=GenerateCoverJob --ai --no-interaction

# Sobrescribir el slug del sujeto o fijar polling fijo en segundos
php artisan usim:jobs Editorial/BlogManager --subject=blog --poll=5 --no-interaction

# Previsualizar cambios sin escribir en disco y revertir de forma segura (LIFO)
php artisan usim:jobs Editorial/BlogManager --dry-run
php artisan usim:jobs --undo --dry-run
php artisan usim:jobs --undo
php artisan usim:jobs --undo --force
```

### Flags `--jobs` en `usim:screen` y `usim:crud`

```bash
# Screen declarativa nueva con monitoreo inline y switch opt-in de email
php artisan usim:screen Support/AiChat --jobs --i18n --test --no-interaction

# CRUD Master-Detail nuevo con estado inline en table, grid o panel
php artisan usim:crud Editorial/BlogManager --model=Blog --list=table --jobs --discover --no-interaction
php artisan usim:crud Editorial/BlogManager --model=Blog --list=grid --jobs --discover --no-interaction
php artisan usim:crud Editorial/BlogManager --model=Blog --list=panel --jobs --discover --no-interaction
```

### Personalizar stubs Vendor-First

```bash
php artisan vendor:publish --tag=usim-jobs-stubs
```

Publica `job.php.stub`, `job_ai.php.stub` y `test.pest.php.stub` en `stubs/usim/jobs/`. Pasa `--package-stubs` para ignorar temporalmente tus overrides.

---

## 5. Testing Rápido en Pest

```php
use App\Models\User;
use Idei\Usim\Notifications\TrackedJobFinishedNotification;
use Idei\Usim\Services\Jobs\UsimJobTracker;
use Idei\Usim\Testing\ScreenTestHarness;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

it('dispatches non-blocking job, updates inline progress, and sends opt-in email once', function () {
    Bus::fake();
    Notification::fake();

    $user = User::factory()->create();
    $this->actingAs($user);

    $harness = ScreenTestHarness::for(AiChat::class)->render();
    $harness->call('toggle_job_email_opt_in', ['checked' => true]);
    $harness->call('send_message', ['prompt' => 'Resume el artículo']);

    $jobs = app(UsimJobTracker::class)->all(['subject_type' => 'chat_session', 'subject_id' => 'session-42']);
    $jobId = $jobs[0]->id;

    app(UsimJobTracker::class)->reportProgress($jobId, 50, 'Consultando contexto...');
    $harness->call('refresh');

    app(UsimJobTracker::class)->markCompleted($jobId, ['reply' => 'Resumen listo'], 'Listo');
    $harness->call('refresh');

    Notification::assertSentToTimes($user, TrackedJobFinishedNotification::class, 1);
});
```

---

## Véase también

- **[ASYNC_JOBS_MONITORING_AI_REFERENCE.md](ASYNC_JOBS_MONITORING_AI_REFERENCE.md)** — Contrato técnico conciso y guardrails para asistentes IA.
- **[LIVE_REFRESH_AND_REALTIME_GUIDE.md](LIVE_REFRESH_AND_REALTIME_GUIDE.md)** — Refresco progresivo, `BroadcastChannel` y Laravel Reverb (*Signal-then-Sync*).
- **[MASTER_DETAIL_CRUD_GUIDE.md](MASTER_DETAIL_CRUD_GUIDE.md)** — Arquitectura `Screen ➔ Service ➔ Repository` + DTOs.
