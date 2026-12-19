<?php

namespace App\Console\Commands;

use App\Models\Check;
use App\Models\Monitor;
use App\Services\EndpointChecker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class CheckMonitors extends Command
{
    protected $signature = 'statusdeck:check {--all : Check every monitor instead of only due monitors}';

    protected $description = 'Check due StatusDeck monitors and record status changes';

    public function handle(EndpointChecker $checker): int
    {
        $query = Monitor::query()->orderBy('id');

        if (! $this->option('all')) {
            $query->where(fn ($builder) => $builder
                ->whereNull('next_check_at')
                ->orWhere('next_check_at', '<=', now()));
        }

        $monitors = $query->get();
        if ($monitors->isEmpty()) {
            return self::SUCCESS;
        }

        $this->components->info("Checking {$monitors->count()} monitor(s).");

        foreach ($monitors as $monitor) {
            $result = $checker->check($monitor);
            $checkedAt = now();

            DB::transaction(function () use ($monitor, $result, $checkedAt): void {
                $lockedMonitor = Monitor::query()->lockForUpdate()->findOrFail($monitor->id);
                $previousStatus = $lockedMonitor->current_status;

                Check::query()->create([
                    'monitor_id' => $lockedMonitor->id,
                    'is_up' => $result['is_up'],
                    'status_code' => $result['status_code'],
                    'latency_ms' => $result['latency_ms'],
                    'error' => $result['error'],
                    'checked_at' => $checkedAt,
                ]);

                $lockedMonitor->update([
                    'current_status' => $result['is_up'] ? 'up' : 'down',
                    'last_status_code' => $result['status_code'],
                    'last_latency_ms' => $result['latency_ms'],
                    'last_checked_at' => $checkedAt,
                    'next_check_at' => $checkedAt->copy()->addSeconds($lockedMonitor->check_interval),
                ]);

                $openIncident = $lockedMonitor->incidents()
                    ->whereNull('resolved_at')
                    ->latest('started_at')
                    ->first();

                if (! $result['is_up'] && $openIncident === null) {
                    $lockedMonitor->incidents()->create([
                        'started_at' => $checkedAt,
                        'status_code' => $result['status_code'],
                        'error' => $result['error'],
                    ]);
                } elseif (! $result['is_up']) {
                    $openIncident->update([
                        'status_code' => $result['status_code'],
                        'error' => $result['error'],
                    ]);
                } elseif ($previousStatus === 'down' && $openIncident !== null) {
                    $openIncident->update([
                        'resolved_at' => $checkedAt,
                        'duration_seconds' => (int) $openIncident->started_at->diffInSeconds($checkedAt),
                    ]);
                }
            });

            $this->line(sprintf(
                '%s %s — %s%s',
                $result['is_up'] ? '<fg=green>UP</>' : '<fg=red>DOWN</>',
                $monitor->name,
                $result['status_code'] ? "HTTP {$result['status_code']}" : $result['error'],
                $result['latency_ms'] === null ? '' : " · {$result['latency_ms']} ms",
            ));
        }

        return self::SUCCESS;
    }
}
