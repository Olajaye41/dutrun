<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RemoteWorker extends Model
{
    protected $fillable = [
        'name',
        'breedj_number',
        'email',
        'position',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    public function clockIns(): HasMany
    {
        return $this->hasMany(RemoteWorkerClockIn::class);
    }
}
