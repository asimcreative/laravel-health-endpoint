<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint;

/**
 * A check result together with the name it was registered under and the
 * time it took to run.
 */
final class CheckOutcome
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly string $name,
        public readonly Status $status,
        public readonly string $message,
        public readonly float $durationMs,
        public readonly array $meta = [],
    ) {
    }

    public static function fromResult(string $name, CheckResult $result, float $durationMs): self
    {
        return new self($name, $result->status, $result->message, $durationMs, $result->meta);
    }

    /**
     * @return array{status: string, message: string, duration_ms: float, meta: array<string, mixed>}
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status->value,
            'message' => $this->message,
            'duration_ms' => $this->durationMs,
            'meta' => $this->meta,
        ];
    }

    /**
     * @param  array{status: string, message?: string, duration_ms?: float|int, meta?: array<string, mixed>}  $data
     */
    public static function fromArray(string $name, array $data): self
    {
        return new self(
            $name,
            Status::from($data['status']),
            $data['message'] ?? '',
            (float) ($data['duration_ms'] ?? 0),
            $data['meta'] ?? [],
        );
    }
}
