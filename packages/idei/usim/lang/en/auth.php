<?php

return [
    'username' => [
        'required' => 'The username field is required.',
        'length' => 'The username must be between :min and :max characters.',
        'invalid_format' => 'The username may only contain lowercase letters, numbers, dots, underscores, and hyphens.',
        'reserved' => 'This username is reserved.',
        'taken' => 'This username is already taken.',
    ],
];
