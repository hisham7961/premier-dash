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
     * @param  list<array{key: string, words: array{en: string, ar: string}, type?: string, choices?: list<array{value: int|string, label: array{en: string, ar: string}}>|null}>  $questions
     * @param  list<string>  $problems  by key
     * @param  string  $by  `playbook`, `rules`, `model` or `person`
     * @param  array{purpose?: array{en: string, ar: string}, playbook?: string|null, version?: int|null, inputs?: array<string, mixed>, from?: array<string, string>, model?: string|null, decides?: string, kind?: string|null, period?: array<string, string>|null, days?: array{from: string, to: string}|null, request?: string, title?: string}  $understood  what was read out of the request, and where each part comes from: `said`, `profile`, `answer` or `usual`
     * @param  list<array{step: string, role: string|null, needed: bool, why: string, instead: list<int>}>  $missing  steps nobody has
     * @param  array{state: string, amount?: string|null, currency?: string|null, why?: string|null}  $cost  `nothing`, `expected` or `unknown`
     * @param  list<string>  $willNot  what it will not do, by key
     * @param  array<string, int>  $limits
     */
    public function __construct(
        public array $steps,
        public array $questions = [],
        public array $problems = [],
        public string $by = 'rules',
        public array $understood = [],
        public array $missing = [],
        public array $cost = ['state' => 'unknown'],
        public array $willNot = [],
        public array $limits = [],
        public ?int $chief = null,
    ) {}

    /** Whether somebody can be asked for a yes to it. */
    public function canBegin(): bool
    {
        return $this->steps !== [] && $this->questions === [] && $this->problems === [];
    }

    /** @param  array<string, mixed>  $but */
    public function with(array $but): self
    {
        return new self(...$but + get_object_vars($this));
    }

    public function step(string $key): ?PlanStep
    {
        return array_find($this->steps, static fn (PlanStep $one): bool => $one->key === $key);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return ['steps' => array_map(static fn (PlanStep $one): array => $one->toArray(), $this->steps)] + array_diff_key(get_object_vars($this), ['by' => 1]);
    }

    /** @param  array<string, mixed>  $kept */
    public static function read(array $kept, string $by): self
    {
        return new self(...['steps' => array_map(PlanStep::read(...), $kept['steps'] ?? []), 'by' => $by] + array_intersect_key($kept, get_class_vars(self::class)));
    }

    public function digest(): string
    {
        return hash('sha256', (string) json_encode($this->toArray(), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }
}
