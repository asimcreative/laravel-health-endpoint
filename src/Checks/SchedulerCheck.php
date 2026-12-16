<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Checks;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\Contracts\HealthCheck;
use AsimCreative\HealthEndpoint\SchedulerHeartbeat;
use Illuminate\Support\Carbon;

/**
 * Fails when the scheduler has not written a heartbeat recently, which
 * usually means the cron entry for "schedule:run" is missing or broken.
 */
final class SchedulerCheck implements HealthCheck
{
    public function __construct(
        private readonly SchedulerHeartbeat $heartbeat,
        private readonly int $maxAgeMinutes = 2,
    ) {
    }

    public function run(): CheckResult
    {
        $last = $this->heartbeat->lastBeat();

        if ($last === null) {
            return CheckResult::failed(
                'No scheduler heartbeat recorded. Is "php artisan schedule:run" running every minute?',
            );
        }

        $age = max(0, Carbon::now()->getTimestamp() - $last);
        $meta = [
            'last_heartbeat' => date(DATE_ATOM, $last),
            'age_seconds' => $age,
            'max_age_minutes' => $this->maxAgeMinutes,
        ];

        if ($age > $this->maxAgeMinutes * 60) {
            return CheckResult::failed(
                sprintf('Last scheduler heartbeat was %d seconds ago.', $age),
                $meta,
            );
        }

        return CheckResult::ok('Scheduler is running.', $meta);
    }
}
