<?php

declare(strict_types=1);

use Idei\Usim\DTOs\ClientContext;
use Idei\Usim\Enums\InputMode;
use Idei\Usim\Enums\Orientation;
use Idei\Usim\Enums\ViewportSizeClass;

it('returns safe defaults when header is missing, malformed, or oversized', function () {
    $fromNull = ClientContext::fromHeader(null);
    expect($fromNull->platform)->toBe('web')
        ->and($fromNull->widthClass)->toBe(ViewportSizeClass::EXPANDED)
        ->and($fromNull->heightClass)->toBe(ViewportSizeClass::MEDIUM)
        ->and($fromNull->orientation)->toBe(Orientation::LANDSCAPE)
        ->and($fromNull->inputMode)->toBe(InputMode::POINTER)
        ->and($fromNull->timezone)->toBeNull()
        ->and($fromNull->locale)->toBeNull();

    expect(ClientContext::fromHeader('not-json'))->toEqual($fromNull);
    expect(ClientContext::fromHeader(str_repeat('a', ClientContext::MAX_HEADER_BYTES + 10)))->toEqual($fromNull);
});

it('parses two-axis mobile landscape context from JSON and b64 headers', function () {
    $payload = [
        'platform' => 'web',
        'width_class' => 'expanded',
        'height_class' => 'compact',
        'orientation' => 'landscape',
        'input_mode' => 'touch',
        'locale' => 'es_AR',
        'timezone' => 'America/Argentina/San_Juan',
        'capabilities' => [
            'color_scheme' => 'dark',
            'reduced_motion' => true,
            'high_contrast' => false,
            'hardware' => [
                'camera' => true,
                'code_scanner' => true,
                'passkeys' => true,
                'pedometer' => false,
            ],
        ],
    ];

    $json = (string) json_encode($payload);
    $fromPlain = ClientContext::fromHeader($json);
    $fromB64 = ClientContext::fromHeader('b64:'.base64_encode($json));

    foreach ([$fromPlain, $fromB64] as $ctx) {
        expect($ctx->isExpandedWidth())->toBeTrue()
            ->and($ctx->isCompactHeight())->toBeTrue()
            ->and($ctx->isLandscape())->toBeTrue()
            ->and($ctx->isTouch())->toBeTrue()
            ->and($ctx->locale)->toBe('es-ar')
            ->and($ctx->timezone)->toBe('America/Argentina/San_Juan')
            ->and($ctx->colorScheme())->toBe('dark')
            ->and($ctx->prefersReducedMotion())->toBeTrue()
            ->and($ctx->hasHardware('camera'))->toBeTrue()
            ->and($ctx->hasHardware('code_scanner'))->toBeTrue()
            ->and($ctx->hasHardware('passkeys'))->toBeTrue()
            ->and($ctx->hasHardware('pedometer'))->toBeFalse();
    }
});

it('supports viewport_class alias and rejects invalid timezones', function () {
    $ctx = ClientContext::fromArray([
        'viewport_class' => 'compact',
        'height_class' => 'medium',
        'orientation' => 'portrait',
        'timezone' => 'Invalid/Zone_Name',
    ]);

    expect($ctx->isCompactWidth())->toBeTrue()
        ->and($ctx->isPortrait())->toBeTrue()
        ->and($ctx->timezone)->toBeNull();
});

it('computes deterministic fingerprints independent of dimension order', function () {
    $ctx = ClientContext::fromArray([
        'width_class' => 'compact',
        'height_class' => 'medium',
        'orientation' => 'portrait',
        'input_mode' => 'touch',
    ]);

    $fpA = $ctx->fingerprint(['orientation', 'width_class', 'height_class']);
    $fpB = $ctx->fingerprint(['height_class', 'viewport_class', 'orientation']);

    expect($fpA)->toBe($fpB)
        ->and($fpA)->toBe('height_class=medium|orientation=portrait|width_class=compact');
});
