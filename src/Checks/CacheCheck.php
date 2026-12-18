<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Checks;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\Contracts\HealthCheck;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes a random value to the cache, reads it back and removes it.
 */
final class CacheCheck implements HealthCheck
{
    /**
     * @param  list<string|null>  $stores  Store names; empty or null means the default store.
     */
    public function __construct(
        private readonly CacheFactory $cache,
        private readonly array $stores = [],
    ) {
    }

    public function run(): CheckResult
    {
        $names = $this->stores === [] ? [null] : $this->stores;
        $results = [];
        $failed = [];

        foreach ($names as $name) {
            $label = $name ?? 'default';
            $store = null;
            $key = 'health-check:'.Str::random(16);
            $value = Str::random(32);

            // Errors are caught per store, so one unreachable or undefined
            // store is reported by name and the other stores still run.
            try {
                $store = $this->cache->store($name);
                $store->put($key, $value, 60);
                $ok = $store->get($key) === $value;
            } catch (Throwable) {
                $ok = false;
            } finally {
                try {
                    $store?->forget($key);
                } catch (Throwable) {
                    // The store is already reported as failed.
                }
            }

            $results[$label] = $ok ? 'ok' : 'failed';

            if (! $ok) {
                $failed[] = $label;
            }
        }

        if ($failed !== []) {
            return CheckResult::failed(
                'Value read back from cache did not match for: '.implode(', ', $failed).'.',
                ['stores' => $results],
            );
        }

        return CheckResult::ok('Cache can be written and read.', ['stores' => $results]);
    }
}
