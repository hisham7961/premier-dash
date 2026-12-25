<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Plans;

/** What was read out of a request: which way of working, with what, where each part comes from, and what is still to be asked. */
final readonly class Understood
{
    /**
     * @param  list<string>  $methods  kinds of work, where no playbook fits but single pieces do
     * @param  array<string, mixed>  $inputs  `subject`, `country`, `countries`, `document`, `companies`
     * @param  array<string, string>  $from  where each input and the `period` come from: `said`, `profile`, `answer`, `usual` or `model`
     * @param  list<array<string, mixed>>  $questions
     * @param  list<string>  $problems
     * @param  list<string>  $outside  acts outside the house it asked for, by the key of `Acts::NEVER`
     * @param  array<string, string>|null  $period
     */
    public function __construct(
        public string $language,
        public ?string $playbook = null,
        public array $methods = [],
        public array $inputs = [],
        public array $from = [],
        public array $questions = [],
        public array $problems = [],
        public array $outside = [],
        public ?array $period = null,
        public string $priority = 'normal',
        public ?string $dueOn = null,
        public ?string $model = null,
    ) {}
}
