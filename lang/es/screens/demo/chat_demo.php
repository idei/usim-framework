<?php

return [
    'title' => 'Demo de Chat en Tiempo Real',
    'menu_title' => 'Chat Demo (Reverb)',
    'icon' => 'chat',
    'labels' => [
        'title' => 'Demo de Chat en Tiempo Real',
        'subtitle' => 'Abre esta pantalla en dos navegadores distintos (o normal + incógnito) con sesión iniciada para comprobar el broadcasting Signal-then-Sync vía Laravel Reverb.',
        'status' => 'Conectando...',
    ],
    'fields' => [
        'sender' => [
            'label' => 'Remitente',
            'placeholder' => 'Tu nombre',
        ],
        'message' => [
            'label' => 'Mensaje',
            'placeholder' => 'Escribe un mensaje y pulsa Enter...',
        ],
    ],
    'actions' => [
        'send' => 'Enviar',
        'refresh' => 'Actualizar',
        'clear' => 'Limpiar',
    ],
    'status' => [
        'realtime_ready' => 'WebSocket Reverb activo · canal :channel · :count mensajes (última sincro: :source)',
        'login_required' => 'Inicia sesión para autorizar el canal privado :channel (:count mensajes)',
        'local_only' => 'Broadcasting desactivado · solo sincronización local · :count mensajes (última sincro: :source)',
    ],
    'messages' => [
        'empty' => 'Aún no hay mensajes. ¡Envía el primero para probar la sincronización en vivo!',
        'you' => ':name (Tú)',
        'cleared' => 'Historial del chat limpiado.',
    ],
    'validation' => [
        'message_required' => 'Escribe un mensaje antes de enviar.',
    ],
    'defaults' => [
        'guest_name' => 'Invitado',
    ],
];
