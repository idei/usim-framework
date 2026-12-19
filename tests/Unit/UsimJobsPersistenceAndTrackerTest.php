<?php

use App\Models\User;
use Idei\Usim\Contracts\Repositories\JobRepositoryInterface;
use Idei\Usim\Contracts\Repositories\UserRepositoryInterface;
use Idei\Usim\DTOs\Persistence\JobRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Enums\JobStatus;
use Idei\Usim\Enums\Style;
use Idei\Usim\Events\UsimTopicChanged;
use Idei\Usim\Jobs\Concerns\TracksUsimJob;
use Idei\Usim\Notifications\TrackedJobFinishedNotification;
use Idei\Usim\Persistence\Eloquent\EloquentJobRepository;
use Idei\Usim\Persistence\File\PhpFileJobRepository;
use Idei\Usim\Persistence\Memory\InMemoryJobRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Persistence\Support\PackageMigrationPathResolver;
use Idei\Usim\Services\Jobs\UsimJobTracker;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

class FixtureTrackedJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;
    use TracksUsimJob;

    public function __construct(
        public readonly string $prompt,
        public readonly int $steps = 2,
        public readonly bool $shouldFail = false,
        public readonly bool $respectCancellation = false,
    ) {}

    public function handle(): void
    {
        $this->startTrackedJob('Preparing...', 10);

        if ($this->respectCancellation && $this->isTrackedJobCancelled()) {
            return;
        }

        $this->reportProgress(55, 'Generating...');

        if ($this->shouldFail) {
            throw new RuntimeException('Simulated AI failure');
        }

        $this->completeTrackedJob([
            'prompt' => $this->prompt,
            'steps' => $this->steps,
            'artifact' => 'cover.png',
        ], 'Ready');
    }
}

it('formats JobStatus and JobRecord inline badges cleanly and round-trips immutably', function () {
    $queued = new JobRecord(id: 'job-1', jobClass: FixtureTrackedJob::class, topic: 'jobs.blog');
    expect($queued->status)->toBe(JobStatus::QUEUED)
        ->and($queued->isActive())->toBeTrue()
        ->and($queued->isTerminal())->toBeFalse()
        ->and($queued->status->style())->toBe(Style::INFO)
        ->and($queued->inlineBadgeText('en'))->toBe('⏳ Queued');

    $running = $queued->with(status: JobStatus::RUNNING, progress: 60, stageLabel: 'Generando portada...');
    expect($running->inlineBadgeText('en'))->toBe('⚙️ 60% · Generando portada...')
        ->and($running->status->style())->toBe(Style::PRIMARY);

    $completed = $running->with(status: JobStatus::COMPLETED, progress: 100, stageLabel: 'Lista');
    expect($completed->inlineBadgeText('en'))->toBe('✅ Lista')
        ->and($completed->isTerminal())->toBeTrue()
        ->and($completed->status->style())->toBe(Style::SUCCESS);

    $failed = $running->with(status: JobStatus::FAILED, errorMessage: 'Boom');
    expect($failed->inlineBadgeText('en'))->toBe('❌ Failed')
        ->and($failed->status->style())->toBe(Style::DANGER);

    $cancelled = $running->with(status: JobStatus::CANCELLED);
    expect($cancelled->inlineBadgeText('en'))->toBe('⏹ Cancelled')
        ->and($cancelled->status->style())->toBe(Style::SECONDARY);

    $roundTrip = JobRecord::fromArray($completed->toArray());
    expect($roundTrip->id)->toBe('job-1')
        ->and($roundTrip->status)->toBe(JobStatus::COMPLETED)
        ->and($roundTrip->progress)->toBe(100)
        ->and($roundTrip->stageLabel)->toBe('Lista');
});

dataset('job_repository_drivers', [
    'memory' => fn (): array => [new InMemoryJobRepository, null],
    'file' => function (): array {
        $dir = storage_path('framework/testing/usim-jobs-'.uniqid());
        File::makeDirectory($dir, 0755, true);

        return [new PhpFileJobRepository($dir), $dir];
    },
    'eloquent' => fn (): array => [new EloquentJobRepository, null],
]);

it('satisfies JobRepositoryInterface identically across memory, file, and eloquent drivers', function (callable $factory) {
    /** @var array{0: JobRepositoryInterface, 1: ?string} $created */
    $created = $factory();
    [$repo, $tempDir] = $created;

    try {
        $oldCompleted = $repo->upsert(new JobRecord(
            id: '11111111-1111-1111-1111-111111111111',
            jobClass: FixtureTrackedJob::class,
            topic: 'jobs.blog',
            status: JobStatus::COMPLETED,
            progress: 100,
            subjectType: 'blog',
            subjectId: '42',
            correlationId: 'turn-1',
            actorId: '7',
            finishedAt: now()->subDays(10)->toIso8601String(),
            updatedAt: now()->subDays(10)->toIso8601String(),
        ));

        $activeForSameSubject = $repo->upsert(new JobRecord(
            id: '22222222-2222-2222-2222-222222222222',
            jobClass: FixtureTrackedJob::class,
            topic: 'jobs.blog',
            status: JobStatus::RUNNING,
            progress: 40,
            stageLabel: 'Rendering...',
            subjectType: 'blog',
            subjectId: '42',
            correlationId: 'turn-2',
            actorId: '7',
            updatedAt: now()->subMinutes(5)->toIso8601String(),
        ));

        $otherSubject = $repo->upsert(new JobRecord(
            id: '33333333-3333-3333-3333-333333333333',
            jobClass: FixtureTrackedJob::class,
            topic: 'jobs.blog',
            status: JobStatus::FAILED,
            progress: 20,
            subjectType: 'blog',
            subjectId: '99',
            correlationId: 'turn-1',
            actorId: '8',
            errorMessage: 'Timeout',
            finishedAt: now()->subDays(2)->toIso8601String(),
        ));

        expect($repo->find($oldCompleted->id)?->id)->toBe($oldCompleted->id)
            ->and($repo->all(['subject_type' => 'blog', 'active_only' => true]))->toHaveCount(1)
            ->and($repo->all(['actor_id' => '8']))->toHaveCount(1)
            ->and($repo->latestForSubject('blog', '42')?->id)->toBe($activeForSameSubject->id)
            ->and($repo->hasActiveJobs(subjectType: 'blog', subjectId: '42'))->toBeTrue()
            ->and($repo->hasActiveJobs(subjectType: 'blog', subjectId: '99'))->toBeFalse();

        // Batch resolution: active job takes precedence over older completed job for subject 42
        $bySubjects = $repo->latestBySubjects('blog', ['42', '99']);
        expect($bySubjects)->toHaveKeys(['42', '99'])
            ->and($bySubjects['42']->id)->toBe($activeForSameSubject->id)
            ->and($bySubjects['99']->id)->toBe($otherSubject->id);

        // Batch resolution by correlation IDs (AI Chatbot turns)
        $byCorr = $repo->latestByCorrelations('blog', '42', ['turn-1', 'turn-2']);
        expect($byCorr)->toHaveKeys(['turn-1', 'turn-2'])
            ->and($byCorr['turn-1']->id)->toBe($oldCompleted->id)
            ->and($byCorr['turn-2']->id)->toBe($activeForSameSubject->id);

        // Pruning terminal records older than cutoff keeps active & recent records
        $pruned = $repo->pruneTerminalOlderThan(now()->subDays(5));
        expect($pruned)->toBe(1)
            ->and($repo->find($oldCompleted->id))->toBeNull()
            ->and($repo->find($activeForSameSubject->id))->not->toBeNull()
            ->and($repo->find($otherSubject->id))->not->toBeNull();

        expect($repo->delete($otherSubject->id))->toBeTrue()
            ->and($repo->delete($otherSubject->id))->toBeFalse();
    } finally {
        if ($tempDir !== null && File::isDirectory($tempDir)) {
            File::deleteDirectory($tempDir);
        }
    }
})->with('job_repository_drivers');

it('resolves jobs migration paths and driver cleanly while staying compatible with legacy 7-key arrays', function () {
    $root = base_path('packages/idei/usim/database/migrations');

    $allEloquentLegacy = PackageMigrationPathResolver::resolve($root, [
        'languages' => 'eloquent',
        'translations' => 'eloquent',
        'units' => 'eloquent',
        'permissions' => 'eloquent',
        'roles' => 'eloquent',
        'users' => 'eloquent',
        'devices' => 'eloquent',
    ]);
    expect(end($allEloquentLegacy))->toEndWith('/jobs');

    $allFileLegacy = PackageMigrationPathResolver::resolve($root, [
        'languages' => 'file',
        'translations' => 'file',
        'units' => 'file',
        'permissions' => 'file',
        'roles' => 'file',
        'users' => 'file',
        'devices' => 'file',
    ]);
    expect($allFileLegacy)->toBe([]);

    expect(PackageMigrationPathResolver::resolveJobsDriver(['jobs' => 'memory']))->toBe('memory')
        ->and(PackageMigrationPathResolver::resolveJobsDriver(['jobs' => 'file']))->toBe('file')
        ->and(PackageMigrationPathResolver::resolveJobsDriver([]))->toBe('eloquent')
        ->and(PackageMigrationPathResolver::isEloquentDriver(EloquentJobRepository::class))->toBeTrue();
});

it('tracks full lifecycle, retry reconstruction, Signal-then-Sync payload safety, and opt-in email delivery', function () {
    Notification::fake();
    Event::fake([UsimTopicChanged::class]);
    config()->set('usim.broadcasting.enabled', true);

    $user = User::factory()->create(['email' => 'author@example.com']);
    $tracker = app(UsimJobTracker::class);

    // 1. Complete WITHOUT opt-in email => zero email sent
    $noEmailRun = $tracker->enqueue(
        new FixtureTrackedJob(prompt: 'Minimalist mountain cover'),
        [
            'subject_type' => 'blog',
            'subject_id' => '101',
            'actor_id' => $user->id,
            'notify_email' => false,
            'payload' => ['screen_url' => 'https://example.test/blogs/101'],
        ]
    );
    expect($noEmailRun->status)->toBe(JobStatus::COMPLETED)
        ->and($noEmailRun->progress)->toBe(100)
        ->and($noEmailRun->result['artifact'] ?? null)->toBe('cover.png');

    Notification::assertNothingSent();

    // Signal-then-Sync: broadcast payload must carry ONLY topic & version
    Event::assertDispatched(UsimTopicChanged::class, function (UsimTopicChanged $event): bool {
        $payload = $event->broadcastWith();

        return $event->topic === 'jobs.blog'
            && array_keys($payload) === ['topic', 'version'];
    });

    // 2. Complete WITH opt-in email => exactly one email sent (idempotent notified_at)
    $withEmailRun = $tracker->enqueue(
        new FixtureTrackedJob(prompt: 'Neon city cover'),
        [
            'subject_type' => 'blog',
            'subject_id' => '102',
            'actor_id' => $user->id,
            'notify_email' => true,
            'payload' => ['screen_url' => 'https://example.test/blogs/102'],
        ]
    );
    expect($withEmailRun->notifiedAt)->not->toBeNull();

    // Re-marking completed must not duplicate email
    $tracker->markCompleted($withEmailRun->id, ['extra' => true]);

    Notification::assertSentToTimes($user, TrackedJobFinishedNotification::class, 1);

    // 3. Failure WITH opt-in email + retry reconstruction
    $failedJob = new FixtureTrackedJob(prompt: 'Retry me', steps: 3, shouldFail: true);
    $queued = app(JobRepositoryInterface::class)->upsert(new JobRecord(
        id: '44444444-4444-4444-4444-444444444444',
        jobClass: FixtureTrackedJob::class,
        topic: 'jobs.blog',
        status: JobStatus::QUEUED,
        subjectType: 'blog',
        subjectId: '103',
        actorId: (string) $user->id,
        notifyEmail: true,
        payload: ['prompt' => 'Retry me', 'steps' => 3, 'shouldFail' => false],
    ));
    $failedRecord = $tracker->markFailed($queued->id, new RuntimeException('Provider down'));
    expect($failedRecord?->status)->toBe(JobStatus::FAILED)
        ->and($failedRecord?->errorMessage)->toBe('Provider down');

    Notification::assertSentToTimes($user, TrackedJobFinishedNotification::class, 2);

    $retried = $tracker->retry($queued->id);
    expect($retried)->not->toBeNull()
        ->and($retried?->status)->toBe(JobStatus::COMPLETED)
        ->and($retried?->result['prompt'] ?? null)->toBe('Retry me')
        ->and($retried?->result['steps'] ?? null)->toBe(3);

    // 4. Cooperative cancellation
    $cancelId = '55555555-5555-5555-5555-555555555555';
    app(JobRepositoryInterface::class)->upsert(new JobRecord(
        id: $cancelId,
        jobClass: FixtureTrackedJob::class,
        topic: 'jobs.blog',
        status: JobStatus::RUNNING,
        progress: 25,
        subjectType: 'blog',
        subjectId: '104',
    ));
    $cancelled = $tracker->cancel($cancelId);
    expect($cancelled?->status)->toBe(JobStatus::CANCELLED);

    $stillCancelled = $tracker->reportProgress($cancelId, 80, 'Should ignore');
    expect($stillCancelled?->status)->toBe(JobStatus::CANCELLED)
        ->and($stillCancelled?->progress)->toBe(25);
});

it('delivers opt-in emails via on-demand mail route for non-Eloquent InMemoryUserRepository actors', function () {
    Notification::fake();

    $jobsRepo = new InMemoryJobRepository;
    $usersRepo = new InMemoryUserRepository;
    $user = $usersRepo->upsert(new UserRecord(
        name: 'File Mode User',
        email: 'file-user@example.com',
        id: 'u-file-1',
    ));

    $tracker = new UsimJobTracker($jobsRepo, $usersRepo);
    $this->app->instance(JobRepositoryInterface::class, $jobsRepo);
    $this->app->instance(UserRepositoryInterface::class, $usersRepo);
    $this->app->instance(UsimJobTracker::class, $tracker);
    $record = $tracker->enqueue(
        new FixtureTrackedJob(prompt: 'AI summary'),
        [
            'subject_type' => 'chat',
            'subject_id' => 'sess-1',
            'actor_id' => $user->id,
            'notify_email' => true,
        ]
    );

    expect($record->status)->toBe(JobStatus::COMPLETED)
        ->and($record->notifyEmailAddress)->toBe('file-user@example.com');

    Notification::assertSentOnDemand(
        TrackedJobFinishedNotification::class,
        function (TrackedJobFinishedNotification $notification, array $channels, AnonymousNotifiable $notifiable): bool {
            return $channels === ['mail']
                && $notifiable->routes['mail'] === 'file-user@example.com';
        }
    );
});
