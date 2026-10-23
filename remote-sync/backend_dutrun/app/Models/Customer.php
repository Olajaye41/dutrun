<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Customer extends Model
{
    protected $fillable = [
        'name',
        'company_name',
        'email',
        'phone',
        'address',
        'relationship_history',
        'last_contacted_at',
        'next_follow_up_at',
        'sales_stage',
        'sales_stage_started_at',
        'sales_stage_changed_at',
        'sales_stage_changed_by',
        'sales_owner_id',
        'sales_source',
        'sales_contact_name',
        'sales_qualification_notes',
        'sales_next_step',
        'sales_deal_value',
        'sales_expected_close_date',
        'sales_decision_maker_name',
        'sales_evaluation_criteria',
        'sales_probability',
        'sales_last_activity_at',
        'sales_closed_outcome',
        'sales_contract_signed_at',
        'sales_final_value',
        'sales_products_services',
        'sales_loss_reason',
        'sales_loss_competitor',
        'sales_close_notes',
    ];

    protected function casts(): array
    {
        return [
            'last_contacted_at' => 'datetime',
            'next_follow_up_at' => 'datetime',
            'sales_stage_started_at' => 'datetime',
            'sales_stage_changed_at' => 'datetime',
            'sales_expected_close_date' => 'date',
            'sales_last_activity_at' => 'datetime',
            'sales_contract_signed_at' => 'datetime',
            'sales_deal_value' => 'decimal:2',
            'sales_final_value' => 'decimal:2',
            'sales_probability' => 'integer',
        ];
    }

    public function invoices()
    {
        return $this->hasMany(Invoice::class);
    }

    public function jobTickets()
    {
        return $this->hasMany(JobTicket::class);
    }

    public function salesActivities()
    {
        return $this->hasMany(SalesActivity::class);
    }

    public function salesPipelineLogs()
    {
        return $this->hasMany(SalesPipelineStageLog::class);
    }

    public function salesOwner()
    {
        return $this->belongsTo(User::class, 'sales_owner_id');
    }

    public function salesStageChangedBy()
    {
        return $this->belongsTo(User::class, 'sales_stage_changed_by');
    }
}
