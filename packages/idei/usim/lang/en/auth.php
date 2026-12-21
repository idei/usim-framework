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
];
