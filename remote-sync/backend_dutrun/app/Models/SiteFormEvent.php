<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SiteFormEvent extends Model
{
    protected $fillable = [
        'visited_at',
        'path',
        'session_id',
        'form_id',
        'form_name',
        'fields_filled',
        'field_times',
        'last_field',
        'total_time_seconds',
        'is_submitted',
        'is_abandoned',
    ];

    protected function casts(): array
    {
        return [
            'visited_at' => 'datetime',
            'fields_filled' => 'array',
            'field_times' => 'array',
            'total_time_seconds' => 'integer',
            'is_submitted' => 'boolean',
            'is_abandoned' => 'boolean',
        ];
    }
}
