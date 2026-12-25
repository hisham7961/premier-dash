<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

/** A way of doing a kind of work that was written down and tested: its steps, what it takes in and what comes out. */
final readonly class Playbook
{
    /**
     * @param  array{en: string, ar: string}  $names
     * @param  array{en: string, ar: string}  $purpose
     * @param  array<string, mixed>  $input  JSON schema
     * @param  list<PlanStep>  $steps
     * @param  list<string>  $fits  activity profiles; none named fits all
     */
    public function __construct(
        public string $key,
        public int $version,
        public array $names,
        public array $purpose,
        public array $input,
        public array $steps,
        public string $result,
        public array $fits = [],
    ) {}
}
