<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Checks;

use AsimCreative\HealthEndpoint\Checks\CacheCheck;
use AsimCreative\HealthEndpoint\Status;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Illuminate\Cache\NullStore;
use Illuminate\Cache\Repository;
use Illuminate\Contracts\Cache\Store;

final class CacheCheckTest extends TestCase
{
    public function test_default_store_round_trip_passes(): void
    {
        $result = (new CacheCheck($this->app['cache']))->run();

        $this->assertSame(Status::Ok, $result->status);
        $this->assertSame(['default' => 'ok'], $result->meta['stores']);
    }

    public function test_store_that_does_not_keep_values_fails(): void
    {
        $this->app['config']->set('cache.stores.blackhole', ['driver' => 'blackhole']);
        $this->app['cache']->extend('blackhole', fn () => new Repository(new NullStore()));

        $result = (new CacheCheck($this->app['cache'], ['array', 'blackhole']))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(['array' => 'ok', 'blackhole' => 'failed'], $result->meta['stores']);
        $this->assertStringContainsString('blackhole', $result->message);
    }

    public function test_a_store_that_throws_is_reported_by_name_and_the_others_still_run(): void
    {
        $broken = \Mockery::mock(Store::class);
        $broken->shouldReceive('put')->andThrow(new \RuntimeException('Connection refused'));
        $broken->shouldReceive('forget')->andThrow(new \RuntimeException('Connection refused'));

        $this->app['config']->set('cache.stores.down', ['driver' => 'down']);
        $this->app['cache']->extend('down', fn () => new Repository($broken));

        $result = (new CacheCheck($this->app['cache'], ['down', 'missing', 'array']))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(['down' => 'failed', 'missing' => 'failed', 'array' => 'ok'], $result->meta['stores']);
        $this->assertSame('Value read back from cache did not match for: down, missing.', $result->message);
    }

    public function test_the_probe_key_is_removed_afterwards(): void
    {
        $store = $this->app['cache']->store('array');

        (new CacheCheck($this->app['cache'], ['array']))->run();

        $this->assertSame([], $this->storageOf($store));
    }

    /**
     * @return array<string, mixed>
     */
    private function storageOf(Repository $repository): array
    {
        $store = $repository->getStore();
        $property = new \ReflectionProperty($store, 'storage');

        return $property->getValue($store);
    }
}
