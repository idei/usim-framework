<?php

return [
    'labels' => [
        'title' => 'My Personal Devices',
        'description' => 'Pair a personal device (VR headset, assistive device, or tablet) using the 4-digit PIN shown on its screen. Paired devices act on your behalf with restricted safe scopes.',
        'list_title' => 'Linked devices',
        'pair_title' => 'Pair a new personal device',
    ],
    'fields' => [
        'device_name' => [
            'label' => 'Device name',
            'placeholder' => 'e.g. Living Room VR Headset',
        ],
        'pin' => [
            'label' => '4-digit PIN',
            'placeholder' => 'e.g. 4821',
        ],
        'revoke_device' => [
            'label' => 'Device to revoke',
        ],
    ],
    'actions' => [
        'pair_personal_device' => 'Pair device',
        'revoke_personal_device' => 'Revoke',
    ],
    'status' => [
        'paired' => 'Paired',
        'unpaired' => 'Pending',
    ],
    'messages' => [
        'empty' => 'You have no personal devices linked yet.',
        'unauthenticated' => 'You must be signed in to manage personal devices.',
        'name_required' => 'Please enter a name for the device.',
        'select_device' => 'Please select a device to revoke.',
        'paired_success' => 'Personal device paired successfully.',
        'revoked' => 'Personal device revoked successfully.',
        'revoke_failed' => 'Could not revoke the selected device.',
        'disabled' => 'Personal devices are disabled in the current configuration.',
        'self_disabled' => 'Self-pairing personal devices is disabled. Contact an administrator.',
        'assisted_disabled' => 'Assisted pairing is disabled in the current configuration.',
    ],
];
