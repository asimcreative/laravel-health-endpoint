<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Tests\Fixtures;

use AsimCreative\HealthEndpoint\CheckResult;
use AsimCreative\HealthEndpoint\Contracts\HealthCheck;
use RuntimeException;

final class ExplodingCheck implements HealthCheck
{
    public function run(): CheckResult
    {
        throw new RuntimeException('Connection refused by 10.0.0.12');
    }
}
