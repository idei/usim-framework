<?php

use Idei\Usim\Screens\Auth\Login;
use Idei\Usim\Contracts\Repositories\PermissionRepositoryInterface;
use Idei\Usim\Contracts\ScreenDiscoveryScannerInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\PendingCommand;
use Mockery\MockInterface;
use Tests\TestCase;

function usimScreensManifestPath(): string
{
    return app()->bootstrapPath('cache/usim_screens.php');
}

afterEach(function () {
    $manifestPath = usimScreensManifestPath();

    if (File::exists($manifestPath)) {
        File::delete($manifestPath);
    }
});

it('discovers screens, writes manifest file, and outputs success message', function () {
    /** @var TestCase $this */
    $command = $this->artisan('usim:discover');
    assert($command instanceof PendingCommand);

    $command
        ->expectsOutput('Discovering USIM Screens...')
        ->expectsOutputToContain('Found ')
        ->expectsOutput('USIM manifest generated successfully!')
        ->assertSuccessful()
        ->execute();

    $manifestPath = usimScreensManifestPath();
    expect(File::exists($manifestPath))->toBeTrue();

    $cachedManifest = require $manifestPath;
    expect($cachedManifest)->toBeArray();
    expect($cachedManifest)->not->toBeEmpty();
});

it('can run command with a swapped scanner contract in container', function () {
    /** @var TestCase $this */
    /** @var MockInterface&ScreenDiscoveryScannerInterface $mockScanner */
    $mockScanner = Mockery::mock(ScreenDiscoveryScannerInterface::class);
    $mockScanner->shouldReceive('scan')
        ->once()
        ->andReturn([Login::class]);

    $this->app->instance(ScreenDiscoveryScannerInterface::class, $mockScanner);

    $command = $this->artisan('usim:discover');
    assert($command instanceof PendingCommand);

    $command
        ->expectsOutput('Discovering USIM Screens...')
        ->expectsOutput('Found 1 screens.')
        ->expectsOutput('USIM manifest generated successfully!')
        ->assertSuccessful()
        ->execute();

    $manifestPath = usimScreensManifestPath();
    expect(File::exists($manifestPath))->toBeTrue();

    $cachedManifest = require $manifestPath;
    expect($cachedManifest)->toHaveKey(Login::class);
});

it('refuses to run in production without --force', function () {
    /** @var TestCase $this */
    $this->app->detectEnvironment(fn (): string => 'production');

    try {
        $command = $this->artisan('usim:discover');
        assert($command instanceof PendingCommand);

        $command
            ->expectsOutputToContain('cannot be run in production environment')
            ->assertFailed()
            ->execute();
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});

it('writes only the manifest with --manifest-only and --force in production without touching permissions', function () {
    /** @var TestCase $this */
    /** @var MockInterface&ScreenDiscoveryScannerInterface $mockScanner */
    $mockScanner = Mockery::mock(ScreenDiscoveryScannerInterface::class);
    $mockScanner->shouldReceive('scan')
        ->once()
        ->andReturn([Login::class]);

    /** @var MockInterface&PermissionRepositoryInterface $mockPermissions */
    $mockPermissions = Mockery::mock(PermissionRepositoryInterface::class);
    $mockPermissions->shouldNotReceive('ensure');
    $mockPermissions->shouldNotReceive('all');
    $mockPermissions->shouldNotReceive('delete');

    $this->app->instance(ScreenDiscoveryScannerInterface::class, $mockScanner);
    $this->app->instance(PermissionRepositoryInterface::class, $mockPermissions);
    $this->app->detectEnvironment(fn (): string => 'production');

    try {
        $command = $this->artisan('usim:discover', ['--force' => true, '--manifest-only' => true]);
        assert($command instanceof PendingCommand);

        $command
            ->expectsOutput('Discovering USIM Screens...')
            ->expectsOutput('Found 1 screens.')
            ->expectsOutput('USIM manifest generated successfully!')
            ->assertSuccessful()
            ->execute();

        $manifestPath = usimScreensManifestPath();
        expect(File::exists($manifestPath))->toBeTrue();

        $cachedManifest = require $manifestPath;
        expect($cachedManifest)->toHaveKey(Login::class);
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
});
