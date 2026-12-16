<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Checks;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\Contracts\HealthCheck;
use Closure;

/**
 * Compares free space on the partition holding $path against thresholds.
 *
 * Thresholds can be a percentage of the partition, an absolute number of
 * megabytes, or both. The check fails when either "fail" limit is crossed and
 * warns when either "warn" limit is crossed.
 */
final class DiskSpaceCheck implements HealthCheck
{
    /**
     * @var Closure(string): array{free: float|false, total: float|false}
     */
    private readonly Closure $probe;

    /**
     * @param  (Closure(string): array{free: float|false, total: float|false})|null  $probe  Replaces disk_free_space()/disk_total_space(), mainly for tests.
     */
    public function __construct(
        private readonly ?string $path = null,
        private readonly ?float $failBelowPercent = 5.0,
        private readonly ?float $warnBelowPercent = 10.0,
        private readonly ?int $failBelowMb = null,
        private readonly ?int $warnBelowMb = null,
        ?Closure $probe = null,
    ) {
        $this->probe = $probe ?? static fn (string $path): array => [
            'free' => @disk_free_space($path),
            'total' => @disk_total_space($path),
        ];
    }

    public function run(): CheckResult
    {
        $path = $this->path ?? base_path();
        ['free' => $free, 'total' => $total] = ($this->probe)($path);

        if ($free === false || $total === false || $total <= 0) {
            return CheckResult::failed("Could not read disk usage for [{$path}].");
        }

        $freeMb = (int) floor($free / 1024 / 1024);
        $freePercent = round($free / $total * 100, 2);

        $meta = [
            'free_mb' => $freeMb,
            'total_mb' => (int) floor($total / 1024 / 1024),
            'free_percent' => $freePercent,
        ];

        $message = sprintf('%s%% free (%d MB).', $freePercent, $freeMb);

        if ($this->below($freePercent, $freeMb, $this->failBelowPercent, $this->failBelowMb)) {
            return CheckResult::failed('Disk almost full: '.$message, $meta);
        }

        if ($this->below($freePercent, $freeMb, $this->warnBelowPercent, $this->warnBelowMb)) {
            return CheckResult::warning('Disk space is running low: '.$message, $meta);
        }

        return CheckResult::ok($message, $meta);
    }

    private function below(float $percent, int $mb, ?float $percentLimit, ?int $mbLimit): bool
    {
        return ($percentLimit !== null && $percent < $percentLimit)
            || ($mbLimit !== null && $mb < $mbLimit);
    }
}
