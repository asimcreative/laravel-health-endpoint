<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint\Http;

use Illuminate\Contracts\Auth\Access\Gate;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Decides whether a request may see per-check details.
 *
 * The overall status and HTTP code are always public so that load balancers
 * and uptime monitors keep working without credentials. Details are private
 * unless they are made public on purpose, or the request sends the token,
 * comes from an allowed IP, or passes the configured gate ability.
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
        private readonly bool $public = false,
        private readonly ?string $ability = null,
        private readonly ?Gate $authGate = null,
    ) {
    }

    public function allows(Request $request): bool
    {
        if (! $this->enabled) {
            return false;
        }

        if ($this->public) {
            return true;
        }

        $token = $this->token ?? '';
        $ips = array_values(array_filter(array_map('trim', $this->allowedIps)));

        if ($token !== '' && $this->tokenMatches($request, $token)) {
            return true;
        }

        $ip = $request->ip();

        if ($ips !== [] && $ip !== null && IpUtils::checkIp($ip, $ips)) {
            return true;
        }

        return $this->abilityAllows($request);
    }

    private function abilityAllows(Request $request): bool
    {
        if ($this->ability === null || $this->ability === '' || $this->authGate === null) {
            return false;
        }

        $user = $request->user();

        return $user !== null && $this->authGate->forUser($user)->allows($this->ability);
    }

    private function tokenMatches(Request $request, string $expected): bool
    {
        $given = $request->headers->get(self::HEADER) ?? $request->bearerToken() ?? $request->query('token');

        return is_string($given) && $given !== '' && hash_equals($expected, $given);
    }
}
