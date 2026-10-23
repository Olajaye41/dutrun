<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ArtworkFile extends Model
{
    protected $fillable = [
        'job_ticket_id',
        'uploaded_by',
        'file_type',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'version',
        'approval_status',
        'notes',
    ];

    public function jobTicket()
    {
        return $this->belongsTo(JobTicket::class);
    }
}
