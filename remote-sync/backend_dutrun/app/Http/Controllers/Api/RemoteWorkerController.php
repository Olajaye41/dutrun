<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\OperationAuditLog;
use App\Models\RemoteWorker;
use App\Models\RemoteWorkerClockIn;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class RemoteWorkerController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $date = $this->requestedDate($request->input('date'));
        $now = now($this->timezone());
        $workers = RemoteWorker::query()
            ->with(['clockIns' => fn ($query) => $query->whereDate('work_date', $date->toDateString())])
            ->orderBy('name')
            ->get()
            ->map(fn (RemoteWorker $worker) => $this->payload($worker, $worker->clockIns->first(), $now))
            ->values();

        return response()->json([
            'data' => $workers,
            'meta' => [
                'work_date' => $date->toDateString(),
                'timezone' => $this->timezone(),
                'code_window' => '12:00 PM–3:00 PM',
            ],
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $worker = RemoteWorker::query()->create($this->workerData($request));
        $this->audit($request, 'remote_worker.created', $worker, "Remote worker {$worker->name} added.");

        return response()->json(['data' => $this->payload($worker, null, now($this->timezone())), 'message' => 'Remote worker added.'], 201);
    }

    public function history(Request $request, RemoteWorker $remoteWorker): JsonResponse
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d'],
        ]);

        if (($data['from'] ?? null) && ($data['to'] ?? null) && $data['from'] > $data['to']) {
            throw ValidationException::withMessages(['to' => ['The end date must be on or after the start date.']]);
        }

        $clockIns = $remoteWorker->clockIns()
            ->when($data['from'] ?? null, fn ($query, string $from) => $query->whereDate('work_date', '>=', $from))
            ->when($data['to'] ?? null, fn ($query, string $to) => $query->whereDate('work_date', '<=', $to))
            ->orderByDesc('work_date')
            ->get()
            ->map(fn (RemoteWorkerClockIn $clockIn): array => [
                'id' => $clockIn->id,
                'work_date' => $clockIn->work_date,
                'code_generated_at' => $clockIn->code_generated_at,
                'expires_at' => $clockIn->expires_at,
                'clocked_in_at' => $clockIn->clocked_in_at,
            ]);

        return response()->json([
            'data' => $clockIns,
            'meta' => [
                'worker' => ['id' => $remoteWorker->id, 'name' => $remoteWorker->name],
                'timezone' => $this->timezone(),
            ],
        ]);
    }

    public function update(Request $request, RemoteWorker $remoteWorker): JsonResponse
    {
        $remoteWorker->update($this->workerData($request, $remoteWorker, true));
        $this->audit($request, 'remote_worker.updated', $remoteWorker, "Remote worker {$remoteWorker->name} updated.");

        return response()->json(['data' => $this->payload($remoteWorker->fresh(), null, now($this->timezone())), 'message' => 'Remote worker updated.']);
    }

    public function destroy(Request $request, RemoteWorker $remoteWorker): JsonResponse
    {
        $remoteWorker->update(['is_active' => false]);
        $this->audit($request, 'remote_worker.deactivated', $remoteWorker, "Remote worker {$remoteWorker->name} deactivated.");

        return response()->json(['message' => 'Remote worker deactivated. Their clock-in history is retained.']);
    }

    public function viewClockInCode(Request $request, RemoteWorker $remoteWorker): JsonResponse
    {
        if (! $remoteWorker->is_active) {
            throw ValidationException::withMessages(['remote_worker' => ['Only active remote workers have a clock-in code.']]);
        }

        $now = now($this->timezone());
        $workDate = $now->copy()->startOfDay();
        $clockIn = $remoteWorker->clockIns()
            ->whereDate('work_date', $workDate->toDateString())
            ->first();

        if (! $clockIn) {
            throw ValidationException::withMessages(['clock_in_code' => ['No clock-in code has been generated for this worker today.']]);
        }
        if ($clockIn->clocked_in_at) {
            throw ValidationException::withMessages(['clock_in_code' => ['This remote worker has already clocked in today.']]);
        }
        if ($now->lt($clockIn->code_generated_at->timezone($this->timezone())) || ! $now->lt($clockIn->expires_at->timezone($this->timezone()))) {
            throw ValidationException::withMessages(['clock_in_code' => ['This clock-in code is not currently active.']]);
        }
        if (! $clockIn->code_encrypted) {
            throw ValidationException::withMessages(['clock_in_code' => ['This code was generated before secure code viewing was enabled and cannot be recovered.']]);
        }

        try {
            $code = Crypt::decryptString($clockIn->code_encrypted);
        } catch (\Throwable) {
            throw ValidationException::withMessages(['clock_in_code' => ['This clock-in code cannot be recovered.']]);
        }

        OperationAuditLog::query()->create([
            'auditable_type' => RemoteWorkerClockIn::class,
            'auditable_id' => $clockIn->id,
            'user_id' => $request->user()?->id,
            'action' => 'remote_worker.clock_in_code_viewed',
            'summary' => "Clock-in code viewed for remote worker {$remoteWorker->name}.",
            'metadata' => [
                'work_date' => $clockIn->work_date->toDateString(),
                'expires_at' => $clockIn->expires_at->toIso8601String(),
            ],
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
        ]);

        return response()->json([
            'message' => 'The active clock-in code is ready to share privately with the remote worker.',
            'data' => [
                'clock_in_code' => $code,
                'work_date' => $clockIn->work_date->toDateString(),
                'expires_at' => $clockIn->expires_at,
            ],
        ]);
    }

    public function clockIn(Request $request): JsonResponse
    {
        $data = $request->validate([
            'breedj_number' => ['required', 'string', 'max:64'],
            'clock_in_code' => ['required', 'string', 'size:6'],
        ]);
        $now = now($this->timezone());
        $worker = RemoteWorker::query()
            ->where('is_active', true)
            ->where('breedj_number', strtoupper(trim($data['breedj_number'])))
            ->first();
        $clockIn = $worker?->clockIns()
            ->whereDate('work_date', $now->toDateString())
            ->first();

        if (! $worker || ! $clockIn || $now->lt($clockIn->code_generated_at) || ! $now->lt($clockIn->expires_at) || ! Hash::check($data['clock_in_code'], $clockIn->code_hash)) {
            throw ValidationException::withMessages(['clock_in_code' => ['The BREEDJ number or clock-in code is invalid, or the clock-in window has closed.']]);
        }

        $clockedInAt = $now->copy()->utc();
        $updated = RemoteWorkerClockIn::query()
            ->whereKey($clockIn->id)
            ->whereNull('clocked_in_at')
            ->update([
                'clocked_in_at' => $clockedInAt,
                'clock_in_ip' => $request->ip(),
                'clock_in_user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
            ]);

        if (! $updated) {
            throw ValidationException::withMessages(['clock_in_code' => ['You have already clocked in for today.']]);
        }

        $clockIn->refresh();
        OperationAuditLog::query()->create([
            'auditable_type' => RemoteWorkerClockIn::class,
            'auditable_id' => $clockIn->id,
            'action' => 'remote_worker.clocked_in',
            'summary' => "Remote worker {$worker->name} clocked in.",
            'metadata' => ['work_date' => $clockIn->work_date->toDateString()],
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
        ]);

        return response()->json([
            'message' => 'Clock-in recorded successfully.',
            'data' => ['worker_name' => $worker->name, 'clocked_in_at' => $clockIn->clocked_in_at],
        ]);
    }

    private function workerData(Request $request, ?RemoteWorker $worker = null, bool $partial = false): array
    {
        $rules = [
            'name' => [$partial ? 'sometimes' : 'required', 'string', 'max:191'],
            'breedj_number' => [$partial ? 'sometimes' : 'required', 'string', 'max:64', Rule::unique('remote_workers', 'breedj_number')->ignore($worker?->id)],
            'email' => [$partial ? 'sometimes' : 'required', 'email', 'max:191', Rule::unique('remote_workers', 'email')->ignore($worker?->id)],
            'position' => [$partial ? 'sometimes' : 'required', 'string', 'max:191'],
            'is_active' => ['sometimes', 'boolean'],
        ];
        $data = $request->validate($rules);

        if (array_key_exists('breedj_number', $data)) {
            $data['breedj_number'] = strtoupper(trim($data['breedj_number']));
        }
        if (array_key_exists('email', $data)) {
            $data['email'] = strtolower(trim($data['email']));
        }

        return $data;
    }

    private function requestedDate(?string $value): Carbon
    {
        if (! $value) {
            return now($this->timezone())->startOfDay();
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value, $this->timezone())->startOfDay();
        } catch (\Throwable) {
            throw ValidationException::withMessages(['date' => ['Use a date in YYYY-MM-DD format.']]);
        }
    }

    private function payload(RemoteWorker $worker, ?RemoteWorkerClockIn $clockIn, Carbon $now): array
    {
        return [
            'id' => $worker->id,
            'name' => $worker->name,
            'breedj_number' => $worker->breedj_number,
            'email' => $worker->email,
            'position' => $worker->position,
            'is_active' => $worker->is_active,
            'clocked_in_at' => $clockIn?->clocked_in_at,
            'code_generated_at' => $clockIn?->code_generated_at,
            'expires_at' => $clockIn?->expires_at,
            'clock_in_status' => ! $worker->is_active ? 'inactive' : ($clockIn?->clocked_in_at ? 'clocked_in' : (! $clockIn ? 'not_generated' : ($now->lt($clockIn->code_generated_at) ? 'pending' : ($now->lt($clockIn->expires_at) ? 'awaiting_clock_in' : 'expired')))),
        ];
    }

    private function timezone(): string
    {
        return config('dutrun.remote_clock_in_timezone', 'Africa/Lagos');
    }

    private function audit(Request $request, string $action, RemoteWorker $worker, string $summary): void
    {
        OperationAuditLog::query()->create([
            'auditable_type' => RemoteWorker::class,
            'auditable_id' => $worker->id,
            'user_id' => $request->user()?->id,
            'action' => $action,
            'summary' => $summary,
            'ip_address' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), 255, ''),
        ]);
    }
}
