<?php

return [
    'username' => [
        'required' => 'The username field is required.',
        'no_spaces' => 'The username cannot contain spaces.',
        'no_leading_underscore' => 'The username cannot start with an underscore (_).',
        'length' => 'The username must be between :min and :max characters.',
        'invalid_format' => 'The username may only contain lowercase letters, numbers, and underscores (_), without special characters or spaces.',
        'reserved' => 'This username is reserved.',
        'taken' => 'This username is already taken.',
    ],
    'password' => [
        'min_length' => 'The password must be at least :min characters.',
        'max_length' => 'The password may not exceed :max characters.',
        'no_spaces' => 'The password cannot contain spaces.',
        'require_uppercase' => 'The password must include at least one uppercase letter.',
        'require_lowercase' => 'The password must include at least one lowercase letter.',
        'require_numbers' => 'The password must include at least one number.',
        'require_symbols' => 'The password must include at least one symbol.',
        'invalid_format' => 'The password does not meet the required format.',
        'help' => [
            'min_length' => 'At least :min characters',
            'uppercase' => 'at least one uppercase letter',
            'lowercase' => 'at least one lowercase letter',
            'numbers' => 'at least one number',
            'symbols' => 'at least one symbol',
            'no_spaces' => 'no spaces',
        ],
    ],
];
