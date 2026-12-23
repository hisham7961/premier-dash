<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\ValueType;
use App\Models\ConsolidationRun;

/**
 * A report as a file: its lines, its totals, and beneath them what it rests on and what is missing.
 *
 * It says which of the two kinds it is in its title and on its first line, because a file is read away
 * from the page that explained it. A figure that is not known leaves its cell empty with the reason
 * beside it.
 */
final readonly class RunFile
{
    /** What a guardrail calls either kind. */
    public const VIEW = 'consolidation';

    private const COLUMNS = [
        'section' => 'text', 'code' => 'text', 'line' => 'text',
        'companies' => ValueType::MONEY, 'eliminations' => ValueType::MONEY, 'adjustments' => ValueType::MONEY, 'total' => ValueType::MONEY,
        'currency' => 'text', 'note' => 'text',
    ];

    private const AMOUNTS = ['companies' => 'companies', 'eliminations' => 'eliminations', 'adjustments' => 'adjustments', 'total' => 'amount'];

    public function __construct(private GroupReportView $view) {}

    /** @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: \Generator, notes: list<string>} */
    public function build(ConsolidationRun $run, string $locale): array
    {
        $said = $this->view->whole($run);

        return [
            'title' => (string) __('consolidation.export.title_'.$run->kind, ['group' => $run->group->name($locale)], $locale),
            'columns' => array_keys(self::COLUMNS),
            'types' => array_values(self::COLUMNS),
            'headers' => array_map(static fn (string $column): string => (string) __('consolidation.export.columns.'.$column, [], $locale), array_keys(self::COLUMNS)),
            'rows' => self::rows($said, $locale),
            'notes' => self::notes($said, $locale),
        ];
    }

    /** @param  array<string, mixed>  $said  as the page has it, so the two cannot disagree */
    private static function rows(array $said, string $locale): \Generator
    {
        foreach ($said['lines'] as $line) {
            yield self::row($line['section'][$locale], $line['code'], $locale === 'ar' ? $line['label_ar'] : $line['label'], $line, $said['currency'], $locale);
        }

        foreach ($said['totals'] ?? [] as $total) {
            yield self::row(null, null, (string) __('consolidation.export.total_of', ['what' => $total['what'][$locale]], $locale), ['amount' => $total['all']] + $total, $said['currency'], $locale);
        }

        // What others own is a line already. What is left of each total is the group's.
        foreach ($said['owners'] ?? [] as $what => $owners) {
            yield self::row(null, null, (string) __('consolidation.export.of_the_group.'.$what, [], $locale), ['amount' => $owners['group']], $said['currency'], $locale);
        }
    }

    /**
     * @param  array<string, mixed>  $of
     * @return list<string|null>
     */
    private static function row(?string $section, ?string $code, string $name, array $of, ?string $currency, string $locale): array
    {
        $figures = array_map(static fn (string $column): ?Metric => $of[$column] ?? null, self::AMOUNTS);
        $why = array_map(static fn (?Metric $one): ?string => $one === null ? null : $one->jsonSerialize()['detail'.($locale === 'ar' ? '_ar' : '')] ?? null, $figures);

        return [
            $section, $code, $name,
            ...array_values(array_map(static fn (?Metric $one): ?string => $one?->jsonSerialize()['value'], $figures)),
            $currency,
            implode(' ', array_unique(array_filter($why))) ?: null,
        ];
    }

    /**
     * @param  array<string, mixed>  $said
     * @return list<string>
     */
    private static function notes(array $said, string $locale): array
    {
        $in = static fn (string $key, array $with = []): string => (string) __('consolidation.export.'.$key, $with, $locale);
        $version = static fn (string $what): string => (string) ($said['rests_on'][$what]['version'] ?? $in('none'));
        $reasons = $said['coverage']['notes'] ?? [];

        foreach ($said['companies'] as $company) {
            $reasons = [...$reasons, ...$company['left_out'] === null ? [] : [$company['left_out']], ...$company['reasons']];
        }

        return array_values(array_unique([
            $in('what_'.$said['kind']['code']),
            $in($said['is_complete'] ? 'complete' : 'incomplete'),
            ...array_column($reasons, $locale),
            $in($said['is_reconciled'] ? 'reconciled' : 'not_reconciled'),
            $in('versions', ['structure' => $version('structure'), 'policy' => $version('policy'), 'chart' => $version('chart')]),
            $in('rounded', ['currency' => (string) $said['currency']]),
        ]));
    }
}
