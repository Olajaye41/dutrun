<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SiteFormEvent;
use App\Models\SiteVisit;
use App\Models\WebPushSubscription;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SiteAnalyticsController extends Controller
{
    public function storeVisit(Request $request): JsonResponse
    {
        $data = $request->validate([
            'path' => ['required', 'string', 'max:255', 'regex:/^\/[^\s?#]*$/'],
            'page_title' => ['nullable', 'string', 'max:191'],
            'referrer' => ['nullable', 'string', 'max:2048'],
            'source' => ['nullable', 'string', 'max:80'],
            'medium' => ['nullable', 'string', 'max:80'],
            'campaign' => ['nullable', 'string', 'max:120'],
            'session_id' => ['required', 'string', 'alpha_dash', 'min:16', 'max:64'],
            'device_type' => ['nullable', Rule::in(['desktop', 'mobile', 'tablet', 'unknown'])],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'scroll_depth' => ['nullable', 'integer', 'min:0', 'max:100'],
        ]);

        $referrerHost = parse_url((string) ($data['referrer'] ?? ''), PHP_URL_HOST);

        SiteVisit::query()->create([
            'visited_at' => now(),
            'path' => $data['path'],
            'page_title' => $data['page_title'] ?? null,
            'referrer_host' => $referrerHost ? strtolower(substr($referrerHost, 0, 191)) : null,
            'source' => $this->normalizedValue($data['source'] ?? null, 80),
            'medium' => $this->normalizedValue($data['medium'] ?? null, 80),
            'campaign' => $this->normalizedValue($data['campaign'] ?? null, 120),
            'session_id' => $data['session_id'],
            'device_type' => $data['device_type'] ?? 'unknown',
            'duration_seconds' => (int) ($data['duration_seconds'] ?? 0),
            'scroll_depth' => (int) ($data['scroll_depth'] ?? 0),
        ]);

        return response()->json(['ok' => true], 202);
    }

    public function storeEvents(Request $request): JsonResponse
    {
        $data = $request->validate([
            'session_id' => ['required', 'string', 'alpha_dash', 'min:16', 'max:64'],
            'path' => ['required', 'string', 'max:255', 'regex:/^\/[^\s?#]*$/'],
            'duration_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'scroll_depth' => ['nullable', 'integer', 'min:0', 'max:100'],
            'form_events' => ['nullable', 'array'],
            'form_events.*.form_id' => ['nullable', 'string', 'max:100'],
            'form_events.*.form_name' => ['nullable', 'string', 'max:100'],
            'form_events.*.fields_filled' => ['nullable', 'array'],
            'form_events.*.field_times' => ['nullable', 'array'],
            'form_events.*.last_field' => ['nullable', 'string', 'max:100'],
            'form_events.*.total_time_seconds' => ['nullable', 'integer', 'min:0', 'max:86400'],
            'form_events.*.is_submitted' => ['nullable', 'boolean'],
            'form_events.*.is_abandoned' => ['nullable', 'boolean'],
        ]);

        // Update latest visit duration and scroll depth for this session
        if (isset($data['duration_seconds']) || isset($data['scroll_depth'])) {
            $latestVisit = SiteVisit::query()
                ->where('session_id', $data['session_id'])
                ->where('path', $data['path'])
                ->latest('visited_at')
                ->first();

            if ($latestVisit) {
                $updates = [];
                if (isset($data['duration_seconds'])) {
                    $updates['duration_seconds'] = max((int) $latestVisit->duration_seconds, (int) $data['duration_seconds']);
                }
                if (isset($data['scroll_depth'])) {
                    $updates['scroll_depth'] = max((int) $latestVisit->scroll_depth, (int) $data['scroll_depth']);
                }
                if (!empty($updates)) {
                    $latestVisit->update($updates);
                }
            }
        }

        // Store form interaction events
        if (!empty($data['form_events'])) {
            foreach ($data['form_events'] as $formEvent) {
                SiteFormEvent::query()->create([
                    'visited_at' => now(),
                    'path' => $data['path'],
                    'session_id' => $data['session_id'],
                    'form_id' => $formEvent['form_id'] ?? null,
                    'form_name' => $formEvent['form_name'] ?? ($formEvent['form_id'] ?? 'General Form'),
                    'fields_filled' => $formEvent['fields_filled'] ?? [],
                    'field_times' => $formEvent['field_times'] ?? [],
                    'last_field' => $formEvent['last_field'] ?? null,
                    'total_time_seconds' => (int) ($formEvent['total_time_seconds'] ?? 0),
                    'is_submitted' => (bool) ($formEvent['is_submitted'] ?? false),
                    'is_abandoned' => (bool) ($formEvent['is_abandoned'] ?? false),
                ]);
            }
        }

        return response()->json(['ok' => true], 202);
    }

    public function siteVisits(Request $request): JsonResponse
    {
        $days = min(max($request->integer('days', 30), 7), 90);
        $from = now()->subDays($days - 1)->startOfDay();
        $query = SiteVisit::query()->where('visited_at', '>=', $from);

        $trendRows = (clone $query)
            ->selectRaw('DATE(visited_at) as date, COUNT(*) as visits, COUNT(DISTINCT session_id) as unique_visitors')
            ->groupByRaw('DATE(visited_at)')
            ->orderBy('date')
            ->get()
            ->keyBy('date');

        $trend = collect(range(0, $days - 1))->map(function (int $offset) use ($from, $trendRows): array {
            $date = $from->copy()->addDays($offset)->toDateString();
            $row = $trendRows->get($date);

            return [
                'date' => $date,
                'visits' => (int) ($row->visits ?? 0),
                'unique_visitors' => (int) ($row->unique_visitors ?? 0),
            ];
        })->values();

        $topPages = (clone $query)
            ->select('path')
            ->selectRaw('COUNT(*) as visits, AVG(CASE WHEN duration_seconds > 0 THEN duration_seconds ELSE NULL END) as avg_duration, AVG(CASE WHEN scroll_depth > 0 THEN scroll_depth ELSE NULL END) as avg_scroll')
            ->groupBy('path')
            ->orderByDesc('visits')
            ->limit(10)
            ->get()
            ->map(fn (SiteVisit $row): array => [
                'path' => $row->path,
                'visits' => (int) $row->visits,
                'avg_duration' => round((float) ($row->avg_duration ?? 0)),
                'avg_scroll' => round((float) ($row->avg_scroll ?? 0)),
            ])->values();

        $sources = (clone $query)
            ->select('source')
            ->selectRaw('COUNT(*) as visits')
            ->groupBy('source')
            ->orderByDesc('visits')
            ->get()
            ->map(fn (SiteVisit $row): array => [
                'source' => filled($row->source) ? $row->source : 'Direct',
                'visits' => (int) $row->visits,
            ])
            ->groupBy('source')
            ->map(fn ($rows, string $source): array => [
                'source' => $source,
                'visits' => (int) $rows->sum('visits'),
            ])
            ->sortByDesc('visits')
            ->take(10)
            ->values();

        $devices = (clone $query)
            ->select('device_type')
            ->selectRaw('COUNT(*) as visits')
            ->groupBy('device_type')
            ->orderByDesc('visits')
            ->get()
            ->map(fn (SiteVisit $row): array => [
                'device_type' => $row->device_type,
                'visits' => (int) $row->visits,
            ])->values();

        $referrers = (clone $query)
            ->whereNotNull('referrer_host')
            ->where('referrer_host', '!=', '')
            ->select('referrer_host')
            ->selectRaw('COUNT(*) as visits')
            ->groupBy('referrer_host')
            ->orderByDesc('visits')
            ->limit(10)
            ->get()
            ->map(fn (SiteVisit $row): array => [
                'referrer_host' => $row->referrer_host,
                'visits' => (int) $row->visits,
            ])->values();

        // Engagement metrics: duration and scroll depth
        $avgDuration = round((float) ((clone $query)->where('duration_seconds', '>', 0)->avg('duration_seconds') ?? 0));
        $avgScroll = round((float) ((clone $query)->where('scroll_depth', '>', 0)->avg('scroll_depth') ?? 0));

        $scrollQuartiles = [
            '0_25' => (clone $query)->whereBetween('scroll_depth', [0, 25])->count(),
            '26_50' => (clone $query)->whereBetween('scroll_depth', [26, 50])->count(),
            '51_75' => (clone $query)->whereBetween('scroll_depth', [51, 75])->count(),
            '76_100' => (clone $query)->whereBetween('scroll_depth', [76, 100])->count(),
        ];

        // Form interaction metrics
        $formEventsQuery = SiteFormEvent::query()->where('visited_at', '>=', $from);
        $totalFormInteractions = (clone $formEventsQuery)->count();
        $submittedForms = (clone $formEventsQuery)->where('is_submitted', true)->count();
        $abandonedForms = (clone $formEventsQuery)->where('is_abandoned', true)->count();
        $formAbandonmentRate = $totalFormInteractions > 0 
            ? round(($abandonedForms / $totalFormInteractions) * 100, 1) 
            : 0;

        $formList = (clone $formEventsQuery)
            ->select('form_name', 'form_id')
            ->selectRaw('COUNT(*) as starts, SUM(CASE WHEN is_submitted = 1 THEN 1 ELSE 0 END) as completions, SUM(CASE WHEN is_abandoned = 1 THEN 1 ELSE 0 END) as abandonments, AVG(total_time_seconds) as avg_time')
            ->groupBy('form_name', 'form_id')
            ->get()
            ->map(function ($row) use ($from): array {
                $starts = (int) $row->starts;
                $abandonments = (int) $row->abandonments;
                $abandonmentRate = $starts > 0 ? round(($abandonments / $starts) * 100, 1) : 0;

                // Find top dropped fields for this form
                $topDroppedFields = SiteFormEvent::query()
                    ->where('visited_at', '>=', $from)
                    ->where('form_id', $row->form_id)
                    ->where('is_abandoned', true)
                    ->whereNotNull('last_field')
                    ->select('last_field')
                    ->selectRaw('COUNT(*) as count')
                    ->groupBy('last_field')
                    ->orderByDesc('count')
                    ->limit(3)
                    ->pluck('count', 'last_field')
                    ->all();

                return [
                    'form_id' => $row->form_id ?: 'form',
                    'form_name' => $row->form_name ?: 'Unnamed Form',
                    'starts' => $starts,
                    'completions' => (int) $row->completions,
                    'abandonments' => $abandonments,
                    'abandonment_rate' => $abandonmentRate,
                    'avg_time_seconds' => round((float) $row->avg_time),
                    'top_dropped_fields' => $topDroppedFields,
                ];
            })->values();

        // Web push subscriber count
        $activeSubscribers = WebPushSubscription::query()->where('is_active', true)->count();

        return response()->json([
            'data' => [
                'range' => [
                    'days' => $days,
                    'from' => $from->toDateString(),
                    'to' => now()->toDateString(),
                ],
                'summary' => [
                    'visits' => (clone $query)->count(),
                    'unique_visitors' => (clone $query)->distinct('session_id')->count('session_id'),
                    'pages' => (clone $query)->distinct('path')->count('path'),
                    'avg_duration_seconds' => $avgDuration,
                    'avg_scroll_depth' => $avgScroll,
                    'form_interactions' => $totalFormInteractions,
                    'form_abandonment_rate' => $formAbandonmentRate,
                    'active_subscribers' => $activeSubscribers,
                ],
                'trend' => $trend,
                'top_pages' => $topPages,
                'sources' => $sources,
                'devices' => $devices,
                'referrers' => $referrers,
                'scroll_quartiles' => $scrollQuartiles,
                'form_summary' => [
                    'total' => $totalFormInteractions,
                    'submitted' => $submittedForms,
                    'abandoned' => $abandonedForms,
                    'abandonment_rate' => $formAbandonmentRate,
                    'forms' => $formList,
                ],
            ],
        ]);
    }

    private function normalizedValue(?string $value, int $maxLength): ?string
    {
        $value = trim((string) $value);

        return $value === '' ? null : strtolower(substr($value, 0, $maxLength));
    }
}
