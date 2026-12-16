<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Checks;

use AsimCreative\HealthEndpoint\Checks\SchedulerCheck;
use AsimCreative\HealthEndpoint\SchedulerHeartbeat;
use AsimCreative\HealthEndpoint\Status;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Illuminate\Support\Carbon;

final class SchedulerCheckTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    private function heartbeat(): SchedulerHeartbeat
    {
        return new SchedulerHeartbeat($this->app['cache'], 'array');
    }

    public function test_missing_heartbeat_fails(): void
    {
        $result = (new SchedulerCheck($this->heartbeat()))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertStringContainsString('schedule:run', $result->message);
    }

    public function test_recent_heartbeat_passes(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $heartbeat = $this->heartbeat();
        $heartbeat->beat();

        Carbon::setTestNow('2026-12-16 10:01:30');
        $result = (new SchedulerCheck($heartbeat, maxAgeMinutes: 2))->run();

        $this->assertSame(Status::Ok, $result->status);
        $this->assertSame(90, $result->meta['age_seconds']);
    }

    public function test_stale_heartbeat_fails(): void
    {
        Carbon::setTestNow('2026-12-16 10:00:00');
        $heartbeat = $this->heartbeat();
        $heartbeat->beat();

        Carbon::setTestNow('2026-12-16 10:05:00');
        $result = (new SchedulerCheck($heartbeat, maxAgeMinutes: 2))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('Last scheduler heartbeat was 300 seconds ago.', $result->message);
    }

    public function test_heartbeat_uses_the_configured_key(): void
    {
        $heartbeat = new SchedulerHeartbeat($this->app['cache'], 'array', 'custom-key');
        $timestamp = $heartbeat->beat(1_800_000_000);

        $this->assertSame(1_800_000_000, $timestamp);
        $this->assertSame(1_800_000_000, $this->app['cache']->store('array')->get('custom-key'));
        $this->assertSame(1_800_000_000, $heartbeat->lastBeat());
    }
}
