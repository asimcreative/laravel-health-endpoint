<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\HealthChecker;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Storage;

final class HealthCheckCommandTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_healthy_app_exits_with_success_and_prints_a_table(): void
    {
        $this->artisan('health:check')
            ->expectsOutputToContain('database')
            ->expectsOutputToContain('Overall: OK')
            ->assertSuccessful();
    }

    public function test_failing_check_exits_with_failure(): void
    {
        $this->app->make(HealthChecker::class)->register('payments', fn () => CheckResult::failed('Gateway down'));

        $this->artisan('health:check')
            ->expectsOutputToContain('Gateway down')
            ->expectsOutputToContain('Overall: FAILED')
            ->assertFailed();
    }

    public function test_warning_passes_unless_fail_on_warning_is_given(): void
    {
        $this->app->make(HealthChecker::class)->register('disk', fn () => CheckResult::warning('Low'));

        $this->artisan('health:check')->assertSuccessful();
        $this->artisan('health:check', ['--fail-on-warning' => true])->assertFailed();
    }

    public function test_group_argument_limits_the_checks(): void
    {
        $this->app->make(HealthChecker::class)->register('payments', fn () => CheckResult::failed('Gateway down'));

        $this->artisan('health:check', ['group' => 'ready'])->assertSuccessful();
    }

    public function test_unknown_group_is_invalid(): void
    {
        $this->artisan('health:check', ['group' => 'nope'])
            ->expectsOutputToContain('Health check group [nope] is not defined.')
            ->assertExitCode(2);
    }

    public function test_json_option_prints_the_full_report(): void
    {
        Artisan::call('health:check', ['group' => 'ready', '--json' => true]);

        $report = json_decode(Artisan::output(), true);

        $this->assertSame('ok', $report['status']);
        $this->assertSame(['database', 'cache'], array_keys($report['checks']));
    }

    public function test_json_option_prints_a_report_when_a_message_is_not_utf8(): void
    {
        $this->app->make(HealthChecker::class)->register('legacy', fn () => CheckResult::failed("f\xFCr"));

        $exitCode = Artisan::call('health:check', ['--json' => true]);
        $report = json_decode(Artisan::output(), true);

        $this->assertSame(1, $exitCode);
        $this->assertSame("f\u{FFFD}r", $report['checks']['legacy']['message']);
    }

    public function test_command_ignores_the_result_cache(): void
    {
        $this->app['config']->set('health.cache.ttl', 60);
        $runs = 0;
        $this->app->make(HealthChecker::class)->register('counter', function () use (&$runs): CheckResult {
            $runs++;

            return CheckResult::ok();
        });

        $this->artisan('health:check')->assertSuccessful();
        $this->artisan('health:check')->assertSuccessful();

        $this->assertSame(2, $runs);
    }
}
