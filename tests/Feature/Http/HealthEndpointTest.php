<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Http;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\HealthChecker;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Illuminate\Support\Facades\Storage;

final class HealthEndpointTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        // These tests read the per-check output, so show it and run fresh.
        $this->app['config']->set('health.details.public', true);
        $this->app['config']->set('health.cache.ttl', 0);
    }

    public function test_health_returns_every_check_with_status_and_duration(): void
    {
        $response = $this->getJson('/health');

        $response->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('group', 'all')
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.cache.status', 'ok')
            ->assertJsonPath('checks.queue.status', 'skipped')
            ->assertJsonStructure([
                'status',
                'group',
                'checked_at',
                'cached',
                'duration_ms',
                'checks' => ['database' => ['status', 'message', 'duration_ms', 'meta']],
            ]);

        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
    }

    public function test_failing_check_returns_503(): void
    {
        $this->app->make(HealthChecker::class)->register('payments', fn () => CheckResult::failed('Gateway down'));

        $this->getJson('/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('checks.payments.message', 'Gateway down');
    }

    public function test_a_message_that_is_not_utf8_still_gives_a_report(): void
    {
        $this->app->make(HealthChecker::class)->register('legacy', fn () => CheckResult::failed("Verbindung verweigert f\xFCr Host", ['load' => NAN]));

        $this->getJson('/health')
            ->assertStatus(503)
            ->assertJsonPath('status', 'failed')
            ->assertJsonPath('checks.legacy.message', "Verbindung verweigert f\u{FFFD}r Host");
    }

    public function test_warning_still_returns_200(): void
    {
        $this->app->make(HealthChecker::class)->register('disk', fn () => CheckResult::warning('Low'));

        $this->getJson('/health')->assertOk()->assertJsonPath('status', 'warning');
    }

    public function test_ready_runs_only_the_ready_group(): void
    {
        $this->app->make(HealthChecker::class)->register('payments', fn () => CheckResult::failed('Gateway down'));

        $response = $this->getJson('/health/ready')->assertOk()->assertJsonPath('group', 'ready');

        $this->assertSame(['database', 'cache'], array_keys($response->json('checks')));
    }

    public function test_live_is_ok_without_touching_dependencies(): void
    {
        $this->app['config']->set('database.connections.testing.database', '/missing/dir/db.sqlite');

        $this->getJson('/health/live')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('checks', []);
    }

    public function test_ready_fails_when_the_database_is_down(): void
    {
        $this->app['config']->set('database.connections.testing.database', '/missing/dir/db.sqlite');

        $this->getJson('/health/ready')
            ->assertStatus(503)
            ->assertJsonPath('checks.database.status', 'failed');
    }

    public function test_unknown_group_is_404(): void
    {
        $this->getJson('/health/nope')->assertNotFound();
    }

    public function test_routes_are_named(): void
    {
        $this->assertSame(url('/health'), route('health'));
        $this->assertSame(url('/health/ready'), route('health.group', 'ready'));
    }
}
