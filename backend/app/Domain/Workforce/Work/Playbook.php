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
     * @param  array{en: string, ar: string}  $result  what comes out of it
     * @param  list<PlanStep>  $steps
     * @param  list<string>  $fits  activity profiles; none named fits all
     * @param  list<string>  $words  how somebody asks for it, in both languages, as the beginning of a word
     * @param  array<string, bool>  $takes  what it has to be told, and whether it cannot do without: `subject`, `country`, `countries`, `document`
     * @param  string  $decides  who has the last word on the result: `none`, a `person`, the `strategic` board or `legal` approval
     * @param  string|null  $kind  the kind of decision, as the strategic board names it
     * @param  string|null  $period  the days it looks at where nobody names others
     */
    public function __construct(
        public string $key,
        public int $version,
        public array $names,
        public array $purpose,
        public array $input,
        public array $steps,
        public array $result,
        public array $fits = [],
        public array $words = [],
        public array $takes = [],
        public string $decides = 'none',
        public ?string $kind = null,
        public ?string $period = null,
    ) {}
}
