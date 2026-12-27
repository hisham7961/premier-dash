<?php

declare(strict_types=1);

namespace App\Domain\Connect\Build;

/**
 * What a description or a page says of a system, before anything of it is a manifest: its servers, how one signs in,
 * and which questions only read. Everything else was counted and left behind.
 */
final class Described
{
    /** @var list<array{host: string, base: string, says: ?string, source: string}> */
    public array $hosts = [];

    /** @var list<array{auth: array<string, mixed>, says: ?string, source: string}> */
    public array $signsIn = [];

    /** @var list<Question> */
    public array $questions = [];

    /** @var array<string, int> by reason */
    public array $leftOut = [];

    /** @var array<string, string> a right by its name, and where it was read */
    public array $rights = [];

    public ?string $title = null;

    public ?string $version = null;

    /** Milliseconds between two questions, where a limit is told. @var array{ms: int, says: string, source: string}|null */
    public ?array $pace = null;

    public function without(string $why, int $times = 1): void
    {
        $this->leftOut[$why] = ($this->leftOut[$why] ?? 0) + $times;
    }
}
