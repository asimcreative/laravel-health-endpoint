<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Checks;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\Contracts\HealthCheck;
use Illuminate\Database\ConnectionResolverInterface;
use Throwable;

/**
 * Runs a trivial query on each configured connection.
 */
final class DatabaseCheck implements HealthCheck
{
    /**
     * @param  list<string|null>  $connections  Connection names; empty or null means the default connection.
     */
    public function __construct(
        private readonly ConnectionResolverInterface $db,
        private readonly array $connections = [],
        private readonly string $query = 'select 1',
    ) {
    }

    public function run(): CheckResult
    {
        $names = $this->connections === [] ? [null] : $this->connections;
        $results = [];
        $failed = [];

        foreach ($names as $name) {
            $label = $name ?? $this->db->getDefaultConnection();
            $started = hrtime(true);

            try {
                $this->db->connection($name)->select($this->query);
                $results[$label] = ['status' => 'ok'];
            } catch (Throwable $e) {
                $failed[] = $label;
                $results[$label] = ['status' => 'failed', 'error' => class_basename($e)];
            }

            $results[$label]['duration_ms'] = round((hrtime(true) - $started) / 1_000_000, 2);
        }

        if ($failed !== []) {
            return CheckResult::failed(
                'Could not query: '.implode(', ', $failed).'.',
                ['connections' => $results],
            );
        }

        return CheckResult::ok(
            count($results) === 1 ? 'Database is reachable.' : count($results).' connections are reachable.',
            ['connections' => $results],
        );
    }
}
