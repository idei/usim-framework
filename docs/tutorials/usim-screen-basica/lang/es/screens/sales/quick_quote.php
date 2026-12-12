<?php

return [
    'title' => 'Cotizador Rápido',
    'menu_title' => 'Cotizador Rápido',
    'icon' => '📄',
    'labels' => [
        'title' => 'Cotizador Rápido',
        'summary' => 'Ingresa un monto para calcular la cotización.',
    ],
    'inputs' => [
        'amount' => [
            'label' => 'Monto base',
            'placeholder' => 'Ej. 250',
        ],
    ],
    'checkboxes' => [
        'vip' => [
            'label' => 'Cliente VIP (15% de descuento)',
        ],
    ],
    'actions' => [
        'calculate' => 'Calcular',
        'reset' => 'Limpiar',
    ],
    'messages' => [
        'invalid_amount' => 'Ingresa un monto mayor a cero.',
        'quote_ready' => 'Total estimado: $:total',
        'calculated_toast' => 'Cotización actualizada.',
    ],
];
