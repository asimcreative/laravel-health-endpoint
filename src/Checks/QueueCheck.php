<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Checks;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\Contracts\HealthCheck;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Queue\Factory as QueueFactory;

/**
 * Compares the number of pending jobs against thresholds.
 *
 * Only drivers whose size() reflects real backlog are measured (database and
 * redis). Other drivers are reported as skipped instead of pretending to be
 * healthy: "sync" and "null" always return 0, and cloud drivers return
 * approximate values or need extra permissions.
 */
final class QueueCheck implements HealthCheck
{
    public const SUPPORTED_DRIVERS = ['database', 'redis'];

    /**
     * @param  list<string>  $queues  Queue names; empty means the connection's default queue.
     */
    public function __construct(
        private readonly QueueFactory $queue,
        private readonly Config $config,
        private readonly ?string $connection = null,
        private readonly array $queues = [],
        private readonly int $maxSize = 1000,
        private readonly ?int $warnSize = null,
    ) {
    }

    public function run(): CheckResult
    {
        $connection = $this->connection ?? (string) $this->config->get('queue.default');
        $driver = $this->config->get("queue.connections.{$connection}.driver");

        if (! in_array($driver, self::SUPPORTED_DRIVERS, true)) {
            return CheckResult::skipped(
                sprintf('Queue size is not measured for the [%s] driver.', is_string($driver) ? $driver : 'unknown'),
                ['connection' => $connection],
            );
        }

        $queues = $this->queues !== []
            ? $this->queues
            : [(string) $this->config->get("queue.connections.{$connection}.queue", 'default')];

        $sizes = [];

        foreach ($queues as $name) {
            $sizes[$name] = $this->queue->connection($connection)->size($name);
        }

        $meta = [
            'connection' => $connection,
            'sizes' => $sizes,
            'max_size' => $this->maxSize,
        ];

        $over = array_keys(array_filter($sizes, fn (int $size): bool => $size > $this->maxSize));

        if ($over !== []) {
            return CheckResult::failed(
                sprintf('Backlog above %d jobs on: %s.', $this->maxSize, implode(', ', $over)),
                $meta,
            );
        }

        if ($this->warnSize !== null) {
            $busy = array_keys(array_filter($sizes, fn (int $size): bool => $size > $this->warnSize));

            if ($busy !== []) {
                return CheckResult::warning(
                    sprintf('Backlog above %d jobs on: %s.', $this->warnSize, implode(', ', $busy)),
                    $meta + ['warn_size' => $this->warnSize],
                );
            }
        }

        return CheckResult::ok(sprintf('%d pending job(s).', array_sum($sizes)), $meta);
    }
}
