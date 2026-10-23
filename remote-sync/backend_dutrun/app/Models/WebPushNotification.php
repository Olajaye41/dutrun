<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class WebPushNotification extends Model
{
    protected $fillable = [
        'title',
        'body',
        'icon',
        'url',
        'target',
        'sent_by',
        'sent_count',
        'success_count',
        'failure_count',
    ];

    protected function casts(): array
    {
        return [
            'sent_count' => 'integer',
            'success_count' => 'integer',
            'failure_count' => 'integer',
        ];
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }
}
