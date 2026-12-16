<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\HealthChecker;
use AsimCreative\HealthEndpoint\Report;
use AsimCreative\HealthEndpoint\Status;
use AsimCreative\HealthEndpoint\Tests\Fixtures\ConfigurableCheck;
use AsimCreative\HealthEndpoint\Tests\Fixtures\ExplodingCheck;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use InvalidArgumentException;
use RuntimeException;

final class HealthCheckerTest extends TestCase
{
    private function checker(bool $expose = false): HealthChecker
    {
        return new HealthChecker($this->app, $expose);
    }

    public function test_runs_every_registered_check_in_the_all_group(): void
    {
        $report = $this->checker()
            ->register('one', fn () => CheckResult::ok('fine'))
            ->register('two', fn () => true)
            ->run();

        $this->assertSame(Status::Ok, $report->status);
        $this->assertSame(['one', 'two'], array_keys($report->checks));
        $this->assertSame('fine', $report->checks['one']->message);
        $this->assertGreaterThanOrEqual(0.0, $report->checks['one']->durationMs);
    }

    public function test_a_single_failure_fails_the_report(): void
    {
        $report = $this->checker()
            ->register('ok', fn () => CheckResult::ok())
            ->register('bad', fn () => false)
            ->run();

        $this->assertSame(Status::Failed, $report->status);
        $this->assertFalse($report->isHealthy());
        $this->assertSame('Check returned false.', $report->checks['bad']->message);
    }

    public function test_exceptions_are_caught_and_hidden_by_default(): void
    {
        $report = $this->checker()->register('boom', ExplodingCheck::class)->run();

        $this->assertSame(Status::Failed, $report->checks['boom']->status);
        $this->assertSame('Check threw RuntimeException.', $report->checks['boom']->message);
    }

    public function test_exception_messages_can_be_exposed(): void
    {
        $report = $this->checker(expose: true)
            ->register('boom', fn () => throw new RuntimeException('secret host db-01'))
            ->run();

        $this->assertSame('RuntimeException: secret host db-01', $report->checks['boom']->message);
    }

    public function test_array_definitions_pass_camelized_constructor_arguments(): void
    {
        $report = $this->checker()
            ->register('custom', [
                'class' => ConfigurableCheck::class,
                'enabled' => true,
                'expected_value' => 'green',
            ])
            ->run();

        $this->assertSame('Expected value is green.', $report->checks['custom']->message);
    }

    public function test_groups_run_only_their_checks(): void
    {
        $checker = $this->checker()
            ->register('db', fn () => CheckResult::ok())
            ->register('disk', fn () => CheckResult::warning('low'))
            ->group('ready', ['db']);

        $this->assertSame(['db'], array_keys($checker->run('ready')->checks));
        $this->assertSame(Status::Warning, $checker->run()->status);
    }

    public function test_an_empty_group_is_healthy(): void
    {
        $report = $this->checker()->register('db', fn () => false)->group('live', [])->run('live');

        $this->assertSame(Status::Ok, $report->status);
        $this->assertSame([], $report->checks);
    }

    public function test_unknown_check_in_a_group_is_reported_as_failed(): void
    {
        $report = $this->checker()->group('ready', ['missing'])->run('ready');

        $this->assertSame(Status::Failed, $report->status);
        $this->assertSame('Check [missing] is not registered.', $report->checks['missing']->message);
    }

    public function test_unknown_group_throws(): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->checker()->run('nope');
    }

    public function test_classes_that_do_not_implement_the_contract_fail(): void
    {
        $report = $this->checker(expose: true)->register('wrong', \stdClass::class)->run();

        $this->assertSame(Status::Failed, $report->status);
        $this->assertStringContainsString('must implement', $report->checks['wrong']->message);
    }

    public function test_report_round_trips_through_an_array(): void
    {
        $report = $this->checker()
            ->register('db', fn () => CheckResult::ok('up', ['connections' => 1]))
            ->register('queue', fn () => CheckResult::skipped('sync driver'))
            ->run();

        $copy = Report::fromArray($report->toArray());

        $this->assertSame($report->toArray(), $copy->toArray());
        $this->assertTrue($copy->withCached(true)->toArray()['cached']);
    }

    public function test_report_without_details_only_has_the_summary(): void
    {
        $report = $this->checker()->register('db', fn () => CheckResult::ok())->run();

        $this->assertSame(['status', 'group', 'checked_at'], array_keys($report->toArray(withDetails: false)));
    }
}
