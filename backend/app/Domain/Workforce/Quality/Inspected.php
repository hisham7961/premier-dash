<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use Carbon\CarbonImmutable;

/** A result as the checks read it: its parts, what was asked for, and what the office and its readers are. Nothing is looked up from here. */
final readonly class Inspected
{
    /**
     * @param  list<Piece>  $pieces
     * @param  array<string, mixed>  $expects  keys of `OrderDraft::EXPECTS`
     * @param  list<int>  $companies  sets of books of the office
     * @param  list<int>  $entities  companies of the office
     * @param  list<string>  $currencies  those the books are kept in
     * @param  list<string>  $readersLack  permissions the result rests on and one of its readers does not hold
     * @param  list<string>  $strangers  names of companies that are not of this office
     * @param  array{text: string, language: string}|null  $words  what a model wrote beside the lines
     */
    public function __construct(
        public array $pieces,
        public array $expects,
        public CarbonImmutable $today,
        public Rule $rule,
        public string $about = 'general',
        public array $companies = [],
        public array $entities = [],
        public array $currencies = [],
        public array $readersLack = [],
        public array $strangers = [],
        public ?array $words = null,
        /** @var list<array{en: string, ar: string}> */
        public array $answer = [],
        /** How many other results give one of its figures otherwise. */
        public int $contradictedBy = 0,
        public bool $isIntact = true,
    ) {}

    /** @return list<Figure> */
    public function figures(): array
    {
        return array_merge([], ...array_map(static fn (Piece $one): array => $one->result->figures, $this->pieces));
    }

    /** What a model wrote. */
    public function worded(): string
    {
        return trim((string) ($this->words['text'] ?? ''));
    }

    /** Everything in it that is text, whoever wrote it. */
    public function text(): string
    {
        $out = [$this->worded(), ...array_merge([], ...array_map(array_values(...), $this->answer))];

        foreach ($this->pieces as $piece) {
            foreach ($piece->result->findings as $finding) {
                $out[] = implode("\n", array_filter([$finding['words']['en'] ?? null, $finding['words']['ar'] ?? null]));
            }

            foreach ($piece->result->tables as $table) {
                array_walk_recursive($table['rows'], static function (mixed $cell) use (&$out): void {
                    is_string($cell) && ! is_numeric($cell) && $out[] = $cell;
                });
            }
        }

        return trim(implode("\n", array_filter($out)));
    }

    public function isEmpty(): bool
    {
        return ! array_any($this->pieces, static fn (Piece $one): bool => $one->result->state === SkillResult::DONE || $one->result->state === SkillResult::NOTHING_FOUND);
    }
}
