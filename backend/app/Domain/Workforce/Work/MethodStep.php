<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

/** One skill in a method, with what is fixed about it there. */
final readonly class MethodStep
{
    /**
     * @param  array<string, mixed>  $with  input that belongs to the method and is asked of nobody
     * @param  bool  $mayBeMissing  whether the rest is told without it, saying so
     * @param  array{en: string, ar: string}|null  $advises  what its tables advise, where that is what the skill works out
     */
    public function __construct(public string $key, public string $skill, public array $with = [], public bool $mayBeMissing = false, public ?array $advises = null) {}
}
