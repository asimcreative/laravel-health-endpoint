<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Checks;

use AsimCreative\HealthEndpoint\Checks\StorageCheck;
use AsimCreative\HealthEndpoint\Status;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use Mockery;

final class StorageCheckTest extends TestCase
{
    public function test_writable_disks_pass_and_leave_no_files_behind(): void
    {
        Storage::fake('local');
        Storage::fake('uploads');

        $result = (new StorageCheck($this->app['filesystem'], ['local', 'uploads']))->run();

        $this->assertSame(Status::Ok, $result->status);
        $this->assertSame(['local' => 'ok', 'uploads' => 'ok'], $result->meta['disks']);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('uploads')->allFiles());
    }

    public function test_a_disk_that_rejects_writes_fails(): void
    {
        Storage::fake('local');

        $readOnly = Mockery::mock(Filesystem::class);
        $readOnly->shouldReceive('put')->andReturn(false);
        $readOnly->shouldReceive('delete')->andReturn(true);
        Storage::set('readonly', $readOnly);

        $result = (new StorageCheck($this->app['filesystem'], ['local', 'readonly']))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('Could not write to disk: readonly.', $result->message);
    }

    public function test_exceptions_while_writing_are_treated_as_failures(): void
    {
        $broken = Mockery::mock(Filesystem::class);
        $broken->shouldReceive('put')->andThrow(new \RuntimeException('Permission denied'));
        $broken->shouldReceive('delete')->andThrow(new \RuntimeException('Permission denied'));
        Storage::set('broken', $broken);

        $result = (new StorageCheck($this->app['filesystem'], ['broken']))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(['broken' => 'failed'], $result->meta['disks']);
    }

    public function test_an_undefined_disk_is_reported_by_name_and_the_others_still_run(): void
    {
        Storage::fake('local');

        $result = (new StorageCheck($this->app['filesystem'], ['missing', 'local']))->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame(['missing' => 'failed', 'local' => 'ok'], $result->meta['disks']);
        $this->assertSame('Could not write to disk: missing.', $result->message);
    }
}
