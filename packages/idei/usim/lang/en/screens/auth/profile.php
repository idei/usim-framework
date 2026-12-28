<?php

return [
    'menu_title' => 'Profile',
    'icon' => '👤',
    'unauthenticated' => 'You must be signed in to view your profile.',
    'actions' => [
        'change_email' => 'Change email',
        'change_password' => 'Change Password',
        'personal_devices' => 'My Personal Devices',
        'save' => 'Save Changes',
    ],
    'change_email' => [
        'title' => 'Change email address',
        'current_password_label' => 'Current password',
        'current_password_placeholder' => 'Enter your current password',
        'new_email_label' => 'New email address',
        'new_email_placeholder' => 'Enter your new email',
        'confirm' => 'Confirm change',
        'cancel' => 'Cancel',
        'success' => 'Email address updated successfully.',
        'errors' => [
            'invalid_password' => 'The current password is incorrect.',
            'same_email' => 'The new email must be different from your current email.',
            'email_taken' => 'This email address is already in use by another account.',
        ],
    ],
    'change_password' => [
        'title' => 'Change password',
        'current_password_label' => 'Current password',
        'current_password_placeholder' => 'Enter your current password',
        'new_password_label' => 'New password',
        'new_password_placeholder' => 'Minimum 8 characters',
        'confirm_password_label' => 'Repeat new password',
        'confirm_password_placeholder' => 'Repeat your new password',
        'confirm' => 'Update password',
        'cancel' => 'Cancel',
        'success' => 'Password updated successfully.',
        'errors' => [
            'invalid_current' => 'The current password is incorrect.',
            'min_length' => 'The new password must be at least 8 characters.',
            'same_password' => 'The new password must be different from your current password.',
            'mismatch' => 'The new passwords do not match.',
        ],
    ],
    'change_password_button' => '🔒 Change Password',
    'email' => [
        'label' => 'Email',
    ],
    'email_label' => 'Email',
    'name' => [
        'label' => 'Full Name',
        'placeholder' => 'Your full name',
    ],
    'username' => [
        'label' => 'Username',
        'placeholder' => 'e.g. john_smith',
    ],
    'name_label' => 'Full Name',
    'name_placeholder' => 'Your full name',
    'photo' => [
        'label' => 'Profile Picture',
    ],
    'photo_label' => 'Profile Picture',
    'save_button' => '💾 Save Changes',
    'save_error' => 'Error saving profile: :error',
    'save_success' => 'Profile updated',
    'section_title' => '👤 Profile Settings',
    'title' => 'My Profile',
    'toast' => [
        'save_error' => 'Error saving profile: :message',
        'unauthenticated' => 'You must be signed in to perform this action.',
        'updated' => 'Profile updated',
    ],
    'validation' => [
        'name_required' => 'Name is required',
    ],
];
