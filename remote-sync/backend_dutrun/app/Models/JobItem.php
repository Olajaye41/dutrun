<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobItem extends Model
{
    protected $fillable = [
        'job_ticket_id',
        'description',
        'quantity',
        'unit',
        'specifications',
        'estimated_cost',
        'unit_price',
        'total_price',
    ];
}
