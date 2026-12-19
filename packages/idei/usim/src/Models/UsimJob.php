<?php

declare(strict_types=1);

namespace Idei\Usim\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Eloquent model backing the vendor-first `usim_jobs` tracked async jobs table.
 *
 * @property string $id
 * @property string $job_class
 * @property string|null $queue
 * @property string $topic
 * @property string $status
 * @property int $progress
 * @property string|null $stage_label
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property string|null $correlation_id
 * @property string|null $actor_id
 * @property bool $notify_email
 * @property string|null $notify_email_address
 * @property CarbonInterface|null $notified_at
 * @property array<string, mixed>|null $payload
 * @property array<string, mixed>|null $result
 * @property string|null $error_message
 * @property CarbonInterface|null $started_at
 * @property CarbonInterface|null $finished_at
 * @property CarbonInterface|null $created_at
 * @property CarbonInterface|null $updated_at
 */
class UsimJob extends Model
{
    protected $table = 'usim_jobs';

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'id',
        'job_class',
        'queue',
        'topic',
        'status',
        'progress',
        'stage_label',
        'subject_type',
        'subject_id',
        'correlation_id',
        'actor_id',
        'notify_email',
        'notify_email_address',
        'notified_at',
        'payload',
        'result',
        'error_message',
        'started_at',
        'finished_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'progress' => 'integer',
            'notify_email' => 'boolean',
            'payload' => 'array',
            'result' => 'array',
            'notified_at' => 'datetime',
            'started_at' => 'datetime',
            'finished_at' => 'datetime',
        ];
    }
}
