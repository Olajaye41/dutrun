<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RemoteWorkerClockIn extends Model
{
    protected $fillable = [
        'remote_worker_id',
        'work_date',
        'code_hash',
        'code_encrypted',
        'code_generated_at',
        'expires_at',
        'clocked_in_at',
        'clock_in_ip',
        'clock_in_user_agent',
    ];

    protected function casts(): array
    {
        return [
            'work_date' => 'date',
            'code_generated_at' => 'datetime',
            'expires_at' => 'datetime',
            'clocked_in_at' => 'datetime',
        ];
    }

    public function remoteWorker(): BelongsTo
    {
        return $this->belongsTo(RemoteWorker::class);
    }
}
