<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Work;

use App\Domain\Workforce\Orders\WhyItStands;
use App\Domain\Workforce\Skills\Figure;
use App\Models\WorkforceDeliverable;
use Generator;

/**
 * A result as a file: the whole of it line by line, or one of its tables with its own columns. It holds what the
 * page holds and works nothing out. That something is not final, not known or assumed stands in the file as well.
 */
final class ResultFile
{
    public const VIEW = 'workforce_result';

    private const COLUMNS = ['part' => 'text', 'what' => 'text', 'value' => 'text', 'currency' => 'text', 'as_of' => 'date'];

    /** @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>} */
    public static function build(WorkforceDeliverable $made, ?string $table, string $locale): array
    {
        $result = $made->result();
        $say = static fn (string $key): string => (string) __('workforce_work.file.'.$key, locale: $locale);
        $title = trim(($result->asked['title'] ?? '') === '' ? (string) $result->asked['purpose'] : (string) $result->asked['title']);
        $notes = array_values(array_filter([
            $made->state === WorkforceDeliverable::PASSED ? null : $say('is_not_final'), $say('state').': '.__('workforce_work.states.'.$made->state, locale: $locale), $say('purpose').': '.$result->asked['purpose'],
            $result->words === null ? null : $say('words').' ('.$result->words['model'].'): '.$result->words['text'],
        ]));
        $one = $table === null ? null : self::table($result, $table);

        if ($one !== null) {
            return self::ofATable($one, $title, $notes, $locale);
        }

        return ['title' => $title, 'columns' => array_keys(self::COLUMNS), 'types' => array_values(self::COLUMNS), 'headers' => array_map($say, array_keys(self::COLUMNS)), 'rows' => self::rows($result, $say, $locale), 'notes' => $notes];
    }

    /** @return array<string, mixed>|null the table by the key of its part and its own: `part.key` */
    public static function table(WorkResult $result, string $key): ?array
    {
        return array_find($result->tables, static fn (array $one): bool => $key === $one['part'].'.'.$one['key']);
    }

    /** @return array<string, mixed> */
    private static function ofATable(array $one, string $title, array $notes, string $locale): array
    {
        $rows = static function () use ($one, $locale): Generator {
            foreach ($one['rows'] as $row) {
                yield array_combine(array_column($one['columns'], 'key'), array_map(static fn (array $of): ?string => self::cell($row[$of['key']] ?? null, $locale), $one['columns']));
            }
        };

        return [
            'title' => $title.' — '.($one['title'][$locale] ?? $one['title']['en']), 'columns' => array_column($one['columns'], 'key'), 'types' => array_map(static fn (array $of): string => ($of['kind'] ?? 'text') === 'day' ? 'date' : 'text', $one['columns']),
            'headers' => array_map(static fn (array $of): string => $of['label'][$locale] ?? $of['label']['en'] ?? $of['key'], $one['columns']), 'rows' => $rows(), 'notes' => $notes,
        ];
    }

    /** @param  \Closure(string): string  $say */
    private static function rows(WorkResult $result, \Closure $say, string $locale): Generator
    {
        $line = static fn (string $part, ?string $what, ?string $value = null, ?string $currency = null, ?string $day = null): array => ['part' => $part, 'what' => $what, 'value' => $value, 'currency' => $currency, 'as_of' => $day === null ? null : substr($day, 0, 10)];
        $why = static fn (?string $key): ?string => $key === null ? null : (WhyItStands::said($key, $locale) ?? str_replace('_', ' ', explode(':', $key)[0]));

        foreach ($result->answer as $one) {
            yield $line($say('answer'), $one[$locale]);
        }

        foreach ($result->figures as ['figure' => $one]) {
            /** @var Figure $one */
            yield $line($say('figures'), $one->label[$locale].($one->estimated ? ' ('.$say('estimate').')' : ''), $one->value ?? $why($one->unknown), $one->value === null ? null : ($one->currency ?? $one->unit), $one->asOf);
        }

        foreach ($result->findings as $one) {
            yield $line($say('findings'), $one['words'][$locale]);
        }

        foreach ($result->tables as $one) {
            foreach ($one['rows'] as $row) {
                $cells = array_filter(array_map(static fn (array $of): ?string => ($shown = self::cell($row[$of['key']] ?? null, $locale)) === null ? null : ($of['label'][$locale] ?? $of['key']).': '.$shown, $one['columns']));
                yield $line($one['title'][$locale] ?? $one['title']['en'], implode(' | ', $cells));
            }
        }

        foreach ($result->advice as $one) {
            yield $line($say('advice'), $one['words'][$locale]);
        }

        foreach ($result->assumptions as $one) {
            yield $line($say('assumed'), $one['words'][$locale]);
        }

        foreach ($result->unknown as $one) {
            yield $line($say('unknown'), $why($one['key']));
        }

        foreach ($result->coverage as $one) {
            yield $line($say('coverage'), (string) ($one['what'] ?? ''), $one['covered'].' / '.$one['of']);
        }

        foreach ($result->sources as $one) {
            yield $line($say('sources'), $one['title'] ?? $one['kind'].' '.$one['id'], day: $one['as_of'] ?? null);
        }
    }

    private static function cell(mixed $cell, string $locale): ?string
    {
        return match (true) {
            $cell === null => null,
            is_bool($cell) => $cell ? '1' : '0',
            is_array($cell) => match (true) {
                isset($cell['value']) => trim($cell['value'].' '.($cell['currency'] ?? '')),
                ($cell['unknown'] ?? null) !== null => (string) __('workforce_work.file.unknown', locale: $locale),
                default => (string) ($cell[$locale] ?? $cell['en'] ?? $cell['title'] ?? ''),
            },
            default => (string) $cell,
        };
    }
}
