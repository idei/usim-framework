<?php

return [
    'status' => [
        'queued' => 'Queued',
        'running' => 'Running',
        'completed' => 'Completed',
        'failed' => 'Failed',
        'cancelled' => 'Cancelled',
    ],

    'columns' => [
        'status' => 'Job Status',
    ],

    'actions' => [
        'run' => 'Run async task',
        'notify_email' => 'Notify me by email when finished',
        'retry' => 'Retry',
        'cancel' => 'Cancel',
    ],

    'labels' => [
        'idle' => 'Idle',
    ],

    'messages' => [
        'dispatched' => 'Background task queued.',
        'cancelled' => 'Background task cancelled.',
        'retried' => 'Background task re-queued.',
        'failed' => 'Background task failed.',
    ],

    'mail' => [
        'completed_subject' => 'Task completed: :job',
        'failed_subject' => 'Task failed: :job',
        'greeting' => 'Hello!',
        'completed_body' => 'Your background task ":job" finished successfully.',
        'failed_body' => 'Your background task ":job" failed before completing.',
        'stage_detail' => 'Stage: :stage',
        'error_detail' => 'Error: :error',
        'action_open' => 'Open screen',
    ],
];
