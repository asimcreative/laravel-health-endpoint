<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Checks;

use AsimCreative\HealthEndpoint\Checks\DatabaseCheck;
use AsimCreative\HealthEndpoint\Status;
use AsimCreative\HealthEndpoint\Tests\TestCase;

final class DatabaseCheckTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('database.connections.reports', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
        ]);
        $app['config']->set('database.connections.broken', [
            'driver' => 'sqlite',
            'database' => __DIR__.'/does-not-exist/nothing.sqlite',
            'prefix' => '',
        ]);
    }

    public function test_default_connection_is_checked_when_none_configured(): void
    {
        $result = (new DatabaseCheck($this->app['db']))->run();

        $this->assertSame(Status::Ok, $result->status);
        $this->assertSame('Database is reachable.', $result->message);
        $this->assertArrayHasKey('testing', $result->meta['connections']);
    }

    public function test_every_configured_connection_is_checked(): void
    {
        $result = (new DatabaseCheck($this->app['db'], ['testing', 'reports']))->run();

        $this->assertSame(Status::Ok, $result->status);
        $this->assertSame('2 connections are reachable.', $result->message);
        $this->assertSame(['testing', 'reports'], array_keys($result->meta['connections']));
    }

    public function test_a_broken_connection_fails_the_check_and_is_named(): void
    {
        $result = (new DatabaseCheck($this->app['db'], ['testing', 'broken']))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('Could not query: broken.', $result->message);
        $this->assertSame('ok', $result->meta['connections']['testing']['status']);
        $this->assertSame('failed', $result->meta['connections']['broken']['status']);
    }
}
