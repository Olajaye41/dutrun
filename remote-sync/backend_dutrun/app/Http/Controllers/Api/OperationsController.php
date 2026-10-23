<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\CustomerArtworkApprovalRequestedMail;
use App\Mail\CustomerJobTrackingMail;
use App\Mail\OperationalNotificationMail;
use App\Models\ArtworkFile;
use App\Models\ClientFeedback;
use App\Models\Customer;
use App\Models\DeliveryRecord;
use App\Models\Department;
use App\Models\InternalMessage;
use App\Models\InternalNotification;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\InvoicePayment;
use App\Models\JobAssignment;
use App\Models\JobStageLog;
use App\Models\JobTicket;
use App\Models\Machine;
use App\Models\MachineSchedule;
use App\Models\MaterialPurchaseOrder;
use App\Models\MaterialStock;
use App\Models\MaterialUsage;
use App\Models\OperationAuditLog;
use App\Models\ProductionRun;
use App\Models\SalesActivity;
use App\Models\SalesPipelineStageLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OperationsController extends Controller
{
    private const SALES_STAGES = ['lead', 'prospect', 'proposal', 'closed'];

    private const SALES_STAGE_PROBABILITIES = [
        'lead' => 10,
        'prospect' => 35,
        'proposal' => 65,
        'closed' => 100,
    ];

    private const JOB_STATUSES = [
        'draft',
        'new',
        'awaiting_payment',
        'queued',
        'in_design',
        'awaiting_management_approval',
        'awaiting_client_approval',
        'design_approved',
        'in_printing',
        'quality_check',
        'in_finishing',
        'ready_for_delivery',
        'out_for_delivery',
        'delivered',
        'completed',
        'on_hold',
        'cancelled',
    ];

    private const STATUS_TRANSITIONS = [
        'draft' => ['new', 'cancelled'],
        'new' => ['awaiting_payment', 'queued', 'in_design', 'on_hold', 'cancelled'],
        'awaiting_payment' => ['queued', 'on_hold', 'cancelled'],
        'queued' => ['in_design', 'in_printing', 'on_hold', 'cancelled'],
        'in_design' => ['awaiting_management_approval', 'awaiting_client_approval', 'design_approved', 'on_hold', 'cancelled'],
        'awaiting_management_approval' => ['awaiting_client_approval', 'in_design', 'on_hold', 'cancelled'],
        'awaiting_client_approval' => ['design_approved', 'in_design', 'on_hold', 'cancelled'],
        'design_approved' => ['in_design', 'awaiting_client_approval', 'in_printing', 'in_finishing', 'ready_for_delivery', 'on_hold', 'cancelled'],
        'in_printing' => ['quality_check', 'in_finishing', 'on_hold', 'cancelled'],
        'quality_check' => ['in_printing', 'in_finishing', 'on_hold', 'cancelled'],
        'in_finishing' => ['ready_for_delivery', 'on_hold', 'cancelled'],
        'ready_for_delivery' => ['out_for_delivery', 'delivered', 'on_hold', 'cancelled'],
        'out_for_delivery' => ['delivered', 'on_hold', 'cancelled'],
        'delivered' => ['completed'],
        'completed' => [],
        'cancelled' => [],
        'on_hold' => ['queued', 'in_design', 'in_printing', 'in_finishing', 'ready_for_delivery', 'out_for_delivery', 'cancelled'],
    ];

    public function dashboard(): JsonResponse
    {
        $now = now();

        $activeStatuses = collect(self::JOB_STATUSES)
            ->reject(fn (string $status) => in_array($status, ['completed', 'cancelled'], true))
            ->values();

        $departmentProductivity = Department::query()
            ->leftJoin('job_assignments', 'departments.id', '=', 'job_assignments.department_id')
            ->select('departments.id', 'departments.name', 'departments.slug')
            ->selectRaw('COUNT(job_assignments.id) as assigned_jobs')
            ->selectRaw("SUM(CASE WHEN job_assignments.status = 'completed' THEN 1 ELSE 0 END) as completed_assignments")
            ->groupBy('departments.id', 'departments.name', 'departments.slug')
            ->orderBy('departments.sort_order')
            ->get();

        return response()->json([
            'stats' => [
                'active_jobs' => JobTicket::query()->whereIn('overall_status', $activeStatuses)->count(),
                'completed_jobs' => JobTicket::query()->where('overall_status', 'completed')->count(),
                'delayed_jobs' => JobTicket::query()
                    ->whereNotIn('overall_status', ['completed', 'cancelled'])
                    ->whereNotNull('deadline_at')
                    ->where('deadline_at', '<', $now)
                    ->count(),
                'pending_approvals' => JobTicket::query()->where('overall_status', 'awaiting_client_approval')->count(),
                'jobs_currently_printing' => JobTicket::query()->where('overall_status', 'in_printing')->count(),
                'revenue_total' => (float) Invoice::query()->whereIn('status', ['SENT', 'PAID'])->sum('total'),
                'revenue_received' => (float) Invoice::query()->whereIn('status', ['SENT', 'PAID'])->sum('received'),
                'revenue_outstanding' => (float) Invoice::query()->whereIn('status', ['SENT', 'PAID'])->sum('balance'),
                'active_machines' => Machine::query()->where('is_active', true)->count(),
                'low_stock_items' => MaterialStock::query()
                    ->where('is_active', true)
                    ->whereColumn('quantity_on_hand', '<=', 'reorder_level')
                    ->count(),
            ],
            'department_productivity' => $departmentProductivity,
            'recent_activity' => JobStageLog::query()
                ->with('jobTicket:id,job_no,title')
                ->latest()
                ->limit(15)
                ->get(),
        ]);
    }

    public function departments(): JsonResponse
    {
        return response()->json([
            'data' => Department::query()
                ->when(! request()->boolean('include_inactive'), fn (Builder $query): Builder => $query->where('is_active', true))
                ->orderBy('sort_order')
                ->orderBy('name')
                ->get(),
        ]);
    }

    public function storeDepartment(Request $request): JsonResponse
    {
        $data = $this->departmentData($request);
        $department = Department::query()->create($data);

        $this->audit('department.created', $department, null, "Department {$department->name} created.", [
            'slug' => $department->slug,
        ]);

        return response()->json(['data' => $department], 201);
    }

    public function updateDepartment(Request $request, Department $department): JsonResponse
    {
        $department->update($this->departmentData($request, $department));

        $this->audit('department.updated', $department, null, "Department {$department->name} updated.", [
            'slug' => $department->slug,
            'is_active' => $department->is_active,
        ]);

        return response()->json(['data' => $department->fresh()]);
    }

    public function machines(Request $request): JsonResponse
    {
        $query = Machine::query()->with('department:id,name,slug')->orderBy('name');

        if (! $request->boolean('include_inactive')) {
            $query->where('is_active', true);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function storeMachine(Request $request): JsonResponse
    {
        $machine = Machine::create($this->machineData($request));
        $this->audit('machine.created', $machine, null, "Machine {$machine->name} created.");

        return response()->json(['data' => $machine->load('department:id,name,slug')], 201);
    }

    public function updateMachine(Request $request, Machine $machine): JsonResponse
    {
        $machine->update($this->machineData($request, true));
        $this->audit('machine.updated', $machine, null, "Machine {$machine->name} updated.");

        return response()->json(['data' => $machine->fresh('department:id,name,slug')]);
    }

    public function materialStocks(Request $request): JsonResponse
    {
        $query = MaterialStock::query()->orderBy('name');

        if (! $request->boolean('include_inactive')) {
            $query->where('is_active', true);
        }

        return response()->json(['data' => $query->get()]);
    }

    public function storeMaterialStock(Request $request): JsonResponse
    {
        $stock = MaterialStock::create($this->materialStockData($request));
        $this->audit('material_stock.created', $stock, null, "Material stock {$stock->name} created.", [
            'quantity_on_hand' => (float) $stock->quantity_on_hand,
        ]);

        return response()->json(['data' => $stock], 201);
    }

    public function updateMaterialStock(Request $request, MaterialStock $materialStock): JsonResponse
    {
        $materialStock->update($this->materialStockData($request, true));
        $this->audit('material_stock.updated', $materialStock, null, "Material stock {$materialStock->name} updated.", [
            'quantity_on_hand' => (float) $materialStock->quantity_on_hand,
        ]);

        return response()->json(['data' => $materialStock->fresh()]);
    }

    public function reorderSuggestions(): JsonResponse
    {
        return response()->json([
            'data' => MaterialStock::query()
                ->where('is_active', true)
                ->whereColumn('quantity_on_hand', '<=', 'reorder_level')
                ->orderBy('name')
                ->get()
                ->map(fn (MaterialStock $stock): array => [
                    'material_stock_id' => $stock->id,
                    'name' => $stock->name,
                    'sku' => $stock->sku,
                    'unit' => $stock->unit,
                    'quantity_on_hand' => (float) $stock->quantity_on_hand,
                    'reorder_level' => (float) $stock->reorder_level,
                    'suggested_quantity' => max((float) $stock->reorder_level * 2 - (float) $stock->quantity_on_hand, (float) $stock->reorder_level),
                    'unit_cost' => (float) $stock->unit_cost,
                ]),
        ]);
    }

    public function purchaseOrders(Request $request): JsonResponse
    {
        $query = MaterialPurchaseOrder::query()
            ->with('materialStock:id,sku,name,unit,quantity_on_hand,reorder_level', 'requester:id,name,role', 'approver:id,name,role')
            ->latest();

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate((int) $request->query('per_page', 30)));
    }

    public function storePurchaseOrder(Request $request): JsonResponse
    {
        $data = $this->purchaseOrderData($request);
        $quantity = (float) $data['quantity'];
        $unitCost = (float) ($data['unit_cost'] ?? 0);

        $order = MaterialPurchaseOrder::create(array_merge($data, [
            'requested_by' => $request->user()->id,
            'total_cost' => round($quantity * $unitCost, 2),
            'status' => $data['status'] ?? 'requested',
        ]));
        $this->audit('purchase_order.created', $order, null, 'Material purchase order created.', [
            'material_stock_id' => $order->material_stock_id,
            'quantity' => $quantity,
            'status' => $order->status,
        ]);
        $this->notifyManagement('purchase_order_created', 'Material purchase order created', "{$order->materialStock?->name} purchase request needs review.");

        return response()->json(['data' => $order->load('materialStock', 'requester:id,name,role')], 201);
    }

    public function updatePurchaseOrder(Request $request, MaterialPurchaseOrder $materialPurchaseOrder): JsonResponse
    {
        $data = $this->purchaseOrderData($request, true);

        if (array_key_exists('quantity', $data) || array_key_exists('unit_cost', $data)) {
            $quantity = (float) ($data['quantity'] ?? $materialPurchaseOrder->quantity);
            $unitCost = (float) ($data['unit_cost'] ?? $materialPurchaseOrder->unit_cost);
            $data['total_cost'] = round($quantity * $unitCost, 2);
        }

        if (($data['status'] ?? null) === 'ordered' && ! $materialPurchaseOrder->ordered_at) {
            $data['ordered_at'] = now();
            $data['approved_by'] = $request->user()->id;
        }

        $materialPurchaseOrder->update($data);
        $this->audit('purchase_order.updated', $materialPurchaseOrder, null, 'Material purchase order updated.', [
            'status' => $materialPurchaseOrder->status,
        ]);

        return response()->json(['data' => $materialPurchaseOrder->fresh('materialStock', 'requester:id,name,role', 'approver:id,name,role')]);
    }

    public function receivePurchaseOrder(Request $request, MaterialPurchaseOrder $materialPurchaseOrder): JsonResponse
    {
        $data = $request->validate([
            'quantity_received' => ['nullable', 'numeric', 'min:0.01'],
            'notes' => ['nullable', 'string'],
        ]);

        $order = DB::transaction(function () use ($request, $materialPurchaseOrder, $data): MaterialPurchaseOrder {
            abort_if($materialPurchaseOrder->status === 'received', 422, 'This purchase order has already been received.');

            $quantity = (float) ($data['quantity_received'] ?? $materialPurchaseOrder->quantity);
            $stock = MaterialStock::query()->lockForUpdate()->findOrFail($materialPurchaseOrder->material_stock_id);
            $stock->update([
                'quantity_on_hand' => round((float) $stock->quantity_on_hand + $quantity, 2),
                'unit_cost' => (float) $materialPurchaseOrder->unit_cost ?: (float) $stock->unit_cost,
            ]);

            $materialPurchaseOrder->update([
                'status' => 'received',
                'received_at' => now(),
                'approved_by' => $materialPurchaseOrder->approved_by ?: $request->user()->id,
                'notes' => $data['notes'] ?? $materialPurchaseOrder->notes,
            ]);

            $this->audit('purchase_order.received', $materialPurchaseOrder, null, 'Material purchase order received.', [
                'material_stock_id' => $stock->id,
                'quantity_received' => $quantity,
                'quantity_on_hand' => (float) $stock->quantity_on_hand,
            ]);

            return $materialPurchaseOrder;
        });

        return response()->json(['data' => $order->fresh('materialStock', 'requester:id,name,role', 'approver:id,name,role')]);
    }

    public function machineSchedules(Request $request): JsonResponse
    {
        $query = MachineSchedule::query()
            ->with('machine:id,name,machine_type,status,daily_capacity', 'jobTicket:id,job_no,title,overall_status', 'scheduler:id,name,role')
            ->orderBy('starts_at');

        if ($machineId = $request->query('machine_id')) {
            $query->where('machine_id', $machineId);
        }

        if ($from = $request->query('from')) {
            $query->where('ends_at', '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->where('starts_at', '<=', $to);
        }

        return response()->json(['data' => $query->limit(250)->get()]);
    }

    public function storeMachineSchedule(Request $request): JsonResponse
    {
        $data = $this->machineScheduleData($request);
        $this->assertMachineScheduleAvailable($data['machine_id'], $data['starts_at'], $data['ends_at']);

        $schedule = MachineSchedule::create(array_merge($data, [
            'scheduled_by' => $request->user()->id,
            'status' => $data['status'] ?? 'planned',
        ]));
        $this->audit('machine_schedule.created', $schedule, $schedule->jobTicket, "Machine schedule {$schedule->title} created.", [
            'machine_id' => $schedule->machine_id,
            'starts_at' => $schedule->starts_at,
            'ends_at' => $schedule->ends_at,
        ]);

        return response()->json(['data' => $schedule->load('machine', 'jobTicket:id,job_no,title', 'scheduler:id,name,role')], 201);
    }

    public function updateMachineSchedule(Request $request, MachineSchedule $machineSchedule): JsonResponse
    {
        $data = $this->machineScheduleData($request, true);
        $machineId = $data['machine_id'] ?? $machineSchedule->machine_id;
        $startsAt = $data['starts_at'] ?? $machineSchedule->starts_at;
        $endsAt = $data['ends_at'] ?? $machineSchedule->ends_at;

        if (($data['status'] ?? $machineSchedule->status) !== 'cancelled') {
            $this->assertMachineScheduleAvailable($machineId, $startsAt, $endsAt, $machineSchedule->id);
        }

        $machineSchedule->update($data);
        $this->audit('machine_schedule.updated', $machineSchedule, $machineSchedule->jobTicket, "Machine schedule {$machineSchedule->title} updated.", [
            'status' => $machineSchedule->status,
        ]);

        return response()->json(['data' => $machineSchedule->fresh('machine', 'jobTicket:id,job_no,title', 'scheduler:id,name,role')]);
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $query = OperationAuditLog::query()
            ->with('user:id,name,role', 'jobTicket:id,job_no,title')
            ->latest();

        if ($jobId = $request->query('job_ticket_id')) {
            $query->where('job_ticket_id', $jobId);
        }

        if ($action = $request->query('action')) {
            $query->where('action', $action);
        }

        return response()->json($query->paginate((int) $request->query('per_page', 30)));
    }

    public function customers(Request $request): JsonResponse
    {
        $query = Customer::query()
            ->with(['salesOwner:id,name,role'])
            ->latest();

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search): void {
                $q->where('name', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('phone', 'like', "%{$search}%");
            });
        }

        return response()->json($query->paginate((int) $request->query('per_page', 20)));
    }

    public function storeCustomer(Request $request): JsonResponse
    {
        $data = $this->customerData($request);
        $customer = Customer::create(array_merge($data, [
            'sales_stage' => 'lead',
            'sales_stage_started_at' => now(),
            'sales_stage_changed_at' => now(),
            'sales_stage_changed_by' => $request->user()->id,
            'sales_probability' => self::SALES_STAGE_PROBABILITIES['lead'],
            'sales_owner_id' => $data['sales_owner_id'] ?? $request->user()->id,
            'sales_source' => $data['sales_source'] ?? 'manual',
        ]));

        $this->audit('sales_pipeline.lead_created', $customer, null, "Lead created for {$customer->name}.", [
            'sales_stage' => $customer->sales_stage,
            'sales_source' => $customer->sales_source,
            'sales_owner_id' => $customer->sales_owner_id,
        ]);

        return response()->json(['data' => $customer], 201);
    }

    public function showCustomer(Customer $customer): JsonResponse
    {
        $relations = [
            'invoices' => fn ($query) => $query->whereIn('status', ['SENT', 'PAID']),
            'jobTickets',
            'salesOwner:id,name,role',
            'salesStageChangedBy:id,name,role',
            'salesActivities' => fn ($query) => $query->with('loggedBy:id,name,role')->latest()->limit(20),
        ];

        if ($this->salesPipelineLogsAvailable()) {
            $relations['salesPipelineLogs'] = fn ($query) => $query->with('loggedBy:id,name,role')->latest()->limit(20);
        }

        return response()->json(['data' => $customer->load($relations)]);
    }

    public function updateCustomer(Request $request, Customer $customer): JsonResponse
    {
        $data = $this->customerData($request, true);
        unset(
            $data['sales_stage'],
            $data['sales_stage_started_at'],
            $data['sales_stage_changed_at'],
            $data['sales_stage_changed_by'],
            $data['sales_probability'],
            $data['sales_closed_outcome'],
            $data['sales_contract_signed_at'],
            $data['sales_final_value'],
            $data['sales_products_services'],
            $data['sales_loss_reason'],
            $data['sales_loss_competitor'],
            $data['sales_close_notes']
        );
        $customer->update($data);

        return response()->json(['data' => $customer]);
    }

    public function salesPipeline(Request $request): JsonResponse
    {
        $query = Customer::query()
            ->with([
                'salesOwner:id,name,role',
                'salesStageChangedBy:id,name,role',
            ])
            ->latest();

        if ($this->salesPipelineLogsAvailable()) {
            $query->with('salesPipelineLogs');
        }

        if ($search = $request->query('q')) {
            $query->where(function ($builder) use ($search): void {
                $builder->where('name', 'like', "%{$search}%")
                    ->orWhere('company_name', 'like', "%{$search}%")
                    ->orWhere('sales_contact_name', 'like', "%{$search}%")
                    ->orWhere('sales_decision_maker_name', 'like', "%{$search}%");
            });
        }

        $customers = $query->get()->map(fn (Customer $customer): array => $this->salesPipelinePayload($customer));

        return response()->json([
            'data' => [
                'stages' => collect(self::SALES_STAGES)->map(fn (string $stage): array => $this->salesPipelineStageMeta($stage))->values(),
                'customers' => $customers,
                'summary' => $this->salesPipelineSummary($customers, $request->user()),
                'metrics' => [
                    'lead' => $customers->where('sales_stage', 'lead')->count(),
                    'prospect' => $customers->where('sales_stage', 'prospect')->count(),
                    'proposal' => $customers->where('sales_stage', 'proposal')->count(),
                    'closed' => $customers->where('sales_stage', 'closed')->count(),
                    'stalled' => $customers->where('pipeline.is_stalled', true)->count(),
                    'backward_risk' => $customers->where('pipeline.backward_moves_30d', '>', 2)->count(),
                    'weighted_forecast' => (float) $customers->sum(fn (array $customer): float => (float) ($customer['pipeline']['weighted_forecast'] ?? 0)),
                ],
            ],
        ]);
    }

    public function moveCustomerPipelineStage(Request $request, Customer $customer): JsonResponse
    {
        $data = $request->validate([
            'target_stage' => ['required', Rule::in(self::SALES_STAGES)],
            'note' => ['nullable', 'string'],
            'reason' => ['nullable', 'string'],
            'skip_reason' => ['nullable', 'string'],
            'expected_close_date' => ['nullable', 'date'],
            'deal_value' => ['nullable', 'numeric', 'min:0'],
            'final_value' => ['nullable', 'numeric', 'min:0'],
            'contact_name' => ['nullable', 'string', 'max:191'],
            'qualification_notes' => ['nullable', 'string'],
            'next_step' => ['nullable', 'string'],
            'decision_maker_name' => ['nullable', 'string', 'max:191'],
            'evaluation_criteria' => ['nullable', 'string'],
            'closed_outcome' => ['nullable', Rule::in(['won', 'lost', 'disqualified'])],
            'contract_signed_at' => ['nullable', 'date'],
            'products_services' => ['nullable', 'string'],
            'loss_reason' => ['nullable', Rule::in(['budget', 'timing', 'authority', 'competitor', 'no_decision', 'no_fit', 'lost_to_price', 'disqualified', 'other'])],
            'loss_competitor' => ['nullable', 'string', 'max:191'],
            'close_notes' => ['nullable', 'string'],
            'manager_override' => ['nullable', 'boolean'],
            'owner_id' => ['nullable', 'exists:users,id'],
        ]);

        $user = $request->user();
        $currentStage = $customer->sales_stage ?: 'lead';
        $targetStage = $data['target_stage'];
        $currentIndex = array_search($currentStage, self::SALES_STAGES, true);
        $targetIndex = array_search($targetStage, self::SALES_STAGES, true);
        $isBackwardMove = $targetIndex < $currentIndex;
        $isSkipMove = abs($targetIndex - $currentIndex) > 1;
        $requiresManagerRole = (bool) ($data['manager_override'] ?? false);
        $isManager = $user?->hasAnyRole(['superadmin', 'operations_manager']) ?? false;

        abort_if($requiresManagerRole && ! $isManager, 403, 'Only managers can override sales pipeline movement.');
        abort_if($requiresManagerRole && empty($data['note']) && empty($data['reason']), 422, 'Manager override requires a note or reason.');
        abort_if($isSkipMove && empty($data['skip_reason']), 422, 'Skipping stages requires a documented reason.');
        abort_if($isBackwardMove && empty($data['reason']) && empty($data['note']), 422, 'Moving a deal backward requires a note explaining why.');

        $this->assertSalesStageMoveAllowed($customer, $targetStage, $data);

        $stageData = $this->salesStageTransitionData($customer, $targetStage, $data);

        $customer->forceFill($stageData['updates']);
        $customer->save();

        $log = null;
        if ($this->salesPipelineLogsAvailable()) {
            $log = SalesPipelineStageLog::create([
                'customer_id' => $customer->id,
                'logged_by' => $user?->id,
                'from_stage' => $currentStage,
                'to_stage' => $targetStage,
                'action_type' => $requiresManagerRole ? 'manager_override' : ($isBackwardMove ? 'stage_reversal' : 'stage_move'),
                'note' => $data['note'] ?? null,
                'reason' => $data['reason'] ?? $data['skip_reason'] ?? null,
                'was_backward_move' => $isBackwardMove,
                'was_skip_move' => $isSkipMove,
                'manager_review_required' => $stageData['manager_review_required'],
                'metadata' => $stageData['metadata'],
            ]);
        }

        $this->audit('sales_pipeline.stage_changed', $log, null, "Sales deal {$customer->name} moved to {$targetStage}.", [
            'customer_id' => $customer->id,
            'from_stage' => $currentStage,
            'to_stage' => $targetStage,
            'was_backward_move' => $isBackwardMove,
            'was_skip_move' => $isSkipMove,
            'manager_review_required' => $stageData['manager_review_required'],
        ]);

        return response()->json([
            'data' => $customer->fresh([
                'salesOwner:id,name,role',
                'salesStageChangedBy:id,name,role',
                'salesPipelineLogs' => fn ($query) => $query->with('loggedBy:id,name,role')->latest()->limit(20),
                'salesActivities' => fn ($query) => $query->with('loggedBy:id,name,role')->latest()->limit(20),
            ]),
            'log' => $log?->load('loggedBy:id,name,role'),
        ]);
    }

    public function salesActivities(Request $request): JsonResponse
    {
        $query = SalesActivity::query()
            ->with('customer:id,name,company_name,email,phone,last_contacted_at,next_follow_up_at', 'loggedBy:id,name,role')
            ->latest();

        if ($customerId = $request->query('customer_id')) {
            $query->where('customer_id', $customerId);
        }

        if ($type = $request->query('activity_type')) {
            $query->where('activity_type', $type);
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        return response()->json($query->paginate((int) $request->query('per_page', 30)));
    }

    public function storeSalesActivity(Request $request): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'activity_type' => ['required', Rule::in(['call', 'email', 'meeting', 'task', 'campaign', 'note'])],
            'subject' => ['required', 'string', 'max:191'],
            'channel' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', Rule::in(['logged', 'scheduled', 'pending', 'completed'])],
            'details' => ['nullable', 'string'],
            'segment' => ['nullable', 'string', 'max:120'],
            'due_at' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date'],
            'metadata' => ['nullable', 'array'],
        ]);

        $activity = DB::transaction(function () use ($request, $data): SalesActivity {
            $customer = Customer::query()->lockForUpdate()->findOrFail($data['customer_id']);
            $activity = SalesActivity::query()->create([
                ...$data,
                'logged_by' => $request->user()->id,
                'status' => $data['status'] ?? 'logged',
            ]);

            $customer->forceFill([
                'last_contacted_at' => $data['completed_at'] ?? $data['due_at'] ?? now(),
                'next_follow_up_at' => $data['due_at'] ?? $customer->next_follow_up_at,
                'sales_last_activity_at' => $data['completed_at'] ?? $data['due_at'] ?? now(),
            ])->save();

            return $activity;
        });

        $this->audit('sales_activity.created', $activity, null, 'Sales activity logged.', [
            'customer_id' => $activity->customer_id,
            'activity_type' => $activity->activity_type,
            'status' => $activity->status,
        ]);

        return response()->json(['data' => $activity->fresh('customer', 'loggedBy:id,name,role')], 201);
    }

    public function updateSalesActivity(Request $request, SalesActivity $salesActivity): JsonResponse
    {
        $data = $request->validate([
            'customer_id' => ['sometimes', 'exists:customers,id'],
            'activity_type' => ['sometimes', Rule::in(['call', 'email', 'meeting', 'task', 'campaign', 'note'])],
            'subject' => ['sometimes', 'string', 'max:191'],
            'channel' => ['nullable', 'string', 'max:80'],
            'status' => ['nullable', Rule::in(['logged', 'scheduled', 'pending', 'completed'])],
            'details' => ['nullable', 'string'],
            'segment' => ['nullable', 'string', 'max:120'],
            'due_at' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date'],
            'metadata' => ['nullable', 'array'],
        ]);

        $salesActivity->update($data);

        if (array_key_exists('due_at', $data) || array_key_exists('completed_at', $data) || ($data['status'] ?? $salesActivity->status) === 'completed') {
            $salesActivity->customer()->update([
                'last_contacted_at' => $data['completed_at'] ?? $salesActivity->completed_at ?? $salesActivity->due_at ?? now(),
                'next_follow_up_at' => $data['due_at'] ?? $salesActivity->due_at,
                'sales_last_activity_at' => $data['completed_at'] ?? $salesActivity->completed_at ?? $salesActivity->due_at ?? now(),
            ]);
        }

        $this->audit('sales_activity.updated', $salesActivity, null, 'Sales activity updated.', [
            'customer_id' => $salesActivity->customer_id,
            'activity_type' => $salesActivity->activity_type,
            'status' => $salesActivity->status,
        ]);

        return response()->json(['data' => $salesActivity->fresh('customer', 'loggedBy:id,name,role')]);
    }

    public function invoices(Request $request): JsonResponse
    {
        $query = Invoice::query()
            ->whereIn('status', ['SENT', 'PAID'])
            ->with('customer')
            ->latest();

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search): void {
                $q->where('invoice_no', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"));
            });
        }

        if ($status = $request->query('status')) {
            $query->where('status', strtoupper($status));
        }

        return response()->json($query->paginate((int) $request->query('per_page', 20)));
    }

    public function storeInvoice(Request $request): JsonResponse
    {
        $invoice = $this->saveInvoice($request);
        $this->syncJobPaymentStatus($invoice);
        $this->audit('invoice.created', $invoice, null, "Invoice {$invoice->invoice_no} created.", [
            'total' => (float) $invoice->total,
            'status' => $invoice->status,
        ]);

        return response()->json(['data' => $invoice], 201);
    }

    public function showInvoice(Invoice $invoice): JsonResponse
    {
        return response()->json(['data' => $invoice->load('customer', 'items', 'payments')]);
    }

    public function updateInvoice(Request $request, Invoice $invoice): JsonResponse
    {
        $invoice = $this->saveInvoice($request, $invoice);
        $this->syncJobPaymentStatus($invoice);
        $this->audit('invoice.updated', $invoice, null, "Invoice {$invoice->invoice_no} updated.", [
            'total' => (float) $invoice->total,
            'status' => $invoice->status,
        ]);

        return response()->json(['data' => $invoice]);
    }

    public function recordPayment(Request $request, Invoice $invoice): JsonResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'not_in:0'],
            'method' => ['required', 'string', 'max:80'],
            'reference' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:255'],
            'paid_at' => ['nullable', 'date'],
        ]);

        DB::transaction(function () use ($request, $invoice, $data): void {
            $invoice = Invoice::query()->lockForUpdate()->findOrFail($invoice->getKey());
            $amount = round((float) $data['amount'], 2);
            $currentReceived = round((float) $invoice->received, 2);
            $currentBalance = round((float) $invoice->balance, 2);

            if ($amount > 0) {
                abort_if($currentBalance <= 0, 422, 'This invoice has no outstanding balance.');
                abort_if($amount > $currentBalance, 422, 'Payment cannot exceed the invoice balance.');
            } else {
                abort_if($currentReceived <= 0, 422, 'This invoice has no recorded payments to adjust.');
                abort_if(abs($amount) > $currentReceived, 422, 'Payment adjustment cannot reduce received amount below zero.');
            }

            $payment = InvoicePayment::create([
                'invoice_id' => $invoice->id,
                'amount' => $amount,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'note' => $data['note'] ?? null,
                'paid_at' => $data['paid_at'] ?? now(),
                'recorded_by' => $request->user()->id,
            ]);

            $received = round($currentReceived + $amount, 2);
            $balance = round((float) $invoice->total - $received, 2);

            $invoice->update([
                'received' => $received,
                'balance' => $balance,
                'status' => $balance <= 0 ? 'PAID' : 'SENT',
            ]);

            $this->syncJobPaymentStatus($invoice->fresh());
            $this->audit('invoice.payment_recorded', $payment, null, "Payment recorded for {$invoice->invoice_no}.", [
                'invoice_id' => $invoice->id,
                'amount' => $amount,
                'method' => $data['method'],
                'reference' => $data['reference'] ?? null,
                'balance_after' => $balance,
            ]);
        });

        return response()->json(['data' => $invoice->fresh('payments')]);
    }

    public function setInvoiceStatus(Request $request, Invoice $invoice): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', Rule::in(['SENT', 'PAID'])],
        ]);

        abort_if(
            ($invoice->status === 'PAID' || ((float) $invoice->received > 0 && (float) $invoice->balance <= 0))
                && $data['status'] !== 'PAID',
            422,
            'Paid invoices cannot be moved back to DRAFT or SENT.'
        );
        abort_if(
            (float) $invoice->received > 0 && (float) $invoice->balance > 0 && $data['status'] !== 'SENT',
            422,
            'Partially paid invoices must remain SENT until payment is complete.'
        );
        abort_if($data['status'] === 'PAID' && (float) $invoice->balance > 0, 422, 'Only fully paid invoices can be marked as PAID.');

        $invoice->update(['status' => $data['status']]);
        $this->syncJobPaymentStatus($invoice->fresh());
        $this->audit('invoice.status_updated', $invoice, null, "Invoice {$invoice->invoice_no} marked {$data['status']}.", [
            'status' => $data['status'],
        ]);

        return response()->json(['data' => $invoice]);
    }

    public function jobs(Request $request): JsonResponse
    {
        $query = JobTicket::query()->with([
            'customer',
            'invoice',
            'assignments',
            'files:id,job_ticket_id,file_type,original_name,mime_type,size,version,approval_status,notes,created_at',
        ])->latest();
        $this->scopeJobsForRole($query, $request);

        if ($status = $request->query('status')) {
            $query->where('overall_status', $status);
        }

        if ($stage = $request->query('stage')) {
            $query->where('current_stage', $stage);
        }

        if ($department = $request->query('department_id')) {
            $query->whereHas('assignments', fn ($q) => $q->where('department_id', $department));
        }

        if ($search = $request->query('q')) {
            $query->where(function ($q) use ($search): void {
                $q->where('job_no', 'like', "%{$search}%")
                    ->orWhere('title', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($customer) => $customer->where('name', 'like', "%{$search}%"));
            });
        }

        return response()->json(
            $query
                ->paginate((int) $request->query('per_page', 20))
                ->through(fn (JobTicket $job): array => $this->jobListPayload($job, $request))
        );
    }

    public function storeJob(Request $request): JsonResponse
    {
        $data = $this->jobData($request);
        $items = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.description' => ['required_with:items', 'string'],
            'items.*.quantity' => ['nullable', 'numeric', 'min:0'],
            'items.*.unit' => ['nullable', 'string', 'max:30'],
            'items.*.specifications' => ['nullable', 'string'],
            'items.*.unit_price' => ['nullable', 'numeric', 'min:0'],
        ])['items'] ?? [];

        $job = DB::transaction(function () use ($request, $data, $items): JobTicket {
            $invoice = $this->resolveJobInvoice(
                $data['invoice_id'] ?? null,
                (int) $data['customer_id'],
            );

            $job = JobTicket::create([
                'job_no' => $this->nextJobNumber(),
                'customer_id' => $data['customer_id'],
                'invoice_id' => $invoice?->id,
                'created_by' => $request->user()->id,
                'title' => $data['title'],
                'description' => $data['description'] ?? null,
                'job_type' => $data['job_type'] ?? null,
                'priority' => $data['priority'] ?? 'normal',
                'current_stage' => ($data['current_stage'] ?? null) ?: 'front_desk',
                'overall_status' => ($data['overall_status'] ?? null) ?: 'new',
                'payment_status' => $invoice ? $this->paymentStatusFromInvoice($invoice) : 'unpaid',
                'deadline_at' => $data['deadline_at'] ?? null,
                'estimated_amount' => $data['estimated_amount'] ?? 0,
                'final_amount' => $data['final_amount'] ?? 0,
                'source' => $data['source'] ?? 'admin',
                'tracking_token' => Str::random(48),
                'tracking_token_expires_at' => now()->addDays(max(1, (int) config('dutrun.client_tracking_ttl_days', 90))),
            ]);

            foreach ($items as $item) {
                $qty = (float) ($item['quantity'] ?? 1);
                $unitPrice = (float) ($item['unit_price'] ?? 0);
                $job->items()->create([
                    'description' => $item['description'],
                    'quantity' => $qty,
                    'unit' => $item['unit'] ?? 'pcs',
                    'specifications' => $item['specifications'] ?? null,
                    'unit_price' => $unitPrice,
                    'total_price' => round($qty * $unitPrice, 2),
                ]);
            }

            $this->logStage($job, null, $job->current_stage, null, $job->overall_status, 'Job created.');
            $this->ensureDepartmentAssignment($job, $job->current_stage, $request->user()->id);
            $this->audit('job.created', $job, $job, "Job {$job->job_no} created.", [
                'status' => $job->overall_status,
                'stage' => $job->current_stage,
            ]);

            return $job;
        });

        $job->loadMissing('customer:id,name,email');
        $customer = $job->customer;
        if (config('dutrun.email_notifications') && $customer?->email) {
            $trackingBaseUrl = rtrim((string) config('dutrun.client_portal_url', 'https://dutrun.com.ng'), '/');
            $trackingUrl = sprintf('%s/?job=%s#tracking', $trackingBaseUrl, rawurlencode($job->job_no));
            $estimatedDeliveryDate = $job->deadline_at?->format('F j, Y');

            try {
                Mail::to($customer->email)->queue(new CustomerJobTrackingMail(
                    $customer->name ?: 'Customer',
                    $job->job_no,
                    $trackingUrl,
                    $estimatedDeliveryDate,
                ));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return response()->json(['data' => $job->load('customer', 'items', 'stageLogs')], 201);
    }

    public function showJob(JobTicket $jobTicket): JsonResponse
    {
        $this->authorizeJobVisibility(request(), $jobTicket);

        return response()->json([
            'data' => $jobTicket->load([
                'customer',
                'invoice.items',
                'items',
                'assignments.department',
                'assignments.user:id,name,email,role',
                'stageLogs',
                'files',
                'messages.user:id,name,role',
                'deliveryRecords',
                'feedback',
                'productionRuns.machine',
                'productionRuns.operator:id,name,role',
                'machineSchedules.machine',
                'materialUsages.materialStock',
                'auditLogs.user:id,name,role',
            ]),
            'allowed_actions' => $this->allowedStatusActions(request(), $jobTicket),
        ]);
    }

    public function updateJob(Request $request, JobTicket $jobTicket): JsonResponse
    {
        $data = collect($this->jobData($request, true))
            ->reject(fn ($value): bool => $value === null)
            ->all();

        $customerId = (int) ($data['customer_id'] ?? $jobTicket->customer_id);
        $invoiceId = array_key_exists('invoice_id', $data) ? $data['invoice_id'] : $jobTicket->invoice_id;
        $invoice = $this->resolveJobInvoice($invoiceId, $customerId);

        $data['invoice_id'] = $invoice?->id;
        if ($invoice) {
            $data['payment_status'] = $this->paymentStatusFromInvoice($invoice);
        } elseif (array_key_exists('invoice_id', $data) || array_key_exists('customer_id', $data)) {
            $data['payment_status'] = 'unpaid';
        }

        $jobTicket->update($data);
        $this->audit('job.updated', $jobTicket, $jobTicket, "Job {$jobTicket->job_no} updated.");

        return response()->json(['data' => $jobTicket->fresh('customer', 'items')]);
    }

    public function assignJob(Request $request, JobTicket $jobTicket): JsonResponse
    {
        $data = $request->validate([
            'department_id' => ['required', 'exists:departments,id'],
            'user_id' => ['nullable', 'exists:users,id'],
            'role_on_job' => ['nullable', 'string', 'max:80'],
        ]);

        if (! empty($data['user_id'])) {
            $assignee = User::query()->findOrFail($data['user_id']);
            abort_unless($assignee->is_active, 422, 'Assigned user must be active.');
            abort_if($assignee->department_id && (int) $assignee->department_id !== (int) $data['department_id'], 422, 'Assigned user must belong to the selected department.');
        }

        $assignment = JobAssignment::create(array_merge($data, [
            'job_ticket_id' => $jobTicket->id,
            'assigned_by' => $request->user()->id,
            'assigned_at' => now(),
            'status' => 'assigned',
        ]));
        $this->audit('job.assigned', $assignment, $jobTicket, "Job {$jobTicket->job_no} assigned.", [
            'department_id' => $data['department_id'],
            'user_id' => $data['user_id'] ?? null,
        ]);
        $this->notifyJobStakeholders($jobTicket, 'job_assigned', 'Job assignment updated', "{$jobTicket->job_no} - {$jobTicket->title}");

        // Auto-move job to assigned department's stage
        $this->autoMoveJobToAssignedDepartment($jobTicket->fresh(), $data['department_id'], $request->user()->id);

        return response()->json(['data' => $assignment], 201);
    }

    public function setJobStatus(Request $request, JobTicket $jobTicket): JsonResponse
    {
        $this->authorizeJobVisibility($request, $jobTicket);

        $data = $request->validate([
            'status' => ['required', Rule::in(self::JOB_STATUSES)],
            'stage' => ['nullable', 'string', 'max:80'],
            'notes' => ['nullable', 'string'],
        ]);

        $this->authorizeStatusChange($request, $jobTicket, $data['status']);

        $fromStage = $jobTicket->current_stage;
        $fromStatus = $jobTicket->overall_status;
        $toStage = $data['stage'] ?? $this->stageForStatus($data['status']);

        $this->assertStatusTransitionAllowed($fromStatus, $data['status']);

        $updates = [
            'overall_status' => $data['status'],
            'current_stage' => $toStage,
        ];

        if (in_array($data['status'], ['in_design', 'in_printing', 'in_finishing'], true) && ! $jobTicket->started_at) {
            $updates['started_at'] = now();
        }

        if ($data['status'] === 'delivered') {
            $updates['delivered_at'] = now();
        }

        if ($data['status'] === 'completed') {
            $updates['completed_at'] = now();
        }

        $jobTicket->update($updates);
        $this->ensureDepartmentAssignment($jobTicket->fresh(), $toStage, $request->user()->id);
        $this->logStage($jobTicket, $fromStage, $toStage, $fromStatus, $data['status'], $data['notes'] ?? null);
        $this->audit('job.status_changed', $jobTicket, $jobTicket, "Job {$jobTicket->job_no} moved to {$data['status']}.", [
            'from_status' => $fromStatus,
            'to_status' => $data['status'],
            'from_stage' => $fromStage,
            'to_stage' => $toStage,
        ]);
        $this->notifyJobStakeholders($jobTicket->fresh(), 'status_changed', 'Job status changed', "{$jobTicket->job_no} is now {$data['status']}.");

        if ($data['status'] === 'awaiting_client_approval') {
            $this->sendCustomerArtworkApprovalEmail($jobTicket->fresh(), $data['notes'] ?? null);
        }

        // Auto-route job after queuing: move to first assigned department's stage
        if ($data['status'] === 'queued') {
            $this->autoRouteJobAfterQueuing($jobTicket->fresh(), $request->user()->id);
        }

        return response()->json(['data' => $jobTicket->fresh('stageLogs')]);
    }

    public function uploadJobFile(Request $request, JobTicket $jobTicket): JsonResponse
    {
        $this->authorizeJobVisibility($request, $jobTicket);

        // Validate artwork upload permissions
        $isArtworkUpload = $request->input('file_type') === 'artwork';
        if ($isArtworkUpload) {
            $user = $request->user();
            $canUploadArtwork = $user->hasAnyRole(['superadmin', 'operations_manager', 'admin', 'designer']);
            abort_unless($canUploadArtwork, 403, 'You do not have permission to upload artwork files.');
        }

        $data = $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp,svg,ai,psd,eps,doc,docx'],
            'file_type' => ['nullable', 'string', 'max:60'],
            'notes' => ['nullable', 'string'],
        ]);

        $uploadedFiles = [];
        $files = $request->file('files');
        $fileType = $data['file_type'] ?? 'artwork';

        // Handle both single file and multiple files
        if (!is_array($files)) {
            $files = [$files];
        }

        foreach ($files as $file) {
            $path = $file->store("job-files/{$jobTicket->job_no}");

            $record = ArtworkFile::create([
                'job_ticket_id' => $jobTicket->id,
                'uploaded_by' => $request->user()->id,
                'file_type' => $fileType,
                'disk' => 'local',
                'path' => $path,
                'original_name' => $file->getClientOriginalName(),
                'mime_type' => $file->getClientMimeType(),
                'size' => $file->getSize(),
                'version' => ((int) $jobTicket->files()->max('version')) + 1,
                'notes' => $data['notes'] ?? null,
            ]);

            $this->audit('job.file_uploaded', $record, $jobTicket, "File uploaded for {$jobTicket->job_no}.", [
                'file_type' => $record->file_type,
                'original_name' => $record->original_name,
                'version' => $record->version,
            ]);

            $uploadedFiles[] = $record;
        }

        // Notify only once for all files
        if (count($uploadedFiles) > 0) {
            $fileCount = count($uploadedFiles);
            $this->notifyJobStakeholders($jobTicket, 'file_uploaded', 'Job file uploaded', "{$fileCount} file(s) were added to {$jobTicket->job_no}.");

            if ($isArtworkUpload && $jobTicket->overall_status === 'awaiting_client_approval') {
                $this->sendCustomerArtworkApprovalEmail($jobTicket->fresh(), $data['notes'] ?? null);
            }
        }

        return response()->json(['data' => $uploadedFiles], 201);
    }

    public function previewJobFile(Request $request, ArtworkFile $artworkFile)
    {
        $this->authorizeFileVisibility($request, $artworkFile);

        abort_unless(Storage::disk($artworkFile->disk)->exists($artworkFile->path), 404, 'File not found.');

        $mime = $this->artworkFileMimeType($artworkFile);
        $previewable = str_starts_with((string) $mime, 'image/') || in_array($mime, ['application/pdf', 'text/plain'], true);

        if (! $previewable) {
            return $this->downloadJobFile($request, $artworkFile);
        }

        return response()->file(Storage::disk($artworkFile->disk)->path($artworkFile->path), [
            'Content-Type' => $mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.$this->safeFileName($artworkFile->original_name).'"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function downloadJobFile(Request $request, ArtworkFile $artworkFile)
    {
        $this->authorizeFileVisibility($request, $artworkFile);

        abort_unless(Storage::disk($artworkFile->disk)->exists($artworkFile->path), 404, 'File not found.');

        return Storage::disk($artworkFile->disk)->download($artworkFile->path, $this->safeFileName($artworkFile->original_name));
    }

    public function storeMessage(Request $request, JobTicket $jobTicket): JsonResponse
    {
        $this->authorizeJobVisibility($request, $jobTicket);

        $data = $request->validate([
            'message' => ['required', 'string'],
            'visibility' => ['nullable', Rule::in(['internal', 'management'])],
        ]);

        $message = InternalMessage::create([
            'job_ticket_id' => $jobTicket->id,
            'user_id' => $request->user()->id,
            'message' => $data['message'],
            'visibility' => $data['visibility'] ?? 'internal',
        ]);
        $this->audit('job.message_added', $message, $jobTicket, "Message added to {$jobTicket->job_no}.");

        return response()->json(['data' => $message], 201);
    }

    public function dispatchJob(Request $request, JobTicket $jobTicket): JsonResponse
    {
        $this->authorizeJobVisibility($request, $jobTicket);

        $data = $request->validate([
            'delivery_method' => ['nullable', 'string', 'max:80'],
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'recipient_phone' => ['nullable', 'string', 'max:60'],
            'delivery_address' => ['nullable', 'string'],
            'proof_file_id' => ['nullable', 'exists:artwork_files,id'],
            'notes' => ['nullable', 'string'],
        ]);

        $fromStage = $jobTicket->current_stage;
        $fromStatus = $jobTicket->overall_status;
        $this->assertStatusTransitionAllowed($fromStatus, 'out_for_delivery');

        $record = DeliveryRecord::create(array_merge($data, [
            'job_ticket_id' => $jobTicket->id,
            'dispatch_by' => $request->user()->id,
            'dispatch_at' => now(),
            'delivery_status' => 'out_for_delivery',
        ]));

        $jobTicket->update(['overall_status' => 'out_for_delivery', 'current_stage' => 'delivery']);
        $this->ensureDepartmentAssignment($jobTicket->fresh(), 'delivery', $request->user()->id);
        $this->logStage($jobTicket, $fromStage, 'delivery', $fromStatus, 'out_for_delivery', 'Dispatched.');
        $this->audit('job.dispatched', $record, $jobTicket, "Job {$jobTicket->job_no} dispatched.", [
            'delivery_method' => $record->delivery_method,
            'recipient_name' => $record->recipient_name,
        ]);
        $this->notifyJobStakeholders($jobTicket->fresh(), 'delivery_dispatched', 'Job dispatched', "{$jobTicket->job_no} is out for delivery.");

        return response()->json(['data' => $record], 201);
    }

    public function deliverJob(Request $request, JobTicket $jobTicket): JsonResponse
    {
        $this->authorizeJobVisibility($request, $jobTicket);

        $data = $request->validate([
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'recipient_phone' => ['nullable', 'string', 'max:60'],
            'proof_file_id' => ['nullable', 'exists:artwork_files,id'],
            'notes' => ['nullable', 'string'],
        ]);

        $fromStage = $jobTicket->current_stage;
        $fromStatus = $jobTicket->overall_status;
        $this->assertStatusTransitionAllowed($fromStatus, 'delivered');

        $record = $jobTicket->deliveryRecords()->latest()->first();
        $record = $record ?: new DeliveryRecord(['job_ticket_id' => $jobTicket->id]);
        $record->fill(array_merge($data, [
            'delivered_by' => $request->user()->id,
            'delivered_at' => now(),
            'delivery_status' => 'delivered',
        ]));
        $record->save();

        $jobTicket->update(['overall_status' => 'delivered', 'current_stage' => 'delivery', 'delivered_at' => now()]);
        $this->ensureDepartmentAssignment($jobTicket->fresh(), 'delivery', $request->user()->id);
        $this->logStage($jobTicket, $fromStage, 'delivery', $fromStatus, 'delivered', 'Delivered.');
        $this->audit('job.delivered', $record, $jobTicket, "Job {$jobTicket->job_no} delivered.", [
            'recipient_name' => $record->recipient_name,
        ]);
        $this->notifyJobStakeholders($jobTicket->fresh(), 'delivery_completed', 'Job delivered', "{$jobTicket->job_no} has been delivered.");

        return response()->json(['data' => $record]);
    }

    public function productionQueue(): JsonResponse
    {
        $query = JobTicket::query()
            ->with('customer', 'assignments');

        $roles = request()->user()?->allRoles() ?? [];
        if (in_array('branding_staff', $roles, true) && ! in_array('print_operator', $roles, true)) {
            $query->whereIn('overall_status', ['in_finishing', 'ready_for_delivery']);
        } else {
            $query->whereIn('overall_status', ['design_approved', 'in_printing', 'quality_check']);
        }

        return response()->json([
            'data' => $query
                ->orderBy('deadline_at')
                ->get(),
        ]);
    }

    public function storeProductionRun(Request $request): JsonResponse
    {
        $data = $request->validate([
            'job_ticket_id' => ['required', 'exists:job_tickets,id'],
            'machine_id' => ['nullable', 'exists:machines,id'],
            'operator_id' => ['nullable', 'exists:users,id'],
            'queue_position' => ['nullable', 'integer', 'min:0'],
            'quantity_planned' => ['nullable', 'numeric', 'min:0'],
        ]);

        $run = ProductionRun::create(array_merge($data, [
            'queue_position' => $data['queue_position'] ?? 0,
            'run_status' => 'queued',
        ]));
        $this->audit('production_run.created', $run, $run->jobTicket, 'Production run queued.', [
            'machine_id' => $data['machine_id'] ?? null,
            'operator_id' => $data['operator_id'] ?? null,
        ]);

        return response()->json(['data' => $run->load('machine', 'operator:id,name,role')], 201);
    }

    public function updateProductionRun(Request $request, ProductionRun $productionRun): JsonResponse
    {
        $data = $request->validate([
            'run_status' => ['nullable', Rule::in(['queued', 'running', 'paused', 'completed', 'cancelled'])],
            'quantity_completed' => ['nullable', 'numeric', 'min:0'],
            'wastage_quantity' => ['nullable', 'numeric', 'min:0'],
            'qc_status' => ['nullable', Rule::in(['pending', 'passed', 'failed', 'rework'])],
            'qc_notes' => ['nullable', 'string'],
        ]);

        if (($data['run_status'] ?? null) === 'running' && ! $productionRun->started_at) {
            $data['started_at'] = now();
        }

        if (($data['run_status'] ?? null) === 'completed') {
            $data['ended_at'] = now();
        }

        $productionRun->update($data);
        $this->audit('production_run.updated', $productionRun, $productionRun->jobTicket, 'Production run updated.', $data);

        return response()->json(['data' => $productionRun->fresh('machine', 'operator:id,name,role')]);
    }

    public function storeMaterialUsage(Request $request): JsonResponse
    {
        $data = $request->validate([
            'job_ticket_id' => ['required', 'exists:job_tickets,id'],
            'material_stock_id' => ['nullable', 'exists:material_stocks,id'],
            'material_name' => ['required_without:material_stock_id', 'nullable', 'string', 'max:160'],
            'quantity' => ['required', 'numeric', 'min:0.01'],
            'unit' => ['nullable', 'string', 'max:40'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
        ]);

        $usage = DB::transaction(function () use ($data): MaterialUsage {
            $quantity = (float) $data['quantity'];
            $stock = null;

            if (! empty($data['material_stock_id'])) {
                $stock = MaterialStock::query()->lockForUpdate()->findOrFail($data['material_stock_id']);
                abort_unless($stock->is_active, 422, 'Selected material stock is inactive.');
                abort_if($quantity > (float) $stock->quantity_on_hand, 422, 'Material usage exceeds available stock.');

                $stock->update([
                    'quantity_on_hand' => round((float) $stock->quantity_on_hand - $quantity, 2),
                ]);
            }

            $unitCost = (float) ($data['unit_cost'] ?? $stock?->unit_cost ?? 0);
            $usageData = array_merge($data, [
                'material_name' => $data['material_name'] ?? $stock?->name,
                'unit' => $data['unit'] ?? $stock?->unit ?? 'unit',
                'unit_cost' => $unitCost,
                'total_cost' => round($quantity * $unitCost, 2),
                'recorded_by' => request()->user()->id,
            ]);
            $usage = MaterialUsage::create($usageData);

            $this->audit('material_usage.recorded', $usage, $usage->jobTicket, 'Material usage recorded.', [
                'material_stock_id' => $stock?->id,
                'material_name' => $usage->material_name,
                'quantity' => $quantity,
                'remaining_stock' => $stock ? (float) $stock->quantity_on_hand : null,
            ]);

            if ($stock && (float) $stock->quantity_on_hand <= (float) $stock->reorder_level) {
                $this->notifyManagement('low_stock', 'Material stock is low', "{$stock->name} is at {$stock->quantity_on_hand} {$stock->unit}.");
            }

            return $usage;
        });

        return response()->json(['data' => $usage->load('materialStock')], 201);
    }

    public function clientTracking(string $token): JsonResponse
    {
        $job = $this->clientJobForToken($token);

        return response()->json(['data' => $this->publicJobPayload($job)]);
    }

    public function clientConfirm(Request $request, string $token): JsonResponse
    {
        $job = $this->clientJobForToken($token);
        $data = $request->validate([
            'recipient_name' => ['nullable', 'string', 'max:120'],
            'message' => ['nullable', 'string'],
            'proof' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);

        abort_unless(in_array($job->overall_status, ['out_for_delivery', 'delivered'], true), 422, 'This order is not ready for receipt confirmation.');

        $feedback = DB::transaction(function () use ($request, $job, $data): ClientFeedback {
            $fromStage = $job->current_stage;
            $fromStatus = $job->overall_status;
            $proof = $this->storeClientProof($request, $job, 'receipt_proof');

            $feedback = ClientFeedback::create([
                'job_ticket_id' => $job->id,
                'customer_id' => $job->customer_id,
                'confirmed_received' => true,
                'feedback_type' => 'receipt_confirmation',
                'message' => $data['message'] ?? null,
                'proof_file_id' => $proof?->id,
                'submitted_at' => now(),
            ]);

            $job->update([
                'overall_status' => 'completed',
                'current_stage' => 'delivery',
                'completed_at' => now(),
            ]);
            $this->logStage($job, $fromStage, 'delivery', $fromStatus, 'completed', 'Client confirmed receipt.');
            $this->audit('client.receipt_confirmed', $feedback, $job, "Client confirmed receipt for {$job->job_no}.");
            $this->notifyJobStakeholders($job->fresh(), 'client_receipt_confirmed', 'Client confirmed receipt', "{$job->job_no} has been confirmed by the client.");

            return $feedback;
        });

        return response()->json(['data' => $feedback], 201);
    }

    private function artworkFileMimeType(ArtworkFile $artworkFile): string
    {
        if ($artworkFile->mime_type) {
            return (string) $artworkFile->mime_type;
        }

        $extension = strtolower(pathinfo($artworkFile->original_name ?: $artworkFile->path, PATHINFO_EXTENSION));

        return match ($extension) {
            'jpg', 'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'gif' => 'image/gif',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf',
            'txt' => 'text/plain',
            default => 'application/octet-stream',
        };
    }

    public function clientPreviewJobFile(string $token, ArtworkFile $artworkFile)
    {
        $job = $this->clientJobForToken($token);

        abort_unless((int) $artworkFile->job_ticket_id === (int) $job->id, 404, 'File not found for this job.');
        abort_unless(Storage::disk($artworkFile->disk)->exists($artworkFile->path), 404, 'File not found.');

        $mime = $this->artworkFileMimeType($artworkFile);

        if (str_starts_with((string) $mime, 'image/')) {
            return response($this->watermarkedImagePreview(Storage::disk($artworkFile->disk)->path($artworkFile->path), $mime, $job), 200, [
                'Content-Type' => 'image/png',
                'Content-Disposition' => 'inline; filename="preview-'.$this->safeFileName(pathinfo($artworkFile->original_name, PATHINFO_FILENAME)).'.png"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'X-Robots-Tag' => 'noindex, noarchive',
            ]);
        }

        if ($mime === 'application/pdf') {
            return response()->file(Storage::disk($artworkFile->disk)->path($artworkFile->path), [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="preview-'.$this->safeFileName($artworkFile->original_name).'"',
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
                'X-Robots-Tag' => 'noindex, noarchive',
            ]);
        }

        abort(415, 'Client preview is only available for image and PDF files.');
    }

    public function clientApproval(Request $request, string $token): JsonResponse
    {
        $job = $this->clientJobForToken($token);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approved', 'revision_requested', 'rejected', 'revision', 'comment'])],
            'message' => ['nullable', 'string'],
            'artwork_file_id' => ['nullable', 'integer', 'exists:artwork_files,id'],
            'file_id' => ['nullable', 'integer', 'exists:artwork_files,id'],
        ]);

        $fileId = $data['artwork_file_id'] ?? $data['file_id'] ?? null;
        $targetFile = null;
        if ($fileId) {
            $targetFile = $job->files()->where('id', $fileId)->first();
            abort_unless($targetFile !== null, 404, 'Specified artwork file not found for this job.');
        }

        $canApprove = in_array($job->overall_status, ['awaiting_client_approval', 'in_design', 'awaiting_management_approval'], true)
            || $job->files()->whereIn('approval_status', ['pending', 'awaiting_approval', 'awaiting_client_approval', 'revision_requested'])->exists();

        abort_unless($canApprove, 422, 'This job is not currently awaiting client artwork approval.');

        if ($data['decision'] === 'comment') {
            abort_unless(! empty(trim((string) ($data['message'] ?? ''))), 422, 'Please enter a comment message.');
        }

        $job = DB::transaction(function () use ($job, $data, $targetFile): JobTicket {
            $fromStage = $job->current_stage;
            $fromStatus = $job->overall_status;
            $decision = $data['decision'];
            $userMessage = trim((string) ($data['message'] ?? ''));

            if ($decision === 'comment') {
                $fileTag = $targetFile ? "[Artwork Comment - {$targetFile->original_name}] " : "[Artwork Comment] ";
                $fullMessage = $fileTag . $userMessage;

                InternalMessage::create([
                    'job_ticket_id' => $job->id,
                    'user_id' => null,
                    'message' => $fullMessage,
                    'visibility' => 'internal',
                ]);

                $this->logStage($job, $fromStage, $fromStage, $fromStatus, $fromStatus, "Client comment on artwork: {$userMessage}");
                $this->audit('client.artwork_comment', $job, $job, "Client commented on artwork for {$job->job_no}", [
                    'file_id' => $targetFile?->id,
                    'message' => $userMessage,
                ]);
                $this->notifyJobStakeholders($job->fresh(), 'client_artwork_comment', 'Client commented on artwork', "{$job->job_no} - {$job->title}: {$userMessage}");

                return $job->fresh(['customer:id,name', 'deliveryRecords:id,job_ticket_id,delivery_status,dispatch_at,delivered_at', 'files']);
            }

            $approved = $decision === 'approved';
            $fileStatus = $approved ? 'approved' : ($decision === 'rejected' ? 'rejected' : 'revision_requested');
            $actionLabel = $approved ? 'Client approved design.' : ($decision === 'rejected' ? 'Client rejected artwork.' : 'Client requested design revision.');

            if ($targetFile) {
                $targetFile->update(['approval_status' => $fileStatus]);
                if ($approved) {
                    $hasUnapprovedFiles = $job->files()
                        ->where('id', '!=', $targetFile->id)
                        ->whereIn('approval_status', ['pending', 'awaiting_approval', 'awaiting_client_approval', 'revision_requested', 'rejected'])
                        ->exists();

                    $toStatus = $hasUnapprovedFiles ? $fromStatus : 'design_approved';
                } else {
                    $toStatus = 'in_design';
                }
            } else {
                $job->files()->whereIn('approval_status', ['pending', 'awaiting_approval', 'awaiting_client_approval'])->update([
                    'approval_status' => $fileStatus,
                ]);
                $toStatus = $approved ? 'design_approved' : 'in_design';
            }

            $msgPrefix = $approved
                ? ($targetFile ? "[Artwork Approved - {$targetFile->original_name}]" : "[Artwork Approved]")
                : ($decision === 'rejected'
                    ? ($targetFile ? "[Artwork Rejected - {$targetFile->original_name}]" : "[Artwork Rejected]")
                    : ($targetFile ? "[Revision Requested - {$targetFile->original_name}]" : "[Revision Requested]"));

            $fullMessage = $userMessage ? "{$msgPrefix} {$userMessage}" : $msgPrefix;

            InternalMessage::create([
                'job_ticket_id' => $job->id,
                'user_id' => null,
                'message' => $fullMessage,
                'visibility' => 'internal',
            ]);

            $job->update([
                'overall_status' => $toStatus,
                'current_stage' => 'design',
            ]);

            $stageNote = trim("{$actionLabel} {$userMessage}");
            $this->logStage($job, $fromStage, 'design', $fromStatus, $toStatus, $stageNote);
            $this->audit(
                $approved ? 'client.design_approved' : ($decision === 'rejected' ? 'client.artwork_rejected' : 'client.revision_requested'),
                $job,
                $job,
                "{$actionLabel} {$job->job_no}",
                ['file_id' => $targetFile?->id, 'decision' => $decision]
            );

            $notifyType = $approved ? 'client_design_approved' : ($decision === 'rejected' ? 'client_artwork_rejected' : 'client_revision_requested');
            $notifyTitle = $approved ? 'Client approved design' : ($decision === 'rejected' ? 'Client rejected artwork' : 'Client requested revision');
            $this->notifyJobStakeholders($job->fresh(), $notifyType, $notifyTitle, "{$job->job_no} - {$job->title}");

            return $job->fresh(['customer:id,name', 'deliveryRecords:id,job_ticket_id,delivery_status,dispatch_at,delivered_at', 'files']);
        });

        return response()->json(['data' => $this->publicJobPayload($job)]);
    }

    public function clientFeedback(Request $request, string $token): JsonResponse
    {
        $job = $this->clientJobForToken($token);
        $data = $request->validate([
            'rating' => ['nullable', 'integer', 'min:1', 'max:5'],
            'feedback_type' => ['nullable', Rule::in(['feedback', 'complaint', 'testimonial'])],
            'message' => ['nullable', 'string'],
            'testimonial_permission' => ['nullable', 'boolean'],
            'proof' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
        ]);
        $proof = $this->storeClientProof($request, $job, 'client_feedback_proof');

        $feedback = ClientFeedback::create([
            'job_ticket_id' => $job->id,
            'customer_id' => $job->customer_id,
            'confirmed_received' => false,
            'rating' => $data['rating'] ?? null,
            'feedback_type' => $data['feedback_type'] ?? 'feedback',
            'message' => $data['message'] ?? null,
            'proof_file_id' => $proof?->id,
            'testimonial_permission' => $data['testimonial_permission'] ?? false,
            'submitted_at' => now(),
        ]);
        $this->audit('client.feedback_submitted', $feedback, $job, "Client feedback submitted for {$job->job_no}.", [
            'feedback_type' => $feedback->feedback_type,
            'rating' => $feedback->rating,
        ]);
        $this->notifyJobStakeholders($job, 'client_feedback', 'Client feedback received', "{$job->job_no} received {$feedback->feedback_type}.");

        return response()->json(['data' => $feedback], 201);
    }

    public function reviewFeedback(Request $request, ClientFeedback $feedback): JsonResponse
    {
        $data = $request->validate([
            'resolution_status' => ['required', Rule::in(['new', 'reviewed', 'resolved', 'published', 'dismissed'])],
        ]);

        $feedback->update([
            'resolution_status' => $data['resolution_status'],
            'reviewed_by' => $request->user()->id,
            'reviewed_at' => now(),
        ]);
        $this->audit('client_feedback.reviewed', $feedback, $feedback->jobTicket, 'Client feedback reviewed.', [
            'resolution_status' => $data['resolution_status'],
        ]);

        return response()->json(['data' => $feedback->fresh()]);
    }

    private function customerData(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:191'],
            'company_name' => ['nullable', 'string', 'max:191'],
            'email' => ['nullable', 'email', 'max:191'],
            'phone' => ['nullable', 'string', 'max:50'],
            'address' => ['nullable', 'string'],
            'relationship_history' => ['nullable', 'string'],
            'last_contacted_at' => ['nullable', 'date'],
            'next_follow_up_at' => ['nullable', 'date'],
            'sales_stage' => ['nullable', Rule::in(self::SALES_STAGES)],
            'sales_stage_started_at' => ['nullable', 'date'],
            'sales_stage_changed_at' => ['nullable', 'date'],
            'sales_stage_changed_by' => ['nullable', 'exists:users,id'],
            'sales_owner_id' => ['nullable', 'exists:users,id'],
            'sales_source' => ['nullable', 'string', 'max:120'],
            'sales_contact_name' => ['nullable', 'string', 'max:191'],
            'sales_qualification_notes' => ['nullable', 'string'],
            'sales_next_step' => ['nullable', 'string'],
            'sales_deal_value' => ['nullable', 'numeric', 'min:0'],
            'sales_expected_close_date' => ['nullable', 'date'],
            'sales_decision_maker_name' => ['nullable', 'string', 'max:191'],
            'sales_evaluation_criteria' => ['nullable', 'string'],
            'sales_probability' => ['nullable', 'integer', 'min:0', 'max:100'],
            'sales_last_activity_at' => ['nullable', 'date'],
            'sales_closed_outcome' => ['nullable', Rule::in(['won', 'lost', 'disqualified'])],
            'sales_contract_signed_at' => ['nullable', 'date'],
            'sales_final_value' => ['nullable', 'numeric', 'min:0'],
            'sales_products_services' => ['nullable', 'string'],
            'sales_loss_reason' => ['nullable', 'string', 'max:120'],
            'sales_loss_competitor' => ['nullable', 'string', 'max:191'],
            'sales_close_notes' => ['nullable', 'string'],
        ]);
    }

    private function salesPipelineLogsAvailable(): bool
    {
        return Schema::hasTable('sales_pipeline_stage_logs');
    }

    private function salesPipelineStageMeta(string $stage): array
    {
        $labels = [
            'lead' => 'Lead',
            'prospect' => 'Prospect',
            'proposal' => 'Proposal',
            'closed' => 'Closed',
        ];

        $descriptions = [
            'lead' => 'New lead captured with source, owner, and first-contact context.',
            'prospect' => 'Qualified opportunity with need, authority, budget, and timing confirmed.',
            'proposal' => 'Discovery is complete and a specific proposal is expected or under review.',
            'closed' => 'Outcome is final, whether won, lost, or disqualified.',
        ];

        return [
            'key' => $stage,
            'label' => $labels[$stage] ?? Str::headline($stage),
            'description' => $descriptions[$stage] ?? null,
            'baseline_probability' => self::SALES_STAGE_PROBABILITIES[$stage] ?? 0,
        ];
    }

    private function salesPipelinePayload(Customer $customer): array
    {
        $stage = $customer->sales_stage ?: 'lead';
        $logs = $this->salesPipelineLogsAvailable()
            ? ($customer->relationLoaded('salesPipelineLogs') ? $customer->salesPipelineLogs : $customer->salesPipelineLogs()->get())
            : collect();
        $lastActivityAt = $customer->sales_last_activity_at;
        $stageStartedAt = $customer->sales_stage_started_at ?? $customer->created_at;
        $stageAgeDays = $stageStartedAt ? $stageStartedAt->diffInDays(now()) : 0;
        $stalledThresholds = [
            'lead' => 7,
            'prospect' => 10,
            'proposal' => 14,
            'closed' => 0,
        ];
        $backwardMoves30d = $logs->filter(function (SalesPipelineStageLog $log): bool {
            return (bool) $log->was_backward_move && $log->created_at?->greaterThanOrEqualTo(now()->subDays(30));
        })->count();

        $dealValue = (float) ($customer->sales_closed_outcome === 'won'
            ? ($customer->sales_final_value ?: $customer->sales_deal_value)
            : $customer->sales_deal_value);
        $weightedForecast = $stage === 'closed'
            ? $dealValue
            : round($dealValue * ((int) ($customer->sales_probability ?? self::SALES_STAGE_PROBABILITIES[$stage] ?? 0)) / 100, 2);

        $isStalled = $stage !== 'closed'
            && $stageAgeDays >= ($stalledThresholds[$stage] ?? 0)
            && (! $lastActivityAt || $lastActivityAt->lessThan($stageStartedAt));

        $customer->setAttribute('pipeline', [
            'stage_label' => $this->salesPipelineStageMeta($stage)['label'],
            'stage_description' => $this->salesPipelineStageMeta($stage)['description'],
            'baseline_probability' => self::SALES_STAGE_PROBABILITIES[$stage] ?? 0,
            'weighted_forecast' => $weightedForecast,
            'deal_value' => $dealValue,
            'stage_age_days' => $stageAgeDays,
            'last_activity_at' => $lastActivityAt,
            'is_stalled' => $isStalled,
            'stall_threshold_days' => $stalledThresholds[$stage] ?? null,
            'backward_moves_30d' => $backwardMoves30d,
            'skip_moves' => $logs->where('was_skip_move', true)->count(),
            'latest_log_at' => $logs->first()?->created_at,
            'manager_review_required' => $logs->where('manager_review_required', true)->count() > 0,
        ]);

        return $customer->toArray();
    }

    private function salesPipelineSummary(Collection $customers, ?User $user): array
    {
        $hasTeamScope = $user?->hasAnyRole(['superadmin', 'operations_manager', 'admin']) ?? false;
        $scopedCustomers = $hasTeamScope
            ? $customers->values()
            : $customers->filter(fn (array $customer): bool => (int) ($customer['sales_owner_id'] ?? 0) === (int) $user?->id)->values();

        $ownerRows = $this->salesPipelineOwnerSummaryRows($customers, $user);
        if (! $hasTeamScope) {
            $ownerRows = $ownerRows->filter(fn (array $row): bool => (int) ($row['owner_id'] ?? 0) === (int) $user?->id)->values();
        }

        return [
            'scope' => $hasTeamScope ? 'team' : 'owned',
            'totals' => $this->salesPipelineSummaryTotals($scopedCustomers),
            'by_owner' => $ownerRows->values(),
        ];
    }

    private function salesPipelineOwnerSummaryRows(Collection $customers, ?User $user): Collection
    {
        return $customers
            ->groupBy(function (array $customer): string {
                return (string) ($customer['sales_owner_id'] ?? 'unassigned');
            })
            ->map(function (Collection $group, string $ownerKey) use ($user): array {
                $first = $group->first() ?? [];
                $owner = $first['sales_owner'] ?? null;
                $ownerId = $ownerKey !== 'unassigned' ? (int) $ownerKey : null;

                return [
                    'owner_id' => $ownerId,
                    'owner_name' => $owner['name'] ?? 'Unassigned',
                    'owner_role' => $owner['role'] ?? null,
                    'is_current_user' => $ownerId !== null && (int) $ownerId === (int) $user?->id,
                    ...$this->salesPipelineSummaryTotals($group),
                ];
            })
            ->sort(function (array $left, array $right): int {
                $forecastSort = ($right['weighted_forecast'] <=> $left['weighted_forecast']);
                if ($forecastSort !== 0) {
                    return $forecastSort;
                }

                return strcmp($left['owner_name'], $right['owner_name']);
            })
            ->values();
    }

    private function salesPipelineSummaryTotals(Collection $customers): array
    {
        $nextFollowUpAt = $customers
            ->map(fn (array $customer): mixed => $customer['next_follow_up_at'] ?? null)
            ->filter()
            ->sortBy(fn (mixed $value): int => strtotime((string) $value))
            ->first();

        $lastActivityAt = $customers
            ->map(fn (array $customer): mixed => data_get($customer, 'pipeline.last_activity_at') ?? $customer['sales_last_activity_at'] ?? null)
            ->filter()
            ->sortByDesc(fn (mixed $value): int => strtotime((string) $value))
            ->first();

        return [
            'total_accounts' => $customers->count(),
            'lead_count' => $customers->where('sales_stage', 'lead')->count(),
            'prospect_count' => $customers->where('sales_stage', 'prospect')->count(),
            'proposal_count' => $customers->where('sales_stage', 'proposal')->count(),
            'closed_count' => $customers->where('sales_stage', 'closed')->count(),
            'stalled_count' => $customers->filter(fn (array $customer): bool => (bool) data_get($customer, 'pipeline.is_stalled'))->count(),
            'exception_count' => $customers->filter(function (array $customer): bool {
                return (bool) data_get($customer, 'pipeline.is_stalled')
                    || (int) data_get($customer, 'pipeline.backward_moves_30d', 0) > 2
                    || (int) data_get($customer, 'pipeline.skip_moves', 0) > 0
                    || (bool) data_get($customer, 'pipeline.manager_review_required');
            })->count(),
            'next_follow_up_at' => $nextFollowUpAt,
            'last_activity_at' => $lastActivityAt,
            'total_pipeline_value' => round($customers->sum(fn (array $customer): float => (float) (data_get($customer, 'pipeline.deal_value') ?? $customer['sales_deal_value'] ?? 0)), 2),
            'weighted_forecast' => round($customers->sum(fn (array $customer): float => (float) data_get($customer, 'pipeline.weighted_forecast', 0)), 2),
        ];
    }

    private function assertSalesStageMoveAllowed(Customer $customer, string $targetStage, array $data): void
    {
        $currentStage = $customer->sales_stage ?: 'lead';
        $stages = self::SALES_STAGES;
        $currentIndex = array_search($currentStage, $stages, true);
        $targetIndex = array_search($targetStage, $stages, true);
        $expectedCloseDate = $data['expected_close_date'] ?? $customer->sales_expected_close_date;
        $contactName = $data['contact_name'] ?? $customer->sales_contact_name;
        $qualificationNotes = $data['qualification_notes'] ?? $customer->sales_qualification_notes;
        $nextStep = $data['next_step'] ?? $customer->sales_next_step;
        $dealValue = $data['deal_value'] ?? $customer->sales_deal_value;
        $decisionMakerName = $data['decision_maker_name'] ?? $customer->sales_decision_maker_name;
        $evaluationCriteria = $data['evaluation_criteria'] ?? $customer->sales_evaluation_criteria;

        abort_if($currentIndex === false || $targetIndex === false, 422, 'Unsupported pipeline stage.');

        if ($targetIndex === $currentIndex) {
            abort_unless((bool) ($data['note'] ?? $data['reason'] ?? $data['skip_reason'] ?? false), 422, 'Add a note when saving a same-stage update.');
            return;
        }

        if ($currentStage === 'closed' && $targetIndex > $currentIndex) {
            abort(422, 'Closed deals cannot move forward.');
        }

        $hasActivity = (bool) $customer->salesActivities()->exists();
        abort_unless($hasActivity || $currentStage === 'lead', 422, 'Log at least one sales activity before moving this deal forward.');

        if ($targetStage === 'prospect') {
            abort_unless($customer->company_name && $contactName && $qualificationNotes && $nextStep, 422, 'Lead to Prospect requires contact name, company, qualification notes, and next step.');
            abort_unless($expectedCloseDate, 422, 'Lead to Prospect requires an expected close date.');
            abort_unless($customer->sales_source, 422, 'Lead to Prospect requires a source.');
            return;
        }

        if ($targetStage === 'proposal') {
            abort_unless($dealValue !== null && $dealValue !== '', 422, 'Prospect to Proposal requires a deal value.');
            abort_unless($decisionMakerName && $evaluationCriteria, 422, 'Prospect to Proposal requires the decision maker and evaluation criteria.');
            abort_unless($expectedCloseDate, 422, 'Prospect to Proposal requires an expected close date.');
            return;
        }

        if ($targetStage === 'closed') {
            $outcome = $data['closed_outcome'] ?? $customer->sales_closed_outcome;
            abort_unless($outcome, 422, 'Closing a deal requires an outcome.');
            abort_unless($customer->sales_expected_close_date || ($data['expected_close_date'] ?? null), 422, 'Closing a deal requires an expected close date.');

            if ($outcome === 'won') {
                abort_unless($customer->sales_contract_signed_at || ($data['contract_signed_at'] ?? null), 422, 'Closed Won requires a contract signed date.');
                abort_unless($customer->sales_final_value || isset($data['final_value']), 422, 'Closed Won requires a final deal value.');
                abort_unless($customer->sales_products_services, 422, 'Closed Won requires the products or services sold.');
            }

            if (in_array($outcome, ['lost', 'disqualified'], true)) {
                abort_unless($customer->sales_loss_reason || ($data['loss_reason'] ?? null), 422, 'Closed Lost or Disqualified requires a loss reason.');
                abort_unless($customer->sales_close_notes || ($data['close_notes'] ?? null), 422, 'Closed Lost or Disqualified requires notes.');
            }
        }
    }

    private function salesStageTransitionData(Customer $customer, string $targetStage, array $data): array
    {
        $currentStage = $customer->sales_stage ?: 'lead';
        $currentIndex = array_search($currentStage, self::SALES_STAGES, true);
        $targetIndex = array_search($targetStage, self::SALES_STAGES, true);
        $isBackwardMove = $targetIndex < $currentIndex;
        $isSkipMove = abs($targetIndex - $currentIndex) > 1;
        $probability = self::SALES_STAGE_PROBABILITIES[$targetStage] ?? 0;
        $now = now();

        $updates = [
            'sales_stage' => $targetStage,
            'sales_stage_started_at' => $now,
            'sales_stage_changed_at' => $now,
            'sales_stage_changed_by' => request()->user()?->id,
            'sales_probability' => $targetStage === 'closed' ? 100 : $probability,
            'sales_owner_id' => $data['owner_id'] ?? $customer->sales_owner_id ?? request()->user()?->id,
            'sales_expected_close_date' => $data['expected_close_date'] ?? $customer->sales_expected_close_date,
            'sales_last_activity_at' => $customer->sales_last_activity_at ?? $customer->updated_at,
            'sales_closed_outcome' => $targetStage === 'closed' ? ($data['closed_outcome'] ?? $customer->sales_closed_outcome) : $customer->sales_closed_outcome,
            'sales_loss_reason' => $targetStage === 'closed' ? ($data['loss_reason'] ?? $customer->sales_loss_reason) : $customer->sales_loss_reason,
            'sales_loss_competitor' => $targetStage === 'closed' ? ($data['loss_competitor'] ?? $customer->sales_loss_competitor) : $customer->sales_loss_competitor,
            'sales_close_notes' => $targetStage === 'closed' ? ($data['close_notes'] ?? $customer->sales_close_notes) : $customer->sales_close_notes,
        ];

        if ($targetStage === 'prospect') {
            $updates['sales_contact_name'] = $data['contact_name'] ?? $customer->sales_contact_name;
            $updates['sales_qualification_notes'] = $data['qualification_notes'] ?? $customer->sales_qualification_notes;
            $updates['sales_next_step'] = $data['next_step'] ?? $customer->sales_next_step;
        }

        if ($targetStage === 'proposal') {
            $updates['sales_deal_value'] = $data['deal_value'] ?? $customer->sales_deal_value;
            $updates['sales_decision_maker_name'] = $data['decision_maker_name'] ?? $customer->sales_decision_maker_name;
            $updates['sales_evaluation_criteria'] = $data['evaluation_criteria'] ?? $customer->sales_evaluation_criteria;
        }

        if ($targetStage === 'closed') {
            if (($data['closed_outcome'] ?? $customer->sales_closed_outcome) === 'won') {
                $updates['sales_contract_signed_at'] = $data['contract_signed_at'] ?? $customer->sales_contract_signed_at ?? $now;
                $updates['sales_final_value'] = $data['final_value'] ?? $customer->sales_final_value ?? $customer->sales_deal_value;
                $updates['sales_products_services'] = $data['products_services'] ?? $customer->sales_products_services;
            }
        }

        $metadata = [
            'manager_override' => (bool) ($data['manager_override'] ?? false),
            'is_backward_move' => $isBackwardMove,
            'is_skip_move' => $isSkipMove,
            'expected_close_date' => $updates['sales_expected_close_date'],
            'deal_value' => (float) ($updates['sales_deal_value'] ?? $customer->sales_deal_value),
            'final_value' => (float) ($updates['sales_final_value'] ?? $customer->sales_final_value),
        ];

        return [
            'updates' => $updates,
            'metadata' => $metadata,
            'manager_review_required' => $isSkipMove || $isBackwardMove || (bool) ($data['manager_override'] ?? false),
        ];
    }

    private function machineData(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'department_id' => ['nullable', 'exists:departments,id'],
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:191'],
            'machine_type' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['available', 'busy', 'maintenance', 'offline'])],
            'daily_capacity' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
        ]);
    }

    private function departmentData(Request $request, ?Department $department = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:191', Rule::unique('departments', 'name')->ignore($department?->id)],
            'slug' => ['nullable', 'string', 'max:80'],
            'sort_order' => ['nullable', 'integer', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $data['slug'] = str_replace('-', '_', Str::slug($data['slug'] ?: $data['name']));
        abort_if(blank($data['slug']), 422, 'Department slug is required.');
        abort_if(
            Department::query()
                ->where('slug', $data['slug'])
                ->when($department, fn (Builder $query): Builder => $query->whereKeyNot($department->id))
                ->exists(),
            422,
            'Department slug has already been taken.'
        );

        $data['sort_order'] = (int) ($data['sort_order'] ?? $department?->sort_order ?? ((int) Department::query()->max('sort_order') + 1));
        $data['is_active'] = $data['is_active'] ?? $department?->is_active ?? true;

        return $data;
    }

    private function materialStockData(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'sku' => ['nullable', 'string', 'max:80'],
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:191'],
            'unit' => ['nullable', 'string', 'max:40'],
            'quantity_on_hand' => ['nullable', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'numeric', 'min:0'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'is_active' => ['nullable', 'boolean'],
            'notes' => ['nullable', 'string'],
        ]);
    }

    private function purchaseOrderData(Request $request, bool $partial = false): array
    {
        return $request->validate([
            'material_stock_id' => [$partial ? 'sometimes' : 'required', 'exists:material_stocks,id'],
            'supplier_name' => ['nullable', 'string', 'max:191'],
            'quantity' => [$partial ? 'sometimes' : 'required', 'numeric', 'min:0.01'],
            'unit_cost' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['draft', 'requested', 'ordered', 'received', 'cancelled'])],
            'needed_by' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);
    }

    private function machineScheduleData(Request $request, bool $partial = false): array
    {
        $data = $request->validate([
            'machine_id' => [$partial ? 'sometimes' : 'required', 'exists:machines,id'],
            'job_ticket_id' => ['nullable', 'exists:job_tickets,id'],
            'production_run_id' => ['nullable', 'exists:production_runs,id'],
            'title' => [$partial ? 'sometimes' : 'required', 'string', 'max:191'],
            'starts_at' => [$partial ? 'sometimes' : 'required', 'date'],
            'ends_at' => [$partial ? 'sometimes' : 'required', 'date'],
            'capacity_reserved' => ['nullable', 'numeric', 'min:0'],
            'status' => ['nullable', Rule::in(['planned', 'confirmed', 'in_progress', 'completed', 'cancelled'])],
            'notes' => ['nullable', 'string'],
        ]);

        if (($data['starts_at'] ?? null) && ($data['ends_at'] ?? null)) {
            abort_unless(strtotime($data['ends_at']) > strtotime($data['starts_at']), 422, 'Schedule end time must be after start time.');
        }

        return $data;
    }

    private function jobData(Request $request, bool $partial = false): array
    {
        $rules = [
            'customer_id' => [$partial ? 'sometimes' : 'required', 'exists:customers,id'],
            'invoice_id' => ['nullable', 'exists:invoices,id'],
            'title' => [$partial ? 'sometimes' : 'required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'job_type' => ['nullable', 'string', 'max:120'],
            'priority' => ['nullable', Rule::in(['low', 'normal', 'high', 'urgent'])],
            'current_stage' => ['nullable', 'string', 'max:80'],
            'overall_status' => ['nullable', Rule::in(self::JOB_STATUSES)],
            'deadline_at' => ['nullable', 'date'],
            'estimated_amount' => ['nullable', 'numeric', 'min:0'],
            'final_amount' => ['nullable', 'numeric', 'min:0'],
            'source' => ['nullable', 'string', 'max:80'],
        ];

        return $request->validate($rules);
    }

    private function saveInvoice(Request $request, ?Invoice $invoice = null): Invoice
    {
        $invoiceNumberRule = Rule::unique('invoices', 'invoice_no');
        if ($invoice) {
            $invoiceNumberRule->ignore($invoice);
        }

        $data = $request->validate([
            'customer_id' => ['required', 'exists:customers,id'],
            'invoice_no' => ['nullable', 'string', 'max:50', $invoiceNumberRule],
            'invoice_date' => ['required', 'date'],
            'due_date' => ['nullable', 'date'],
            'tax' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'shipping' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string'],
            'status' => ['nullable', Rule::in(['SENT', 'PAID'])],
            'template' => ['nullable', Rule::in(['dutrunprint', 'dutrunwave'])],
            'delivery_no' => ['nullable', 'string', 'max:32'],
            'delivery_date' => ['nullable', 'date'],
            'delivery_method' => ['nullable', 'string', 'max:64'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.description' => ['required', 'string', 'max:2000'],
            'items.*.qty' => ['required', 'numeric', 'min:0'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
        ], [
            'customer_id.required' => 'Select a customer before saving the invoice.',
            'customer_id.exists' => 'The selected customer is no longer available. Choose another customer.',
            'invoice_no.unique' => 'This invoice number is already in use. Choose another number or leave it blank to generate one automatically.',
            'invoice_date.required' => 'Choose an invoice date before saving.',
            'invoice_date.date' => 'Enter a valid invoice date.',
            'status.in' => 'Invoice drafts are saved in the browser and cannot be persisted.',
            'items.required' => 'Add at least one invoice item before saving.',
            'items.min' => 'Add at least one invoice item before saving.',
        ]);

        try {
            return DB::transaction(function () use ($data, $invoice): Invoice {
                $items = collect($data['items'])->map(function (array $item): array {
                    $qty = (float) $item['qty'];
                    $unitPrice = (float) $item['unit_price'];

                    return $item + ['amount' => round($qty * $unitPrice, 2)];
                });

                $subtotal = round($items->sum('amount'), 2);
                $taxAmount = round($subtotal * ((float) ($data['tax'] ?? 0)) / 100, 2);
                $total = round($subtotal + $taxAmount + (float) ($data['shipping'] ?? 0) - (float) ($data['discount'] ?? 0), 2);
                $received = $invoice ? (float) $invoice->received : 0;
                $balance = round($total - $received, 2);

                abort_if(
                    $invoice
                    && ($invoice->status === 'PAID' || ($received > 0 && (float) $invoice->balance <= 0))
                    && ($data['status'] ?? 'PAID') !== 'PAID',
                    422,
                    'Paid invoices cannot be moved back to DRAFT or SENT.'
                );
                abort_if(
                    $invoice
                    && $received > 0
                    && (float) $invoice->balance > 0
                    && ($data['status'] ?? $invoice->status) !== 'SENT',
                    422,
                    'Partially paid invoices must remain SENT until payment is complete.'
                );

                if ($invoice && ($received > 0 || $invoice->payments()->exists())) {
                    $existingItems = $invoice->items()
                        ->orderBy('id')
                        ->get(['description', 'qty', 'unit_price'])
                        ->map(fn (InvoiceItem $item): array => [
                            'description' => $item->description,
                            'qty' => round((float) $item->qty, 2),
                            'unit_price' => round((float) $item->unit_price, 2),
                        ])
                        ->all();
                    $incomingItems = $items
                        ->map(fn (array $item): array => [
                            'description' => $item['description'],
                            'qty' => round((float) $item['qty'], 2),
                            'unit_price' => round((float) $item['unit_price'], 2),
                        ])
                        ->all();

                    $financialDetailsChanged =
                        (int) $data['customer_id'] !== (int) $invoice->customer_id
                        || blank($data['invoice_no'] ?? null)
                        || ($data['invoice_no'] ?? null) !== $invoice->invoice_no
                        || ($data['invoice_date'] ?? null) !== optional($invoice->invoice_date)->toDateString()
                        || $incomingItems !== $existingItems
                        || abs($total - (float) $invoice->total) > 0.0001;

                    abort_if(
                        $financialDetailsChanged,
                        422,
                        'Invoices with recorded payments cannot have their financial details changed.'
                    );
                }

                abort_if(
                    ($data['status'] ?? null) === 'PAID' && ($received <= 0 || $balance > 0),
                    422,
                    'Only invoices with recorded payment in full can be marked as PAID.'
                );

                $payload = collect($data)->except('items')->all() + [
                    'invoice_no' => blank($data['invoice_no'] ?? null) ? $this->nextInvoiceNumber() : $data['invoice_no'],
                    'subtotal' => $subtotal,
                    'total' => $total,
                    'received' => $received,
                    'balance' => $balance,
                    'status' => $data['status'] ?? ($balance <= 0 ? 'PAID' : 'SENT'),
                    'template' => $data['template'] ?? 'dutrunprint',
                ];

                $invoice = $invoice ?: new Invoice();
                $invoice->fill($payload);
                $invoice->save();

                $invoice->items()->delete();
                foreach ($items as $item) {
                    $invoice->items()->create($item);
                }

                return $invoice->load('customer', 'items');
            });
        } catch (QueryException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062 && str_contains($exception->getMessage(), 'invoices_invoice_no_unique')) {
                throw ValidationException::withMessages([
                    'invoice_no' => ['This invoice number is already in use. Choose another number or leave it blank to generate one automatically.'],
                ]);
            }

            throw $exception;
        }
    }

    private function nextInvoiceNumber(): string
    {
        $prefix = 'DPI'.now()->year.'-';
        $number = Invoice::query()
            ->where('invoice_no', 'like', "{$prefix}%")
            ->lockForUpdate()
            ->pluck('invoice_no')
            ->map(fn (string $invoiceNumber): int => (int) Str::afterLast($invoiceNumber, '-'))
            ->max() ?? 0;

        return $prefix.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }

    private function nextJobNumber(): string
    {
        $prefix = 'JOB'.now()->format('Ymd').'-';
        $last = JobTicket::query()->where('job_no', 'like', "{$prefix}%")->orderByDesc('id')->value('job_no');
        $number = $last ? (int) Str::afterLast($last, '-') : 0;

        return $prefix.str_pad((string) ($number + 1), 4, '0', STR_PAD_LEFT);
    }

    private function logStage(JobTicket $job, ?string $fromStage, ?string $toStage, ?string $fromStatus, ?string $toStatus, ?string $notes = null): void
    {
        JobStageLog::create([
            'job_ticket_id' => $job->id,
            'from_stage' => $fromStage,
            'to_stage' => $toStage ?: 'front_desk',
            'from_status' => $fromStatus,
            'to_status' => $toStatus ?: 'new',
            'changed_by' => request()->user()?->id,
            'department_id' => request()->user()?->department_id,
            'notes' => $notes,
        ]);
    }

    private function autoRouteJobAfterQueuing(JobTicket $job, ?int $userId): void
    {
        // Find the first assigned department for this job
        $assignment = JobAssignment::query()
            ->where('job_ticket_id', $job->id)
            ->where('status', 'assigned')
            ->with('department')
            ->first();

        if (! $assignment || ! $assignment->department) {
            return;
        }

        // Determine the stage for this department
        $stage = match ($assignment->department->slug) {
            'design' => 'in_design',
            'printing' => 'in_printing',
            'branding_finishing' => 'in_finishing',
            'delivery' => 'ready_for_delivery',
            default => null,
        };

        if (! $stage) {
            return;
        }

        // Check if we can transition to this status
        $fromStatus = $job->overall_status;
        $statusMap = [
            'in_design' => 'in_design',
            'in_printing' => 'in_printing',
            'in_finishing' => 'in_finishing',
            'ready_for_delivery' => 'ready_for_delivery',
        ];

        $toStatus = $statusMap[$stage] ?? null;
        if (! $toStatus || ! in_array($toStatus, self::STATUS_TRANSITIONS[$fromStatus] ?? [], true)) {
            return;
        }

        // Auto-move job to this department's stage
        $updates = [
            'overall_status' => $toStatus,
            'current_stage' => $stage,
        ];

        if ($toStatus === 'in_design' && ! $job->started_at) {
            $updates['started_at'] = now();
        }

        $job->update($updates);
        $this->logStage($job, $job->current_stage, $stage, $fromStatus, $toStatus, 'Auto-routed to assigned department.');
        $this->audit('job.auto_routed', $job, $job, "Job {$job->job_no} auto-routed to {$toStatus}.", [
            'from_status' => $fromStatus,
            'to_status' => $toStatus,
            'department_id' => $assignment->department_id,
        ]);
    }

    private function autoMoveJobToAssignedDepartment(JobTicket $job, int $departmentId, ?int $userId): void
    {
        // Only auto-move if job is in queued or appropriate status
        if (! in_array($job->overall_status, ['queued', 'design_approved', 'quality_check'], true)) {
            return;
        }

        // Get the department
        $department = Department::query()->findOrFail($departmentId);

        // Determine the target stage and status for this department
        $stageMap = [
            'design' => ['stage' => 'in_design', 'status' => 'in_design'],
            'printing' => ['stage' => 'printing', 'status' => 'in_printing'],
            'branding_finishing' => ['stage' => 'branding_finishing', 'status' => 'in_finishing'],
            'delivery' => ['stage' => 'delivery', 'status' => 'ready_for_delivery'],
            'front_desk' => null,
        ];

        $mapping = $stageMap[$department->slug] ?? null;
        if (! $mapping) {
            return;
        }

        // Check if we can transition to this status
        $fromStatus = $job->overall_status;
        if (! in_array($mapping['status'], self::STATUS_TRANSITIONS[$fromStatus] ?? [], true)) {
            return;
        }

        // Auto-move job to this department's stage
        $updates = [
            'overall_status' => $mapping['status'],
            'current_stage' => $mapping['stage'],
        ];

        if (in_array($mapping['status'], ['in_design', 'in_printing', 'in_finishing'], true) && ! $job->started_at) {
            $updates['started_at'] = now();
        }

        $job->update($updates);
        $this->logStage($job, $job->current_stage, $mapping['stage'], $fromStatus, $mapping['status'], 'Auto-moved to assigned department.');
        $this->audit('job.auto_moved_to_department', $job, $job, "Job {$job->job_no} auto-moved to {$mapping['status']}.", [
            'from_status' => $fromStatus,
            'to_status' => $mapping['status'],
            'department_id' => $departmentId,
        ]);
        $this->notifyJobStakeholders($job, 'auto_routed', 'Job auto-routed', "{$job->job_no} has been automatically moved to {$department->name}.");
    }

    private function stageForStatus(string $status): string
    {
        return match ($status) {
            'in_design', 'awaiting_management_approval', 'awaiting_client_approval', 'design_approved' => 'design',
            'in_printing', 'quality_check' => 'printing',
            'in_finishing' => 'branding_finishing',
            'ready_for_delivery', 'out_for_delivery', 'delivered', 'completed' => 'delivery',
            default => 'front_desk',
        };
    }

    private function assertStatusTransitionAllowed(?string $fromStatus, string $toStatus): void
    {
        if ($fromStatus === $toStatus) {
            return;
        }

        $allowed = self::STATUS_TRANSITIONS[$fromStatus ?: 'new'] ?? [];

        abort_unless(
            in_array($toStatus, $allowed, true),
            422,
            "Cannot move job from {$fromStatus} to {$toStatus}."
        );
    }

    private function ensureDepartmentAssignment(JobTicket $job, ?string $stage, ?int $assignedBy): void
    {
        $departmentSlug = $this->departmentSlugForStage($stage);

        if (! $departmentSlug) {
            return;
        }

        $departmentId = Department::query()->where('slug', $departmentSlug)->value('id');
        if (! $departmentId) {
            return;
        }

        $hasOpenAssignment = JobAssignment::query()
            ->where('job_ticket_id', $job->id)
            ->where('department_id', $departmentId)
            ->whereIn('status', ['assigned', 'in_progress'])
            ->exists();

        if ($hasOpenAssignment) {
            return;
        }

        JobAssignment::create([
            'job_ticket_id' => $job->id,
            'department_id' => $departmentId,
            'assigned_by' => $assignedBy,
            'assigned_at' => now(),
            'role_on_job' => $stage ?: 'front_desk',
            'status' => 'assigned',
        ]);
    }

    private function departmentSlugForStage(?string $stage): ?string
    {
        return match ($stage) {
            'front_desk' => 'front_desk',
            'design' => 'design',
            'printing' => 'printing',
            'branding_finishing' => 'branding_finishing',
            'delivery' => 'delivery',
            default => null,
        };
    }

    private function syncJobPaymentStatus(Invoice $invoice): void
    {
        JobTicket::query()
            ->where('invoice_id', $invoice->id)
            ->update(['payment_status' => $this->paymentStatusFromInvoice($invoice)]);
    }

    private function resolveJobInvoice(int|string|null $invoiceId, int $customerId): ?Invoice
    {
        if (blank($invoiceId)) {
            return null;
        }

        $invoice = Invoice::query()->findOrFail($invoiceId);
        abort_if((int) $invoice->customer_id !== $customerId, 422, 'Selected invoice must belong to the selected customer.');

        return $invoice;
    }

    private function paymentStatusFromInvoice(Invoice $invoice): string
    {
        return match (true) {
            $invoice->status === 'PAID' || (float) $invoice->balance <= 0 => 'paid',
            (float) $invoice->received > 0 => 'part_paid',
            default => 'unpaid',
        };
    }

    private function clientJobForToken(string $token): JobTicket
    {
        $identifier = trim($token);
        $lower = strtolower($identifier);

        return JobTicket::query()
            ->where(function (Builder $query) use ($identifier, $lower): void {
                $query->where('job_no', $identifier)
                    ->orWhereRaw('LOWER(job_no) = ?', [$lower])
                    ->orWhere(function (Builder $query) use ($identifier): void {
                        $query->where('tracking_token', $identifier)
                            ->where(function (Builder $query): void {
                                $query->whereNull('tracking_token_expires_at')
                                    ->orWhere('tracking_token_expires_at', '>', now());
                            });
                    });
            })
            ->with([
                'customer:id,name',
                'deliveryRecords:id,job_ticket_id,delivery_status,dispatch_at,delivered_at',
                'files:id,job_ticket_id,file_type,original_name,mime_type,size,version,approval_status,notes,created_at',
            ])
            ->firstOrFail();
    }

    private function publicJobPayload(JobTicket $job): array
    {
        $canApprove = in_array($job->overall_status, ['awaiting_client_approval', 'in_design', 'awaiting_management_approval'], true)
            || $job->files->contains(fn (ArtworkFile $file) => in_array($file->approval_status, ['pending', 'awaiting_approval', 'awaiting_client_approval', 'revision_requested'], true));

        $pendingApprovalsCount = $job->files->filter(
            fn (ArtworkFile $file) => in_array($file->approval_status, ['pending', 'awaiting_approval', 'awaiting_client_approval'], true)
        )->count();

        return [
            'job_no' => $job->job_no,
            'title' => $job->title,
            'description' => $job->description,
            'job_type' => $job->job_type,
            'priority' => $job->priority,
            'current_stage' => $job->current_stage,
            'overall_status' => $job->overall_status,
            'deadline_at' => $job->deadline_at,
            'delivered_at' => $job->delivered_at,
            'completed_at' => $job->completed_at,
            'can_approve' => $canApprove,
            'pending_approvals_count' => $pendingApprovalsCount,
            'customer' => $job->customer ? ['name' => $job->customer->name] : null,
            'delivery_records' => $job->deliveryRecords,
            'files' => $job->files
                ->sortByDesc('version')
                ->values()
                ->map(fn (ArtworkFile $file): array => [
                    'id' => $file->id,
                    'file_type' => $file->file_type,
                    'original_name' => $file->original_name,
                    'mime_type' => $file->mime_type,
                    'size' => $file->size,
                    'version' => $file->version,
                    'approval_status' => $file->approval_status,
                    'notes' => $file->notes,
                    'created_at' => $file->created_at?->toIso8601String(),
                    'preview_url' => "/client/tracking/".rawurlencode($job->job_no)."/files/{$file->id}/preview",
                ]),
        ];
    }

    private function watermarkedImagePreview(string $path, ?string $mime, JobTicket $job): string
    {
        $image = match ($mime) {
            'image/jpeg', 'image/jpg' => imagecreatefromjpeg($path),
            'image/png' => imagecreatefrompng($path),
            'image/webp' => imagecreatefromwebp($path),
            default => false,
        };

        abort_unless($image, 415, 'This image type cannot be previewed.');

        $width = imagesx($image);
        $height = imagesy($image);
        $preview = imagecreatetruecolor($width, $height);
        imagecopy($preview, $image, 0, 0, 0, 0, $width, $height);
        imagedestroy($image);

        $text = "DUTRUN PREVIEW - {$job->job_no}";
        $font = 5;
        $textWidth = imagefontwidth($font) * strlen($text);
        $textHeight = imagefontheight($font);
        $tileWidth = max(260, $textWidth + 56);
        $tileHeight = 130;
        $tile = imagecreatetruecolor($tileWidth, $tileHeight);
        imagealphablending($tile, false);
        imagesavealpha($tile, true);
        imagefill($tile, 0, 0, imagecolorallocatealpha($tile, 255, 255, 255, 127));
        imagealphablending($tile, true);

        $shadow = imagecolorallocatealpha($tile, 0, 0, 0, 92);
        $mark = imagecolorallocatealpha($tile, 255, 255, 255, 62);
        $x = (int) (($tileWidth - $textWidth) / 2);
        $y = (int) (($tileHeight - $textHeight) / 2);
        imagestring($tile, $font, $x + 1, $y + 1, $text, $shadow);
        imagestring($tile, $font, $x, $y, $text, $mark);

        $rotated = imagerotate($tile, 28, imagecolorallocatealpha($tile, 255, 255, 255, 127));
        imagedestroy($tile);
        imagealphablending($preview, true);

        $rotatedWidth = imagesx($rotated);
        $rotatedHeight = imagesy($rotated);
        for ($y = -$rotatedHeight; $y < $height + $rotatedHeight; $y += $rotatedHeight + 24) {
            for ($x = -$rotatedWidth; $x < $width + $rotatedWidth; $x += $rotatedWidth + 12) {
                imagecopy($preview, $rotated, $x, $y, 0, 0, $rotatedWidth, $rotatedHeight);
            }
        }
        imagedestroy($rotated);

        ob_start();
        imagepng($preview, null, 6);
        imagedestroy($preview);

        return (string) ob_get_clean();
    }

    private function jobListPayload(JobTicket $job, Request $request): array
    {
        $payload = $job->toArray();
        $payload['allowed_actions'] = $this->allowedStatusActions($request, $job);

        return $payload;
    }

    private function allowedStatusActions(Request $request, JobTicket $job): array
    {
        $roles = $request->user()?->allRoles() ?? [];

        return collect(self::STATUS_TRANSITIONS[$job->overall_status] ?? [])
            ->filter(fn (string $status): bool => $this->roleCanChangeTo($roles, $status))
            ->filter(fn (string $status): bool => $this->jobHasTargetDepartmentAssignment($job, $status))
            ->map(fn (string $status): array => [
                'status' => $status,
                'stage' => $this->stageForStatus($status),
                'label' => $this->statusActionLabel($status),
            ])
            ->values()
            ->all();
    }

    private function statusActionLabel(string $status): string
    {
        return [
            'new' => 'Open',
            'awaiting_payment' => 'Payment Hold',
            'queued' => 'Queue',
            'in_design' => 'Design',
            'awaiting_client_approval' => 'Approval',
            'design_approved' => 'Approve',
            'in_printing' => 'Print',
            'quality_check' => 'QC',
            'in_finishing' => 'Finish',
            'ready_for_delivery' => 'Ready',
            'out_for_delivery' => 'Dispatch',
            'delivered' => 'Delivered',
            'completed' => 'Complete',
            'on_hold' => 'Hold',
            'cancelled' => 'Cancel',
        ][$status] ?? Str::headline($status);
    }

    private function assertMachineScheduleAvailable(int $machineId, mixed $startsAt, mixed $endsAt, ?int $ignoreId = null): void
    {
        $query = MachineSchedule::query()
            ->where('machine_id', $machineId)
            ->whereNotIn('status', ['cancelled', 'completed'])
            ->where('starts_at', '<', $endsAt)
            ->where('ends_at', '>', $startsAt);

        if ($ignoreId) {
            $query->whereKeyNot($ignoreId);
        }

        abort_unless(! $query->exists(), 422, 'This machine already has a schedule in that time window.');
    }

    private function authorizeFileVisibility(Request $request, ArtworkFile $artworkFile): void
    {
        $artworkFile->loadMissing('jobTicket');
        abort_unless($artworkFile->jobTicket, 404, 'File has no job record.');
        $this->authorizeJobVisibility($request, $artworkFile->jobTicket);
    }

    private function safeFileName(string $name): string
    {
        return str_replace(['"', '/', '\\'], '_', $name);
    }

    private function audit(string $action, ?Model $auditable = null, ?JobTicket $job = null, ?string $summary = null, array $metadata = []): void
    {
        $request = request();

        OperationAuditLog::create([
            'auditable_type' => $auditable ? $auditable::class : null,
            'auditable_id' => $auditable?->getKey(),
            'job_ticket_id' => $job?->id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'summary' => $summary,
            'metadata' => $metadata ?: null,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
        ]);
    }

    private function notifyJobStakeholders(JobTicket $job, string $type, string $title, string $body): void
    {
        $job->loadMissing('assignments');
        $assignmentUserIds = $job->assignments->pluck('user_id')->filter()->all();
        $departmentId = $this->departmentIdForStage($job->current_stage);

        $users = User::query()
            ->where('is_active', true)
            ->where(function (Builder $query) use ($assignmentUserIds, $departmentId): void {
                $query->whereIn('role', ['superadmin', 'operations_manager', 'admin']);

                if ($assignmentUserIds) {
                    $query->orWhereIn('id', $assignmentUserIds);
                }

                if ($departmentId) {
                    $query->orWhere('department_id', $departmentId);
                }
            })
            ->get();

        foreach ($users as $user) {
            InternalNotification::create([
                'user_id' => $user->id,
                'job_ticket_id' => $job->id,
                'type' => $type,
                'title' => $title,
                'body' => $body,
                'data' => [
                    'job_no' => $job->job_no,
                    'status' => $job->overall_status,
                    'stage' => $job->current_stage,
                ],
            ]);
            $this->queueOperationalEmail($user, $title, $body, $job->job_no);
        }
    }

    private function notifyManagement(string $type, string $title, string $body): void
    {
        User::query()
            ->where('is_active', true)
            ->whereIn('role', ['superadmin', 'operations_manager'])
            ->get()
            ->each(function (User $user) use ($type, $title, $body): void {
                InternalNotification::create([
                    'user_id' => $user->id,
                    'type' => $type,
                    'title' => $title,
                    'body' => $body,
                ]);
                $this->queueOperationalEmail($user, $title, $body);
            });
    }

    private function queueOperationalEmail(User $user, string $title, string $body, ?string $jobNo = null): void
    {
        if (! config('dutrun.email_notifications') || ! $user->email) {
            return;
        }

        Mail::to($user->email)->queue(new OperationalNotificationMail(
            $title,
            $body,
            $jobNo,
            config('app.url'),
        ));
    }

    private function sendCustomerArtworkApprovalEmail(JobTicket $job, ?string $designerNotes = null): void
    {
        if (! config('dutrun.email_notifications')) {
            return;
        }

        $job->loadMissing(['customer:id,name,email', 'files']);
        $customer = $job->customer;
        if (! $customer?->email) {
            return;
        }

        $trackingBaseUrl = rtrim((string) config('dutrun.client_portal_url', 'https://dutrun.com.ng'), '/');
        $trackingUrl = sprintf('%s/?job=%s#tracking', $trackingBaseUrl, rawurlencode($job->job_no));
        $proofFiles = $job->files->where('file_type', 'artwork')->values()->all();

        try {
            Mail::to($customer->email)->queue(new CustomerArtworkApprovalRequestedMail(
                $customer->name ?: 'Valued Customer',
                $job->job_no,
                $job->title,
                $trackingUrl,
                $proofFiles,
                $designerNotes,
            ));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function storeClientProof(Request $request, JobTicket $job, string $fileType): ?ArtworkFile
    {
        if (! $request->hasFile('proof')) {
            return null;
        }

        $file = $request->file('proof');
        $path = $file->store("job-files/{$job->job_no}/client");

        return ArtworkFile::create([
            'job_ticket_id' => $job->id,
            'uploaded_by' => null,
            'file_type' => $fileType,
            'disk' => 'local',
            'path' => $path,
            'original_name' => $file->getClientOriginalName(),
            'mime_type' => $file->getClientMimeType(),
            'size' => $file->getSize(),
            'version' => ((int) $job->files()->max('version')) + 1,
            'notes' => 'Uploaded by client.',
        ]);
    }

    private function departmentIdForStage(?string $stage): ?int
    {
        $slug = $this->departmentSlugForStage($stage);

        return $slug ? Department::query()->where('slug', $slug)->value('id') : null;
    }

    private function scopeJobsForRole(Builder $query, Request $request): void
    {
        $user = $request->user();

        if ($user?->hasAnyRole(['superadmin', 'operations_manager', 'admin'])) {
            return;
        }

        $scope = $this->jobScopeForRoles($user?->allRoles() ?? []);

        $query->where(function (Builder $q) use ($scope, $user): void {
            if ($scope['statuses']) {
                $q->whereIn('overall_status', $scope['statuses']);
            }

            if ($scope['stages']) {
                $method = $scope['statuses'] ? 'orWhereIn' : 'whereIn';
                $q->{$method}('current_stage', $scope['stages']);
            }

            if ($scope['finance']) {
                $q->orWhereIn('payment_status', ['unpaid', 'part_paid'])
                    ->orWhereHas('invoice', fn (Builder $invoice): Builder => $invoice->where('balance', '>', 0));
            }

            if ($user?->id) {
                $q->orWhereHas('assignments', fn (Builder $assignment): Builder => $assignment
                    ->where('user_id', $user->id)
                    ->when($user->department_id, fn (Builder $assignment): Builder => $assignment->orWhere('department_id', $user->department_id)));
            }
        });
    }

    private function authorizeJobVisibility(Request $request, JobTicket $jobTicket): void
    {
        $query = JobTicket::query()->whereKey($jobTicket->id);
        $this->scopeJobsForRole($query, $request);

        abort_unless($query->exists(), 403, 'This job is not available for your role.');
    }

    private function authorizeStatusChange(Request $request, JobTicket $jobTicket, string $status): void
    {
        abort_unless($this->roleCanChangeTo($request->user()?->allRoles() ?? [], $status), 403, 'This status change is not available for your role.');
        abort_unless($this->jobHasTargetDepartmentAssignment($jobTicket, $status), 422, 'Assign this job to the target department before moving it there.');
    }

    private function roleCanChangeTo(array|string|null $roles, string $status): bool
    {
        $roles = is_array($roles) ? $roles : array_filter([$roles]);

        if (array_intersect($roles, ['superadmin', 'operations_manager'])) {
            return true;
        }

        $allowed = [
            'admin' => ['awaiting_payment', 'in_design', 'awaiting_client_approval', 'on_hold', 'cancelled'],
            'sales_rep' => ['awaiting_payment', 'on_hold'],
            'designer' => ['in_design', 'awaiting_management_approval', 'awaiting_client_approval', 'design_approved'],
            'print_operator' => ['in_printing', 'quality_check', 'in_finishing'],
            'branding_staff' => ['in_finishing', 'ready_for_delivery'],
            'delivery_staff' => ['out_for_delivery', 'delivered'],
            'accountant' => [],
        ];

        foreach ($roles as $role) {
            if (in_array($status, $allowed[$role] ?? [], true)) {
                return true;
            }
        }

        return false;
    }

    private function jobHasTargetDepartmentAssignment(JobTicket $job, string $status): bool
    {
        if (in_array($status, ['on_hold', 'cancelled'], true)) {
            return true;
        }

        $departmentId = $this->departmentIdForStage($this->stageForStatus($status));
        if (! $departmentId) {
            return true;
        }

        $job->loadMissing('assignments');

        return $job->assignments->contains(fn (JobAssignment $assignment): bool => (int) $assignment->department_id === $departmentId
            && in_array($assignment->status, ['assigned', 'in_progress'], true));
    }

    private function jobScopeForRoles(array $roles): array
    {
        $scopes = [
            'sales_rep' => ['statuses' => ['new', 'awaiting_payment', 'queued', 'on_hold'], 'stages' => ['front_desk'], 'finance' => false],
            'designer' => ['statuses' => ['in_design', 'awaiting_client_approval', 'design_approved'], 'stages' => ['design'], 'finance' => false],
            'print_operator' => ['statuses' => ['design_approved', 'in_printing', 'quality_check'], 'stages' => ['printing'], 'finance' => false],
            'branding_staff' => ['statuses' => ['in_finishing', 'ready_for_delivery'], 'stages' => ['branding_finishing'], 'finance' => false],
            'delivery_staff' => ['statuses' => ['ready_for_delivery', 'out_for_delivery', 'delivered'], 'stages' => ['delivery'], 'finance' => false],
            'accountant' => ['statuses' => ['new', 'awaiting_payment', 'queued'], 'stages' => ['front_desk'], 'finance' => true],
        ];

        return collect($roles)->reduce(function (array $scope, string $role) use ($scopes): array {
            $roleScope = $scopes[$role] ?? ['statuses' => [], 'stages' => [], 'finance' => false];

            return [
                'statuses' => array_values(array_unique(array_merge($scope['statuses'], $roleScope['statuses']))),
                'stages' => array_values(array_unique(array_merge($scope['stages'], $roleScope['stages']))),
                'finance' => $scope['finance'] || $roleScope['finance'],
            ];
        }, [
            'statuses' => [],
            'stages' => [],
            'finance' => false,
        ]);
    }
}
