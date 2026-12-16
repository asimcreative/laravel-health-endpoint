<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint;

use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Carbon;

/**
 * Stores and reads the timestamp written by the scheduled health:heartbeat command.
 *
 * Use a cache store that is shared by every server (redis, database,
 * memcached). With the "file" or "array" store each machine sees only its
 * own heartbeat.
 */
final class SchedulerHeartbeat
{
    public const DEFAULT_KEY = 'health:scheduler:heartbeat';

    public function __construct(
        private readonly CacheFactory $cache,
        private readonly ?string $store = null,
        private readonly string $key = self::DEFAULT_KEY,
    ) {
    }

    public function beat(?int $timestamp = null): int
    {
        $timestamp ??= Carbon::now()->getTimestamp();

        $this->repository()->forever($this->key, $timestamp);

        return $timestamp;
    }

    public function lastBeat(): ?int
    {
        $value = $this->repository()->get($this->key);

        return is_numeric($value) ? (int) $value : null;
    }

    private function repository(): Repository
    {
        return $this->cache->store($this->store);
    }
}
