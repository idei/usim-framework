<?php

return [
    'title' => 'Units',
    'menu_title' => 'Units',
    'menu_label' => 'Units',
    'icon' => 'layout-grid',

    'labels' => [
        'master_title' => 'Units',
        'empty_title' => 'No unit selected',
        'empty_description' => 'Select an organizational unit from the left panel to edit its hierarchy, or create a new unit.',
        'system_notice' => 'This is a reserved system unit. System units cannot be modified or deleted.',
    ],

    'actions' => [
        'new' => 'New',
        'empty_create' => 'Add unit',
        'create' => 'Create unit',
        'save' => 'Save changes',
        'cancel' => 'Reset',
        'delete' => 'Delete',
    ],

    'detail' => [
        'empty_heading' => 'Organizational Units',
        'creating_heading' => 'New unit',
        'editing_heading' => 'Unit: :item',
        'viewing_heading' => 'Unit: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Search units...',
            'empty_message' => 'No units configured',
            'no_results_message' => 'No matching units found',
        ],
    ],

    'fields' => [
        'slug' => [
            'label' => 'Unit Slug',
            'placeholder' => 'e.g. engineering, branch_north',
        ],
        'type' => [
            'label' => 'Unit Type',
            'placeholder' => 'e.g. department, institute, team',
        ],
        'parent' => [
            'label' => 'Parent Unit',
            'placeholder' => 'Top-level unit (no parent)',
        ],
    ],

    'badges' => [
        'system' => 'System',
        'operational' => 'Operational',
    ],

    'status' => [
        'ready' => 'Select an organizational unit or add a new one',
        'creating' => 'Registering new organizational unit',
        'selected' => ':name (:slug) · :type',
    ],

    'confirm_delete' => [
        'title' => 'Delete organizational unit',
        'message' => 'Are you sure you want to delete unit ":item"? Any child units will become top-level units.',
    ],

    'validation' => [
        'invalid_slug' => 'Enter a valid unit slug (2-64 letters, numbers, underscores, or hyphens).',
        'duplicate_slug' => 'An organizational unit with this slug already exists.',
        'invalid_parent' => 'Select a valid operational parent unit without hierarchy cycles.',
    ],

    'messages' => [
        'created' => 'Organizational unit created successfully.',
        'updated' => 'Organizational unit updated successfully.',
        'deleted' => 'Organizational unit deleted successfully.',
        'changes_discarded' => 'Unsaved changes discarded.',
        'not_found' => 'The requested organizational unit was not found.',
        'cannot_delete_system' => 'Reserved system units cannot be deleted.',
        'validation_error' => 'Please review the highlighted unit fields.',
    ],
];
