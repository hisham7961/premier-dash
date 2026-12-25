<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

/** How one kind of work is done: its skills in their order, and the shape of what comes out. */
final readonly class Method
{
    /**
     * @param  array{en: string, ar: string}  $names
     * @param  array{en: string, ar: string}  $purpose
     * @param  list<MethodStep>  $steps
     * @param  string  $form  of `OrderDraft::FORMS`
     * @param  list<string>  $roles  templates it is the usual work of
     * @param  list<string>  $offers  fields that may be said and need not be
     * @param  list<string>  $words  how somebody says it
     * @param  string  $risk  the least it is taken for, whoever asks for it and however little they call it
     * @param  string  $decides  who has the last word on what comes of it, by the keys of `Playbook::$decides`
     */
    public function __construct(
        public string $key,
        public int $version,
        public array $names,
        public array $purpose,
        public array $steps,
        public string $form,
        public array $roles = [],
        public array $offers = [],
        public array $words = [],
        public string $risk = 'routine',
        public string $decides = 'none',
    ) {}

    /** @return list<string> without which it cannot be done */
    public function needs(): array
    {
        return array_values(array_unique(array_map(static fn (MethodStep $one): string => $one->skill, array_filter($this->steps, static fn (MethodStep $one): bool => ! $one->mayBeMissing))));
    }

    /**
     * Whether an employee with these skills can do it.
     *
     * @param  list<string>  $skills
     */
    public function isFor(array $skills): bool
    {
        return array_diff($this->needs(), $skills) === [];
    }
}
