<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ClientFeedback;
use App\Models\Invoice;
use App\Models\InvoicePayment;
use App\Models\JobAssignment;
use App\Models\JobTicket;
use App\Models\MaterialUsage;
use App\Models\RemoteWorkerClockIn;
use App\Support\SimpleXlsxExporter;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

class ReportController extends Controller
{
    public function productionDaily(Request $request): JsonResponse|Response
    {
        $query = $this->dateRange(JobTicket::query()->with('customer'), $request, 'created_at')
            ->latest();

        $rows = $query->limit(500)->get()->map(fn (JobTicket $job): array => [
            'job_no' => $job->job_no,
            'customer' => $job->customer?->name,
            'title' => $job->title,
            'stage' => $job->current_stage,
            'status' => $job->overall_status,
            'payment_status' => $job->payment_status,
            'deadline_at' => optional($job->deadline_at)->toDateTimeString(),
            'created_at' => optional($job->created_at)->toDateTimeString(),
        ])->all();

        return $this->respond($request, 'production-daily', $rows, [
            'total_jobs' => count($rows),
            'completed_jobs' => collect($rows)->where('status', 'completed')->count(),
            'delayed_jobs' => collect($rows)->filter(fn (array $row): bool => $row['deadline_at'] && ! in_array($row['status'], ['completed', 'cancelled'], true) && strtotime($row['deadline_at']) < time())->count(),
        ]);
    }

    public function revenue(Request $request): JsonResponse|Response
    {
        $invoices = $this->dateRange(
            Invoice::query()->whereIn('status', ['SENT', 'PAID'])->with('customer'),
            $request,
            'invoice_date'
        )->latest()->limit(500)->get();
        $receivedInPeriod = (float) $this->dateRange(InvoicePayment::query(), $request, 'paid_at')->sum('amount');

        $rows = $invoices->map(fn (Invoice $invoice): array => [
            'invoice_no' => $invoice->invoice_no,
            'customer' => $invoice->customer?->name,
            'invoice_date' => optional($invoice->invoice_date)->toDateString(),
            'status' => $invoice->status,
            'subtotal' => (float) $invoice->subtotal,
            'total' => (float) $invoice->total,
            'received_to_date' => (float) $invoice->received,
            'balance' => (float) $invoice->balance,
        ])->all();

        return $this->respond($request, 'revenue', $rows, [
            'invoice_count' => $invoices->count(),
            'total' => (float) $invoices->sum('total'),
            'received' => $receivedInPeriod,
            'outstanding' => (float) $invoices->sum('balance'),
        ]);
    }

    public function staffProductivity(Request $request): JsonResponse|Response
    {
        $assignments = $this->dateRange(JobAssignment::query()->with(['user:id,name,role', 'department:id,name']), $request, 'assigned_at')
            ->get()
            ->groupBy(fn (JobAssignment $assignment): string => $assignment->user?->name ?: $assignment->department?->name ?: 'Unassigned');

        $rows = $assignments->map(fn ($items, string $owner): array => [
            'owner' => $owner,
            'assigned' => $items->count(),
            'completed' => $items->where('status', 'completed')->count(),
            'in_progress' => $items->where('status', 'in_progress')->count(),
            'open' => $items->whereIn('status', ['assigned', 'in_progress'])->count(),
        ])->values()->all();

        return $this->respond($request, 'staff-productivity', $rows, [
            'owners' => count($rows),
            'assignments' => collect($rows)->sum('assigned'),
            'completed' => collect($rows)->sum('completed'),
        ]);
    }

    public function delayedJobs(Request $request): JsonResponse|Response
    {
        $jobs = JobTicket::query()
            ->with('customer')
            ->whereNotIn('overall_status', ['completed', 'cancelled'])
            ->whereNotNull('deadline_at')
            ->where('deadline_at', '<', now())
            ->orderBy('deadline_at')
            ->limit(500)
            ->get();

        $rows = $jobs->map(fn (JobTicket $job): array => [
            'job_no' => $job->job_no,
            'customer' => $job->customer?->name,
            'title' => $job->title,
            'stage' => $job->current_stage,
            'status' => $job->overall_status,
            'deadline_at' => optional($job->deadline_at)->toDateTimeString(),
            'days_late' => $job->deadline_at ? max(0, $job->deadline_at->diffInDays(now())) : 0,
        ])->all();

        return $this->respond($request, 'delayed-jobs', $rows, [
            'delayed_jobs' => count($rows),
        ]);
    }

    public function customerFeedback(Request $request): JsonResponse|Response
    {
        $feedback = $this->dateRange(ClientFeedback::query()->with(['jobTicket:id,job_no,title', 'customer:id,name']), $request, 'submitted_at')
            ->latest('submitted_at')
            ->limit(500)
            ->get();

        $rows = $feedback->map(fn (ClientFeedback $item): array => [
            'job_no' => $item->jobTicket?->job_no,
            'customer' => $item->customer?->name,
            'type' => $item->feedback_type,
            'rating' => $item->rating,
            'message' => $item->message,
            'resolution_status' => $item->resolution_status,
            'submitted_at' => optional($item->submitted_at)->toDateTimeString(),
        ])->all();

        return $this->respond($request, 'customer-feedback', $rows, [
            'feedback_count' => count($rows),
            'average_rating' => round((float) $feedback->whereNotNull('rating')->avg('rating'), 2),
            'complaints' => $feedback->where('feedback_type', 'complaint')->count(),
            'new_items' => $feedback->where('resolution_status', 'new')->count(),
        ]);
    }

    public function materialUsage(Request $request): JsonResponse|Response
    {
        $usages = $this->dateRange(MaterialUsage::query(), $request, 'created_at')
            ->with('jobTicket:id,job_no,title')
            ->latest()
            ->limit(500)
            ->get();

        $rows = $usages->map(fn (MaterialUsage $usage): array => [
            'job_no' => $usage->jobTicket?->job_no,
            'job_title' => $usage->jobTicket?->title,
            'material_name' => $usage->material_name,
            'quantity' => (float) $usage->quantity,
            'unit' => $usage->unit,
            'unit_cost' => (float) $usage->unit_cost,
            'total_cost' => (float) $usage->total_cost,
            'created_at' => optional($usage->created_at)->toDateTimeString(),
        ])->all();

        return $this->respond($request, 'material-usage', $rows, [
            'entries' => count($rows),
            'total_cost' => (float) $usages->sum('total_cost'),
        ]);
    }

    public function remoteWorkerClockings(Request $request): JsonResponse|Response
    {
        $query = $this->dateRange(
            RemoteWorkerClockIn::query()->with('remoteWorker'),
            $request,
            'work_date'
        )->latest('work_date');

        $rows = $query->limit(500)->get()->map(fn (RemoteWorkerClockIn $clockIn): array => [
            'work_date' => optional($clockIn->work_date)->toDateString(),
            'worker_name' => $clockIn->remoteWorker?->name,
            'breedj_number' => $clockIn->remoteWorker?->breedj_number,
            'position' => $clockIn->remoteWorker?->position,
            'clocked_in_at' => $clockIn->clocked_in_at ? $clockIn->clocked_in_at->toDateTimeString() : 'Not clocked in',
            'ip_address' => $clockIn->clock_in_ip ?: '-',
            'user_agent' => $clockIn->clock_in_user_agent ? Str::limit($clockIn->clock_in_user_agent, 50) : '-',
        ])->all();

        return $this->respond($request, 'remote-worker-clockings', $rows, [
            'total_records' => count($rows),
            'clocked_in_count' => collect($rows)->filter(fn (array $row): bool => $row['clocked_in_at'] !== 'Not clocked in')->count(),
            'unclocked_count' => collect($rows)->filter(fn (array $row): bool => $row['clocked_in_at'] === 'Not clocked in')->count(),
        ]);
    }

    private function dateRange(Builder $query, Request $request, string $column): Builder
    {
        if ($from = $request->query('from')) {
            $query->whereDate($column, '>=', $from);
        }

        if ($to = $request->query('to')) {
            $query->whereDate($column, '<=', $to);
        }

        return $query;
    }

    private function respond(Request $request, string $name, array $rows, array $summary): JsonResponse|Response
    {
        if ($request->query('format') === 'csv') {
            return response($this->csv($rows), 200, [
                'Content-Type' => 'text/csv',
                'Content-Disposition' => 'attachment; filename="'.$name.'-'.now()->format('Ymd-His').'.csv"',
            ]);
        }

        if ($request->query('format') === 'xlsx') {
            return response(SimpleXlsxExporter::make($rows, $name), 200, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Content-Disposition' => 'attachment; filename="'.$name.'-'.now()->format('Ymd-His').'.xlsx"',
            ]);
        }

        if ($request->query('format') === 'pdf') {
            return response($this->pdf($name, $rows, $summary), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="'.$name.'-'.now()->format('Ymd-His').'.pdf"',
            ]);
        }

        return response()->json([
            'summary' => $summary,
            'data' => $rows,
        ]);
    }

    private function csv(array $rows): string
    {
        if ($rows === []) {
            return '';
        }

        $handle = fopen('php://temp', 'r+');
        fputcsv($handle, array_keys($rows[0]));

        foreach ($rows as $row) {
            fputcsv($handle, $row);
        }

        rewind($handle);
        $csv = stream_get_contents($handle);
        fclose($handle);

        return $csv ?: '';
    }

    private function pdf(string $name, array $rows, array $summary): string
    {
        $options = new Options();
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($this->reportHtml($name, $rows, $summary));
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        return $dompdf->output();
    }

    private function reportHtml(string $name, array $rows, array $summary): string
    {
        $headers = $rows ? array_keys($rows[0]) : [];
        $summaryHtml = collect($summary)->map(fn ($value, string $key): string => '<div><strong>'.$this->e(str_replace('_', ' ', $key)).'</strong><span>'.$this->e((string) $value).'</span></div>')->implode('');
        $headerHtml = collect($headers)->map(fn (string $header): string => '<th>'.$this->e(str_replace('_', ' ', $header)).'</th>')->implode('');
        $rowsHtml = collect(array_slice($rows, 0, 200))->map(function (array $row) use ($headers): string {
            $cells = collect($headers)->map(fn (string $header): string => '<td>'.$this->e((string) ($row[$header] ?? '')).'</td>')->implode('');

            return '<tr>'.$cells.'</tr>';
        })->implode('');

        return '<!doctype html><html><head><meta charset="utf-8"><style>'
            .'body{font-family:DejaVu Sans,Arial,sans-serif;color:#101828;font-size:11px}h1{text-transform:capitalize;margin:0 0 12px}.summary{display:grid;grid-template-columns:repeat(4,1fr);gap:8px;margin-bottom:14px}.summary div{border:1px solid #d7dde7;padding:8px}.summary strong{display:block;text-transform:capitalize;color:#19764a}table{width:100%;border-collapse:collapse}th,td{border:1px solid #d7dde7;padding:6px;text-align:left;vertical-align:top}th{background:#eef2f6;text-transform:capitalize}'
            .'</style></head><body><h1>'.$this->e(str_replace('-', ' ', $name)).'</h1><div class="summary">'.$summaryHtml.'</div><table><thead><tr>'.$headerHtml.'</tr></thead><tbody>'.$rowsHtml.'</tbody></table></body></html>';
    }

    private function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
