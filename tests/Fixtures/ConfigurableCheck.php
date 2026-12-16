<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Fixtures;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\Contracts\HealthCheck;

final class ConfigurableCheck implements HealthCheck
{
    public function __construct(private readonly string $expectedValue = 'none')
    {
    }

    public function run(): CheckResult
    {
        return CheckResult::ok("Expected value is {$this->expectedValue}.");
    }
}
