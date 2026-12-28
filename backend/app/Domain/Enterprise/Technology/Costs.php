<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Support\ReadOnce;
use App\Models\EnterpriseCostRule;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * What services charged one company, and whose it is: the project the source names, else the one a mark or a service
 * stands for by a rule two people agreed on, else nobody's. What is nobody's is shown and never spread by itself.
 */
final readonly class Costs
{
    public function __construct(private DayRates $exchange) {}

    /** @return list<CostPart>|null null where no source tells of costs */
    public function of(LegalEntity $company, DateRange $days, string $currency): ?array
    {
        return ReadOnce::of("costs of company {$company->id} in {$currency} ".$days->key(), fn (): ?array => $this->read($company, $days, $currency));
    }

    /**
     * Some of what was charged in these days, added up and no surer than the days are read: a bill that did not come yet is
     * no nought.
     *
     * @param  iterable<CostPart>|null  $parts  of what `of()` told of these days
     * @param  ?int  $source  where all of them are of one source
     */
    public function sum(LegalEntity $company, DateRange $days, ?iterable $parts, string $currency, ?int $source = null): Metric
    {
        $sum = CostFigures::sum($parts, $currency);

        return $parts === null ? $sum : Told::asFarAsItIsRead(ToldSources::COST_LINES, (int) $company->id, $days, $sum, $source);
    }

    /** @return list<string>|null the currencies in which something was charged; null where nobody tells */
    public static function currencies(int $company, DateRange $days): ?array
    {
        return Told::rows(ToldSources::COST_LINES, $company, $days)?->distinct()->orderBy('f.currency')->pluck('f.currency')->map(trim(...))->all();
    }

    /** @return list<CostPart>|null */
    private function read(LegalEntity $company, DateRange $days, string $currency): ?array
    {
        $rows = Told::rows(ToldSources::COST_LINES, (int) $company->id, $days);

        if ($rows === null) {
            return null;
        }

        $projects = Projects::of((int) $company->id);
        $labels = CostRules::labels((int) $company->id, $days);
        // The marks of a line are looked at only for those that name no project, and only those a rule is about.
        $marks = array_values(array_unique(array_filter(array_map(static fn (EnterpriseCostRule $one): ?string => $one->tag, $labels))));
        $isByDay = array_any($labels, static fn (EnterpriseCostRule $one): bool => $one->from_day->toDateString() > $days->startDate() || ($one->until_day !== null && $one->until_day->toDateString() < $days->endDate()));
        $day = $isByDay ? 'f.on_day' : 'case when f.currency = '.DB::escape($currency).' then null else f.on_day end';
        $rows->selectRaw("f.connect_source_id as source, f.project_key, f.service, f.category, f.kind, f.currency, {$day} as on_day, sum(f.amount) as amount, bool_or(coalesce(f.is_estimate, false)) as is_estimate, count(*) as lines");

        foreach ($marks as $nth => $mark) {
            $rows->selectRaw("case when f.project_key is null then f.tags ->> ? end as mark_{$nth}", [$mark]);
        }

        $rows->groupByRaw(implode(', ', range(1, 7)).($marks === [] ? '' : ', '.implode(', ', range(11, 10 + count($marks)))));
        $parts = [];

        foreach ($rows->get() as $row) {
            $project = $projects->meant((int) $row->source, $row->project_key);
            $rule = array_find($labels, static function (EnterpriseCostRule $one) use ($row, $marks, $project, $projects, $days): bool {
                $on = $row->on_day ?? $days->endDate();
                $isOfIt = $one->service !== null ? $one->service === $row->service : $row->{'mark_'.array_search($one->tag, $marks, true)} === $one->value;

                return $isOfIt && ($project === null || $project === $projects->now((int) $one->fabric_entity_id)) && $one->from_day->toDateString() <= $on && ($one->until_day === null || $one->until_day->toDateString() >= $on);
            });
            $parts[] = new CostPart((int) $row->source, $project ?? ($rule === null ? null : $projects->now((int) $rule->fabric_entity_id)), match (true) {
                $project !== null => CostPart::TOLD, $rule !== null => CostPart::LABEL, default => null
            },
                $row->service, $row->category, $row->kind, $rule?->grows ?? ($row->kind === 'usage' ? 'variable' : 'fixed'), $this->exchange->turn($company, (string) $row->amount, trim($row->currency), $currency, $row->on_day ?? $days->endDate()),
                (string) $row->amount, trim($row->currency), (bool) $row->is_estimate, (int) $row->lines);
        }

        return $parts;
    }
}
