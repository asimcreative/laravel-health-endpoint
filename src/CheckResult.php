<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint;

/**
 * The outcome of a single health check, as returned by HealthCheck::run().
 */
final class CheckResult
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public readonly Status $status,
        public readonly string $message = '',
        public readonly array $meta = [],
    ) {
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function ok(string $message = '', array $meta = []): self
    {
        return new self(Status::Ok, $message, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function warning(string $message, array $meta = []): self
    {
        return new self(Status::Warning, $message, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function failed(string $message, array $meta = []): self
    {
        return new self(Status::Failed, $message, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function skipped(string $message, array $meta = []): self
    {
        return new self(Status::Skipped, $message, $meta);
    }
}
