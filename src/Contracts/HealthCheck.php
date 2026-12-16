<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Contracts;

use AsimCreative\HealthEndpoint\CheckResult;

/**
 * Implement this to add your own check (a payment gateway, an external API,
 * a license server...). Register it under any name in config/health.php.
 *
 * Throwing from run() is allowed: the runner catches the exception, marks
 * the check as failed and records how long it took.
 */
interface HealthCheck
{
    public function run(): CheckResult;
}
