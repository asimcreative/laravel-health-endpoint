<?php

declare(strict_types=1);

namespace AsimCreative\HealthEndpoint;

use AsimCreative\HealthEndpoint\Contracts\HealthCheck;
use Closure;
use DateTimeImmutable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Throwable;

/**
 * Registry and runner for health checks.
 *
 * A check can be registered as:
 *  - a HealthCheck instance,
 *  - a class name resolved from the container,
 *  - an array with a "class" key; the other keys are passed to the
 *    constructor as named arguments (snake_case keys are camelized),
 *  - a closure returning a CheckResult or a bool.
 */
final class HealthChecker
{
    public const ALL = 'all';

    /**
     * @var array<string, HealthCheck|Closure|string|array<string, mixed>>
     */
    private array $definitions = [];

    /**
     * @var array<string, list<string>>
     */
    private array $groups = [];

    public function __construct(
        private readonly Container $container,
        private readonly bool $exposeExceptionMessages = false,
    ) {
    }

    /**
     * @param  HealthCheck|Closure|class-string<HealthCheck>|array<string, mixed>  $check
     */
    public function register(string $name, HealthCheck|Closure|string|array $check): self
    {
        if ($name === '' || $name === self::ALL) {
            throw new InvalidArgumentException("[{$name}] cannot be used as a check name.");
        }

        $this->definitions[$name] = $check;

        return $this;
    }

    public function forget(string $name): self
    {
        unset($this->definitions[$name]);

        return $this;
    }

    public function has(string $name): bool
    {
        return array_key_exists($name, $this->definitions);
    }

    /**
     * @return list<string>
     */
    public function names(): array
    {
        return array_keys($this->definitions);
    }

    /**
     * Define a named group of checks, for example "ready" or "live".
     *
     * @param  list<string>  $checks
     */
    public function group(string $group, array $checks): self
    {
        if ($group === self::ALL) {
            throw new InvalidArgumentException('The [all] group is reserved and always contains every check.');
        }

        $this->groups[$group] = array_values($checks);

        return $this;
    }

    public function hasGroup(string $group): bool
    {
        return $group === self::ALL || array_key_exists($group, $this->groups);
    }

    /**
     * @return list<string>
     */
    public function checksInGroup(string $group): array
    {
        if ($group === self::ALL) {
            return $this->names();
        }

        if (! array_key_exists($group, $this->groups)) {
            throw new InvalidArgumentException("Health check group [{$group}] is not defined.");
        }

        return $this->groups[$group];
    }

    public function run(string $group = self::ALL): Report
    {
        $started = hrtime(true);
        $outcomes = [];

        foreach ($this->checksInGroup($group) as $name) {
            $outcomes[$name] = $this->runCheck($name);
        }

        return new Report($group, $outcomes, self::elapsedMs($started), new DateTimeImmutable());
    }

    public function runCheck(string $name): CheckOutcome
    {
        $started = hrtime(true);

        if (! $this->has($name)) {
            return CheckOutcome::fromResult($name, CheckResult::failed("Check [{$name}] is not registered."), 0.0);
        }

        try {
            $result = $this->execute($this->definitions[$name]);
        } catch (Throwable $e) {
            $result = CheckResult::failed($this->describeException($e));
        }

        return CheckOutcome::fromResult($name, $result, self::elapsedMs($started));
    }

    /**
     * @param  HealthCheck|Closure|string|array<string, mixed>  $definition
     */
    private function execute(HealthCheck|Closure|string|array $definition): CheckResult
    {
        if ($definition instanceof Closure) {
            $result = $this->container->call($definition);

            if (is_bool($result)) {
                return $result ? CheckResult::ok() : CheckResult::failed('Check returned false.');
            }

            if (! $result instanceof CheckResult) {
                throw new InvalidArgumentException('A closure check must return a CheckResult or a bool.');
            }

            return $result;
        }

        return $this->resolve($definition)->run();
    }

    /**
     * @param  HealthCheck|string|array<string, mixed>  $definition
     */
    private function resolve(HealthCheck|string|array $definition): HealthCheck
    {
        if ($definition instanceof HealthCheck) {
            return $definition;
        }

        $parameters = [];

        if (is_array($definition)) {
            $class = $definition['class'] ?? null;
            unset($definition['class'], $definition['enabled']);

            foreach ($definition as $key => $value) {
                $parameters[Str::camel((string) $key)] = $value;
            }

            $definition = $class;
        }

        if (! is_string($definition) || $definition === '') {
            throw new InvalidArgumentException('A check definition must name a class.');
        }

        $check = $this->container->make($definition, $parameters);

        if (! $check instanceof HealthCheck) {
            throw new InvalidArgumentException(sprintf(
                '[%s] must implement %s.',
                $definition,
                HealthCheck::class,
            ));
        }

        return $check;
    }

    private function describeException(Throwable $e): string
    {
        if ($this->exposeExceptionMessages) {
            return sprintf('%s: %s', $e::class, $e->getMessage());
        }

        return sprintf('Check threw %s.', class_basename($e));
    }

    private static function elapsedMs(int|float $started): float
    {
        return round((hrtime(true) - $started) / 1_000_000, 2);
    }
}
