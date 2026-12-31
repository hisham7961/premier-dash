<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Files;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Views\Blocks;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Reporting\Files\BundledTable;
use App\Domain\Strategy\Said;
use App\Domain\Support\ArtifactClass;

/** Every block of an answer as a table of a file: the figures of the page, one under the other, under the title they have there. */
final readonly class ViewTables
{
    private InWords $in;

    public function __construct(private string $locale)
    {
        $this->in = new InWords($locale);
    }

    /**
     * @param  list<Block>  $blocks
     * @return list<BundledTable>
     */
    public function of(array $blocks): array
    {
        // A way on to another page is nothing to take along.
        return array_values(array_filter(array_map($this->table(...), $blocks)));
    }

    private function table(Block $block): ?BundledTable
    {
        return match (true) {
            $block instanceof Blocks\Figures => $this->made($block, $this->heads(['what', 'value', 'before', 'change', 'more']), array_map(fn (Blocks\Tile $one): array => [
                'what' => $one->title->in($this->locale), 'value' => $this->in->figure($one->value), 'before' => $this->in->figure($one->before), 'change' => $this->in->figure($one->change), 'more' => $this->in->words($one->says),
            ], $block->tiles)),
            $block instanceof Blocks\Table => $this->rows($block),
            $block instanceof Blocks\Course => $this->course($block),
            $block instanceof Blocks\Bars => $this->measured($block, $block->bars, ['value' => $block->measure, ...($block->second === null ? [] : ['beside' => $block->second])], [$block->rest]),
            $block instanceof Blocks\Shares => $this->measured($block, [...$block->parts, ['title' => $this->in->say('whole'), 'value' => $block->whole, 'share' => null]], ['value' => null, 'share' => $this->in->say('share')]),
            $block instanceof Blocks\Steps => $this->measured($block, [['title' => $block->fromTitle, 'value' => $block->from], ...$block->steps, ['title' => $block->toTitle, 'value' => $block->to]], ['value' => null]),
            $block instanceof Blocks\Funnel => $this->measured($block, $block->stages, ['value' => null, 'of_before' => $this->in->say('of_before')]),
            $block instanceof Blocks\Points => $this->measured($block, $block->points, ['across' => $block->across, 'up' => $block->up, ...($block->size === null ? [] : ['size' => $block->size])]),
            $block instanceof Blocks\Cohorts => $this->made($block, ['began' => [$this->in->say('began'), 'date'], 'number' => [$this->in->say('number'), 'number'], ...array_combine(
                array_map(static fn (int $nth): string => 'after_'.$nth, array_keys($block->after)), array_map(fn (string $after): array => [$this->in->say('after.'.$block->every, ['n' => $after]), 'number'], $block->after),
            )], array_map(fn (array $row): array => [
                'began' => $row['began'], 'number' => (string) $row['number'],
                ...array_combine(array_map(static fn (int $nth): string => 'after_'.$nth, array_keys($row['values'])), array_map($this->in->figure(...), $row['values'])),
            ], $block->rows)),
            $block instanceof Blocks\Paths => $this->paths($block),
            $block instanceof Blocks\Beside => $this->made($block, ['what' => [$this->in->say('what'), 'text'], ...array_combine(
                array_map(static fn (array $thing): string => 'of_'.$thing['key'], $block->things), array_map(fn (array $thing): array => [(string) $this->in->words($thing['title']), 'number'], $block->things),
            )], array_map(fn (array $question): array => [
                'what' => $this->in->words($question['title']),
                ...array_combine(array_map(static fn (string $key): string => 'of_'.$key, array_map(strval(...), array_keys($question['values']))), array_map($this->in->figure(...), array_values($question['values']))),
            ], $block->questions)),
            $block instanceof Blocks\Timeline => $this->made($block, $this->heads(['at', 'what', 'more', 'state', 'source'], ['at' => 'date']), array_map(fn (array $one): array => [
                'at' => strlen($one['at']) > 10 ? $this->in->moment($one['at']) : $one['at'], 'what' => $this->in->words($one['title']), 'more' => $this->in->words($one['says'] ?? null), 'state' => $this->in->tone($one['tone'] ?? null), 'source' => $this->in->words($one['source'] ?? null),
            ], $block->entries)),
            $block instanceof Blocks\Found => $this->found($block),
            $block instanceof Blocks\Sentences => $this->made($block, ['what' => ['', 'text']], array_map(fn (array $one): array => ['what' => $this->in->words($one['said'])], $block->sentences)),
            $block instanceof Blocks\Trust => $this->made($block, $this->heads(['source', 'state', 'from', 'to', 'seen', 'more'], ['from' => 'date', 'to' => 'date', 'seen' => 'date']), array_map(fn (object $one): array => [
                'source' => $one->name->in($this->locale), 'state' => $this->in->say('covered.'.$one->state), 'from' => $one->from, 'to' => $one->to, 'seen' => $this->in->moment($one->seenAt?->toIso8601String()), 'more' => $this->in->words($one->why),
            ], $block->sources)),
            default => null,
        };
    }

    /**
     * @param  list<string>  $heads
     * @param  array<string, string>  $types
     * @return array<string, array{0: string, 1: string}>
     */
    private function heads(array $heads, array $types = []): array
    {
        return array_combine($heads, array_map(fn (string $one): array => [$this->in->say($one === 'state' ? 'stands' : $one), $types[$one] ?? (in_array($one, ['value', 'before', 'change'], true) ? 'number' : 'text')], $heads));
    }

    /**
     * Things with one or more figures each.
     *
     * @param  list<array<string, mixed>>  $things
     * @param  array<string, Said|string|null>  $measures  by the field of the figure, with its heading
     * @param  list<?Said>  $notes
     */
    private function measured(Block $block, array $things, array $measures, array $notes = []): BundledTable
    {
        $said = array_map(static fn (string $field): ?string => InWords::currencyOf(...array_filter(array_column($things, $field), static fn (mixed $one): bool => $one instanceof Metric)), array_combine(array_keys($measures), array_keys($measures)));

        return $this->made($block, [
            'what' => [$this->in->say('what'), 'text'],
            ...array_combine(array_keys($measures), array_map(fn (Said|string|null $title, string $field): array => [InWords::headed($this->in->words($title) ?? $this->in->say('value'), $said[$field]), 'number'], $measures, array_keys($measures))),
        ], array_map(fn (array $one): array => ['what' => $this->in->words($one['title']), ...array_combine(array_keys($measures), array_map(
            fn (string $field): ?string => ($one[$field] ?? null) instanceof Metric ? $this->in->figure($one[$field], $said[$field]) : (isset($one[$field]) ? $one[$field].'%' : null), array_keys($measures),
        ))], $things), $notes);
    }

    private function rows(Blocks\Table $block): BundledTable
    {
        $said = [];

        foreach ($block->columns as $column) {
            $said[$column->key] = InWords::currencyOf(...array_filter([...array_map(static fn (array $row): mixed => $row['cells'][$column->key] ?? null, $block->rows), $block->sums[$column->key] ?? null], static fn (mixed $one): bool => $one instanceof Metric));
        }

        $line = fn (array $cells): array => array_combine(array_column($block->columns, 'key'), array_map(fn (Blocks\Column $one): ?string => $this->in->cell($one, $cells[$one->key] ?? null, $said[$one->key]), $block->columns));
        $rows = array_map(static fn (array $row): array => $line($row['cells']), $block->rows);

        if ($block->sums !== []) {
            $sum = $line($block->sums);
            $sum[$block->columns[0]->key] ??= $this->in->say('sum');
            $rows[] = $sum;
        }

        return $this->made($block, array_combine(array_column($block->columns, 'key'), array_map(fn (Blocks\Column $one): array => [InWords::headed($one->title->in($this->locale), $said[$one->key]), match ($one->type) {
            Blocks\Column::FIGURE => 'number',
            Blocks\Column::DAY, Blocks\Column::MOMENT => 'date',
            default => 'text',
        }], $block->columns)), $rows, [], $block->all !== null && $block->all > count($block->rows) ? [$this->in->say('rows_cut', ['count' => count($block->rows), 'all' => $block->all, 'block' => $block->title])] : []);
    }

    private function course(Blocks\Course $block): BundledTable
    {
        $said = InWords::currencyOf(...array_merge(...array_column($block->lines, 'values')));
        $heads = ['from' => [$this->in->say('from'), 'date']];

        foreach ($block->lines as $one) {
            $heads['line_'.$one['key']] = [InWords::headed($one['title']->in($this->locale), $said), 'number'];
        }

        if ($block->band !== null) {
            $heads += ['low' => [InWords::headed($this->in->say('expected_low'), $said), 'number'], 'high' => [InWords::headed($this->in->say('expected_high'), $said), 'number']];
        }

        return $this->made($block, $heads, array_map(fn (int $nth, string $step): array => [
            'from' => $step, 'low' => $block->band[$nth]['low'] ?? null, 'high' => $block->band[$nth]['high'] ?? null,
            ...array_combine(array_map(static fn (array $one): string => 'line_'.$one['key'], $block->lines), array_map(fn (array $one): ?string => $this->in->figure($one['values'][$nth] ?? null, $said), $block->lines)),
        ], array_keys($block->steps), $block->steps), [], array_map(fn (array $mark): string => $mark['day'].': '.$mark['said']->in($this->locale), $block->marks));
    }

    private function paths(Blocks\Paths $block): BundledTable
    {
        $names = array_column($block->activities, 'title', 'key');

        return $this->made($block, $this->heads(['from_step', 'to_step', 'number', 'waits', 'is_planned'], ['number' => 'number']), array_map(fn (array $way): array => [
            'from_step' => $this->in->words($names[$way['from']] ?? $way['from']), 'to_step' => $this->in->words($names[$way['to']] ?? $way['to']), 'number' => (string) $way['number'], 'waits' => $this->in->figure($way['waits'] ?? null),
            'is_planned' => $this->in->say(match ($way['is_planned'] ?? null) {
                true => 'as_planned',
                false => 'not_planned',
                null => 'nobody_said',
            }),
        ], $block->ways), [], array_map(fn (array $one): string => $this->in->words($one['title']).': '.$one['number'].(($one['takes'] ?? null) instanceof Metric ? ', '.$this->in->figure($one['takes']) : ''), $block->activities));
    }

    private function found(Blocks\Found $block): BundledTable
    {
        return $this->made($block, $this->heads(['what', 'severity', 'state', 'since', 'value'], ['since' => 'date']), array_map(fn (array $one): array => [
            'what' => $this->in->words($one['title']), 'severity' => $this->in->say('severities.'.$one['severity']), 'state' => Said::of('strategy_guard.states.'.$one['state'])->in($this->locale), 'since' => substr($one['since'], 0, 10),
            'value' => $one['value'] instanceof Metric ? $this->in->figure($one['value']) : (is_scalar($one['value']) ? (string) $one['value'] : null),
        ], $block->found), [], $block->found === [] ? [$this->in->say('found_nothing')] : []);
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $columns
     * @param  list<array<string, ?string>>  $rows
     * @param  list<?Said>  $says
     * @param  list<string>  $notes
     */
    private function made(Block $block, array $columns, array $rows, array $says = [], array $notes = []): BundledTable
    {
        // A column nobody filled is no column, except the first, which names the line.
        $first = array_key_first($columns);
        $columns = array_filter($columns, static fn (string $key): bool => $key === $first || $rows === [] || array_any($rows, static fn (array $row): bool => ($row[$key] ?? null) !== null), ARRAY_FILTER_USE_KEY);

        return new BundledTable($block->key, $block->title->in($this->locale), $columns, $rows, array_values(array_filter([
            $this->in->words($block->says), ...array_map($this->in->words(...), $says), ...$notes,
        ])), ArtifactClass::MANAGEMENT_REPORT, leads: $block instanceof Blocks\Figures);
    }
}
