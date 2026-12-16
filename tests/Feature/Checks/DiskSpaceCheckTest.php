<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Checks;

use AsimCreative\HealthEndpoint\Checks\DiskSpaceCheck;
use AsimCreative\HealthEndpoint\Status;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Closure;

final class DiskSpaceCheckTest extends TestCase
{
    private const GB = 1024 * 1024 * 1024;

    private static function probe(float|false $free, float|false $total): Closure
    {
        return static fn (string $path): array => ['free' => $free, 'total' => $total];
    }

    public function test_plenty_of_space_is_ok(): void
    {
        $result = (new DiskSpaceCheck('/', probe: self::probe(50 * self::GB, 100 * self::GB)))->run();

        $this->assertSame(Status::Ok, $result->status);
        $this->assertSame(50.0, $result->meta['free_percent']);
        $this->assertSame(51200, $result->meta['free_mb']);
    }

    public function test_below_warning_percentage_warns(): void
    {
        $result = (new DiskSpaceCheck('/', probe: self::probe(8 * self::GB, 100 * self::GB)))->run();

        $this->assertSame(Status::Warning, $result->status);
    }

    public function test_below_failure_percentage_fails(): void
    {
        $result = (new DiskSpaceCheck('/', probe: self::probe(4 * self::GB, 100 * self::GB)))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertStringStartsWith('Disk almost full', $result->message);
    }

    public function test_megabyte_limits_apply_even_when_percentage_looks_fine(): void
    {
        // 40% free, but only 400 MB on a tiny 1 GB volume.
        $check = new DiskSpaceCheck(
            '/',
            failBelowPercent: 5,
            warnBelowPercent: 10,
            failBelowMb: 512,
            probe: self::probe(0.4 * self::GB, 1 * self::GB),
        );

        $this->assertSame(Status::Failed, $check->run()->status);
    }

    public function test_limits_can_be_disabled(): void
    {
        $check = new DiskSpaceCheck('/', null, null, probe: self::probe(1, 100 * self::GB));

        $this->assertSame(Status::Ok, $check->run()->status);
    }

    public function test_unreadable_path_fails(): void
    {
        $result = (new DiskSpaceCheck('/nowhere', probe: self::probe(false, false)))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('Could not read disk usage for [/nowhere].', $result->message);
    }

    public function test_real_probe_reads_the_current_partition(): void
    {
        $result = (new DiskSpaceCheck(__DIR__, null, null))->run();

        $this->assertSame(Status::Ok, $result->status);
        $this->assertGreaterThan(0, $result->meta['total_mb']);
    }
}
