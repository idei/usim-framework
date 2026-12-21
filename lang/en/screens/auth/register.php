<?php

return [
    'menu_title' => 'Register',
    'icon' => '📝',
    'title' => 'Create Account',
    'description' => 'Fill in your details to register',
    'name' => [
        'label' => 'Name',
        'placeholder' => 'Enter your name',
    ],
    'photo' => [
        'label' => 'Photo',
    ],
    'username' => [
        'label' => 'Username',
        'placeholder' => 'e.g. john_smith',
        'taken' => 'This username is already taken.',
    ],
    'email' => [
        'label' => 'Email',
        'placeholder' => 'Enter your email',
    ],
    'password' => [
        'label' => 'Password',
        'placeholder' => 'Enter your password',
    ],
    'confirm_password' => [
        'label' => 'Confirm password',
        'placeholder' => 'Confirm your password',
    ],
    'invitation' => [
        'toggle' => 'Have an invitation code?',
        'label' => 'Invitation code',
        'placeholder' => 'e.g. INV-7K2M-9X4P',
        'apply' => 'Apply',
        'applied' => 'Valid invitation · Roles: :roles · Unit: :unit',
        'invalid' => 'The invitation code is invalid or has expired.',
    ],
    'accept_terms' => 'I accept the terms and conditions',
    'read_terms' => 'Read terms and conditions',
    'actions' => [
        'submit' => 'Register',
        'cancel' => 'Cancel',
        'login' => 'Already have an account? Sign in',
    ],
    'email_already_registered' => 'This email address is already registered.',
    'terms_required' => 'You must accept the terms and conditions to register.',
    'validation_errors' => 'Please correct the errors in the form.',
    'success' => 'User registered successfully.',
];
