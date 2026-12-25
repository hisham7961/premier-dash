<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Models\User;
use App\Models\WorkforceCostShare;
use App\Models\WorkforceOffice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * How what the office of a group spent is divided among its companies: by a rule somebody wrote down with a reason,
 * from a day on, or not at all, and then it stands as shared and undivided. The parts come to the whole to the last
 * digit. It is told in the office of the group alone: a company's own office neither shows its part nor that there is one.
 */
final readonly class Division
{
    public function __construct(private OfficeLedger $ledger, private OfficeDay $days, private AuditLogger $audit) {}

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $between
     * @return array{shares: array<int, string>, undivided: string, total: string}
     */
    public function of(WorkforceOffice $office, array $between): array
    {
        $companies = $office->companyIds();
        $shares = array_fill_keys($companies, BigDecimal::zero());
        $undivided = $total = BigDecimal::zero();

        foreach ($this->stretches($office, $between) as [$rule, $from, $until]) {
            $spent = BigDecimal::of($this->ledger->sum($this->ledger->rows($office, between: [$from, $until]))['total']);
            $total = $total->plus($spent);
            $parts = match ($rule?->how) {
                WorkforceCostShare::EQUAL => array_fill_keys($companies, 1),
                WorkforceCostShare::BY_PARTS => array_map(intval(...), $rule->parts),
                default => [],
            };

            if ($parts === []) {
                $undivided = $undivided->plus($spent);
            }

            foreach (self::divided($spent, $parts) as $company => $part) {
                $shares[$company] = $shares[$company]->plus($part);
            }
        }

        $told = static fn (BigDecimal $one): string => $one->toScale(6)->__toString();

        return ['shares' => array_map($told, $shares), 'undivided' => $told($undivided), 'total' => $told($total)];
    }

    /**
     * An amount in parts that come to it exactly: each is cut at the last digit, and what is left over goes, one
     * unit each, to those that lost most by the cut.
     *
     * @param  array<int, int>  $parts
     * @return array<int, BigDecimal>
     */
    public static function divided(BigDecimal $amount, array $parts): array
    {
        $whole = array_sum($parts);

        if ($whole <= 0) {
            return [];
        }

        $units = $amount->toScale(6)->multipliedBy(1_000_000)->toBigInteger();
        $given = $lost = [];

        foreach ($parts as $of => $part) {
            [$given[$of], $lost[$of]] = $units->multipliedBy($part)->quotientAndRemainder($whole);
        }

        $over = $units->minus(array_reduce($given, static fn ($sum, $one) => $one->plus($sum), 0))->toInt();
        $order = array_keys($parts);
        usort($order, static fn (int $a, int $b): int => $lost[$b]->compareTo($lost[$a]) ?: $a <=> $b);

        foreach (array_slice($order, 0, $over) as $of) {
            $given[$of] = $given[$of]->plus(1);
        }

        return array_map(static fn ($one): BigDecimal => BigDecimal::of($one)->dividedBy(1_000_000, 6, RoundingMode::Unnecessary), $given);
    }

    /**
     * A new rule. What was spent before its first day keeps the one of its day.
     *
     * @param  array{how: string, parts?: array<int|string, int>, from_on: string, because: string}  $says
     * @return array{0: WorkforceCostShare|null, 1: list<string>}
     */
    public function decide(WorkforceOffice $office, array $says, User $by): array
    {
        $parts = $says['how'] === WorkforceCostShare::BY_PARTS ? array_map(intval(...), $says['parts'] ?? []) : [];
        $problems = array_keys(array_filter([
            'not_permitted' => ! OfficesInReach::holdsFor($by, Permissions::WORKFORCE_MANAGE_BUDGETS, $office),
            'only_a_group_divides' => ! $office->isOfAGroup(),
            // Another number is not told apart from one of a company they do not know.
            'parts_for_every_company' => $says['how'] === WorkforceCostShare::BY_PARTS && (array_diff($office->companyIds(), array_keys($parts)) !== [] || array_diff(array_keys($parts), $office->companyIds()) !== [] || array_sum($parts) <= 0),
            'from_today_on' => $says['from_on'] < $this->days->now($office)->toDateString(),
        ]));

        if ($problems !== []) {
            return [null, $problems];
        }

        return [DB::transaction(function () use ($office, $says, $parts, $by): WorkforceCostShare {
            WorkforceOffice::query()->whereKey($office->id)->lockForUpdate()->firstOrFail();
            $rule = WorkforceCostShare::query()->create([
                'office_id' => $office->id, 'version' => (int) WorkforceCostShare::query()->where('office_id', $office->id)->max('version') + 1, 'how' => $says['how'], 'parts' => (object) $parts,
                'from_on' => $says['from_on'], 'because' => $says['because'], 'decided_by' => $by->id, 'created_at' => now(),
            ]);

            foreach ($office->companyIds() as $company) {
                $this->audit->log('workforce.cost.divided', $rule, [], ['legal_entity_id' => $company, 'legal_entity_ids' => $office->companyIds(), 'how' => $rule->how, 'version' => $rule->version], $by);
            }

            return $rule->refresh();
        }), []];
    }

    /**
     * The rule for a day, or null where none was written down yet: the last one that had begun. Of two for the same
     * first day the later written holds.
     */
    public function ruleOn(WorkforceOffice $office, string $day): ?WorkforceCostShare
    {
        return WorkforceCostShare::query()->where('office_id', $office->id)->where('from_on', '<=', $day)->orderByDesc('from_on')->orderByDesc('version')->first();
    }

    /** @return list<WorkforceCostShare> those that have not begun yet, in the order in which they will */
    public function rulesAhead(WorkforceOffice $office, string $day): array
    {
        return WorkforceCostShare::query()->where('office_id', $office->id)->where('from_on', '>', $day)->with('decidedBy')->orderBy('from_on')->orderByDesc('version')->get()
            ->unique(static fn (WorkforceCostShare $one): string => $one->from_on->toDateString())->values()->all();
    }

    /**
     * @param  array{0: CarbonImmutable, 1: CarbonImmutable}  $between
     * @return list<array{0: WorkforceCostShare|null, 1: CarbonImmutable, 2: CarbonImmutable}>
     */
    private function stretches(WorkforceOffice $office, array $between): array
    {
        $zone = $this->days->zone($office);
        $begins = static fn (WorkforceCostShare $rule): CarbonImmutable => CarbonImmutable::parse($rule->from_on->toDateString(), $zone);
        $turns = WorkforceCostShare::query()->where('office_id', $office->id)->orderBy('from_on')->get()->map($begins)
            ->filter(static fn (CarbonImmutable $one): bool => $one->greaterThan($between[0]) && $one->lessThan($between[1]))->unique(static fn (CarbonImmutable $one): int => $one->getTimestamp())->values()->all();
        $moments = [$between[0], ...$turns, $between[1]];

        return array_map(fn (int $i): array => [$this->ruleOn($office, $moments[$i]->setTimezone($zone)->toDateString()), $moments[$i], $moments[$i + 1]], range(0, count($moments) - 2));
    }
}
