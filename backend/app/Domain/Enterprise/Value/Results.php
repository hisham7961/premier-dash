<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Value;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Assurance\Recovered;
use App\Domain\Fabric\Events\EventDraft;
use App\Domain\Fabric\Events\EventType;
use App\Domain\Fabric\Events\Hub;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\Money;
use App\Domain\Strategy\Board\Measures;
use App\Domain\Strategy\Figures\CompanyFigures;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseValue;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What came of an improvement: the same figure over as many days before and after, or what came in of the money it holds, or
 * what a person says and rests it on. That both moved at one time is no proof of a cause, so what else happened is asked for.
 *
 * Measured is not realised. Realised is what somebody confirmed who neither did it nor ever led it, and it may be a loss.
 */
final readonly class Results
{
    public function __construct(private Improvements $improvements, private Values $values, private Measures $measures, private CompanyFigures $figures, private CompanyKnowledge $knowledge, private Recovered $recovered, private EntityClock $clock, private Hub $hub) {}

    /**
     * By which figure it is judged and over which days, said before it is done. What it was before is read here and never typed.
     *
     * @throws DecisionRefused
     */
    public function judgedBy(EnterpriseImprovement $one, int $seen, string $metric, bool $higherIsBetter, string $from, string $to, User $by): EnterpriseImprovement
    {
        in_array($metric, CompanyFigures::ids(), true) || throw new DecisionRefused('figure_is_not_known');
        $from <= $to || throw new DecisionRefused('ends_before_it_begins');
        $company = $one->legalEntity()->firstOrFail();
        $needs = $this->figures->needs($company, [$metric]);
        array_all($needs, static fn (string $need): bool => CompanyAuthority::holdsForEntity($by, $need, (int) $company->id)) || throw new DecisionRefused('figure_is_not_open_to_you');
        $before = $this->read($company, $metric, Measures::before($this->clock->today($company), $from, $to));

        return $this->improvements->move($one, $seen, 'judged_by', $by, static fn (EnterpriseImprovement $its): array => [
            'measure' => ['metric' => $metric, 'higher_is_better' => $higherIsBetter, 'from' => $from, 'to' => $to, 'before' => $before, 'needs' => $needs], 'needs' => array_values(array_unique([...$its->needs, ...$needs])),
        ], Improvements::OPEN_WORK, $before['value'] === null ? null : EnterpriseImprovement::MEASURED, ['metric' => $metric]);
    }

    /** @return array<string, mixed> what a figure says over some days, or why it says nothing */
    private function read(LegalEntity $company, string $metric, DateRange $days): array
    {
        return Measures::kept($this->measures->read($this->knowledge->of($company), $metric, $days));
    }

    /**
     * Reads what came of it, by the figure or by the money it holds. Nothing is written where the days are not over or were
     * not read, and the reason is said.
     *
     * @throws DecisionRefused
     */
    public function measure(EnterpriseImprovement $one, int $seen, ?User $by): EnterpriseImprovement
    {
        $amount = $this->whatCame($one, $one->legalEntity()->firstOrFail());

        return $this->say($one, $seen, $amount, $by);
    }

    /** What came of it by the word of a person, who says what they rest it on. */
    public function said(EnterpriseImprovement $one, int $seen, Amount $amount, User $by): EnterpriseImprovement
    {
        return $this->say($one, $seen, $amount, $by);
    }

    /**
     * Somebody who neither did it nor ever led it says what was really won or lost.
     *
     * @throws DecisionRefused
     */
    public function verify(EnterpriseImprovement $one, int $seen, Amount $amount, User $by): EnterpriseImprovement
    {
        $measured = $this->values->standing($one, EnterpriseValue::MEASURED) ?? throw new DecisionRefused('not_measured');
        in_array((int) $by->id, Hands::inTheResult($one), true) && throw new DecisionRefused('not_by_whoever_did_it', 403);
        $amount->beside === null && $measured->beside === null && throw new DecisionRefused('what_else_happened');
        $amount = new Amount($amount->from, $amount->to, $amount->currency, $amount->cost, $measured->from_day->toDateString(), $measured->until_day->toDateString(), ['value' => (int) $measured->id] + $measured->ground, $amount->beside ?? $measured->beside, $amount->note);

        return $this->improvements->move($one, $seen, 'verified', $by, function (EnterpriseImprovement $its) use ($amount, $by): array {
            $value = $this->values->write($its, EnterpriseValue::VERIFIED, $amount, $by);
            $this->hub->tell(new EventDraft((int) $its->legal_entity_id, EventType::VALUE_VERIFIED, (string) $value->id, now()->toImmutable(), about: 'improvement', aboutKey: (string) $its->id));

            return ['outcome' => self::outcome($value)];
        }, [EnterpriseImprovement::CARRIED_OUT, EnterpriseImprovement::VERIFIED], EnterpriseImprovement::VERIFIED);
    }

    /**
     * Whether what an amount rests on says something else by now, and what. The amount stays as it was written: whether it
     * still holds is for a person to say.
     */
    public function isGroundMoved(EnterpriseValue $value, LegalEntity $company): bool
    {
        $moved = match ($value->ground['by'] ?? null) {
            Amount::FIGURE => $this->movedFigure($value, $company),
            Amount::CASES => $this->movedCases($value, $company),
            default => null,
        };

        if ($moved === $value->moved_to || ($moved === null && $value->moved_at === null)) {
            return false;
        }

        $value->forceFill(['moved_at' => $moved === null ? null : now('UTC'), 'moved_to' => $moved])->save();
        $its = EnterpriseImprovement::query()->whateverItNeeds()->findOrFail($value->enterprise_improvement_id);
        Steps::write($its, $moved === null ? 'ground_is_back' : 'ground_moved', null, with: ['kind' => $value->kind, 'version' => $value->version]);

        return $moved !== null;
    }

    /** Won, lost or nothing: after what it cost where that is known, and nothing where it could be either. */
    public static function outcome(EnterpriseValue $value): string
    {
        [$low, $high] = [BigDecimal::of($value->amount_from)->minus($value->cost ?? '0'), BigDecimal::of($value->amount_to)->minus($value->cost ?? '0')];

        return match (true) {
            $low->isPositive() => 'won',
            $high->isNegative() => 'lost',
            default => 'nothing',
        };
    }

    private function say(EnterpriseImprovement $one, int $seen, Amount $amount, ?User $by): EnterpriseImprovement
    {
        $today = $this->clock->today($one->legalEntity()->firstOrFail())->toDateString();
        $one->done_on !== null || throw new DecisionRefused('not_in_this_state', 409);
        $amount->untilDay < $today || throw new DecisionRefused('days_are_not_over');
        $write = function (EnterpriseImprovement $its) use ($amount, $by): array {
            $stands = $this->values->standing($its, EnterpriseValue::MEASURED);
            // What somebody said happened besides is not lost because the figure was read again.
            $this->values->write($its, EnterpriseValue::MEASURED, new Amount($amount->from, $amount->to, $amount->currency, $amount->cost ?? $stands?->cost ?? $this->values->standing($its, EnterpriseValue::CARRIED_OUT)?->cost, $amount->fromDay, $amount->untilDay, $amount->ground, $amount->beside ?? $stands?->beside, $amount->note), $by);

            return [];
        };

        return $this->improvements->move($one, $seen, 'measured', $by, $write, [EnterpriseImprovement::CARRIED_OUT, EnterpriseImprovement::VERIFIED]);
    }

    /** @throws DecisionRefused */
    private function whatCame(EnterpriseImprovement $one, LegalEntity $company): Amount
    {
        $done = $one->done_on?->toDateString() ?? throw new DecisionRefused('not_in_this_state', 409);

        if ($one->kind === EnterpriseImprovement::LEAK && $one->measure === null) {
            $came = $this->recovered->of($one);
            $came === null && throw new DecisionRefused('holds_no_money');

            return new Amount($came['amount'], $came['amount'], $came['currency'], null, $done, max($done, $this->clock->today($company)->subDay()->toDateString()), ['by' => Amount::CASES, 'amount' => $came['amount'], 'of' => $came['of']]);
        }

        $measure = $one->measure ?? throw new DecisionRefused('no_figure');
        $length = DateRange::of($measure['from'], $measure['to'])->days();
        // As many days as were agreed on, from the day after it was done.
        $from = max($measure['from'], $one->done_on->addDay()->toDateString());
        $to = CarbonImmutable::parse($from)->addDays($length - 1)->toDateString();
        $to < $this->clock->today($company)->toDateString() || throw new DecisionRefused('days_are_not_over');
        $after = $this->read($company, $measure['metric'], DateRange::of($from, $to));
        // Read again, for the days before may have been written down since.
        $before = $this->read($company, $measure['metric'], DateRange::of($measure['before']['from'], $measure['before']['to']));
        [$was, $is] = [self::money($before), self::money($after)];
        $was !== null && $is !== null || throw new DecisionRefused(MetricRegistry::has($measure['metric']) && ! MetricRegistry::get($measure['metric'])->isMoney() ? 'figure_is_no_money' : 'figure_was_not_read');
        $was->currency === $is->currency || throw new DecisionRefused('another_currency');
        $won = self::difference($before, $after, (bool) $measure['higher_is_better']);

        return new Amount($won, $won, $is->currency, null, $from, $to, ['by' => Amount::FIGURE, 'metric' => $measure['metric'], 'higher_is_better' => (bool) $measure['higher_is_better'], 'before' => $before, 'after' => $after]);
    }

    /** @return array<string, mixed>|null */
    private function movedFigure(EnterpriseValue $value, LegalEntity $company): ?array
    {
        $ground = $value->ground;

        if (! isset($ground['before'], $ground['after'])) {
            return null;
        }

        $before = $this->read($company, $ground['metric'], DateRange::of($ground['before']['from'], $ground['before']['to']));
        $after = $this->read($company, $ground['metric'], DateRange::of($ground['after']['from'], $ground['after']['to']));

        // A figure that cannot be read at the moment has not said anything else.
        if ($before['value'] === null || $after['value'] === null || (self::isSame($before, $ground['before']) && self::isSame($after, $ground['after']))) {
            return null;
        }

        return ['amount' => self::difference($before, $after, (bool) $ground['higher_is_better']), 'before' => $before['value'], 'after' => $after['value']];
    }

    /** @return array<string, mixed>|null */
    private function movedCases(EnterpriseValue $value, LegalEntity $company): ?array
    {
        $now = $this->recovered->amongThese((int) $company->id, $value->ground['of'] ?? [], $value->money());

        return $now === null || BigDecimal::of($now)->isEqualTo($value->ground['amount'] ?? $value->amount_from) ? null : ['amount' => $now];
    }

    private static function difference(array $before, array $after, bool $higherIsBetter): string
    {
        $moved = BigDecimal::of($after['value'])->minus($before['value']);

        return (string) ($higherIsBetter ? $moved : $moved->negated())->toScale(6, RoundingMode::HalfUp);
    }

    private static function isSame(array $one, array $other): bool
    {
        return BigDecimal::of($one['value'])->isEqualTo($other['value']);
    }

    private static function money(array $read): ?Money
    {
        return $read['metric'] === null ? null : Metric::fromKept($read['metric'])->money();
    }
}
