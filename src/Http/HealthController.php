<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Http;

use AsimCreative\HealthEndpoint\HealthChecker;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class HealthController
{
    public function __construct(
        private readonly HealthChecker $checker,
        private readonly DetailsGate $gate,
    ) {
    }

    public function __invoke(Request $request, ?string $group = null): JsonResponse
    {
        $group ??= HealthChecker::ALL;

        if (! $this->checker->hasGroup($group)) {
            abort(404);
        }

        $report = $this->checker->run($group);

        return new JsonResponse(
            $report->toArray($this->gate->allows($request)),
            $report->isHealthy() ? 200 : 503,
            [
                'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            ],
        );
    }
}
