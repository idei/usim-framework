<?php

declare(strict_types=1);

use Idei\Usim\Contracts\UserDetailExtensionInterface;
use Idei\Usim\DTOs\Admin\UserDetailDTO;
use Idei\Usim\DTOs\Persistence\UnitRecord;
use Idei\Usim\DTOs\Persistence\UserRecord;
use Idei\Usim\Persistence\Memory\InMemoryRoleRepository;
use Idei\Usim\Persistence\Memory\InMemoryUnitRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserRepository;
use Idei\Usim\Screens\Admin\UsersManager;
use Idei\Usim\Services\Admin\UserMasterDetailService;
use Idei\Usim\Services\Units\RepositoryUnitContextResolver;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

it('merges extended profile search results and populates UserDetailDTO profile across memory repository', function (): void {
    $units = new InMemoryUnitRepository;
    $roles = new InMemoryRoleRepository;
    $users = new InMemoryUserRepository($roles);
    $units->upsert(new UnitRecord(slug: 'main', type: 'system'));

    $users->upsert(new UserRecord(name: 'Carlos Zeta', email: 'carlos@example.com', id: 10));
    $users->upsert(new UserRecord(name: 'Ana Alfa', email: 'ana@example.com', id: 11));

    $extension = new class implements UserDetailExtensionInterface
    {
        public function detailFieldsFor(int|string $userId): array
        {
            if ((string) $userId === '11') {
                return [
                    'cuil' => ['label' => 'CUIL', 'value' => '27-30000000-4', 'type' => 'text'],
                ];
            }

            return [];
        }

        public function searchUserIds(string $search): array
        {
            return str_contains($search, '27-30000000') ? [11, 10, 9999] : [];
        }
    };

    $service = new UserMasterDetailService(
        users: $users,
        units: $units,
        roles: $roles,
        unitContextResolver: new RepositoryUnitContextResolver($units),
        detailExtension: $extension,
    );

    $results = $service->list('27-30000000');
    expect($results)->toHaveCount(2)
        ->and($results[0]?->label)->toBe('Ana Alfa')
        ->and($results[1]?->label)->toBe('Carlos Zeta');

    $detail = $service->findDetail(11);
    expect($detail)->toBeInstanceOf(UserDetailDTO::class)
        ->and($detail?->profile)->toBe([
            'cuil' => ['label' => 'CUIL', 'value' => '27-30000000-4', 'type' => 'text'],
        ]);
});

it('renders dynamic read-only fields inside cnt_extended_profile and searches users via UserDetailExtensionInterface', function (): void {
    /** @var TestCase $this */
    $rootUser = $this->createRootUser();
    Role::findOrCreate('user', 'web');
    $targetUser = $this->createDefaultUser();

    $extension = new class($targetUser->id) implements UserDetailExtensionInterface
    {
        public function __construct(private readonly int $targetId) {}

        public function detailFieldsFor(int|string $userId): array
        {
            if ((int) $userId === $this->targetId) {
                return [
                    'cuil' => ['label' => 'CUIL', 'value' => '20-12345678-6', 'type' => 'text'],
                ];
            }

            return [];
        }

        public function searchUserIds(string $search): array
        {
            return str_contains($search, '20-12345678') ? [$this->targetId] : [];
        }
    };

    app()->instance(UserDetailExtensionInterface::class, $extension);
    $this->actingAs($rootUser);

    // Eloquent list search finds targetUser by CUIL via extension
    $service = app(UserMasterDetailService::class);
    $searched = $service->list('20-12345678');
    expect($searched)->toHaveCount(1)
        ->and((int) ($searched[0]?->id ?? 0))->toBe($targetUser->id);

    // UI renders cnt_extended_profile hidden on empty state, visible with read-only CUIL on select, hidden on reset
    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);
    $ui->component('cnt_extended_profile')->expect('visible')->toBeFalse();

    $ui->action('lst_items', 'item_selected', [
        'selected' => [$targetUser->id],
    ])->assertOk();

    expect($ui->component('cnt_extended_profile')->data()['visible'] ?? true)->toBeTrue();
    $ui->component('input_ext_cuil')->expect('value')->toBe('20-12345678-6');
    $ui->component('input_ext_cuil')->expect('readonly')->toBeTrue();
    $ui->component('input_ext_cuil')->expect('label')->toBe('CUIL');

    // Selecting root user (empty profile) hides cnt_extended_profile
    $ui->action('lst_items', 'item_selected', [
        'selected' => [$rootUser->id],
    ])->assertOk();
    $ui->component('cnt_extended_profile')->expect('visible')->toBeFalse();

    $ui->assertNoIssues();
});

it('invokes afterHydrateDetail, afterResetDetail, and afterSaveDetail mirror hooks on UsersManager subclasses', function (): void {
    /** @var TestCase $this */
    config(['usim.invitations.enabled' => true]);
    $rootUser = $this->createRootUser();
    Role::findOrCreate('user', 'web');
    $targetUser = $this->createDefaultUser();
    $this->actingAs($rootUser);

    $events = [];
    $screen = new class($events) extends UsersManager
    {
        /** @var list<string> */
        public array $events = [];

        /**
         * @param  list<string>  $events
         */
        public function __construct(array &$events)
        {
            $this->events = &$events;
            parent::__construct();
        }

        protected function afterHydrateDetail(UserDetailDTO $dto): void
        {
            $this->events[] = 'hydrate:'.$dto->id;
        }

        protected function afterResetDetail(): void
        {
            $this->events[] = 'reset';
        }

        /**
         * @param  array<string, mixed>  $params
         */
        protected function afterSaveDetail(UserDetailDTO $dto, array $params): void
        {
            $this->events[] = 'save:'.$dto->id;
        }
    };

    $harness = \Idei\Usim\Testing\ScreenTestHarness::for($screen)->render();
    $harness->call('item_selected', ['selected' => [$targetUser->id]]);
    $harness->call('save_detail', ['chk_roles' => ['user']]);
    $harness->call('start_create');

    expect($events)->toContain('hydrate:'.$targetUser->id)
        ->and($events)->toContain('save:'.$targetUser->id)
        ->and($events)->toContain('reset');
});
