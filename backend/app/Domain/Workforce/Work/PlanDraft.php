<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

/**
 * A plan nobody has started. It passes the same checks whoever proposed it. Where something is missing it holds
 * questions, and where it cannot be made it says why and has no steps.
 */
final readonly class PlanDraft
{
    /**
     * @param  list<PlanStep>  $steps
     * @param  list<array{key: string, words: array{en: string, ar: string}}>  $questions
     * @param  list<string>  $problems  by key
     * @param  string  $by  `playbook`, `rules`, `model` or `person`
     */
    public function __construct(public array $steps, public array $questions = [], public array $problems = [], public string $by = 'rules') {}
}
