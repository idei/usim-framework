<?php

return [
    'verification' => [
        'verify_button' => 'Verify',
        'resend_button' => 'Resend',
        'resend_countdown' => 'Resend (:seconds s)',
        'sending' => 'Sending...',
        'confirm_button' => 'Confirm',
        'confirming' => 'Checking...',
        'change_button' => 'Change',
        'verified_badge' => 'Verified',
        'code_placeholder' => ':length-digit code',
        'pending_hint' => 'Verify your email to enable submission.',
        'code_sent' => 'We sent a verification code to :email. It expires in :minutes minutes.',
        'verified_success' => 'Email verified successfully.',
        'errors' => [
            'invalid_email' => 'Please enter a valid email address.',
            'cooldown' => 'Please wait :seconds seconds before requesting a new code.',
            'code_required' => 'Please enter the verification code.',
            'code_expired' => 'The code has expired or does not exist. Request a new one.',
            'code_invalid' => 'Invalid code. :remaining attempts remaining.',
            'too_many_attempts' => 'Too many failed attempts. Please request a new code.',
            'not_verified' => 'You must verify your email address before continuing.',
            'send_failed' => 'Could not send the verification code. Please try again.',
        ],
    ],
];
