<?php

namespace App\Services;

use App\Models\Check;
use App\Models\Monitor;
use Illuminate\Database\Eloquent\Collection;

class StatusSummary
{
    /**
     * @return array{
     *     state: string,
     *     label: string,
     *     total_monitors: int,
     *     up_monitors: int,
     *     average_response_time_ms: int|null,
     *     uptime_24h: float,
     *     monitors: Collection
     * }
     */
    public function make(): array
    {
        $since = now()->subDay();
        $monitors = Monitor::query()
            ->with(['checks' => fn ($query) => $query->orderByDesc('checked_at')->limit(30)])
            ->orderBy('name')
            ->get();

        foreach ($monitors as $monitor) {
            $stats = $monitor->checks()
                ->where('checked_at', '>=', $since)
                ->selectRaw('count(*) as total, coalesce(sum(is_up), 0) as successful')
                ->first();

            $monitor->setAttribute(
                'uptime_24h',
                (int) $stats->total === 0
                    ? 100.0
                    : round(((int) $stats->successful / (int) $stats->total) * 100, 2),
            );
        }

        $total = $monitors->count();
        $up = $monitors->where('current_status', 'up')->count();
        $down = $monitors->where('current_status', 'down')->count();
        $pending = $total - $up - $down;

        [$state, $label] = match (true) {
            $total === 0 => ['pending', 'No Monitors Configured'],
            $down === $total => ['outage', 'Outage Detected'],
            $up === 0 && $down === 0 => ['pending', 'Awaiting First Checks'],
            $down === 0 && $pending > 0 => ['pending', 'Checks In Progress'],
            $down === 0 => ['operational', 'All Systems Operational'],
            default => ['degraded', 'Degraded Performance'],
        };

        $uptimeStats = Check::query()
            ->where('checked_at', '>=', $since)
            ->selectRaw('count(*) as total, coalesce(sum(is_up), 0) as successful')
            ->first();

        return [
            'state' => $state,
            'label' => $label,
            'total_monitors' => $total,
            'up_monitors' => $up,
            'average_response_time_ms' => $monitors->whereNotNull('last_latency_ms')->isEmpty()
                ? null
                : (int) round($monitors->whereNotNull('last_latency_ms')->avg('last_latency_ms')),
            'uptime_24h' => (int) $uptimeStats->total === 0
                ? 100.0
                : round(((int) $uptimeStats->successful / (int) $uptimeStats->total) * 100, 2),
            'monitors' => $monitors,
        ];
    }

    public function forApi(): array
    {
        $summary = $this->make();

        return [
            'status' => $summary['state'],
            'label' => $summary['label'],
            'total_monitors' => $summary['total_monitors'],
            'up_monitors' => $summary['up_monitors'],
            'average_response_time_ms' => $summary['average_response_time_ms'],
            'uptime_24h' => $summary['uptime_24h'],
            'updated_at' => now()->toIso8601String(),
            'monitors' => $summary['monitors']->map(fn (Monitor $monitor): array => [
                'id' => $monitor->id,
                'name' => $monitor->name,
                'url' => $monitor->url,
                'status' => $monitor->current_status ?? 'pending',
                'status_code' => $monitor->last_status_code,
                'latency_ms' => $monitor->last_latency_ms,
                'uptime_24h' => $monitor->uptime_24h,
                'last_checked_at' => $monitor->last_checked_at?->toIso8601String(),
            ])->values(),
        ];
    }
}
