<?php

return [
    'title' => 'Simulador de Contexto de Cliente',
    'close' => 'Cerrar',
    'presets' => [
        'real' => 'Dispositivo real',
        'phone_portrait' => 'Celular Vertical',
        'phone_landscape' => 'Celular Horizontal',
        'tablet' => 'Tablet',
        'desktop' => 'Escritorio',
        'kiosk' => 'Kiosk / TV',
    ],
    'labels' => [
        'platform' => 'Plataforma',
        'width_class' => 'Clase de ancho',
        'height_class' => 'Clase de alto',
        'orientation' => 'Orientación',
        'input_mode' => 'Modo de entrada',
        'timezone' => 'Zona horaria',
        'theme' => 'Tema',
        'language' => 'Idioma',
        'direction' => 'Dirección',
        'reduced_motion' => 'Movimiento reducido',
        'high_contrast' => 'Alto contraste',
        'hardware' => 'Capacidades de hardware simuladas',
    ],
    'orientation' => [
        'portrait' => 'Vertical (Portrait)',
        'landscape' => 'Horizontal (Landscape)',
    ],
    'theme' => [
        'dark' => 'Oscuro',
        'light' => 'Claro',
        'system' => 'Sistema',
    ],
    'timezone' => [
        'browser' => 'Por defecto del navegador',
    ],
    'hardware' => [
        'camera' => 'Cámara',
        'microphone' => 'Micrófono',
        'code_scanner' => 'Lector QR / Códigos',
        'geolocation' => 'Geolocalización',
        'motion' => 'Acelerómetro',
        'passkeys' => 'Passkeys / Biometría',
        'nfc' => 'NFC',
        'push_notifications' => 'Push',
        'haptics' => 'Vibración (Haptics)',
        'share' => 'Compartir nativo',
    ],
    'css_note' => 'Sobrescribe X-USIM-Client-Context (más tema, idioma y dirección) solo en esta pestaña (sessionStorage) y encuadra perfiles compact/medium al tamaño real del dispositivo simulado.',
    'inspector' => [
        'context_title' => 'X-USIM-Client-Context efectivo',
        'storage_title' => 'Storage entrante (local_* vs store_*, censurado)',
    ],
    'actions' => [
        'reset' => 'Volver al dispositivo real',
        'apply' => 'Aplicar',
        'apply_close' => 'Aplicar y cerrar',
    ],
    'messages' => [
        'applied' => 'Simulación aplicada: :summary',
        'reset' => 'Se restauró el ClientContext real del dispositivo.',
    ],
];
