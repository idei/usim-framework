<?php

use App\Models\User;
use Idei\Usim\Components\Button;
use Idei\Usim\Components\CardGrid;
use Idei\Usim\Components\Checkbox;
use Idei\Usim\Components\Container;
use Idei\Usim\Components\ItemList;
use Idei\Usim\Components\NewLabel;
use Idei\Usim\Components\Table;
use Idei\Usim\Components\Timer;
use Idei\Usim\Concerns\InteractsWithTrackedJobs;
use Idei\Usim\Contracts\CardGrid\CardListable;
use Idei\Usim\Contracts\ItemList\Listable;
use Idei\Usim\Contracts\Repositories\JobRepositoryInterface;
use Idei\Usim\Contracts\Table\TableListable;
use Idei\Usim\DTOs\CardItemDTO;
use Idei\Usim\DTOs\CardPageResult;
use Idei\Usim\DTOs\CardQuery;
use Idei\Usim\DTOs\ListItemDTO;
use Idei\Usim\DTOs\Persistence\JobRecord;
use Idei\Usim\DTOs\TablePageResult;
use Idei\Usim\DTOs\TableQuery;
use Idei\Usim\Enums\JobStatus;
use Idei\Usim\Enums\Visibility;
use Idei\Usim\Jobs\Concerns\TracksUsimJob;
use Idei\Usim\Notifications\TrackedJobFinishedNotification;
use Idei\Usim\Screen;
use Idei\Usim\Services\Jobs\UsimJobTracker;
use Idei\Usim\Testing\ScreenTestHarness;
use Idei\Usim\UI;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

class FixtureBlogCollectionService implements CardListable, Listable, TableListable
{
    /**
     * @param  array<string, mixed>  $context
     * @return Collection<int, ListItemDTO>
     */
    public function list(string $search = '', array $context = []): Collection
    {
        return collect([
            ListItemDTO::make(id: 1, label: 'Alpha Post', subtitle: 'Draft'),
            ListItemDTO::make(id: 2, label: 'Beta Post', subtitle: 'Published'),
        ]);
    }

    public function query(CardQuery $query): CardPageResult
    {
        return CardPageResult::make([
            CardItemDTO::make(id: 1, title: 'Alpha Post', subtitle: 'Draft'),
            CardItemDTO::make(id: 2, title: 'Beta Post', subtitle: 'Published'),
        ], total: 2, page: 1, perPage: 12);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function tableColumns(): array
    {
        return [
            'title' => ['label' => 'Title', 'sort_by' => 'title'],
        ];
    }

    public function queryTable(TableQuery $query): TablePageResult
    {
        return TablePageResult::fromRows([
            ['_model_id' => 1, 'title' => 'Alpha Post'],
            ['_model_id' => 2, 'title' => 'Beta Post'],
        ], $query);
    }
}

class FixtureGenerateChatReplyJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TracksUsimJob;

    public function __construct(
        public readonly string $prompt,
        public readonly string $turnId,
    ) {}

    public function handle(): void
    {
        $this->startTrackedJob('Consultando contexto...', 50);
        $this->completeTrackedJob([
            'turn_id' => $this->turnId,
            'reply' => 'Respuesta IA para: '.$this->prompt,
        ], 'Listo');
    }
}

class FixtureAiChatbotScreen extends Screen
{
    use InteractsWithTrackedJobs;

    public static Visibility $visibility = Visibility::PUBLIC;

    public static ?string $layout = null;

    protected NewLabel $lbl_job_status;

    protected NewLabel $lbl_chat_state;

    protected Checkbox $chk_notify_job_email;

    protected Button $btn_run_job;

    protected Timer $tmr_auto_refresh;

    /** @var list<array{id: string, role: string, text: string}> */
    protected array $state_messages = [];

    protected function buildBaseUI(Container $container, ...$params): void
    {
        $container
            ->add(UI::newLabel('lbl_job_status'))
            ->add(UI::newLabel('lbl_chat_state'))
            ->add(UI::checkbox('chk_notify_job_email')->asSwitch())
            ->add(UI::button('btn_run_job')->action('send_message'))
            ->add(UI::timer('tmr_auto_refresh')->action('refresh')->interval(0));
    }

    protected function trackedJobSubjectType(): string
    {
        return 'chat_session';
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function onSendMessage(array $params = []): void
    {
        $rawPrompt = $params['prompt'] ?? 'Hola IA';
        $prompt = is_string($rawPrompt) ? $rawPrompt : 'Hola IA';
        $turnId = 'turn-'.(count($this->state_messages) + 1);

        $this->state_messages[] = ['id' => $turnId, 'role' => 'assistant', 'text' => ''];

        $this->dispatchTrackedJob(
            queueJob: new FixtureGenerateChatReplyJob(prompt: $prompt, turnId: $turnId),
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

    public function syncChatMessages(): void
    {
        $turnIds = array_column($this->state_messages, 'id');
        $jobs = $this->trackedJobsForCorrelationIds('session-42', $turnIds);
        $rendered = [];

        foreach ($this->state_messages as $msg) {
            $job = $jobs[$msg['id']] ?? null;
            if ($job === null) {
                $rendered[] = $msg['role'].': pending';
            } elseif ($job->status === JobStatus::COMPLETED) {
                $reply = is_string($job->result['reply'] ?? null) ? $job->result['reply'] : $job->inlineBadgeText();
                $rendered[] = $msg['role'].': '.$reply;
            } else {
                $rendered[] = $msg['role'].': '.$job->inlineBadgeText();
            }
        }

        $this->lbl_chat_state->text(implode(' | ', $rendered));
    }
}

it('enriches Table, CardGrid, and ItemList inline with Mode B job statuses in a single batch query', function () {
    $repo = app(JobRepositoryInterface::class);
    $repo->upsert(new JobRecord(
        id: 'aaaaaaaa-aaaa-aaaa-aaaa-aaaaaaaaaaaa',
        jobClass: FixtureGenerateChatReplyJob::class,
        topic: 'jobs.editorial.blog',
        status: JobStatus::RUNNING,
        progress: 60,
        stageLabel: 'Generando portada...',
        subjectType: 'editorial.blog',
        subjectId: '1',
    ));

    $service = new FixtureBlogCollectionService;

    // Table enrichment
    $table = UI::table('tbl_items')->jobSubject('editorial.blog')->service($service);
    $model = $table->getModel();
    expect($model)->not->toBeNull();
    $columns = $model->getColumns();
    expect($columns)->toHaveKey('job_status');
    $rows = $model->getFormattedPageData(1, 10);
    expect($rows[0]['job_status'])->toBe('⚙️ 60% · Generando portada...')
        ->and($rows[1]['job_status'])->toBe('—');

    // CardGrid enrichment
    $grid = UI::cardGrid('grd_items')->jobSubject('editorial.blog')->service($service)->reload();
    expect($grid->card(1)?->get('badge'))->toBe('⚙️ 60% · Generando portada...')
        ->and($grid->card(2)?->get('badge'))->toBeNull();

    // ItemList enrichment
    $list = UI::itemList('lst_items')->jobSubject('editorial.blog')->service($service);
    $items = $list->getItems();
    expect($items[0]['badge'] ?? null)->toBe('⚙️ 60% · Generando portada...')
        ->and($items[1]['badge'] ?? null)->toBeNull();
});

it('supports non-blocking AI Chatbot turns with inline progress, adaptive timer, retry, and opt-in email', function () {
    Bus::fake();
    Notification::fake();

    $user = User::factory()->create(['email' => 'chat@example.com']);
    $this->actingAs($user);

    $harness = ScreenTestHarness::for(FixtureAiChatbotScreen::class)->render();
    expect($harness->getScreen()->getDeclaredTopics())->toContain('jobs.chat_session');

    // Toggle opt-in email ON
    $harness->call('toggle_job_email_opt_in', ['checked' => true]);

    // Dispatch non-blocking turn (Bus::fake keeps job in QUEUED state)
    $harness->call('send_message', ['prompt' => 'Resume el artículo']);

    $chatLabel = $harness->getComponent('lbl_chat_state');
    $timer = $harness->getComponent('tmr_auto_refresh');
    expect($chatLabel)->toBeInstanceOf(NewLabel::class)
        ->and($chatLabel->get('text'))->toContain('⏳ Pensando...')
        ->and($timer)->toBeInstanceOf(Timer::class)
        ->and($timer->get('interval'))->toBe(2000)
        ->and($timer->get('repeat'))->toBeTrue();

    // Simulate background worker progress -> 50%
    $jobs = app(UsimJobTracker::class)->all(['subject_type' => 'chat_session', 'subject_id' => 'session-42']);
    expect($jobs)->toHaveCount(1);
    $jobId = $jobs[0]->id;

    app(UsimJobTracker::class)->reportProgress($jobId, 50, 'Consultando contexto...');
    $harness->call('refresh');
    expect($harness->getComponent('lbl_chat_state')?->get('text'))->toContain('⚙️ 50% · Consultando contexto...');

    // Simulate background worker completion -> inline reply + timer deactivated + opt-in email delivered
    app(UsimJobTracker::class)->markCompleted($jobId, ['reply' => 'Resumen listo'], 'Listo');
    $harness->call('refresh');
    expect($harness->getComponent('lbl_chat_state')?->get('text'))->toContain('assistant: Resumen listo')
        ->and($harness->getComponent('tmr_auto_refresh')?->get('interval'))->toBe(0);

    Notification::assertSentToTimes($user, TrackedJobFinishedNotification::class, 1);

    // Simulate failure + retry action
    app(JobRepositoryInterface::class)->upsert(new JobRecord(
        id: 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb',
        jobClass: FixtureGenerateChatReplyJob::class,
        topic: 'jobs.chat_session',
        status: JobStatus::FAILED,
        subjectType: 'chat_session',
        subjectId: 'session-42',
        correlationId: 'turn-1',
        actorId: (string) $user->id,
        notifyEmail: false,
        payload: ['prompt' => 'Retry prompt', 'turnId' => 'turn-1'],
        errorMessage: 'Rate limited',
    ));
    $harness->call('retry_tracked_job', ['job_id' => 'bbbbbbbb-bbbb-bbbb-bbbb-bbbbbbbbbbbb']);

    $allTurns = app(UsimJobTracker::class)->all(['subject_type' => 'chat_session', 'subject_id' => 'session-42']);
    expect(count($allTurns))->toBeGreaterThanOrEqual(3);
});
