<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint;

enum Status: string
{
    case Ok = 'ok';
    case Warning = 'warning';
    case Failed = 'failed';
    case Skipped = 'skipped';

    /**
     * Combine individual check statuses into one overall status.
     *
     * A single failure fails the whole report. Warnings degrade it, and
     * skipped checks are ignored because they did not run at all.
     *
     * @param  iterable<Status>  $statuses
     */
    public static function aggregate(iterable $statuses): self
    {
        $overall = self::Ok;

        foreach ($statuses as $status) {
            if ($status === self::Failed) {
                return self::Failed;
            }

            if ($status === self::Warning) {
                $overall = self::Warning;
            }
        }

        return $overall;
    }

    public function isHealthy(): bool
    {
        return $this !== self::Failed;
    }
}
