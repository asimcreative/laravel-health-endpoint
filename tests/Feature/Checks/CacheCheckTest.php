<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Checks;

use AsimCreative\HealthEndpoint\Checks\CacheCheck;
use AsimCreative\HealthEndpoint\Status;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Illuminate\Cache\NullStore;
use Illuminate\Cache\Repository;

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
