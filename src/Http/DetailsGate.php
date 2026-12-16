<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Http;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Decides whether a request may see per-check details.
 *
 * The overall status and HTTP code are always public so that load balancers
 * and uptime monitors keep working without credentials.
 */
final class DetailsGate
{
    public const HEADER = 'X-Health-Token';

    /**
     * @param  list<string>  $allowedIps  Single addresses or CIDR ranges (IPv4 and IPv6).
     */
    public function __construct(
        private readonly bool $enabled = true,
        private readonly ?string $token = null,
        private readonly array $allowedIps = [],
    ) {
    }

    public function allows(Request $request): bool
    {
        if (! $this->enabled) {
            return false;
        }

        $token = $this->token ?? '';
        $ips = array_values(array_filter(array_map('trim', $this->allowedIps)));

        if ($token === '' && $ips === []) {
            return true;
        }

        if ($token !== '' && $this->tokenMatches($request, $token)) {
            return true;
        }

        $ip = $request->ip();

        return $ips !== [] && $ip !== null && IpUtils::checkIp($ip, $ips);
    }

    private function tokenMatches(Request $request, string $expected): bool
    {
        $given = $request->headers->get(self::HEADER) ?? $request->bearerToken() ?? $request->query('token');

        return is_string($given) && $given !== '' && hash_equals($expected, $given);
    }
}
