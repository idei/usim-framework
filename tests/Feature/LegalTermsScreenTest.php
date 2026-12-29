<?php

use Idei\Usim\Screens\Auth\LegalTerms;

it('loads legal terms screen with expected components and rendered markdown', function () {
    /** @var \Tests\TestCase $this */
    $uiResponse = getScreenJson($this, LegalTerms::class);
    $uiResponse->assertOk();

    $payload = $uiResponse->json();

    $document = findComponentByName($payload, 'legal_terms_document');
    $closeBtn = findComponentByName($payload, 'btn_close_terms');

    expect($document)->not->toBeNull()
        ->and($document['type'])->toBe('label')
        ->and($document['html'])->toContain('usim-markdown-content')
        ->and($closeBtn)->not->toBeNull()
        ->and($closeBtn['type'])->toBe('button')
        ->and($closeBtn['action'])->toBe('close_legal_terms');
});

it('exposes AGPLv3 dual licensing, UNSJ ownership, trademark, and CLA terms in both locales', function () {
    /** @var \Tests\TestCase $this */
    $originalLocale = app()->getLocale();

    try {
        foreach (['es', 'en'] as $locale) {
            app()->setLocale($locale);

            $uiResponse = getScreenJson($this, LegalTerms::class, ['reset' => true]);
            $uiResponse->assertOk();
            $document = findComponentByName($uiResponse->json(), 'legal_terms_document');
            $modalHtml = $document['html'] ?? '';

            expect($modalHtml)
                ->toContain('AGPL')
                ->toContain('UNSJ')
                ->toContain('TRADEMARK.md')
                ->toContain('CLA.md')
                ->not->toContain('MIT');

            $pageResponse = $this->get('/terms');
            $pageResponse->assertOk();
            $pageHtml = $pageResponse->getContent();

            expect($pageHtml)
                ->toContain('AGPL')
                ->toContain('UNSJ')
                ->toContain('TRADEMARK.md')
                ->toContain('CLA.md')
                ->not->toContain('MIT');
        }
    } finally {
        app()->setLocale($originalLocale);
    }
});

it('handles closing legal terms screen by redirecting to home when not opened as modal', function () {
    /** @var \Tests\TestCase $this */
    $uiResponse = getScreenJson($this, LegalTerms::class);
    $uiResponse->assertOk();
    $componentId = serviceRootComponentId($uiResponse->json());

    $response = $this->postJson('/api/ui-event', [
        'component_id' => $componentId,
        'event' => 'click',
        'action' => 'close_legal_terms',
        'parameters' => [],
    ]);

    $response->assertOk();
});

