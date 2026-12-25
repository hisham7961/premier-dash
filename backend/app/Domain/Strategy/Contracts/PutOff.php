<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

/**
 * What one reader does not want to be told of before its day. It is still handed on, for whoever asks what they
 * put off, but it takes the place of nothing else that waits. A thing is back on its day, or earlier where it
 * has become graver.
 */
final readonly class PutOff
{
    /** @param  array<string, array{until: string, severity: string}>  $things  by `<kind>:<record>`, only those whose day has not come */
    public function __construct(private array $things = []) {}

    /** The day a thing is put off until, or null where it waits. */
    public function until(string $kind, int $record, string $severity): ?string
    {
        $its = $this->things[$kind.':'.$record] ?? null;

        return $its !== null && Severity::rank($severity) >= Severity::rank($its['severity']) ? $its['until'] : null;
    }

    /** So many rows hold the first `$most` that nobody put off, and one more where there is one. */
    public function reading(int $most): int
    {
        return $most + 1 + count($this->things);
    }

    /** @return list<string> `<kind>:<record>` */
    public function things(): array
    {
        return array_keys($this->things);
    }
}
