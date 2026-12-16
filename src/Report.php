<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * The combined result of running a group of checks.
 */
final class Report
{
    public readonly Status $status;

    /**
     * @param  array<string, CheckOutcome>  $checks
     */
    public function __construct(
        public readonly string $group,
        public readonly array $checks,
        public readonly float $durationMs,
        public readonly DateTimeImmutable $checkedAt,
        public readonly bool $cached = false,
    ) {
        $this->status = Status::aggregate(array_map(
            static fn (CheckOutcome $outcome): Status => $outcome->status,
            $checks,
        ));
    }

    public function isHealthy(): bool
    {
        return $this->status->isHealthy();
    }

    public function withCached(bool $cached): self
    {
        return new self($this->group, $this->checks, $this->durationMs, $this->checkedAt, $cached);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $withDetails = true): array
    {
        $data = [
            'status' => $this->status->value,
            'group' => $this->group,
            'checked_at' => $this->checkedAt->format(DateTimeInterface::ATOM),
        ];

        if (! $withDetails) {
            return $data;
        }

        $data['cached'] = $this->cached;
        $data['duration_ms'] = $this->durationMs;
        $data['checks'] = array_map(
            static fn (CheckOutcome $outcome): array => $outcome->toArray(),
            $this->checks,
        );

        return $data;
    }

    /**
     * Rebuild a report from the array produced by toArray().
     *
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        $checks = [];

        foreach ($data['checks'] ?? [] as $name => $check) {
            $checks[(string) $name] = CheckOutcome::fromArray((string) $name, $check);
        }

        return new self(
            (string) $data['group'],
            $checks,
            (float) ($data['duration_ms'] ?? 0),
            new DateTimeImmutable((string) $data['checked_at']),
            (bool) ($data['cached'] ?? false),
        );
    }
}
