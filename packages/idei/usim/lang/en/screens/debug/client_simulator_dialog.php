<?php

return [
    'title' => 'Client Context Simulator',
    'close' => 'Close',
    'presets' => [
        'real' => 'Real Device',
        'phone_portrait' => 'Phone Portrait',
        'phone_landscape' => 'Phone Landscape',
        'tablet' => 'Tablet',
        'desktop' => 'Desktop',
        'kiosk' => 'Kiosk / TV',
    ],
    'labels' => [
        'platform' => 'Platform',
        'width_class' => 'Width class',
        'height_class' => 'Height class',
        'orientation' => 'Orientation',
        'input_mode' => 'Input mode',
        'timezone' => 'Timezone',
        'theme' => 'Theme',
        'language' => 'Language',
        'direction' => 'Direction',
        'reduced_motion' => 'Reduced motion',
        'high_contrast' => 'High contrast',
        'hardware' => 'Simulated hardware capabilities',
    ],
    'orientation' => [
        'portrait' => 'Portrait',
        'landscape' => 'Landscape',
    ],
    'theme' => [
        'dark' => 'Dark',
        'light' => 'Light',
        'system' => 'System',
    ],
    'timezone' => [
        'browser' => 'Browser default',
    ],
    'hardware' => [
        'camera' => 'Camera',
        'microphone' => 'Microphone',
        'code_scanner' => 'QR / Barcode',
        'geolocation' => 'Geolocation',
        'motion' => 'Accelerometer',
        'passkeys' => 'Passkeys / Biometrics',
        'nfc' => 'NFC',
        'push_notifications' => 'Push',
        'haptics' => 'Haptics',
        'share' => 'Native Share',
    ],
    'css_note' => 'Overrides X-USIM-Client-Context (plus theme, language, and dir) in this tab only (sessionStorage) and frames compact/medium profiles to their simulated device viewport.',
    'inspector' => [
        'context_title' => 'Effective X-USIM-Client-Context',
        'storage_title' => 'Incoming Storage (local_* vs store_*, redacted)',
    ],
    'actions' => [
        'reset' => 'Reset to Real Device',
        'apply' => 'Apply',
        'apply_close' => 'Apply & Close',
    ],
    'messages' => [
        'applied' => 'Simulation applied: :summary',
        'reset' => 'Restored real device ClientContext.',
    ],
];
