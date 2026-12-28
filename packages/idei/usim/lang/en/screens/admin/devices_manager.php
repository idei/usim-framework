<?php

return [
    'title' => 'Devices',
    'menu_title' => 'Devices',
    'menu_label' => 'Devices',
    'icon' => 'monitor',

    'labels' => [
        'master_title' => 'Devices',
        'empty_title' => 'No device selected',
        'empty_description' => 'Select a device from the left panel to edit its units, roles, or pairing status, or register a new device.',
        'pairing_title' => 'PIN Pairing',
        'pairing_instruction' => 'Enter the 4-digit PIN displayed on the device screen to authorize and link it.',
        'api_key_title' => 'IoT API Key',
    ],

    'scopes' => [
        'institutional' => 'Institutional / Shared',
        'personal' => 'Personal (Bound to User)',
        'personal_short' => 'Personal',
    ],

    'provisioning_modes' => [
        'pairing' => 'PIN Pairing (Interactive)',
        'api_key' => 'API Key (Headless IoT)',
    ],

    'actions' => [
        'new' => 'New',
        'empty_create' => 'Register new device',
        'create' => 'Create device',
        'save' => 'Save changes',
        'cancel' => 'Reset',
        'delete' => 'Delete',
        'pair_device' => 'Pair with PIN',
        'unpair' => 'Unpair',
        'generate_api_key' => 'Generate API Key',
        'rotate_api_key' => 'Rotate API Key',
        'revoke_api_key' => 'Revoke API Key',
    ],

    'detail' => [
        'empty_heading' => 'Device Management',
        'creating_heading' => 'New device',
        'editing_heading' => 'Editing: :item',
        'viewing_heading' => 'Device: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Search devices...',
            'empty_message' => 'No devices registered',
            'no_results_message' => 'No matching devices found',
        ],
    ],

    'fields' => [
        'name' => [
            'label' => 'Device name',
            'placeholder' => 'e.g. Main Hall Smart TV',
        ],
        'scope' => [
            'label' => 'Device scope',
        ],
        'provisioning_mode' => [
            'label' => 'Provisioning mode',
        ],
        'owner_user' => [
            'label' => 'Owner user',
            'placeholder' => 'Select the human user for this personal device',
        ],
        'units' => [
            'label' => 'Assigned units',
        ],
        'roles' => [
            'label' => 'Device roles',
        ],
        'pin' => [
            'label' => 'Pairing PIN',
            'placeholder' => 'e.g. 4419',
        ],
    ],

    'status' => [
        'paired' => 'Paired',
        'unpaired' => 'Unpaired',
        'paired_badge' => '✅ Paired',
        'unpaired_badge' => '⚠️ Unpaired',
        'ready' => 'Select a device to manage or register a new one',
        'creating' => 'Registering new device',
        'selected' => ':name · :status · :units',
        'api_key_active' => 'Active API key prefix: :prefix… (secret is stored hashed)',
        'api_key_none' => 'No active API key issued yet.',
    ],

    'confirm_delete' => [
        'title' => 'Delete device',
        'message' => 'Are you sure you want to delete device ":item"?',
    ],

    'messages' => [
        'created' => 'Device created successfully.',
        'updated' => 'Device updated successfully.',
        'deleted' => 'Device deleted successfully.',
        'changes_discarded' => 'Original device values restored.',
        'not_found' => 'Device not found.',
        'validation_error' => 'Please review the highlighted fields.',
        'pin_length_error' => 'The PIN must be exactly 4 digits.',
        'invalid_pin' => 'The entered PIN is incorrect, expired, or not awaiting pairing.',
        'paired_success' => 'Device has been paired successfully!',
        'unpaired' => 'Device unpaired successfully.',
        'cannot_delete_paired' => 'Unpair the device before deleting it.',
        'api_key_generated' => 'IoT API key generated successfully.',
        'api_key_generated_once' => 'Copy this API key now (shown only once): :key',
        'api_key_revoked' => 'IoT API key revoked successfully.',
    ],

    'unit_institutional' => '🏛️ Institutional (All)',

    'table' => [
        'name' => 'Device',
        'status' => 'Status',
        'units' => 'Units',
        'roles' => 'Roles',
        'updated_at' => 'Updated',
    ],

    'modal' => [
        'edit_title' => 'Manage Device',
        'create_title' => 'New Device',
        'pairing_title' => 'Pair Device',
        'select_device' => 'Select Device',
        'update_button' => 'Update',
        'add_button' => 'New Device',
        'no_devices_available' => 'No devices registered',
    ],
];
