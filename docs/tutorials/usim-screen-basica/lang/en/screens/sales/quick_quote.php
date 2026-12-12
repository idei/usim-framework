<?php

return [
    'title' => 'Quick Quote',
    'menu_title' => 'Quick Quote',
    'icon' => '📄',
    'labels' => [
        'title' => 'Quick Quote',
        'summary' => 'Enter an amount to calculate your quote.',
    ],
    'inputs' => [
        'amount' => [
            'label' => 'Base amount',
            'placeholder' => 'e.g. 250',
        ],
    ],
    'checkboxes' => [
        'vip' => [
            'label' => 'VIP Client (15% off)',
        ],
    ],
    'actions' => [
        'calculate' => 'Calculate',
        'reset' => 'Reset',
    ],
    'messages' => [
        'invalid_amount' => 'Please enter an amount greater than zero.',
        'quote_ready' => 'Estimated total: $:total',
        'calculated_toast' => 'Quote updated successfully.',
    ],
];
