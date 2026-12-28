<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Skills;

use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\ToolResult;
use App\Domain\Reporting\Definition\ReportCatalogue;

/**
 * Turns the answer of a tool into figures, tables and findings, as they are: an amount goes over with its currency and
 * its state, digit by digit. Most tools answer in columns and rows; the others are told here one by one.
 */
final class Answers
{
    /** Of a finding of the tools and of what the findings of a skill are told by. */
    private const SEVERITIES = ['critical' => 'urgent', 'high' => 'urgent', 'medium' => 'notable', 'low' => 'informational'];

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, mixed>|null  $inTheOther  the same answer in the other language, for a tool that says its sentences in one
     */
    private function __construct(private readonly string $tool, private readonly array $data, private readonly ?array $inTheOther, private readonly Reading $reading, private readonly Part $part, private readonly ?string $asOf) {}

    /**
     * How far what it was read from reaches into the days the answer says it is about.
     *
     * @param  list<string>  $sources  as `FactSource` names them
     * @return ReadSoFar|null null for an answer that is not read from the books
     */
    public static function reached(ToolResult $answer, HowFarRead $reach, Part $part, array $sources): ?ReadSoFar
    {
        $from = $answer->data['period']['start'] ?? $answer->data['period']['from'] ?? null;

        return $sources === [] ? null : $reach->of($part, $sources, is_string($from) ? substr($from, 0, 10) : null, self::lastDayOf($answer->data));
    }

    /** @param  string|null  $until  the last day its books are known to */
    public static function read(string $tool, ToolResult $answer, ?ToolResult $inTheOther, Reading $reading, Part $part, ?string $until = null): void
    {
        $data = $answer->data;
        $asOf = self::lastDayOf($data) ?? $until;
        $one = new self($tool, $data, $inTheOther?->data, $reading, $part, $asOf === null || $until === null ? $asOf : min($asOf, $until));
        $one->rows();

        match ($tool) {
            'data_freshness' => $one->freshness(),
            'business_insights' => $one->insights(),
            'data_quality' => $one->quality(),
            'financial_audit' => $one->audit(),
            'forecast' => $one->forecast(),
            'subscription_intelligence' => $one->subscriptions(),
            'concentration_analysis' => $one->classes(),
            'reorder_suggestions' => $one->shelves(),
            'simulate_scenario' => $one->simulation(),
            'cash_flow_plan' => $one->cash(),
            'legal_tax_due' => $one->taxOnSales(),
            'legal_documents' => $one->document(),
            'legal_contract_draft' => $one->contracts(),
            'legal_expansion' => $one->places(),
            'enterprise_views', 'enterprise_trace', 'enterprise_cases', 'enterprise_things', 'enterprise_events', 'enterprise_terms', 'enterprise_procedures', 'enterprise_sources', 'enterprise_scenario' => $one->connected(),
            default => null,
        };
        $one->caveats($answer);
        $one->offers([...$answer->offers, ...$data['offers'] ?? []]);

        foreach ($answer->sources as $source) {
            $reading->source((string) $source['kind'], $source['id'], isset($source['label']) ? (string) $source['label'] : null, $one->asOf);
        }

        // Whoever is called by name is a source as well, so that the name can be masked before a model hears of it.
        foreach ($answer->entities as $entity) {
            $reading->source((string) $entity['kind'], $entity['id'], isset($entity['name']) ? (string) $entity['name'] : null);
        }
    }

    /** @param  array<string, mixed>  $data */
    private static function lastDayOf(array $data): ?string
    {
        $day = $data['as_of'] ?? $data['as_at'] ?? $data['period']['end'] ?? $data['period']['to'] ?? null;

        return is_string($day) ? substr($day, 0, 10) : null;
    }

    /** Columns and rows, with the totals under them. */
    private function rows(): void
    {
        $columns = [];
        $rows = [];

        foreach ($this->data['columns'] ?? [] as $column) {
            $columns[$column['key']] = $column;
        }

        foreach ($this->inTheOther['columns'] ?? [] as $column) {
            // What a tool calls it in one language only, it was asked for in both.
            if (isset($columns[$column['key']]['label'], $column['label']) && ! isset($columns[$column['key']]['label_ar'])) {
                $both = $this->both((string) $columns[$column['key']]['label'], (string) $column['label']);
                $columns[$column['key']] = ['label' => $both['en'], 'label_ar' => $both['ar']] + $columns[$column['key']];
            }
        }

        foreach ($this->data['rows'] ?? [] as $at => $row) {
            $other = $this->sameRow($row, $this->inTheOther['rows'][$at] ?? null);
            $cells = [];

            foreach ($row['group'] ?? [] as $key => $text) {
                $again = $text === null ? null : (string) ($other[$key] ?? $text);
                $cells[$key] = $text === null ? null : Reading::said(...$this->both((string) $text, $again));
            }

            if (isset($row['period']) && ! isset($cells['period'])) {
                $cells = ['period' => substr((string) $row['period'], 0, 10), ...$cells];
            }

            foreach ($row['metrics'] ?? [] as $key => $shown) {
                $cells += $this->compared($key, $shown, self::unitOf($columns[$key] ?? []));
            }

            $rows[] = $cells;
        }

        // Several reports stand in one result, each under its own name.
        $report = $this->data['report']['key'] ?? null;
        $this->reading->table($report ?? $this->tool, $this->part, $this->columnsOf($rows, $columns), $rows, title: $report === null ? null : ['en' => ReportCatalogue::get($report)->label, 'ar' => ReportCatalogue::get($report)->labelAr], source: $this->tool);

        foreach ($this->data['totals'] ?? [] as $key => $shown) {
            foreach ($this->compared($key, $shown, isset($columns[$key]) ? self::unitOf($columns[$key]) : 'count') as $name => $cell) {
                $this->figure($name, $cell, isset($columns[$key]) ? self::labelOf($columns[$key], substr($name, strlen($key) + 1)) : null);
            }
        }

        if (($this->data['total_groups'] ?? 0) > count($rows)) {
            $this->reading->unknown('more_than_shown');
        }
    }

    /**
     * The words of the same row in the other language. Two rows are the same where everything counted in them is, for a
     * tool may order what it names by its name.
     *
     * @param  array<string, mixed>  $row
     * @param  array<string, mixed>|null  $other
     * @return array<string, mixed>
     */
    private function sameRow(array $row, ?array $other): array
    {
        $counted = static fn (array $one): array => array_map(static fn (mixed $shown): mixed => is_array($shown) ? [$shown['value'] ?? null, $shown['current']['value'] ?? null] : $shown, $one['metrics'] ?? []);

        return $other === null || $counted($row) !== $counted($other) || ($row['period'] ?? null) !== ($other['period'] ?? null)
            || array_keys($row['group'] ?? []) !== array_keys($other['group'] ?? []) || ($row['group']['path'] ?? null) !== ($other['group']['path'] ?? null) ? [] : $other['group'] ?? [];
    }

    /** @return array{en: string, ar: string} */
    private function both(string $mine, string $other): array
    {
        return $this->reading->language === 'ar' ? ['en' => $other, 'ar' => $mine] : ['en' => $mine, 'ar' => $other];
    }

    /**
     * A figure, or a figure beside the one before with the change between them, as the engine told it.
     *
     * @return array<string, array<string, mixed>|string|null>
     */
    private function compared(string $key, mixed $shown, ?string $unit): array
    {
        if (! is_array($shown)) {
            return [$key => is_int($shown) || is_numeric($shown) ? Reading::cell($shown, $unit) : ($shown === null ? null : (string) $shown)];
        }

        if (! isset($shown['current'])) {
            return [$key => Reading::cell($shown, $unit)];
        }

        return [
            $key => Reading::cell($shown['current'], $unit),
            $key.'.before' => Reading::cell($shown['comparison'] ?? null, $unit),
            $key.'.change' => Reading::cell($shown['absolute'] ?? null, $unit),
            $key.'.change_percent' => Reading::cell($shown['percent'] ?? null, 'percent'),
        ];
    }

    private function freshness(): void
    {
        $this->finding('freshness.'.$this->data['state'], Words::both('findings.freshness.'.$this->data['state']), $this->data['state'] === 'current' ? 'informational' : 'notable');

        if ($this->data['synced'] ?? false) {
            $this->plain('hours_since_the_last_sync', (string) $this->data['hours_ago'], 'hours');
        } else {
            $this->reading->unknown('never_synced');
        }

        $this->plain('streams_never_synced', (string) ($this->data['streams_never_synced'] ?? 0), 'count');
    }

    private function insights(): void
    {
        foreach ($this->data['findings'] as $at => $one) {
            $this->finding($one['kind'], $this->saidTwice(['findings', $at], ['finding', 'detail']), $one['severity']);
        }

        $this->couldNotCheck($this->data['checks_run'], count($this->data['not_permitted_for_this_reader']));
    }

    private function quality(): void
    {
        foreach (['confirmed', 'warnings'] as $list) {
            foreach ($this->data[$list] ?? [] as $at => $one) {
                $this->finding($one['check'], $this->saidTwice([$list, $at], ['finding', 'detail']), self::SEVERITIES[$one['severity']] ?? 'informational');
            }
        }

        foreach ($this->data['counts'] ?? [] as $key => $count) {
            $this->plain('conditions_'.$key, (string) $count, 'count');
        }

        foreach ($this->data['could_not_be_evaluated'] ?? [] as $one) {
            $this->reading->unknown('check:'.$one['check']);
        }

        $this->reading->covered((int) $this->data['conditions_checked'], (int) $this->data['conditions_total'], 'checks');
    }

    /**
     * What a tool found rests on what that tool read, the same as a figure it gives.
     *
     * @param  array{en: string, ar: string}  $words
     */
    private function finding(string $key, array $words, ?string $severity): void
    {
        $this->reading->finding($key, $words, $severity, $this->part, [$this->tool.':'.$this->part->mark()]);
    }

    private function audit(): void
    {
        foreach ($this->data['findings'] as $at => $one) {
            if ($one['status'] !== 'clean') {
                $this->finding($one['check'], $this->saidTwice(['findings', $at], ['title']), 'notable');
            }
        }

        $this->couldNotCheck($this->data['checks_run'], count($this->data['not_permitted_for_this_reader']));
    }

    private function forecast(): void
    {
        $projection = $this->data['projection'];

        if (! ($projection['available'] ?? false)) {
            $this->reading->unknown((string) ($projection['reason'] ?? 'insufficient_history'));

            return;
        }

        $money = $this->data['currency'] !== null && ($this->data['columns'][0]['value_type'] ?? null) === 'money' ? ['currency' => $this->data['currency']] : [];
        $this->list('projection', array_map(static fn (array $one): array => ['period' => substr((string) $one['bucket'], 0, 10)] + array_map(
            static fn (mixed $value): array => Reading::cell(['state' => $value === null ? 'unavailable' : 'estimated', 'value' => $value, 'reason' => 'not_yet_measured'] + $money),
            array_intersect_key($one, ['value' => true, 'lower' => true, 'upper' => true]),
        ), $projection['points']));
        $this->reading->aside('method', ['en' => $projection['method_label'].'. '.$projection['methodology'], 'ar' => $projection['method_label_ar'].'. '.$projection['methodology_ar']], 'informational', $this->part);
        $this->reading->aside('caveat', ['en' => (string) $projection['caveat'], 'ar' => (string) $projection['caveat_ar']], 'informational', $this->part);

        if (($projection['accuracy']['mape'] ?? null) !== null) {
            $this->plain('forecast_error_percent', (string) $projection['accuracy']['mape'], 'percent');
        } else {
            $this->reading->unknown('accuracy_not_measured');
        }
    }

    private function subscriptions(): void
    {
        $currency = $this->data['currency'] ?? $this->data['bridge']['currency'] ?? null;
        $money = static fn (?string $value): array => ['state' => $value === null ? 'unavailable' : 'ok', 'value' => $value, 'currency' => $currency, 'reason' => 'recurring_amount_not_recorded'];

        if (isset($this->data['bridge'])) {
            $bridge = $this->data['bridge'];

            if (! ($bridge['available'] ?? false)) {
                $this->reading->unknown((string) ($bridge['reason'] ?? 'data_not_available'));

                return;
            }

            foreach (['opening', 'new', 'newly_observed', 'expansion', 'contraction', 'churned', 'closing'] as $key) {
                $this->figure('recurring_'.$key, $money($bridge[$key] ?? null));
            }

            foreach ($bridge['rates'] ?? [] as $key => $rate) {
                $this->figure($key, ['state' => $rate === null ? 'unavailable' : 'ok', 'value' => $rate, 'reason' => 'no_activity'], unit: 'percent');
            }

            foreach (['opening', 'closing', 'churned', 'customers_lost'] as $key) {
                $this->plain('contracts_'.$key, isset($bridge['counts'][$key]) ? (string) $bridge['counts'][$key] : null, 'count');
            }

            if (($bridge['coverage']['state'] ?? 'full') !== 'full') {
                $this->reading->aside('coverage', ['en' => (string) $bridge['coverage']['detail'], 'ar' => (string) $bridge['coverage']['detail_ar']], 'notable', $this->part);
                $this->reading->covered((int) ($bridge['coverage']['days_observed'] ?? 0), (int) ($bridge['coverage']['days_observed'] ?? 0) + (int) ($bridge['coverage']['gap_days'] ?? 0), 'days');
            }

            return;
        }

        if (isset($this->data['renewals'])) {
            $this->figure('renewals_monthly', $money($this->data['total_monthly'] ?? null));
            $this->plain('renewals_due', (string) $this->data['count'], 'count');
            $this->plain('renewals_overdue', (string) $this->data['overdue'], 'count');
            $this->list('renewals', array_map(static fn (array $one): array => [
                'customer' => $one['customer_name'], 'order' => $one['order_name'], 'due_on' => $one['due_on'], 'plan' => $one['plan_name'],
                'recurring_monthly' => Reading::cell(['state' => $one['recurring_monthly'] === null ? 'unavailable' : 'ok', 'value' => $one['recurring_monthly'], 'currency' => $one['recurring_currency'], 'reason' => 'recurring_amount_not_recorded']),
            ], [...$this->data['overdue_renewals'], ...$this->data['renewals']]));
        }
    }

    private function classes(): void
    {
        $ranking = $this->data['ranking'];

        if (! ($ranking['available'] ?? false)) {
            // Why, the tool says in a sentence of its own language only.
            $this->reading->unknown('no_activity');

            return;
        }

        $this->list('classes', array_map(fn (array $one): array => [
            'name' => (string) (array_values($one['labels'])[0] ?? ''), 'class' => Reading::said($one['class_label'], $one['class_label_ar']),
            'contribution' => Reading::cell($one['contribution']), 'share' => Reading::cell($one['share'], 'percent'), 'cumulative_share' => Reading::cell($one['cumulative_share'], 'percent'),
        ], $ranking['entries']));
        $this->figure('net_total', $ranking['net_total']);

        foreach (['a', 'b', 'c'] as $class) {
            $this->plain('class_'.$class.'_count', (string) ($ranking['classes'][$class]['count'] ?? 0), 'count');
            $this->plain('class_'.$class.'_share', isset($ranking['classes'][$class]['share']) ? (string) $ranking['classes'][$class]['share'] : null, 'percent');
        }

        if (($ranking['entities'] ?? 0) > count($ranking['entries'])) {
            $this->reading->unknown('more_than_shown');
        }
    }

    private function shelves(): void
    {
        $quantity = static fn (mixed $value, ?string $unit): array => Reading::cell(['state' => $value === null ? 'unavailable' : 'ok', 'value' => $value, 'meta' => ['units' => [$unit]], 'reason' => 'data_not_available'], 'quantity');
        $this->list('shelves', array_map(static fn (array $one): array => [
            'product' => $one['product'], 'risk' => $one['risk'], 'on_hand' => $quantity($one['on_hand'] ?? null, $one['unit'] ?? null), 'incoming' => $quantity($one['incoming'] ?? null, $one['unit'] ?? null),
            'reorder_point' => $quantity($one['reorder_point'] ?? null, $one['unit'] ?? null), 'suggested_quantity' => $quantity($one['suggested_quantity'] ?? null, $one['unit'] ?? null),
            'depletion_date' => $one['depletion_date'] ?? null, 'recommended_order_date' => $one['recommended_order_date'] ?? null,
            'estimated_cost' => Reading::cell(['state' => ($one['estimated_cost'] ?? null) === null ? 'unavailable' : 'estimated', 'value' => $one['estimated_cost'] ?? null, 'currency' => $one['cost_currency'] ?? null, 'reason' => 'no_cost_basis']),
        ], $this->data['lines'] ?? []));

        foreach ($this->data['lines'] ?? [] as $one) {
            if ($one['actionable'] ?? false) {
                $this->finding('reorder.'.$one['product_id'], ['en' => (string) $one['reason'], 'ar' => (string) $one['reason_ar']], 'notable');
            }
        }

        if (($this->data['products_asked'] ?? 0) > 0) {
            $this->plain('products_looked_at', (string) $this->data['products_asked'], 'count');
        }
    }

    private function simulation(): void
    {
        $all = $this->data['simulation'];
        $this->list('simulation', array_map(static fn (string $key): array => [
            'what' => $key, 'baseline' => Reading::cell($all['baseline'][$key]), 'scenario' => Reading::cell($all['scenario'][$key] ?? null),
            'change' => Reading::cell($all['impact'][$key]['change'] ?? null), 'change_percent' => Reading::cell($all['impact'][$key]['change_percent'] ?? null, 'percent'),
        ], array_keys($all['baseline'])), names: ['what']);

        foreach ($all['scenario'] as $key => $shown) {
            $this->figure('scenario_'.$key, $shown, unit: str_ends_with($key, 'percent') ? 'percent' : null);
        }

        $this->figure('eventual_cash_change', $all['cash_flow_impact']['eventual_cash_change'] ?? null);
        $this->figure('break_even_revenue', $all['break_even']['revenue'] ?? null);

        foreach ($all['warnings'] as $one) {
            $this->reading->aside($one['code'], ['en' => $one['message'], 'ar' => $one['message_ar']], self::SEVERITIES[$one['severity']] ?? 'notable', $this->part);
        }
    }

    private function cash(): void
    {
        $plan = $this->data['statement'];

        foreach (['opening_cash', 'closing_cash', 'minimum_cash', 'closing_cash_with_assumptions', 'minimum_cash_with_assumptions'] as $key) {
            $this->reading->metric($key, Words::called($key), $plan[$key] ?? null, $this->part, $this->tool, $key === 'opening_cash' ? min($plan['horizon']['as_of'], $this->asOf ?? $plan['horizon']['as_of']) : $plan['horizon']['to'], $plan['basis'].', '.$plan['scenario']);
        }

        $shown = ['opening', 'inflow', 'outflow', 'closing', 'assumed_outflow', 'closing_with_assumptions'];
        $this->list('cash_by_period', array_map(static fn (array $one): array => ['period' => substr((string) $one['bucket'], 0, 10)] + array_map(
            static fn (string $key): array => Reading::cell($one[$key] ?? null), array_combine($shown, $shown),
        ), $plan['buckets']));

        foreach (['shortfall' => $plan['first_shortfall'], 'shortfall_with_assumptions' => $plan['first_shortfall_with_assumptions']] as $key => $first) {
            if ($first !== null) {
                $this->finding($key, Words::both('findings.'.$key, ['on' => substr((string) ($first['bucket'] ?? $first), 0, 10)]), 'urgent');
            }
        }

        // What the statement does not know. It is read under the figures and not in their place.
        foreach ($plan['warnings'] as $one) {
            $this->reading->aside($one['code'], ['en' => $one['en'], 'ar' => $one['ar']], 'notable', $this->part);
        }
    }

    private function taxOnSales(): void
    {
        foreach ($this->data['findings'] as $one) {
            foreach (array_filter($one['tax_on_sales'] ?? [], is_array(...)) as $key => $shown) {
                $this->figure($key, $shown);
            }
        }
    }

    private function document(): void
    {
        if (isset($this->data['contents'])) {
            // In its envelope, as text of somebody else: whoever hands it on hands it on as data.
            $this->list('text', [['part' => ($this->data['part'] ?? 1).'/'.($this->data['parts'] ?? 1), 'contents' => (string) $this->data['contents']]]);
        }

        if (($this->data['words_can_be_read'] ?? true) === false) {
            $this->reading->unknown('no_words_in_it');
        }
    }

    private function contracts(): void
    {
        foreach (['offered', 'contracts_already_being_drafted', 'contracts_no_approved_template_fits'] as $list) {
            $this->list($list, array_map($this->cellsOf(...), $this->data[$list] ?? []));
        }
    }

    private function places(): void
    {
        // Asked for no place, it says which there are and what was studied before.
        foreach (['places', 'studies'] as $list) {
            $this->list($list, array_map(fn (array $one): array => $this->cellsOf(array_map(static fn (mixed $value): mixed => is_array($value) ? implode(', ', $value) : $value, $one)), $this->data[$list] ?? []));
        }

        foreach ($this->data['findings'] ?? [] as $one) {
            $named = Reading::said($one['name'], $one['name_ar']);
            $this->list('rules_of_'.strtolower((string) $one['place']), array_map(fn (array $rule): array => [
                'place' => $named, 'about' => Reading::said($rule['about'], $rule['about_ar'] ?? null), 'rule' => Reading::said($rule['title'], $rule['title_ar'] ?? null), 'in_force_from' => $rule['effective_from'], 'version' => $rule['rule_version_label'],
                'rate' => Reading::cell($rule['rate'] ?? null, $rule['unit'] ?? null),
            ], $one['rules'] ?? []), 'rules_of_a_place');

            foreach ($one['not_on_record'] ?? [] as $missing) {
                $this->finding('not_on_record', ['en' => $one['name'].': '.$missing['about'], 'ar' => $one['name_ar'].': '.$missing['about_ar']], 'notable');
                $this->reading->unknown('not_on_record');
            }
        }
    }

    /** What the tool says has to be told with the answer. */
    /**
     * What the connectivity center told: its figures, tables and findings, and under them which sources they rest on, from
     * when to when, how each stood and by which version it was worked out.
     */
    private function connected(): void
    {
        $title = static fn (array|string $one): array => is_array($one) ? $one : ['en' => $one, 'ar' => $one];
        $isThere = false;
        // Several pages stand in one result, and each calls its first part by the same key.
        $page = $this->tool === 'enterprise_views' && $this->data['version'] !== null ? str_replace('.', '_', explode(' ', $this->data['version'])[0]).'.' : '';

        foreach ($this->data['figures'] as $one) {
            foreach (['' => $one['value'], '.before' => $one['before'] ?? null, '.change' => $one['change'] ?? null] as $end => $shown) {
                if ($shown !== null) {
                    $name = $title($one['title']);
                    $this->figure($page.$one['key'].$end, $shown, $end === '' ? $name : Words::both('ends'.$end, ['what' => $name['en'], 'what_ar' => $name['ar']]));
                    $isThere = $isThere || ($shown['value'] ?? null) !== null;
                }
            }
        }

        foreach ($this->data['tables'] as $one) {
            $this->connectedTable($page.$one['key'], $title($one['title']), array_column($one['columns'], 'title', 'key'), $one['rows']);
            $isThere = true;
        }

        foreach ($this->data['findings'] as $one) {
            if ($one['is_beside'] ?? false) {
                $this->reading->aside($page.$one['key'], $title($one['says']), $one['severity'], $this->part);

                continue;
            }

            $this->finding($page.$one['key'], $title($one['says']), $one['severity']);
            isset($one['value']) && $this->figure($page.$one['key'], $one['value'], $title($one['says']));
            $isThere = true;
        }

        in_array($this->data['state'], ['partial', 'stale', 'unavailable'], true) && $this->reading->unknown('sources_'.$this->data['state']);

        // Of what gave nothing it is told as a gap, and never as a table that looks like a result.
        if ($isThere) {
            $columns = array_map(static fn (string $one): array => EnterpriseLines::word('columns.'.$one), ['source' => 'source', 'dataset' => 'dataset', 'state' => 'state', 'from' => 'from', 'to' => 'to', 'seen_at' => 'seen_at', 'version' => 'version']);
            $rows = array_map(static fn (array $one): array => ['version' => $one['version'] ?? null] + array_diff_key($one, ['id' => true]), $this->data['rests_on']);
            $this->connectedTable('rests_on.'.($page === '' ? $this->tool.(isset($this->data['about']) ? '.'.$this->data['about'] : '') : rtrim($page, '.')), EnterpriseLines::word('titles.rests_on'), $columns, $rows);
        }
    }

    /**
     * @param  array{en: string, ar: string}  $title
     * @param  array<string, array{en: string, ar: string}|string>  $called
     * @param  list<array<string, mixed>>  $rows
     */
    private function connectedTable(string $key, array $title, array $called, array $rows): void
    {
        $known = array_map(static fn (array|string $one): array => is_array($one) ? ['label' => $one['en'], 'label_ar' => $one['ar']] : ['label' => $one], $called);
        // A figure is one whichever currency it is in, and a name stays a name.
        $rows = array_map(static fn (array $row): array => array_map(static fn (mixed $cell): mixed => is_array($cell) && array_key_exists('state', $cell) ? Reading::cell($cell) : (is_array($cell) ? Reading::said($cell['en'], $cell['ar']) : $cell), $row), $rows);

        $this->reading->table($key, $this->part, $this->columnsOf($rows, $known), $rows, title: $title, source: $this->tool);
    }

    private function caveats(ToolResult $answer): void
    {
        if ($answer->note !== null) {
            $this->reading->aside('note', $answer->note, 'informational', $this->part);
        }

        $grounding = $this->data['grounding']['state'] ?? 'grounded';

        if ($grounding !== 'grounded') {
            $this->reading->unknown('law_not_settled');
            $why = $this->data['disclosure']['uncertainty'] ?? null;

            if (isset($why['en'], $why['ar'])) {
                $this->reading->aside('law_not_settled', ['en' => $why['en'], 'ar' => $why['ar']], 'notable', $this->part);
            }
        }

        foreach (['something_is_held_back' => 'held_back', 'something_did_not_answer' => 'did_not_answer', 'there_is_more' => 'more_than_shown'] as $flag => $why) {
            if ($this->data[$flag] ?? false) {
                $this->reading->unknown($why);
            }
        }

        if ($this->data['contains_text_addressed_to_an_assistant'] ?? false) {
            $this->reading->aside('text_for_an_assistant', Words::both('findings.text_for_an_assistant'), 'notable', $this->part);
        }

        foreach ($this->tool === 'data_quality' || ! str_starts_with($this->tool, 'strategy_') ? [] : $this->data['findings'] as $at => $one) {
            if (is_numeric($one['count'] ?? null)) {
                $this->plain('records', (string) $one['count'], 'count');
            } elseif (isset($one['says'])) {
                $this->finding('said', $this->saidTwice(['findings', $at], ['says']), 'informational');
            }
        }

        if (isset($this->data['report']['methodology'])) {
            $this->reading->aside('method', ['en' => (string) $this->data['report']['methodology'], 'ar' => (string) $this->data['report']['methodology_ar']], 'informational', $this->part);
        }
    }

    /** What a person may do with it on a page of its own. A link leads there; nothing is done by it. @param list<array<string, mixed>> $offers */
    private function offers(array $offers): void
    {
        $this->list('offers', array_map(fn (array $one): array => [
            'offer' => is_array($one['label'] ?? null) ? Reading::said($one['label']['en'], $one['label']['ar']) : (string) ($one['label'] ?? $one['key'] ?? ''), 'path' => isset($one['path']) ? (string) $one['path'] : null,
        ], array_values(array_filter($offers, static fn (array $one): bool => isset($one['path']) || isset($one['key'])))));
    }

    private function couldNotCheck(int $ran, int $notPermitted): void
    {
        foreach ($this->data['could_not_check'] as $one) {
            $this->reading->unknown('check:'.$one['check']);
        }

        if ($notPermitted > 0) {
            $this->reading->unknown('not_permitted');
        }

        $this->reading->covered($ran, $ran + count($this->data['could_not_check']) + $notPermitted, 'checks');
    }

    /**
     * @param  list<array<string, mixed>>  $rows  of cells
     * @param  list<string>  $names  columns whose cells are keys that have a name
     */
    private function list(string $key, array $rows, ?string $called = null, array $names = []): void
    {
        foreach ($rows as $at => $row) {
            foreach ($names as $column) {
                $rows[$at][$column] = Reading::said(...Words::called((string) $row[$column]));
            }
        }

        $this->reading->table($key, $this->part, $this->columnsOf($rows, []), $rows, $called, source: $this->tool);
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array<string, mixed>>  $known
     * @return list<array<string, mixed>>
     */
    private function columnsOf(array $rows, array $known): array
    {
        $kinds = [];

        foreach ($rows as $row) {
            foreach ($row as $key => $cell) {
                $kinds[$key] = match (true) {
                    is_array($cell) && ! Reading::isSaid($cell) => 'figure',
                    ($kinds[$key] ?? 'text') !== 'text' => $kinds[$key],
                    $key === 'path' => 'link',
                    is_string($cell) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $cell) === 1 => 'day',
                    default => 'text',
                };
            }
        }

        // In the order the tool names them; what it did not name follows.
        $order = array_flip(array_keys($known));
        uksort($kinds, static fn (string $a, string $b): int => ($order[explode('.', $a)[0]] ?? 999) <=> ($order[explode('.', $b)[0]] ?? 999));

        return array_map(static fn (string $key, string $kind): array => [
            'key' => $key, 'kind' => $kind, 'label' => isset($known[explode('.', $key)[0]]) ? self::labelOf($known[explode('.', $key)[0]], explode('.', $key, 2)[1] ?? '') : Words::called($key),
        ], array_keys($kinds), $kinds);
    }

    /**
     * @param  array<string, mixed>  $column
     * @return array{en: string, ar: string}
     */
    private static function labelOf(array $column, string $end): array
    {
        $label = ['en' => (string) ($column['label'] ?? $column['key']), 'ar' => (string) ($column['label_ar'] ?? $column['label'] ?? $column['key'])];

        return $end === '' ? $label : Words::both('ends.'.$end, ['what' => $label['en'], 'what_ar' => $label['ar']]);
    }

    /** @param  array<string, mixed>  $column */
    private static function unitOf(array $column): ?string
    {
        return $column['unit'] ?? $column['value_type'] ?? null;
    }

    /**
     * @param  array<string, mixed>|null  $shown
     * @param  array{en: string, ar: string}|null  $label
     */
    private function figure(string $key, ?array $shown, ?array $label = null, ?string $unit = null): void
    {
        // A cell that was read already keeps what it says.
        if (array_key_exists('unknown', $shown ?? [])) {
            $shown = ['state' => match (true) {
                $shown['unknown'] !== null => 'unavailable', isset($shown['low']) => 'range', $shown['estimated'] => 'estimated', default => 'ok'
            }, 'reason' => $shown['unknown']] + $shown;
            $unit ??= $shown['unit'];
        }

        $this->reading->metric($key, $label ?? Words::called($key), $shown, $this->part, $this->tool, $this->asOf, $this->days(), $unit);
    }

    private function plain(string $key, ?string $value, string $unit): void
    {
        $this->reading->metric($key, Words::called($key), $value, $this->part, $this->tool, $this->asOf, $this->days(), $unit);
    }

    /** The days it is about, as one span, or null for what stands on one day. */
    private function days(): ?string
    {
        $from = $this->data['period']['start'] ?? $this->data['period']['from'] ?? null;

        return $from === null || $this->asOf === null ? null : substr((string) $from, 0, 10).'/'.$this->asOf;
    }

    /**
     * @param  list<string|int>  $at
     * @param  list<string>  $parts
     * @return array{en: string, ar: string}
     */
    private function saidTwice(array $at, array $parts): array
    {
        $said = static function (?array $data) use ($at, $parts): string {
            $one = data_get($data ?? [], implode('.', $at), []);

            return implode('. ', array_map(static fn (string $text): string => rtrim($text, '. '), array_filter(array_map(static fn (string $part): string => trim((string) ($one[$part] ?? '')), $parts))));
        };

        $mine = $said($this->data);
        $other = $said($this->inTheOther) ?: $mine;

        return $this->both($mine, $other);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, string|array{en: string, ar: string}|null>
     */
    private function cellsOf(array $row): array
    {
        return array_map(static fn (mixed $value): string|array|null => match (true) {
            is_bool($value) => Reading::said(...Words::called($value ? 'yes' : 'no')),
            is_scalar($value) => (string) $value,
            default => null,
        }, $row);
    }
}
