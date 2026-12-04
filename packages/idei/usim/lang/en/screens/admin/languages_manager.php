<?php

return [
    'title' => 'Languages',
    'menu_title' => 'Languages',
    'menu_label' => 'Languages',
    'icon' => 'globe',

    'labels' => [
        'master_title' => 'Languages',
        'empty_title' => 'No language selected',
        'empty_description' => 'Select a language from the left panel to configure its visibility and fallback role, or register a new language.',
        'fallback_notice' => 'This is the active fallback language. Promote another language to fallback before deactivating or deleting this one.',
    ],

    'actions' => [
        'new' => 'New',
        'empty_create' => 'Add language',
        'create' => 'Create language',
        'save' => 'Save changes',
        'cancel' => 'Reset',
        'delete' => 'Delete',
    ],

    'detail' => [
        'empty_heading' => 'Language Management',
        'creating_heading' => 'New language',
        'editing_heading' => 'Language: :item',
        'viewing_heading' => 'Language: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Search languages...',
            'empty_message' => 'No languages configured',
            'no_results_message' => 'No matching languages found',
        ],
    ],

    'fields' => [
        'code' => [
            'label' => 'ISO Code',
            'placeholder' => 'e.g. en, es, pt_BR',
        ],
        'name' => [
            'label' => 'English / System Name',
            'placeholder' => 'e.g. Spanish',
        ],
        'native_name' => [
            'label' => 'Native Name',
            'placeholder' => 'e.g. Español',
        ],
        'is_active' => [
            'label' => 'Enabled in language selector & translations',
        ],
        'is_fallback' => [
            'label' => 'Default fallback language',
        ],
    ],

    'badges' => [
        'fallback' => 'Fallback',
        'active' => 'Active',
        'inactive' => 'Inactive',
    ],

    'status' => [
        'ready' => 'Select a language to configure or add a new one',
        'creating' => 'Registering new language',
        'selected' => ':name (:code) · :status',
    ],

    'confirm_delete' => [
        'title' => 'Delete language',
        'message' => 'Are you sure you want to delete language ":item"?',
    ],

    'validation' => [
        'invalid_code' => 'Enter a valid language code (e.g. en, es, pt_BR).',
        'duplicate_code' => 'A language with this code already exists.',
        'required_name' => 'The language name is required.',
    ],

    'messages' => [
        'created' => 'Language created successfully.',
        'updated' => 'Language updated successfully.',
        'deleted' => 'Language deleted successfully.',
        'changes_discarded' => 'Unsaved changes discarded.',
        'not_found' => 'The requested language was not found.',
        'cannot_delete_fallback' => 'Cannot delete the active fallback language.',
        'validation_error' => 'Please review the highlighted language fields.',
    ],
];
