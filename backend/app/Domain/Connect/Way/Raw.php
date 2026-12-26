<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

/** What came over the line, judged by nobody yet. Without a body it was larger than its ceiling. */
final readonly class Raw
{
    /** @param  array<string, string>  $headers  lower case */
    public function __construct(public int $status, public array $headers, public ?string $body, public int $ms) {}

    public function header(?string $name): ?string
    {
        return $name === null ? null : ($this->headers[strtolower($name)] ?? null);
    }
}
