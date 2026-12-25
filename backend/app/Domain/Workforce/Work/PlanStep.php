<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

/** One step of a plan or a playbook: what is to come out, by which skill, by whom and after what. */
final readonly class PlanStep
{
    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array<string, mixed>  $input
     * @param  list<string>  $after  keys of the steps before it
     * @param  string|null  $role  key of a template, where nobody is chosen yet
     */
    public function __construct(
        public string $key,
        public array $title,
        public ?string $skill,
        public array $input = [],
        public array $after = [],
        public ?int $deployment = null,
        public ?string $role = null,
        public string $risk = 'routine',
        public ?string $result = null,
    ) {}
}
