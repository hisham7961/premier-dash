<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Reporting\ReportMeta;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\Figures;
use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Who;
use App\Models\WorkforceDeliverable;
use Generator;

/**
 * A result as a file. For reading it is a document: the answer first, then the figures, and every table with its own
 * columns. In a workbook each table has a sheet, and a program is given all of it line by line. One table can be asked for
 * alone. A file holds what the page holds and works nothing out. Who made it, who looked at it and that something is not
 * final, not known or assumed stands in the file as well.
 */
final readonly class ResultFile
{
    public const VIEW = 'workforce_result';

    private const COLUMNS = ['part' => 'text', 'what' => 'text', 'value' => 'text', 'currency' => 'text', 'as_of' => 'date'];

    private const FIGURES = ['what' => 'text', 'value' => 'decimal', 'currency' => 'text', 'as_of' => 'date', 'remark' => 'text'];

    private function __construct(private WorkResult $result, private string $locale) {}

    /** @return array{title: string, columns?: list<string>, types?: list<string>, headers?: list<string>, is_of_tables?: bool, rows: Generator, notes: list<string>, about: array{period: string|null}} */
    public static function build(WorkforceDeliverable $made, ?string $table, string $locale, string $format): array
    {
        $it = new self($made->result(), $locale);
        $one = $table === null ? null : self::table($it->result, $table);
        $asked = $it->result->asked;

        return [
            ...match (true) {
                $one !== null => ['title' => $it->title().' — '.$it->in($one['title']), 'columns' => array_column($one['columns'], 'key'), 'types' => self::types($one), 'headers' => $it->headings($one), 'rows' => $it->cells($one)],
                $format === 'pdf' => ['title' => $it->title(), 'is_of_tables' => true, 'rows' => $it->sections()],
                $format === 'xlsx' && $it->result->tables !== [] => ['title' => $it->title(), 'is_of_tables' => true, 'rows' => $it->sheets()],
                default => ['title' => $it->title(), 'columns' => array_keys(self::COLUMNS), 'types' => array_values(self::COLUMNS), 'headers' => array_map($it->say(...), array_keys(self::COLUMNS)), 'rows' => $it->lines(true)],
            },
            'notes' => $it->notes($made),
            // The days it is about. The day it was made on stands beside them.
            'about' => ['period' => ReportMeta::period($asked['period']['from'] ?? null, $asked['period']['to'] ?? null, $locale)],
        ];
    }

    /** @return array<string, mixed>|null the table by the key of its part and its own: `part.key` */
    public static function table(WorkResult $result, string $key): ?array
    {
        return array_find($result->tables, static fn (array $one): bool => $key === $one['part'].'.'.$one['key']);
    }

    private function title(): string
    {
        return trim((string) (($this->result->asked['title'] ?? '') ?: $this->result->asked['purpose']));
    }

    /** @return list<string> how it stands, what it was for, who made it and who settled it */
    private function notes(WorkforceDeliverable $made): array
    {
        $by = $this->named(Who::employee($made->deployment));
        $settled = $this->named(Who::person($made->settledBy) ?? Who::employee($made->settledByEmployee));
        $words = $this->result->words;

        return array_values(array_filter([
            $made->state === WorkforceDeliverable::PASSED ? null : $this->say('is_not_final'),
            $this->say('state').': '.__('workforce_work.states.'.$made->state, locale: $this->locale),
            $this->say('purpose').': '.Figures::name($this->result->asked['purpose']),
            $by === null ? null : $this->say('made_by').': '.__('workforce_board.called.employee', ['name' => Figures::name($by)], $this->locale),
            $settled === null ? null : $this->say('looked_at_by').': '.Figures::name($settled),
            $words === null ? null : $this->say('words').' ('.Figures::name($words['model']).'): '.Figures::name($words['text']),
        ]));
    }

    /** Everything but the tables on the first sheet, and each table on one of its own. @return Generator<int, BundledTable> */
    private function sheets(): Generator
    {
        yield $this->bundled('result', $this->say('result_sheet'), self::COLUMNS, $this->lines(false));

        foreach ($this->result->tables as $one) {
            yield $this->tabled($one);
        }
    }

    /** The document for reading, in the order somebody reads it. @return Generator<int, BundledTable> */
    private function sections(): Generator
    {
        $aside = static fn (array $one): bool => $one['is_an_aside'] ?? false;
        $words = fn (array $all): array => array_map(fn (array $one): string => $this->in($one['words']), array_values($all));
        $found = $this->result->findings;

        yield from $this->prose('answer', array_map($this->in(...), $this->result->answer));
        yield from $this->figures();
        yield from $this->prose('findings', $words(array_filter($found, static fn (array $one): bool => ! $aside($one))));

        foreach ($this->result->tables as $one) {
            yield $this->tabled($one);
        }

        yield from $this->prose('advice', $words($this->result->advice));
        yield from $this->prose('assumed', $words($this->result->assumptions));
        yield from $this->prose('unknown', array_unique(array_map(fn (array $one): string => (string) $this->why($one['key']), $this->result->unknown)));
        yield from $this->prose('coverage', array_unique(array_map($this->read(...), $this->result->coverage)));
        yield from $this->prose('method', $words(array_filter($found, $aside)));

        if ($this->result->sources !== []) {
            yield $this->bundled('sources', $this->say('sources'), ['what' => 'text', 'as_of' => 'date'], $this->sources());
        }
    }

    /**
     * @param  array<int, string>  $said
     * @return Generator<int, BundledTable>
     */
    private function prose(string $name, array $said): Generator
    {
        if ($said !== []) {
            yield new BundledTable($name, $this->say($name), ['said' => ['', 'text']], array_map(static fn (string $one): array => ['said' => $one], array_values($said)), class: ArtifactClass::MANAGEMENT_REPORT);
        }
    }

    /** What is not known stands without an amount and with its reason beside it. @return Generator<int, BundledTable> */
    private function figures(): Generator
    {
        $rows = array_map(fn (array $of): array => ['what' => $this->in($of['figure']->label), 'value' => $of['figure']->value ?? '—', 'currency' => self::counted($of['figure']), 'as_of' => $of['figure']->asOf, 'remark' => $this->remark($of['figure'])], $this->result->figures);

        if ($rows !== []) {
            $columns = array_filter(array_column($rows, 'remark')) === [] ? array_diff_key(self::FIGURES, ['remark' => 0]) : self::FIGURES;

            yield $this->bundled('figures', $this->say('figures'), $columns, $rows);
        }
    }

    private function remark(Figure $one): ?string
    {
        return match (true) {
            $one->unknown !== null => $this->why($one->unknown), $one->estimated => $this->say('estimate'), default => null,
        };
    }

    /** The money or the share it is in. A number of things says what it counts by its name. */
    private static function counted(Figure $one): ?string
    {
        return $one->value === null ? null : $one->currency ?? (in_array($one->unit, ['percent', 'share'], true) ? '%' : null);
    }

    /**
     * @param  array<string, string>  $columns  each with its type
     * @param  iterable<int, array<string, string|null>>  $rows
     */
    private function bundled(string $name, string $title, array $columns, iterable $rows): BundledTable
    {
        return new BundledTable($name, $title, array_combine(array_keys($columns), array_map(fn (string $key, string $type): array => [$this->say($key), $type], array_keys($columns), $columns)), $rows, class: ArtifactClass::MANAGEMENT_REPORT);
    }

    /** @param  array<string, mixed>  $one */
    private function tabled(array $one): BundledTable
    {
        return new BundledTable((string) $one['key'], $this->in($one['title']), array_combine(array_column($one['columns'], 'key'), array_map(null, $this->headings($one), self::types($one))), $this->cells($one), class: ArtifactClass::MANAGEMENT_REPORT);
    }

    /** @return list<string> */
    private static function types(array $one): array
    {
        return array_map(static fn (array $of): string => match ($of['kind'] ?? 'text') {
            'figure' => 'decimal', 'day' => 'date', default => 'text'
        }, $one['columns']);
    }

    /** @return list<string> */
    private function headings(array $one): array
    {
        return array_map(fn (array $of): string => $of['label'][$this->locale] ?? $of['label']['en'] ?? $of['key'], $one['columns']);
    }

    /** @return Generator<int, array<string, string|null>> */
    private function cells(array $one): Generator
    {
        $keys = array_column($one['columns'], 'key');
        // Where the money has a column of its own, it is not said a second time beside each amount.
        $isNamed = in_array('currency', $keys, true);

        foreach ($one['rows'] as $row) {
            yield array_combine($keys, array_map(fn (string $key): ?string => $this->cell($row[$key] ?? null, $isNamed), $keys));
        }
    }

    /** @return Generator<int, array{what: string, as_of: string|null}> */
    private function sources(): Generator
    {
        foreach ($this->result->sources as $one) {
            yield ['what' => ($this->locale === 'ar' ? $one['title_ar'] ?? null : null) ?? $one['title'] ?? $one['kind'].' '.$one['id'], 'as_of' => $one['as_of'] ?? null];
        }
    }

    /** Everything as lines of one table. @return Generator<int, array<string, string|null>> */
    private function lines(bool $withTables): Generator
    {
        $line = fn (string $part, ?string $what, ?string $value = null, ?string $currency = null, ?string $day = null): array => ['part' => $this->say($part), 'what' => $what, 'value' => $value, 'currency' => $currency, 'as_of' => $day];

        foreach ($this->result->answer as $one) {
            yield $line('answer', $this->in($one));
        }

        foreach ($this->result->figures as ['figure' => $one]) {
            /** @var Figure $one */
            yield $line('figures', $this->in($one->label).($one->estimated ? ' ('.$this->say('estimate').')' : ''), $one->value ?? $this->why($one->unknown), self::counted($one), $one->asOf);
        }

        foreach ($this->result->findings as $one) {
            yield $line('findings', $this->in($one['words']));
        }

        foreach ($withTables ? $this->result->tables : [] as $one) {
            foreach ($this->cells($one) as $cells) {
                $shown = array_filter(array_map(static fn (string $heading, ?string $cell): ?string => $cell === null ? null : $heading.': '.$cell, $this->headings($one), array_values($cells)));

                yield ['part' => $this->in($one['title']), 'what' => implode(' | ', $shown), 'value' => null, 'currency' => null, 'as_of' => null];
            }
        }

        foreach (['advice' => $this->result->advice, 'assumed' => $this->result->assumptions] as $part => $all) {
            foreach ($all as $one) {
                yield $line($part, $this->in($one['words']));
            }
        }

        foreach ($this->result->unknown as $one) {
            yield $line('unknown', $this->why($one['key']));
        }

        foreach ($this->result->coverage as $one) {
            yield $line('coverage', $this->read($one));
        }

        foreach ($this->sources() as $one) {
            yield $line('sources', $one['what'], day: $one['as_of']);
        }
    }

    private function cell(mixed $cell, bool $isNamed): ?string
    {
        return match (true) {
            $cell === null => null,
            is_bool($cell) => $this->say($cell ? 'yes' : 'no'),
            is_array($cell) => match (true) {
                isset($cell['value']) => $isNamed ? $cell['value'] : trim($cell['value'].' '.($cell['currency'] ?? '')),
                ($cell['unknown'] ?? null) !== null => $this->say('unknown'),
                default => (string) ($cell[$this->locale] ?? $cell['en'] ?? $cell['title'] ?? ''),
            },
            default => (string) $cell,
        };
    }

    private function say(string $key): string
    {
        return (string) __('workforce_work.file.'.$key, locale: $this->locale);
    }

    /** @param  array{en: string, ar: string}  $words */
    private function in(array $words): string
    {
        return $words[$this->locale] ?? $words['en'];
    }

    /** @param  array<string, mixed>|null  $who */
    private function named(?array $who): ?string
    {
        return $who === null ? null : ($this->locale === 'ar' && ($who['name_ar'] ?? '') !== '' ? $who['name_ar'] : $who['name']);
    }

    private function why(?string $key): ?string
    {
        return $key === null ? null : WhyItStands::said($key, $this->locale) ?? str_replace('_', ' ', explode(':', $key)[0]);
    }

    /** @param  array{covered: int, of: int, what?: string}  $one */
    private function read(array $one): string
    {
        $what = in_array($one['what'] ?? '', ['days', 'checks', 'readings'], true) ? $one['what'] : 'other';

        return (string) __('workforce_work.file.read_of.'.$what, ['covered' => $one['covered'], 'of' => $one['of']], $this->locale);
    }
}
