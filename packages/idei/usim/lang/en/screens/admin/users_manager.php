<?php

return [
    'title' => 'Users',
    'menu_title' => 'Users',
    'menu_label' => 'Users',
    'icon' => 'users',

    'labels' => [
        'master_title' => 'Users',
        'empty_title' => 'No user selected',
        'empty_description' => 'Select a user from the left panel to inspect or edit their details, or generate an invitation for a new user.',
        'lobby_banner' => '⚠️ Pending approval: this user is currently in the Lobby waiting to be assigned to an operational unit.',
    ],

    'actions' => [
        'new' => 'Invite',
        'refresh' => 'Refresh',
        'empty_create' => 'Invite new user',
        'create' => 'Generate invitation code',
        'generate_invitation' => 'Generate invitation code',
        'revoke_invitation' => 'Revoke code',
        'save' => 'Save changes',
        'cancel' => 'Reset',
        'delete' => 'Delete',
        'approve_in_unit' => 'Approve in :unit',
        'approve_simple' => 'Approve user',
    ],

    'detail' => [
        'empty_heading' => 'User Management',
        'creating_heading' => 'Invite new user',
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
        'pending_invitations' => [
            'label' => 'Active pending invitations',
            'placeholder' => 'No pending invitations in this unit',
        ],
        'invitation_label' => [
            'label' => 'Invitation reference (optional)',
            'placeholder' => 'e.g. For Jane Doe - Engineering',
        ],
        'invitation_code' => [
            'label' => 'Generated invitation code (share this code with the user)',
        ],
        'profile_image' => [
            'label' => 'Profile image',
        ],
        'name' => [
            'label' => 'Full name',
            'placeholder' => 'e.g. Jane Doe',
        ],
        'username' => [
            'label' => 'Username',
            'placeholder' => '@username',
        ],
        'email' => [
            'label' => 'Email address',
            'placeholder' => 'e.g. jane@example.com',
        ],
        'roles' => [
            'label' => 'Assigned roles',
            'label_in_unit' => 'Roles in :unit',
        ],
        'send_reset_email' => [
            'label' => 'Send password reset email',
        ],
    ],

    'invitation' => [
        'hint' => 'Roles: :roles · Unit: :unit · Expires: :expires. The user will enter it on Register and verify their own email.',
    ],

    'status' => [
        'ready' => 'Select a user to edit or click Invite to onboard one',
        'creating' => 'Generating user invitation',
        'selected' => ':name · :email',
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
        'invitation_created' => 'Invitation code generated: :code',
        'invitation_revoked' => 'Invitation revoked successfully.',
        'invitation_not_found' => 'The invitation no longer exists or was already used.',
        'refreshed' => 'Users list refreshed.',
        'external_update' => 'This user was updated elsewhere. Click Refresh to load the latest version.',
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
    ],
];
