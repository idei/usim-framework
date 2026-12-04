<?php

return [
    'title' => 'Roles',
    'menu_title' => 'Roles',
    'menu_label' => 'Roles',
    'icon' => 'shield-check',

    'labels' => [
        'master_title' => 'Roles',
        'empty_title' => 'No role selected',
        'empty_description' => 'Select a role from the left panel to review and assign its permissions.',
        'no_description' => 'No description available for this role.',
        'home_screen' => 'Home screen: :screen',
        'guard' => 'Guard: :guard',
        'priority' => 'Priority #:priority',
    ],

    'actions' => [
        'save' => 'Save permissions',
        'cancel' => 'Reset',
    ],

    'detail' => [
        'empty_heading' => 'Roles & Permissions',
        'creating_heading' => 'New role',
        'editing_heading' => 'Role: :item',
        'viewing_heading' => 'Role: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Search roles...',
            'empty_message' => 'No roles available',
            'no_results_message' => 'No matching roles found',
        ],
        'permissions' => [
            'title' => 'Role permissions',
            'search_placeholder' => 'Filter permissions...',
            'empty_message' => 'No permissions available for this guard',
            'no_results_message' => 'No matching permissions found',
        ],
    ],

    'status' => [
        'ready' => 'Select a role to manage its permissions',
        'selected' => ':role (:guard) · :count permission(s) selected',
    ],

    'validation' => [
        'invalid_name' => 'Enter a valid role identifier (2-64 alphanumeric characters).',
        'duplicate_name' => 'A role with this identifier already exists for the selected guard.',
    ],

    'messages' => [
        'created' => 'Role created successfully.',
        'updated' => 'Role permissions saved successfully.',
        'deleted' => 'Role deleted successfully.',
        'changes_discarded' => 'Original role permissions restored.',
        'not_found' => 'The requested role no longer exists.',
        'cannot_delete_system' => 'System roles cannot be deleted.',
        'validation_error' => 'Please review the highlighted role fields.',
    ],

    'table' => [
        'name' => 'Role',
        'guard' => 'Guard',
        'home_screen' => 'Home Screen',
        'priority' => 'Priority',
        'permission_name' => 'Role permissions',
        'permission_description' => 'Description',
    ],
];
