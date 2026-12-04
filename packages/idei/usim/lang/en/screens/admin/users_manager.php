<?php

return [
    'title' => 'Users',
    'menu_title' => 'Users',
    'menu_label' => 'Users',
    'icon' => 'users',

    'labels' => [
        'master_title' => 'Users',
        'empty_title' => 'No user selected',
        'empty_description' => 'Select a user from the left panel to inspect or edit their details, or create a new user.',
        'lobby_banner' => '⚠️ Pending approval: this user is currently in the Lobby waiting to be assigned to an operational unit.',
    ],

    'actions' => [
        'new' => 'New',
        'empty_create' => 'Create new user',
        'create' => 'Create user',
        'save' => 'Save changes',
        'cancel' => 'Reset',
        'delete' => 'Delete',
        'approve_in_unit' => 'Approve in :unit',
        'approve_simple' => 'Approve user',
    ],

    'detail' => [
        'empty_heading' => 'User Management',
        'creating_heading' => 'New user',
        'editing_heading' => 'Editing: :item',
        'viewing_heading' => 'User: :item',
    ],

    'lists' => [
        'items' => [
            'search_placeholder' => 'Search users...',
            'empty_message' => 'No users available',
            'no_results_message' => 'No matching users found',
        ],
    ],

    'fields' => [
        'other_units' => [
            'label' => 'Other unit memberships',
            'placeholder' => 'No other unit memberships',
        ],
        'profile_image' => [
            'label' => 'Profile image',
        ],
        'name' => [
            'label' => 'Full name',
            'placeholder' => 'e.g. Jane Doe',
        ],
        'email' => [
            'label' => 'Email address',
            'placeholder' => 'e.g. jane@example.com',
        ],
        'password' => [
            'label' => 'Password',
            'placeholder' => 'Minimum 8 characters',
        ],
        'password_confirmation' => [
            'label' => 'Confirm password',
            'placeholder' => 'Repeat password',
        ],
        'roles' => [
            'label' => 'Assigned roles',
            'label_in_unit' => 'Roles in :unit',
        ],
        'send_reset_email' => [
            'label' => 'Send password reset email',
        ],
        'send_verification_email' => [
            'label' => 'Send email verification link',
        ],
    ],

    'status' => [
        'ready' => 'Select a user to edit or click New to register one',
        'creating' => 'Creating new user',
        'selected' => ':name · :status',
        'verified' => 'Email verified',
        'unverified' => 'Email unverified',
        'unit' => 'Unit: :unit',
    ],

    'confirm_delete' => [
        'title' => 'Delete user',
        'message' => 'Are you sure you want to delete ":item"? This action cannot be undone.',
    ],

    'messages' => [
        'created' => 'User created successfully.',
        'updated' => 'User updated successfully.',
        'deleted' => 'User deleted successfully.',
        'changes_discarded' => 'Original user values restored.',
        'not_found' => 'The requested user no longer exists.',
        'validation_error' => 'Please review the highlighted fields.',
    ],

    'table' => [
        'email' => 'Email',
        'name' => 'Name',
        'roles' => 'Roles',
        'units' => 'Units',
        'permission' => 'Permission',
        'updated' => 'Updated',
        'email_verified' => 'Verified',
    ],
];
