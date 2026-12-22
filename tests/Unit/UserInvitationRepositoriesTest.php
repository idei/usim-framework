<?php

declare(strict_types=1);

use Idei\Usim\Contracts\Repositories\UserInvitationRepositoryInterface;
use Idei\Usim\Persistence\Eloquent\EloquentUserInvitationRepository;
use Idei\Usim\Persistence\File\PhpFileUserInvitationRepository;
use Idei\Usim\Persistence\Memory\InMemoryUserInvitationRepository;
use Idei\Usim\Services\Auth\UserInvitationService;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    config(['usim.invitations.enabled' => true]);
});

it('satisfies UserInvitationRepositoryInterface identically across eloquent, file, and memory drivers', function (string $driver): void {
    $tempDir = null;

    /** @var UserInvitationRepositoryInterface $repo */
    $repo = match ($driver) {
        'eloquent' => new EloquentUserInvitationRepository,
        'file' => (function () use (&$tempDir): PhpFileUserInvitationRepository {
            $tempDir = sys_get_temp_dir().'/usim_inv_test_'.uniqid();
            return new PhpFileUserInvitationRepository($tempDir);
        })(),
        'memory' => new InMemoryUserInvitationRepository,
    };

    try {
        $service = new UserInvitationService($repo);

        $inv1 = $service->create(roles: ['editor'], unitSlug: 'idei', label: 'First invite', createdBy: 1, expiresHours: 24);
        $inv2 = $service->create(roles: ['member'], unitSlug: 'main', label: 'Second invite', createdBy: 1, expiresHours: 24);

        expect($inv1->code)->toStartWith('INV-')
            ->and($inv1->isActive())->toBeTrue()
            ->and($service->findActiveByCode(strtolower($inv1->code))?->code)->toBe($inv1->code)
            ->and($service->listActive('idei'))->toHaveCount(1)
            ->and($service->listActive())->toHaveCount(2);

        // Consume first invitation
        $service->markUsed($inv1, 42);
        expect($service->findActiveByCode($inv1->code))->toBeNull()
            ->and($service->listActive('idei'))->toHaveCount(0);

        // Revoke second invitation
        expect($service->revokeByCode($inv2->code))->toBeTrue()
            ->and($service->findActiveByCode($inv2->code))->toBeNull()
            ->and($service->revokeByCode($inv2->code))->toBeFalse();
    } finally {
        if (is_string($tempDir) && File::isDirectory($tempDir)) {
            File::deleteDirectory($tempDir);
        }
    }
})->with(['eloquent', 'file', 'memory']);
