<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class JobTicket extends Model
{
    protected $fillable = [
        'job_no',
        'customer_id',
        'invoice_id',
        'created_by',
        'title',
        'description',
        'job_type',
        'priority',
        'current_stage',
        'overall_status',
        'payment_status',
        'deadline_at',
        'started_at',
        'completed_at',
        'delivered_at',
        'estimated_amount',
        'final_amount',
        'source',
        'tracking_token',
        'tracking_token_expires_at',
    ];

    protected function casts(): array
    {
        return [
            'deadline_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'delivered_at' => 'datetime',
            'tracking_token_expires_at' => 'datetime',
            'estimated_amount' => 'decimal:2',
            'final_amount' => 'decimal:2',
        ];
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function invoice()
    {
        return $this->belongsTo(Invoice::class);
    }

    public function items()
    {
        return $this->hasMany(JobItem::class);
    }

    public function assignments()
    {
        return $this->hasMany(JobAssignment::class);
    }

    public function stageLogs()
    {
        return $this->hasMany(JobStageLog::class);
    }

    public function files()
    {
        return $this->hasMany(ArtworkFile::class);
    }

    public function messages()
    {
        return $this->hasMany(InternalMessage::class);
    }

    public function deliveryRecords()
    {
        return $this->hasMany(DeliveryRecord::class);
    }

    public function feedback()
    {
        return $this->hasMany(ClientFeedback::class);
    }

    public function productionRuns()
    {
        return $this->hasMany(ProductionRun::class);
    }

    public function materialUsages()
    {
        return $this->hasMany(MaterialUsage::class);
    }

    public function auditLogs()
    {
        return $this->hasMany(OperationAuditLog::class);
    }

    public function machineSchedules()
    {
        return $this->hasMany(MachineSchedule::class);
    }
}
