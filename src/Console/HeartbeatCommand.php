<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Console;

use AsimCreative\HealthEndpoint\SchedulerHeartbeat;
use Illuminate\Console\Command;

final class HeartbeatCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'health:heartbeat';

    /**
     * @var string
     */
    protected $description = 'Record a scheduler heartbeat for the health endpoint (runs from the scheduler)';

    public function handle(SchedulerHeartbeat $heartbeat): int
    {
        $timestamp = $heartbeat->beat();

        if ($this->output->isVerbose()) {
            $this->info('Heartbeat recorded at '.date(DATE_ATOM, $timestamp).'.');
        }

        return self::SUCCESS;
    }
}
