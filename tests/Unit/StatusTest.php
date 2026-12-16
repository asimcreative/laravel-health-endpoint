<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Unit;

use AsimCreative\HealthEndpoint\Status;
use PHPUnit\Framework\TestCase;

final class StatusTest extends TestCase
{
    public function test_empty_list_is_ok(): void
    {
        $this->assertSame(Status::Ok, Status::aggregate([]));
    }

    public function test_any_failure_fails_the_aggregate(): void
    {
        $this->assertSame(Status::Failed, Status::aggregate([Status::Ok, Status::Warning, Status::Failed, Status::Ok]));
    }

    public function test_warning_degrades_but_does_not_fail(): void
    {
        $this->assertSame(Status::Warning, Status::aggregate([Status::Ok, Status::Warning]));
        $this->assertTrue(Status::Warning->isHealthy());
    }

    public function test_skipped_checks_are_ignored(): void
    {
        $this->assertSame(Status::Ok, Status::aggregate([Status::Skipped, Status::Ok]));
        $this->assertSame(Status::Ok, Status::aggregate([Status::Skipped]));
    }
}
