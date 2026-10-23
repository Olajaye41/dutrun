<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteVisit extends Model
{
    protected $fillable = [
        'visited_at',
        'path',
        'page_title',
        'referrer_host',
        'source',
        'medium',
        'campaign',
        'session_id',
        'device_type',
        'duration_seconds',
        'scroll_depth',
    ];

    protected function casts(): array
    {
        return [
            'visited_at' => 'datetime',
            'duration_seconds' => 'integer',
            'scroll_depth' => 'integer',
        ];
    }
}
