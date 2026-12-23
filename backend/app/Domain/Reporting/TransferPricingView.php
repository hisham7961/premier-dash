<?php

declare(strict_types=1);

namespace App\Domain\Reporting;

use App\Domain\Intelligence\ValueType;
use Brick\Math\BigDecimal;
use Generator;

/**
 * A transfer pricing workpaper as a file: the argument first, then the transactions it is about.
 *
 * It carries only what the reader who asked for it was shown, and says so where rows were left out.
 */
final class TransferPricingView
{
    /** @var list<array{key: string, type: string}> */
    private const COLUMNS = [
        ['key' => 'part', 'type' => 'text'],
        ['key' => 'item', 'type' => 'text'],
        ['key' => 'on', 'type' => 'date'],
        ['key' => 'text', 'type' => 'text'],
        ['key' => 'amount', 'type' => ValueType::MONEY],
        ['key' => 'currency', 'type' => 'text'],
    ];

    /**
     * @param  array<string, mixed>  $paper  as the reader was shown it
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    public function build(array $paper, string $entity, string $locale): array
    {
        $say = static fn (string $key, array $with = []): string => (string) __('legal_cross_border.workpaper.'.$key, $with, $locale);

        return [
            'title' => $say('title', ['entity' => $entity]),
            'columns' => array_column(self::COLUMNS, 'key'),
            'types' => array_column(self::COLUMNS, 'type'),
            'headers' => array_map(static fn (array $column): string => $say('columns.'.$column['key']), self::COLUMNS),
            'rows' => self::rows($paper, $say, $locale === 'ar'),
            'notes' => array_values(array_filter([
                $say('states.'.$paper['state'], [
                    'version' => (string) $paper['version'], 'by' => (string) ($paper['approved_by'] ?? $paper['drafted_by']),
                    'on' => substr((string) ($paper['approved_at'] ?? $paper['drafted_at']), 0, 10),
                ]),
                $say('nothing_was_posted'),
                $paper['has_drifted'] === true ? $say('the_books_moved') : null,
                $paper['transactions_left_out'] > 0 ? $say('rows_left_out', ['count' => (string) $paper['transactions_left_out']]) : null,
            ])),
        ];
    }

    /**
     * @param  array<string, mixed>  $paper
     * @param  callable(string, array<string, string>=): string  $say
     * @return Generator<int, list<string|null>>
     */
    private static function rows(array $paper, callable $say, bool $arabic): Generator
    {
        $word = static fn (string $group, ?string $key): ?string => $key === null ? null : $say($group.'.'.$key);
        $measured = static fn (?string $value): ?string => self::measured($value, $paper['range_unit']);
        $benchmark = $paper['benchmark_document'];

        $argument = [
            'counterparty' => $paper['party']['name'] ?? $say('withheld'),
            'category' => $word('categories', $paper['category']),
            'arrangement' => ($paper['arrangement']['title_withheld'] ?? false) ? $say('withheld') : ($paper['arrangement']['title'] ?? null),
            'method' => $word('methods', $paper['method']),
            'method_reason' => $paper['method_reason'],
            'tested_party' => $word('tested', $paper['tested_party']),
            'benchmark' => implode("\n", array_filter([$paper['benchmark_source'], $benchmark === null ? null : ($arabic ? $benchmark['title_ar'] : $benchmark['title'])])),
            'range' => $paper['range_low'] === null ? null : $say('range', ['low' => $measured($paper['range_low']), 'high' => $measured($paper['range_high'])]),
            'tested_result' => $measured($paper['tested_result']),
            'conclusion' => $paper['conclusion'],
        ];

        foreach ($argument as $item => $text) {
            yield [$say('parts.argument'), $say('items.'.$item), null, $text === null || $text === '' ? $say('not_stated') : (string) $text, null, null];
        }

        foreach ($paper['rules'] as $rule) {
            yield [$say('parts.rules'), $arabic ? $rule['title_ar'] : $rule['title'], null, $rule['version_label'], null, null];
        }

        foreach ($paper['transactions'] as $one) {
            yield [
                $say('parts.transactions'), $one['name'] ?? $word('flows', $one['flow']), $one['on'],
                $one['amount'] === null ? $say('withheld') : $word('flows', $one['flow']),
                $one['amount']['amount'] ?? null, $one['currency'],
            ];
        }
    }

    /** A figure in the unit it was measured in and without the noughts its column adds: `22%`, `1.5 KWD`. */
    private static function measured(?string $value, ?string $unit): ?string
    {
        if ($value === null) {
            return null;
        }

        $plain = (string) BigDecimal::of($value)->strippedOfTrailingZeros();

        return in_array(strtolower(trim((string) $unit)), ['%', 'percent'], true) ? $plain.'%' : trim($plain.' '.$unit);
    }
}
