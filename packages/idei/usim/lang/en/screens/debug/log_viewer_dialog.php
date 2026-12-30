<?php

return [
    'title' => 'Application Logs',
    'close' => 'Close',
    'labels' => [
        'file' => 'Log file',
        'level' => 'Level',
        'lines' => 'Last lines',
        'interval' => 'Every',
        'auto_refresh' => 'Auto',
    ],
    'levels' => [
        'all' => 'All levels',
        'error' => 'Error',
        'warning' => 'Warning',
        'notice' => 'Notice',
        'info' => 'Info',
        'debug' => 'Debug',
    ],
    'intervals' => [
        '2' => '2s',
        '5' => '5s',
        '10' => '10s',
        '30' => '30s',
        '60' => '60s',
    ],
    'actions' => [
        'refresh' => 'Refresh',
        'clear' => 'Clear log',
        'confirm_clear' => 'Yes, clear log',
        'cancel_clear' => 'Cancel',
    ],
    'confirm' => [
        'clear_message' => 'This will truncate the contents of ":file" without deleting the file. Continue?',
    ],
    'messages' => [
        'no_files' => 'No .log files found in storage/logs.',
        'empty' => 'This log file has no entries matching the current filter.',
        'cleared' => 'Log file ":file" cleared successfully.',
        'clear_failed' => 'Could not clear log file ":file".',
        'select_file' => 'Select a log file first.',
        'meta' => ':file · :size · :shown/:matched lines · updated :time',
        'meta_truncated' => ':file · :size (last 2 MB) · :shown/:matched lines · updated :time',
        'meta_empty' => 'No log file selected',
    ],
];
