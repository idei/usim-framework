<?php

use App\Services\User\UserMasterDetailService;
use App\UI\Screens\Admin\UsersManager;

it('filters users via ItemList data endpoint without backend errors', function () {
    /** @var \Tests\TestCase $this */
    $this->loginAs('root');

    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    $list = $ui->component('lst_items');
    $listAction = (string) ($list->data()['action'] ?? '');

    $response = $this->getJson(
        '/api/ui-data?component_id='.$list->id().'&action='.urlencode($listAction).'&search=root',
        ['X-USIM-Storage' => $ui->opaqueUsim()]
    );

    $response->assertOk();
    expect($response->json())->toBeArray()
        ->and(count($response->json()))->toBeGreaterThan(0);

    $service = app(UserMasterDetailService::class);
    $filtered = $service->list('root');
    expect($filtered->count())->toBeGreaterThan(0);

    $ui->assertNoIssues();
});
