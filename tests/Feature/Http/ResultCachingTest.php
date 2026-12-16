<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Http;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\HealthChecker;
use AsimCreative\HealthEndpoint\Report;
use AsimCreative\HealthEndpoint\ReportCache;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use DateTimeImmutable;
use Illuminate\Contracts\Cache\Factory;
use Illuminate\Support\Facades\Storage;
use Mockery;
use RuntimeException;

final class ResultCachingTest extends TestCase
{
    private int $runs = 0;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->app['config']->set('health.details.public', true);

        $this->app->make(HealthChecker::class)->register('counter', function (): CheckResult {
            $this->runs++;

            return CheckResult::ok("run {$this->runs}");
        });
    }

    public function test_results_are_cached_for_ten_seconds_by_default(): void
    {
        $this->getJson('/health')->assertJsonPath('cached', false);
        $this->getJson('/health')->assertJsonPath('cached', true);

        $this->assertSame(1, $this->runs);

        $this->travel(11)->seconds();
        $this->getJson('/health')->assertJsonPath('cached', false);

        $this->assertSame(2, $this->runs);
    }

    public function test_a_ttl_of_zero_turns_caching_off(): void
    {
        $this->app['config']->set('health.cache.ttl', 0);

        $this->getJson('/health')->assertJsonPath('cached', false);
        $this->getJson('/health')->assertJsonPath('cached', false);

        $this->assertSame(2, $this->runs);
    }

    public function test_results_are_reused_within_the_ttl(): void
    {
        $this->app['config']->set('health.cache.ttl', 30);

        $this->getJson('/health')->assertJsonPath('cached', false)->assertJsonPath('checks.counter.message', 'run 1');
        $this->getJson('/health')->assertJsonPath('cached', true)->assertJsonPath('checks.counter.message', 'run 1');

        $this->assertSame(1, $this->runs);
    }

    public function test_each_group_is_cached_separately(): void
    {
        $this->app['config']->set('health.cache.ttl', 30);

        $this->getJson('/health')->assertJsonPath('group', 'all');
        $this->getJson('/health/ready')->assertJsonPath('group', 'ready')->assertJsonPath('cached', false);
    }

    public function test_cached_failure_keeps_the_503(): void
    {
        $this->app['config']->set('health.cache.ttl', 30);
        $this->app->make(HealthChecker::class)->register('payments', fn () => CheckResult::failed('down'));

        $this->getJson('/health')->assertStatus(503);
        $this->getJson('/health')->assertStatus(503)->assertJsonPath('cached', true);
    }

    public function test_broken_cache_store_falls_back_to_a_fresh_run(): void
    {
        $factory = Mockery::mock(Factory::class);
        $factory->shouldReceive('store')->andThrow(new RuntimeException('Redis went away'));

        $cache = new ReportCache($factory, 30);
        $report = $cache->remember('all', fn () => new Report('all', [], 0.0, new DateTimeImmutable()));

        $this->assertFalse($report->cached);
    }
}
