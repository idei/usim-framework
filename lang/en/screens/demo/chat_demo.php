<?php

return [
    'title' => 'Real-Time Chat Demo',
    'menu_title' => 'Chat Demo (Reverb)',
    'icon' => 'chat',
    'labels' => [
        'title' => 'Real-Time Chat Demo',
        'subtitle' => 'Open this screen in two different browsers (or normal + incognito) signed in as authenticated users to test Signal-then-Sync broadcasting over Laravel Reverb.',
        'status' => 'Connecting...',
    ],
    'fields' => [
        'sender' => [
            'label' => 'Sender',
            'placeholder' => 'Your name',
        ],
        'message' => [
            'label' => 'Message',
            'placeholder' => 'Type a message and press Enter...',
        ],
    ],
    'actions' => [
        'send' => 'Send',
        'refresh' => 'Refresh',
        'clear' => 'Clear',
    ],
    'status' => [
        'realtime_ready' => 'Reverb WebSocket active · channel :channel · :count messages (last sync: :source)',
        'login_required' => 'Sign in to authorize private WebSocket channel :channel (:count messages)',
        'local_only' => 'Broadcasting disabled · local tab sync only · :count messages (last sync: :source)',
    ],
    'messages' => [
        'empty' => 'No messages yet. Send the first message to test live synchronization!',
        'you' => ':name (You)',
        'cleared' => 'Chat history cleared.',
    ],
    'validation' => [
        'message_required' => 'Please enter a message before sending.',
    ],
    'defaults' => [
        'guest_name' => 'Guest',
    ],
];
