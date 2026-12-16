<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Feature\Checks;

use AsimCreative\HealthEndpoint\Checks\QueueCheck;
use AsimCreative\HealthEndpoint\Status;
use AsimCreative\HealthEndpoint\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

final class QueueCheckTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->app['config']->set('queue.connections.database', [
            'driver' => 'database',
            'connection' => 'testing',
            'table' => 'jobs',
            'queue' => 'default',
            'retry_after' => 90,
        ]);

        Schema::create('jobs', function (Blueprint $table): void {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    private function push(string $queue, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            DB::table('jobs')->insert([
                'queue' => $queue,
                'payload' => '{}',
                'attempts' => 0,
                'available_at' => time(),
                'created_at' => time(),
            ]);
        }
    }

    private function check(array $queues = [], int $max = 5, ?int $warn = null, ?string $connection = 'database'): QueueCheck
    {
        return new QueueCheck($this->app['queue'], $this->app['config'], $connection, $queues, $max, $warn);
    }

    public function test_backlog_under_the_threshold_is_ok(): void
    {
        $this->push('default', 3);

        $result = $this->check()->run();

        $this->assertSame(Status::Ok, $result->status);
        $this->assertSame(['default' => 3], $result->meta['sizes']);
        $this->assertSame('3 pending job(s).', $result->message);
    }

    public function test_backlog_over_the_maximum_fails(): void
    {
        $this->push('default', 2);
        $this->push('emails', 7);

        $result = $this->check(['default', 'emails'])->run();

        $this->assertSame(Status::Failed, $result->status);
        $this->assertSame('Backlog above 5 jobs on: emails.', $result->message);
    }

    public function test_backlog_over_the_warning_level_warns(): void
    {
        $this->push('default', 4);

        $result = $this->check(max: 10, warn: 3)->run();

        $this->assertSame(Status::Warning, $result->status);
        $this->assertSame(3, $result->meta['warn_size']);
    }

    public function test_unsupported_drivers_are_skipped(): void
    {
        $this->app['config']->set('queue.default', 'sync');

        $result = $this->check(connection: null)->run();

        $this->assertSame(Status::Skipped, $result->status);
        $this->assertSame('Queue size is not measured for the [sync] driver.', $result->message);
    }
}
