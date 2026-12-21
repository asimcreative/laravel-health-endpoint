<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature;

use AsimCreative\HealthEndpoint\HealthChecker;
use AsimCreative\HealthEndpoint\SchedulerHeartbeat;
use AsimCreative\HealthEndpoint\Status;
use AsimCreative\HealthEndpoint\Tests\Fixtures\ConfigurableCheck;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Storage;

final class ServiceProviderTest extends TestCase
{
    protected function defineEnvironment($app): void
    {
        parent::defineEnvironment($app);

        $app['config']->set('health.checks.custom', [
            'class' => ConfigurableCheck::class,
            'expected_value' => 'blue',
        ]);
    }

    public function test_default_checks_are_registered_and_disabled_ones_are_left_out(): void
    {
        $checker = $this->app->make(HealthChecker::class);

        $this->assertSame(
            ['database', 'cache', 'queue', 'storage', 'disk_space', 'custom'],
            $checker->names(),
        );
        $this->assertFalse($checker->has('scheduler'));
        $this->assertSame(['database', 'cache'], $checker->checksInGroup('ready'));
        $this->assertSame([], $checker->checksInGroup('live'));
    }

    public function test_default_configuration_is_healthy_in_a_fresh_app(): void
    {
        Storage::fake('local');

        $report = $this->app->make(HealthChecker::class)->run();

        $this->assertSame(Status::Ok, $report->status, json_encode($report->toArray()));
        $this->assertSame(Status::Skipped, $report->checks['queue']->status);
        $this->assertSame('Expected value is blue.', $report->checks['custom']->message);
    }

    public function test_disabled_checks_are_removed_from_groups(): void
    {
        $this->app['config']->set('health.checks.cache.enabled', false);
        $this->app->forgetInstance(HealthChecker::class);

        $this->assertSame(['database'], $this->app->make(HealthChecker::class)->checksInGroup('ready'));
    }

    public function test_heartbeat_is_scheduled_every_minute(): void
    {
        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains((string) $event->command, 'health:heartbeat'));

        $this->assertCount(1, $events);
        $this->assertSame('* * * * *', $events->first()->expression);
    }

    public function test_heartbeat_keeps_running_in_maintenance_mode(): void
    {
        $event = collect($this->app->make(Schedule::class)->events())
            ->first(fn (Event $event): bool => str_contains((string) $event->command, 'health:heartbeat'));

        $this->artisan('down')->assertSuccessful();

        try {
            $this->assertTrue($event->isDue($this->app));
        } finally {
            $this->artisan('up')->assertSuccessful();
        }
    }

    public function test_heartbeat_scheduling_can_be_turned_off(): void
    {
        $this->app['config']->set('health.scheduler.schedule', false);
        $this->app->forgetInstance(Schedule::class);

        $events = collect($this->app->make(Schedule::class)->events())
            ->filter(fn (Event $event): bool => str_contains((string) $event->command, 'health:heartbeat'));

        $this->assertCount(0, $events);
    }

    public function test_heartbeat_command_writes_the_timestamp(): void
    {
        $this->artisan('health:heartbeat')->assertSuccessful();

        $this->assertNotNull($this->app->make(SchedulerHeartbeat::class)->lastBeat());
    }
}
