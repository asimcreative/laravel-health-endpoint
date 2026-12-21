<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Http;

use AsimCreative\HealthEndpoint\HealthChecker;
use AsimCreative\HealthEndpoint\Report;
use AsimCreative\HealthEndpoint\ReportCache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HealthController
{
    public function __construct(
        private readonly HealthChecker $checker,
        private readonly DetailsGate $gate,
        private readonly ReportCache $cache,
    ) {
    }

    public function __invoke(Request $request, ?string $group = null): JsonResponse
    {
        $group ??= HealthChecker::ALL;

        if (! $this->checker->hasGroup($group)) {
            abort(404);
        }

        $report = $this->cache->remember($group, fn () => $this->checker->run($group));

        return new JsonResponse(
            $report->toArray($this->gate->allows($request)),
            $report->isHealthy() ? 200 : 503,
            [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ],
            Report::JSON_OPTIONS,
        );
    }
}
