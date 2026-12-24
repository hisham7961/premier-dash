<?php

declare(strict_types=1);

namespace App\Domain\Legal\Governance;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Money\Money;
use App\Models\LegalDividendPayment;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\LegalGovernanceAct;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * What a dividend the owners decided on comes to for each of them: what they are due, what is held back
 * from it for the authority, what somebody wrote down as paid, and what nobody has.
 *
 * Nothing is paid here and nothing is kept here but the payments. The rest is read each time from the
 * decision, the register of owners and the approved rules, so a correction of any of them is a
 * correction of this.
 *
 * @phpstan-type Owner array{holding: LegalEntityFact, percentage: ?string, due: ?Metric, tax: ?Metric, after_tax: ?Metric, rule: ?array<string, mixed>, paid: Metric, held_back: Metric, left: ?Metric, over: ?Metric, differs: bool, payments: list<LegalDividendPayment>}
 */
final readonly class Dividend
{
    /** The owners decided on it, and it stands. */
    public const DUE = 'due';

    /** Still a draft, so nobody is due anything. */
    public const PROPOSED = 'proposed';

    /** Taken back, or another decision took its place. */
    public const ENDED = 'ended';

    /** What a reader has to know before relying on it, each with a sentence of its own. */
    public const NOTES = [
        'only_a_draft', 'no_longer_stands', 'any_day_would_do', 'record_day_to_come', 'by_the_rules_of_today', 'a_treaty_is_on_record',
        'day_of_payment_passed', 'paid_to_somebody_else',
    ];

    /** How many decisions back a dividend is followed through the ones that replaced each other. */
    private const LONGEST = 20;

    public function __construct(private RulesInForce $rules, private EntityClock $clock = new EntityClock) {}

    /**
     * Null for a decision that declares no dividend.
     *
     * @return array{state: string, total: Money, day: ?string, chosen: ?string, payable_on: ?string, because: ?string, unknown: ?string, notes: list<string>, owners: list<Owner>, others: list<LegalDividendPayment>, taken_back: list<LegalDividendPayment>, totals: array<string, ?Metric>}|null
     */
    public function of(LegalGovernanceAct $act, LegalEntity $entity): ?array
    {
        $today = $this->clock->today($entity)->toDateString();
        $split = DividendSplit::of($act, $today);

        if ($split === null) {
            return null;
        }

        $payableOn = ActField::dateIn((array) $act->particulars, 'payment_date');
        $tax = $split->because === null ? DividendTax::over($this->rules, $entity, $payableOn ?? $today) : null;
        $payments = self::paymentsOf($act);
        [$counted, $elsewhere] = self::byOwner($payments->whereNull('withdrawn_at'), $split);

        $owners = [];
        $treaties = false;

        foreach ($split->owners as $owner) {
            $asked = $tax === null || $owner['due'] === null ? null : $tax->from($owner['holding'], $owner['due']);
            $treaties = $treaties || ($asked['treaty'] ?? false);
            $owners[] = self::owner($owner, $asked, $counted->get((int) $owner['holding']->id, collect()), $split->total->currency);
        }

        $state = self::stateOf($act);
        $totals = self::totals($split, $owners, $payments->whereNull('withdrawn_at'));
        $isOpen = $totals['left'] === null || ! $totals['left']->isAvailable() || $totals['left']->money()?->isPositive() === true;

        return [
            'state' => $state,
            'total' => $split->total,
            'day' => $split->day,
            'chosen' => $split->chosen,
            'payable_on' => $payableOn,
            'because' => $split->because,
            'unknown' => $split->unknown,
            'notes' => array_keys(array_filter([
                'only_a_draft' => $state === self::PROPOSED,
                'no_longer_stands' => $state === self::ENDED,
                'any_day_would_do' => $split->because === null && $split->chosen === DividendSplit::ANY_DAY,
                'record_day_to_come' => $split->chosen === DividendSplit::RECORD_DAY && $split->day > $today,
                'by_the_rules_of_today' => $tax !== null && $payableOn === null,
                'a_treaty_is_on_record' => $treaties,
                'day_of_payment_passed' => $state === self::DUE && $payableOn !== null && $payableOn < $today && $isOpen,
                'paid_to_somebody_else' => $elsewhere !== [],
            ])),
            'owners' => $owners,
            'others' => $elsewhere,
            'taken_back' => $payments->whereNotNull('withdrawn_at')->values()->all(),
            'totals' => $totals,
        ];
    }

    /**
     * What is on record as paid of each of several dividends, for a list of them, and since when each
     * was on record itself.
     *
     * @param  Collection<int, LegalGovernanceAct>  $acts
     * @return array<int, array{paid: Metric, left: Metric, since: ?CarbonInterface}> by the number of the decision
     */
    public static function paidOf(Collection $acts): array
    {
        $dividends = $acts->where('kind', GovernanceActKind::DIVIDEND_DECLARATION);
        $told = [];

        if ($dividends->isEmpty()) {
            return $told;
        }

        // One decision may have replaced another after some of it was paid, and that part is still paid.
        $all = LegalGovernanceAct::query()
            ->whereIn('legal_entity_id', $dividends->pluck('legal_entity_id')->unique()->all())
            ->where('kind', GovernanceActKind::DIVIDEND_DECLARATION)
            ->get(['id', 'supersedes_act_id', 'recorded_at'])->keyBy('id');
        $before = $all->pluck('supersedes_act_id', 'id')->all();
        $payments = LegalDividendPayment::query()->standing()->whereIn('legal_governance_act_id', array_keys($before))->get()->groupBy('legal_governance_act_id');

        foreach ($dividends as $act) {
            $total = DividendSplit::totalOf($act);

            if ($total !== null) {
                $chain = self::chain((int) $act->id, $before);
                $made = collect($chain)->flatMap(static fn (int $id) => $payments->get($id, []))->where('currency', $total->currency);
                $told[(int) $act->id] = [
                    'paid' => self::paid($total->currency, $made),
                    'left' => self::left($total, $made),
                    'since' => $all->only($chain)->min('recorded_at'),
                ];
            }
        }

        return $told;
    }

    /**
     * Everything written down as paid under a decision and under the ones it replaced.
     *
     * @return Collection<int, LegalDividendPayment>
     */
    public static function paymentsOf(LegalGovernanceAct $act): Collection
    {
        $before = LegalGovernanceAct::query()
            ->where('legal_entity_id', $act->legal_entity_id)
            ->where('kind', GovernanceActKind::DIVIDEND_DECLARATION)
            ->pluck('supersedes_act_id', 'id')->all();

        return LegalDividendPayment::query()
            ->with(['holding', 'evidenceDocument.'.LegalDocument::FILED_UNDER, 'recordedBy'])
            ->where('legal_entity_id', $act->legal_entity_id)
            ->whereIn('legal_governance_act_id', self::chain((int) $act->id, $before))
            ->orderBy('paid_on')->orderBy('id')
            ->get()->toBase();
    }

    /**
     * What is left of an amount once what was paid and what was held back are taken off it.
     *
     * A payment that does not say what was held back leaves it open whether the rest is tax or is owed,
     * and the answer is then that nobody can tell.
     *
     * @param  Collection<int, LegalDividendPayment>  $payments
     */
    public static function left(Money $due, Collection $payments): Metric
    {
        $left = $due->minus(self::settled($due->currency, $payments));

        return match (true) {
            ! $left->isPositive() => Metric::ok(Money::zero($due->currency)),
            $payments->contains(static fn (LegalDividendPayment $one): bool => $one->tax_withheld === null) => Metric::missing(
                Unavailable::NOBODY_RECORDED_IT,
                'A payment on record does not say how much tax was held back from it, so what is left cannot be told.',
                'إحدى الدفعات المدوَّنة لا تذكر مقدار الضريبة المستقطعة منها، فلا يُعرف المتبقي.',
            ),
            default => Metric::ok($left),
        };
    }

    /**
     * What payments took off what was due, the tax that is known among them.
     *
     * @param  Collection<int, LegalDividendPayment>  $payments
     */
    public static function settled(string $currency, Collection $payments): Money
    {
        return $payments->reduce(
            static fn (Money $sum, LegalDividendPayment $one): Money => $sum->plus(Money::of((string) $one->amount, $currency))->plus(Money::of((string) ($one->tax_withheld ?? '0'), $currency)),
            Money::zero($currency),
        );
    }

    /**
     * @param  array{holding: LegalEntityFact, percentage: ?string, due: ?Money}  $owner
     * @param  array{tax: Metric, rule: ?array<string, mixed>, treaty: bool}|null  $asked
     * @param  Collection<int, LegalDividendPayment>  $payments
     * @return Owner
     */
    private static function owner(array $owner, ?array $asked, Collection $payments, string $currency): array
    {
        $due = $owner['due'];
        $tax = $asked['tax'] ?? null;
        $heldBack = self::heldBack($currency, $payments);
        $left = $due === null ? null : self::left($due, $payments);
        $beyond = $due === null ? null : self::settled($currency, $payments)->minus($due);

        return [
            'holding' => $owner['holding'],
            'percentage' => $owner['percentage'],
            'due' => $due === null ? null : Metric::ok($due),
            'tax' => $tax,
            'after_tax' => match (true) {
                $due === null || $tax === null => null,
                ! $tax->isAvailable() => Metric::missingAs($tax),
                default => Metric::estimated($due->minus($tax->money() ?? Money::zero($currency)), (string) $tax->basis, [], $tax->basisAr),
            },
            'rule' => $asked['rule'] ?? null,
            'paid' => self::paid($currency, $payments),
            'held_back' => $heldBack,
            'left' => $left,
            'over' => $beyond === null || ! $beyond->isPositive() ? null : Metric::ok($beyond),
            // Everything was paid, and what was held back is not what the rule comes to.
            'differs' => $payments->isNotEmpty() && $left?->money()?->isZero() === true && $tax?->money() !== null && $heldBack->money() !== null
                && $tax->money()->compareTo($heldBack->money()) !== 0,
            'payments' => $payments->values()->all(),
        ];
    }

    /**
     * @param  list<Owner>  $owners
     * @param  Collection<int, LegalDividendPayment>  $payments
     * @return array<string, ?Metric>
     */
    private static function totals(DividendSplit $split, array $owners, Collection $payments): array
    {
        $currency = $split->total->currency;
        $made = $payments->where('currency', $currency);
        $sum = static function (string $of) use ($split, $owners, $currency): ?Metric {
            if ($split->because !== null) {
                return null;
            }

            $total = Money::zero($currency);

            foreach ($owners as $owner) {
                $part = $owner[$of]?->money();

                if ($part === null) {
                    return Metric::missing(
                        Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                        'It is not known for every owner, so there is no figure for all of them.',
                        'ليس معروفاً لكل المالكين، فلا رقم يجمعهم.',
                    );
                }

                $total = $total->plus($part);
            }

            return Metric::estimated($total, 'What the approved rules come to for each owner, added up.', [], 'مجموع ما تعطيه القواعد المعتمدة لكل مالك.');
        };

        return [
            'tax' => $sum('tax'),
            'after_tax' => $sum('after_tax'),
            'paid' => self::paid($currency, $made),
            'held_back' => self::heldBack($currency, $made),
            'left' => self::left($split->total, $made),
        ];
    }

    /**
     * The payments of each owner of the day, and those made to somebody who was not one.
     *
     * @param  Collection<int, LegalDividendPayment>  $payments
     * @return array{0: Collection<int, Collection<int, LegalDividendPayment>>, 1: list<LegalDividendPayment>}
     */
    private static function byOwner(Collection $payments, DividendSplit $split): array
    {
        $holdings = array_map(static fn (array $owner): int => (int) $owner['holding']->id, $split->owners);
        $theirs = $payments->groupBy(static function (LegalDividendPayment $one) use ($holdings, $split): int {
            $now = $one->holding === null ? 0 : (int) DividendSplit::asItIsNow($one->holding)->id;

            return $one->currency === $split->total->currency && in_array($now, $holdings, true) ? $now : 0;
        });

        return [$theirs->except(0), array_values($theirs->get(0, collect())->all())];
    }

    /** @param  Collection<int, LegalDividendPayment>  $payments */
    private static function paid(string $currency, Collection $payments): Metric
    {
        return Metric::ok($payments->reduce(
            static fn (Money $sum, LegalDividendPayment $one): Money => $sum->plus(Money::of((string) $one->amount, $currency)), Money::zero($currency),
        ));
    }

    /** @param  Collection<int, LegalDividendPayment>  $payments */
    private static function heldBack(string $currency, Collection $payments): Metric
    {
        return $payments->contains(static fn (LegalDividendPayment $one): bool => $one->tax_withheld === null)
            ? Metric::missing(
                Unavailable::NOBODY_RECORDED_IT,
                'A payment on record does not say how much tax was held back from it.',
                'إحدى الدفعات المدوَّنة لا تذكر مقدار الضريبة المستقطعة منها.',
            )
            : Metric::ok($payments->reduce(
                static fn (Money $sum, LegalDividendPayment $one): Money => $sum->plus(Money::of((string) $one->tax_withheld, $currency)), Money::zero($currency),
            ));
    }

    private static function stateOf(LegalGovernanceAct $act): string
    {
        return match (true) {
            $act->record_state === LegalGovernanceAct::DRAFTED => self::PROPOSED,
            $act->record_state === LegalGovernanceAct::RECORDED && $act->superseded_by_act_id === null => self::DUE,
            default => self::ENDED,
        };
    }

    /**
     * A decision and the ones it replaced, one after the other.
     *
     * @param  array<int, int|string|null>  $before  the decision each one replaced
     * @return list<int>
     */
    private static function chain(int $id, array $before): array
    {
        $chain = [$id];

        while (($next = (int) ($before[$id] ?? 0)) !== 0 && ! in_array($next, $chain, true) && count($chain) < self::LONGEST) {
            $chain[] = $id = $next;
        }

        return $chain;
    }
}
