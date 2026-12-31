<?php

return [
    'mail' => [
        'subject' => 'Your permissions have been updated - :app',
        'greeting' => 'Hello :name,',
        'intro' => 'Your account roles or permissions in :app have been updated.',
        'intro_unit' => 'Your roles or permissions in the unit :unit (:app) have been updated.',
        'intro_role' => 'Permissions for the role :role assigned to your account in :app have been updated.',
        'added_roles' => 'Added roles',
        'removed_roles' => 'Removed roles',
        'added_permissions' => 'Added permissions',
        'removed_permissions' => 'Removed permissions',
        'changed_by' => 'Change made by :actor.',
        'cta' => 'Open :app',
        'footer' => 'This is an automated security notification from :app.',
    ],
    'toast' => [
        'updated' => 'Your permissions have been updated.',
        'updated_unit' => 'Your permissions in :unit have been updated.',
        'updated_role' => 'Permissions for your role :role have been updated.',
        'revoked_redirect' => 'Access to the current screen was revoked. Redirected to your home screen.',
    ],
];
