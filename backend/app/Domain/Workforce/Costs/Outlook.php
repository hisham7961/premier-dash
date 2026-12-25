<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Costs;

use App\Models\AiSpend;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePurse;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What the month will probably have cost, from what this office really spent and from nothing else. Too short a time
 * or too few calls give no figure, and say so. No price list, no other office and no plan is made use of.
 */
final readonly class Outlook
{
    /** Whole days looked back on at the most, and at the least. */
    public const DAYS = 28;

    public const LEAST_DAYS = 7;

    public const LEAST_CALLS = 10;

    public const LEAST_RUNS = 5;

    public const RUNS = 30;

    public const NOT_ENOUGH = 'not_enough_use';

    public function __construct(private OfficeLedger $ledger, private OfficeDay $days) {}

    /** @return array<string, mixed> */
    public function ofTheMonth(WorkforceOffice $office): array
    {
        $now = $this->days->now($office);
        $today = $now->startOfDay();
        $first = AiSpend::query()->where('workforce_office_id', $office->id)->min('reserved_at');
        // The day the first call was made was no whole day.
        $since = $first === null ? $today : CarbonImmutable::parse($first, 'UTC')->setTimezone($now->getTimezone())->startOfDay()->addDay();
        $from = $since->greaterThan($today->subDays(self::DAYS)) ? $since : $today->subDays(self::DAYS);
        $days = $from->greaterThan($today) ? 0 : (int) $from->diff($today)->days;
        $before = $this->ledger->sum($this->ledger->rows($office, between: [$from, $today]));
        $basis = ['days' => $days, 'calls' => $before['calls'], 'from' => $from->toDateString(), 'to' => $today->subDay()->toDateString(), 'estimated' => $before['estimated']];

        if ($days < self::LEAST_DAYS || $before['calls'] < self::LEAST_CALLS) {
            return ['state' => 'unavailable', 'why' => self::NOT_ENOUGH, 'needs' => ['days' => self::LEAST_DAYS, 'calls' => self::LEAST_CALLS], 'basis' => $days === 0 ? null : $basis];
        }

        $spent = BigDecimal::of($this->ledger->sum($this->ledger->rows($office, between: [$now->startOfMonth(), $now->addSecond()]))['total']);
        $left = (int) $today->addDay()->diff($now->startOfMonth()->addMonth())->days;
        $weeks = $this->weeks($office, $from, $today);
        $atThisRate = static fn (BigDecimal $aDay): string => $spent->plus($aDay->multipliedBy($left))->toScale(2, RoundingMode::HalfUp)->__toString();
        $means = array_map(static fn (string $week): BigDecimal => BigDecimal::of($week)->dividedBy(7, 10, RoundingMode::HalfUp), $weeks);

        return [
            'state' => 'estimated', 'currency' => InDollars::CURRENCY, 'month' => $now->format('Y-m'),
            'amount' => $atThisRate(BigDecimal::of($before['total'])->dividedBy($days, 10, RoundingMode::HalfUp)),
            // Two whole weeks are the least that can lie apart.
            'low' => count($means) < 2 ? null : $atThisRate(BigDecimal::min(...$means)), 'high' => count($means) < 2 ? null : $atThisRate(BigDecimal::max(...$means)),
            'so_far' => $spent->toScale(6)->__toString(), 'days_left' => $left, 'basis' => $basis,
            'assumes' => ['work_goes_on_as_before', 'prices_stay', ...(BigDecimal::of($before['estimated'])->isZero() ? [] : ['part_of_it_is_estimated'])],
        ];
    }

    /**
     * What a run of one skill took here before. For whoever begins the next one.
     *
     * @return array{state: string, why: string|null, runs: int, usual: string|null, most: string|null, currency: string|null}
     */
    public function ofASkill(WorkforceOffice $office, string $skill): array
    {
        $runs = WorkforcePurse::query()->from('workforce_purses as purse')->withoutGlobalScopes()->where('purse.office_id', $office->id)->whereNotNull('purse.closed_at')
            ->join('ai_spend as paid', 'paid.workforce_purse_id', '=', 'purse.id')->where('paid.workforce_skill', $skill)->where('paid.state', AiSpend::SETTLED)
            ->groupBy('purse.id')->orderByDesc('purse.id')->limit(self::RUNS)->pluck(DB::raw('sum('.AiSpend::CHARGE.')'))->map(static fn (mixed $one): BigDecimal => BigDecimal::of((string) $one)->toScale(6))->all();
        usort($runs, static fn (BigDecimal $a, BigDecimal $b): int => $a->compareTo($b));

        return count($runs) < self::LEAST_RUNS
            ? ['state' => 'unavailable', 'why' => self::NOT_ENOUGH, 'runs' => count($runs), 'usual' => null, 'most' => null, 'currency' => null]
            : ['state' => 'estimated', 'why' => null, 'runs' => count($runs), 'usual' => $runs[intdiv(count($runs), 2)]->__toString(), 'most' => $runs[count($runs) - 1]->__toString(), 'currency' => InDollars::CURRENCY];
    }

    /** @return list<string> what each whole week of the time came to, the latest first */
    private function weeks(WorkforceOffice $office, CarbonImmutable $from, CarbonImmutable $today): array
    {
        $weeks = [];

        for ($until = $today; $until->subDays(7)->greaterThanOrEqualTo($from); $until = $until->subDays(7)) {
            $weeks[] = $this->ledger->sum($this->ledger->rows($office, between: [$until->subDays(7), $until]))['total'];
        }

        return $weeks;
    }
}
