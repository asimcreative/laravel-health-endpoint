<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint;

use Closure;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Throwable;

/**
 * Keeps a report for a few seconds so that frequent probes do not run every
 * check on every request.
 *
 * If the cache store itself is unavailable the checks simply run uncached;
 * a broken cache must never turn the health endpoint into a 500.
 */
final class ReportCache
{
    public function __construct(
        private readonly CacheFactory $cache,
        private readonly int $ttl = 0,
        private readonly ?string $store = null,
        private readonly string $prefix = 'health:report:',
    ) {
    }

    public function enabled(): bool
    {
        return $this->ttl > 0;
    }

    /**
     * @param  Closure(): Report  $run
     */
    public function remember(string $group, Closure $run): Report
    {
        if (! $this->enabled()) {
            return $run();
        }

        $key = $this->prefix.$group;

        try {
            $cached = $this->cache->store($this->store)->get($key);

            if (is_array($cached)) {
                return Report::fromArray($cached)->withCached(true);
            }
        } catch (Throwable) {
            return $run();
        }

        $report = $run();

        try {
            $this->cache->store($this->store)->put($key, $report->toArray(), $this->ttl);
        } catch (Throwable) {
            // Serving a fresh report is more important than caching it.
        }

        return $report;
    }

    public function forget(string $group): void
    {
        $this->cache->store($this->store)->forget($this->prefix.$group);
    }
}
