<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Console;

use AsimCreative\HealthEndpoint\CheckOutcome;
use AsimCreative\HealthEndpoint\HealthChecker;
use AsimCreative\HealthEndpoint\Report;
use AsimCreative\HealthEndpoint\Status;
use Illuminate\Console\Command;
use InvalidArgumentException;

final class HealthCheckCommand extends Command
{
    /**
     * @var string
     */
    protected $signature = 'health:check
        {group=all : The group to run (all, ready, live or any configured group)}
        {--json : Print the report as JSON}
        {--fail-on-warning : Exit with a failure code when any check warns}';

    /**
     * @var string
     */
    protected $description = 'Run the health checks and exit with a non-zero code when one fails';

    public function handle(HealthChecker $checker): int
    {
        $group = (string) $this->argument('group');

        try {
            $report = $checker->run($group);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::INVALID;
        }

        if ((bool) $this->option('json')) {
            $this->line((string) json_encode($report->toArray(), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | Report::JSON_OPTIONS));
        } else {
            $this->table(
                ['Check', 'Status', 'Duration', 'Message'],
                array_map(fn (CheckOutcome $outcome): array => [
                    $outcome->name,
                    $this->formatStatus($outcome->status),
                    sprintf('%.2f ms', $outcome->durationMs),
                    $outcome->message,
                ], array_values($report->checks)),
            );

            $this->newLine();
            $this->line(sprintf(
                'Overall: %s (%d check%s, %.2f ms)',
                $this->formatStatus($report->status),
                count($report->checks),
                count($report->checks) === 1 ? '' : 's',
                $report->durationMs,
            ));
        }

        if ($report->status === Status::Failed) {
            return self::FAILURE;
        }

        if ($report->status === Status::Warning && (bool) $this->option('fail-on-warning')) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function formatStatus(Status $status): string
    {
        return match ($status) {
            Status::Ok => '<info>OK</info>',
            Status::Warning => '<comment>WARNING</comment>',
            Status::Failed => '<error>FAILED</error>',
            Status::Skipped => 'SKIPPED',
        };
    }
}
