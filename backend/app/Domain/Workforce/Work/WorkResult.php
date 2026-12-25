<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Skills\Figure;
use InvalidArgumentException;

/**
 * What came out of a piece of work, whole: what was asked, a few lines of answer, and under them everything the
 * lines rest on. It writes itself to an array and reads itself from one, and its digest is of what it says.
 *
 * Everything in it was given back by a skill, an engine or a record, and `part` names the step it came from. Only
 * `words` may be by a model: they stand beside the lines and never instead of them.
 */
final readonly class WorkResult
{
    /**
     * @param  array{title: string|null, purpose: string, result: string|null, form: string, plan: int, method: array{key: string, version: int, name: string, name_ar: string}|null, period: array<string, string>|null, companies: list<int>, input: array<string, mixed>}  $asked
     * @param  list<array{en: string, ar: string}>  $answer
     * @param  list<array{key: string, title: array{en: string, ar: string}, skill: string|null, skill_version: int|null, state: string, why: string|null}>  $parts  every step that was to give something, also those that gave nothing
     * @param  list<array{part: string, figure: Figure}>  $figures
     * @param  list<array<string, mixed>>  $tables  `part, key, title{en,ar}, columns[], rows[]`
     * @param  list<array<string, mixed>>  $findings  `part, key, words{en,ar}, severity, rests_on[]`
     * @param  list<array{part: string, kind: string, id: int|string, title: string|null, as_of: string|null}>  $sources
     * @param  list<array{part: string, covered: int, of: int, what: string}>  $coverage
     * @param  list<array{part: string, key: string}>  $unknown  what is not known, by reason
     * @param  list<array{words: array{en: string, ar: string}, from: array{kind: string, id: int|string|null}}>  $assumptions
     * @param  list<array{part: string, skill: string, words: array{en: string, ar: string}, points_to: array{kind: string, key: string}}>  $advice  what an engine advises, with the table or finding it stands in
     * @param  list<array{part: string, kind: string, id: int}>  $made  records it left behind
     * @param  list<string>  $restsOn  permissions its reader has to hold
     * @param  array{text: string, language: string, model: string, provider: string, at: string}|null  $words
     */
    public function __construct(
        public array $asked,
        public array $answer,
        public array $parts = [],
        public array $figures = [],
        public array $tables = [],
        public array $findings = [],
        public array $sources = [],
        public array $coverage = [],
        public array $unknown = [],
        public array $assumptions = [],
        public array $advice = [],
        public array $made = [],
        public array $restsOn = [],
        public ?array $words = null,
    ) {
        if (array_diff(['purpose', 'form', 'plan'], array_keys($asked)) !== []) {
            throw new InvalidArgumentException('A result says what was asked for.');
        }
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'asked' => $this->asked, 'answer' => $this->answer, 'parts' => $this->parts,
            'figures' => array_map(static fn (array $one): array => ['part' => $one['part']] + $one['figure']->toArray(), $this->figures),
            'tables' => $this->tables, 'findings' => $this->findings, 'sources' => $this->sources, 'coverage' => $this->coverage, 'unknown' => $this->unknown, 'assumptions' => $this->assumptions,
            'advice' => $this->advice, 'made' => $this->made, 'rests_on' => $this->restsOn, 'words' => $this->words,
        ];
    }

    /** @param  array<string, mixed>  $kept */
    public static function read(array $kept): self
    {
        return new self(
            $kept['asked'], $kept['answer'] ?? [], $kept['parts'] ?? [],
            array_map(static fn (array $one): array => ['part' => (string) $one['part'], 'figure' => ResultOfASkill::figure($one)], $kept['figures'] ?? []),
            $kept['tables'] ?? [], $kept['findings'] ?? [], $kept['sources'] ?? [], $kept['coverage'] ?? [], $kept['unknown'] ?? [], $kept['assumptions'] ?? [], $kept['advice'] ?? [], $kept['made'] ?? [], $kept['rests_on'] ?? [], $kept['words'] ?? null,
        );
    }

    /** The same for the same content, whatever the order its keys were kept in. */
    public function digest(): string
    {
        return self::digestOf($this->toArray());
    }

    /** @param  array<int|string, mixed>  $what */
    public static function digestOf(array $what): string
    {
        return hash('sha256', (string) json_encode(self::inOrder($what), JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }

    /** Whether anything came out at all. A result without it completes nothing. */
    public function saysSomething(): bool
    {
        return $this->answer !== [] && ($this->figures !== [] || $this->tables !== [] || $this->findings !== [] || $this->made !== [] || $this->sources !== []);
    }

    private static function inOrder(array $of): array
    {
        array_is_list($of) || ksort($of);

        return array_map(static fn (mixed $one): mixed => match (true) {
            is_array($one) => self::inOrder($one),
            // A whole number comes back from the database without its nought behind the point.
            is_float($one) && floor($one) === $one && abs($one) < 1e15 => (int) $one,
            default => $one,
        }, $of);
    }
}
