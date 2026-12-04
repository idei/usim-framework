<?php

use Idei\Usim\Screens\Admin\UsersManager;
use Tests\TestCase;

it('handles users ItemList search clear after a non-empty term', function () {
    /** @var TestCase $this */
    $this->loginAs('root');

    $ui = uiScenario($this, UsersManager::class, ['reset' => true]);

    $list = $ui->component('lst_items');
    $listAction = (string) ($list->data()['action'] ?? '');

    $headers = ['X-USIM-Storage' => $ui->opaqueUsim()];

    $first = $this->getJson(
        '/api/ui-data?component_id='.$list->id().'&action='.urlencode($listAction).'&search=nonexistent_user_xyz',
        $headers
    );
    $first->assertOk();
    expect($first->json())->toBe([]);

    $second = $this->getJson(
        '/api/ui-data?component_id='.$list->id().'&action='.urlencode($listAction).'&search=',
        $headers
    );
    $second->assertOk();
    expect($second->json())->toBeArray()
        ->and(count($second->json()))->toBeGreaterThan(0);

    $ui->assertNoIssues();
});
