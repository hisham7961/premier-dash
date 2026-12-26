<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

/**
 * What a skill gathers while it runs, and the result it comes to. It takes figures as an engine worked them out and
 * never works one out: a figure that is missing keeps its reason.
 */
final class Reading
{
    /** Rows of one table. What is left out is said. */
    public const MOST_ROWS = 200;

    private const MOST_SOURCES = 1000;

    private const GRAVEST = [SkillResult::FAILED, SkillResult::REFUSED, SkillResult::NEEDS_INPUT, SkillResult::NOTHING_FOUND];

    /** @var array<string, Figure> */
    private array $figures = [];

    /** @var list<array<string, mixed>> */
    private array $tables = [];

    /** @var list<array<string, mixed>> */
    private array $findings = [];

    /** How many of the findings are no result by themselves. */
    private int $asides = 0;

    /** @var array<string, array{kind: string, id: int|string, title: string|null, as_of: string|null}> */
    private array $sources = [];

    /** @var array<string, true> */
    private array $unknown = [];

    /** @var array<string, true> */
    private array $restsOn = [];

    /** @var list<array{kind: string, id: int}> */
    private array $made = [];

    /** @var array{covered: int, of: int, what: string}|null */
    private ?array $coverage = null;

    /** @var list<array{0: string, 1: string}> why a reading of a part gave nothing */
    private array $refused = [];

    /** @param  string  $language  the one the work was asked in, and names are written in */
    public function __construct(public readonly string $language) {}

    /**
     * Words in a cell, in both languages where they differ: a table is read in the language of whoever opens it.
     *
     * @return string|array{en: string, ar: string}
     */
    public static function said(string $en, ?string $ar): string|array
    {
        return $ar === null || $ar === '' || $ar === $en ? $en : ['en' => $en, 'ar' => $ar];
    }

    /** @param  array<string, mixed>  $cell */
    public static function isSaid(array $cell): bool
    {
        // The database keeps the two in an order of its own.
        return count($cell) === 2 && isset($cell['en'], $cell['ar']);
    }

    public function figure(Figure $figure): void
    {
        $this->figures[$figure->key] ??= $figure;

        if ($figure->unknown !== null) {
            $this->unknown($figure->unknown);
        }
    }

    /**
     * A figure as an engine shows it: a state, an amount with its currency, or a reason.
     *
     * @param  array{en: string, ar: string}  $label
     * @param  array<string, mixed>|string|int|null  $shown
     */
    public function metric(string $key, array $label, array|string|int|null $shown, Part $part, string $source, ?string $asOf, ?string $basis = null, ?string $unit = null): void
    {
        $cell = self::cell($shown, $unit);
        $ends = isset($cell['low'], $cell['high']) ? ['low' => $cell['low'], 'high' => $cell['high']] : ['' => $cell['value']];

        foreach ($ends as $end => $value) {
            $this->figure(new Figure(
                $part->key($end === '' ? $key : $key.'.'.$end),
                $part->label($end === '' ? $label : Words::both('ends.'.$end, ['what' => $label['en'], 'what_ar' => $label['ar']])),
                $value, $cell['unit'], $value === null ? null : $cell['currency'], $basis, $asOf, $source.':'.$part->mark(),
                $value === null ? ($cell['unknown'] ?? 'data_not_available') : null, $cell['estimated'],
            ));
        }
    }

    /**
     * An amount in a row of a table.
     *
     * @param  array<string, mixed>|string|int|null  $shown
     * @return array{value: string|null, currency: string|null, unit: string|null, unknown: string|null, estimated: bool, low?: string, high?: string}
     */
    public static function cell(array|string|int|null $shown, ?string $unit = null): array
    {
        if (! is_array($shown)) {
            $value = $shown === null || ! is_numeric($shown) ? null : (string) $shown;

            return ['value' => $value, 'currency' => null, 'unit' => $unit, 'unknown' => $value === null ? 'data_not_available' : null, 'estimated' => false];
        }

        $value = isset($shown['value']) && is_numeric($shown['value']) ? (string) $shown['value'] : null;
        $state = $shown['state'] ?? 'ok';
        $ends = $state === 'range' && is_numeric($shown['low'] ?? null) && is_numeric($shown['high'] ?? null) ? ['low' => (string) $shown['low'], 'high' => (string) $shown['high']] : [];

        return [
            'value' => $value, 'currency' => $value === null && $ends === [] ? null : ($shown['currency'] ?? null),
            'unit' => isset($shown['currency']) ? 'money' : ($shown['meta']['units'][0] ?? $unit),
            'unknown' => $value === null && $ends === [] ? (string) ($shown['reason'] ?? 'data_not_available') : null,
            'estimated' => $state === 'estimated' || $state === 'range',
        ] + $ends;
    }

    /**
     * @param  list<array<string, mixed>>  $columns  each with `key`, `label` in both languages and `kind`: `text`, `figure`, `day` or `link`
     * @param  list<array<string, mixed>>  $rows
     * @param  array{en: string, ar: string}|null  $title  what it is called, where whoever made it named it
     * @param  string|null  $source  the engine that worked its rows out, as a figure names its own
     */
    public function table(string $key, Part $part, array $columns, array $rows, ?string $called = null, ?array $title = null, ?string $source = null): void
    {
        if ($rows === []) {
            return;
        }

        if (count($rows) > self::MOST_ROWS) {
            $this->unknown('more_than_shown');
        }

        foreach ($rows as $row) {
            foreach ($row as $cell) {
                if (is_array($cell) && ($cell['unknown'] ?? null) !== null) {
                    $this->unknown($cell['unknown']);
                }
            }
        }

        $this->tables[] = [
            'key' => $part->key($key), 'title' => $part->label($title ?? Words::called($called ?? $key)), 'columns' => $columns, 'rows' => array_slice($rows, 0, self::MOST_ROWS), 'language' => $this->language,
        ] + ($source === null ? [] : ['source' => $source.':'.$part->mark()]);
    }

    /**
     * @param  array{en: string, ar: string}  $words
     * @param  list<string>  $restsOn
     */
    public function finding(string $key, array $words, ?string $severity, Part $part, array $restsOn = []): void
    {
        $this->findings[] = ['key' => $part->key($key), 'words' => $part->said($words), 'severity' => $severity, 'rests_on' => $restsOn];
    }

    /**
     * A word on the way to a result: how it was worked out, what to mind. It is no result by itself.
     *
     * @param  array{en: string, ar: string}  $words
     */
    public function aside(string $key, array $words, ?string $severity, Part $part): void
    {
        $this->findings[] = ['key' => $part->key($key), 'words' => $part->said($words), 'severity' => $severity, 'rests_on' => [], 'is_an_aside' => true];
        $this->asides++;
    }

    public function source(string $kind, int|string $id, ?string $title, ?string $asOf = null): void
    {
        if (count($this->sources) < self::MOST_SOURCES) {
            $this->sources[$kind.':'.$id] ??= ['kind' => $kind, 'id' => $id, 'title' => $title, 'as_of' => $asOf];
        }
    }

    /** @param  string  $why  a reason, by key */
    public function unknown(string $why): void
    {
        // A reason is a key that has a sentence. What a tool says in one language only is none.
        $this->unknown[preg_match('/^[A-Za-z][A-Za-z0-9_:.@|-]*$/D', $why) === 1 ? $why : 'data_not_available'] = true;
    }

    /** @param  iterable<string>  $permissions */
    public function restsOn(iterable $permissions): void
    {
        foreach ($permissions as $one) {
            $this->restsOn[$one] = true;
        }
    }

    public function made(string $kind, int $id): void
    {
        $this->made[] = ['kind' => $kind, 'id' => $id];
    }

    /** One reading of a part gave nothing: refused, without its data, or gone wrong. */
    public function without(string $state, string $why): void
    {
        $this->refused[] = [$state, $why];
    }

    /** Books that were not read to the last of these days, and how many of them were. */
    public function reachedOnly(ReadSoFar $far): void
    {
        if ($far->why !== null) {
            $this->unknown($far->why);
            $far->days === null || $this->covered(...[...$far->days, 'days']);
        }
    }

    /** How much of what was to be read was read. The narrower of two is kept. */
    public function covered(int $covered, int $of, string $what): void
    {
        if ($of > 0 && ($this->coverage === null || $covered * $this->coverage['of'] < $this->coverage['covered'] * $of)) {
            $this->coverage = ['covered' => $covered, 'of' => $of, 'what' => $what];
        }
    }

    /** @param  int  $parts  how many readings there were to be, over every part and way */
    public function result(int $parts): SkillResult
    {
        if ($this->refused !== []) {
            if (count($this->refused) >= $parts && $this->isEmpty()) {
                // The gravest first: a failure is not covered up by a part that merely had nothing.
                $all = $this->refused;
                usort($all, static fn (array $a, array $b): int => array_search($a[0], self::GRAVEST, true) <=> array_search($b[0], self::GRAVEST, true));

                return new SkillResult($all[0][0], $all[0][1], array_values($this->figures), findings: $this->findings, unknown: array_values(array_unique([...array_column($all, 1), ...array_keys($this->unknown)])), restsOn: array_keys($this->restsOn));
            }

            foreach ($this->refused as [, $why]) {
                $this->unknown($why);
            }

            $this->covered(max(0, $parts - count($this->refused)), $parts, 'readings');
        }

        $isEmpty = $this->isEmpty();

        return new SkillResult(
            $isEmpty ? SkillResult::NOTHING_FOUND : SkillResult::DONE, $isEmpty ? 'nothing_there' : null,
            array_values($this->figures), $this->tables, $this->findings, array_values($this->sources), $this->coverage,
            array_keys($this->unknown), array_keys($this->restsOn), $this->made,
        );
    }

    /** A figure without an amount says why it has none, and is no result. */
    private function isEmpty(): bool
    {
        return array_all($this->figures, static fn (Figure $one): bool => $one->value === null) && $this->tables === [] && count($this->findings) === $this->asides && $this->made === [];
    }
}
