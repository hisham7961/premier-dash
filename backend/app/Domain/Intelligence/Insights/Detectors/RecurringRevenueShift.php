<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Insights\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Business\Subscriptions\SubscriptionMovement;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Support\Figures;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * Recurring revenue that fell over the period, and what took it down.
 *
 * §39 names *declining recurring revenue* and *increasing churn* among the observations it wants.
 * Both were impossible while the mirror held only today's figure: "declining" needs something to
 * decline from, and Odoo keeps no history of what a subscription was worth. They are possible now
 * because this platform observes that history for itself — and the whole character of this detector
 * follows from how that history is kept.
 *
 * **It reports a fall and names its cause from the bridge, not from a theory.** The five parts of
 * {@see SubscriptionMovement} reconcile to the two ends by construction, so when the book is smaller
 * at the end of the period the arithmetic itself says which of churn and contraction did the most
 * of it. That is not interpretation: churn is the amount on contracts that stopped billing and
 * contraction is the amount contracts lost while still billing, each measured against the same
 * observations. What the card does **not** say is *why* a customer left, which §39 forbids inventing.
 *
 * **A period the record does not reach is refused, not approximated.** The movement engine answers
 * `not_covered` for a period beginning before the first observation, and this returns that refusal
 * as an `Unavailable` rather than an empty list. An empty insight list reads as "recurring revenue
 * is holding steady", which is exactly the wrong thing to tell an owner whose history starts after
 * the period they are looking at.
 *
 * **A rise is reported too, and not as a finding.** §39 asks for *declining* recurring revenue, so
 * growth produces no card: an insight list is a list of things to look at, and a book that grew is
 * on the dashboard where it belongs. The card is produced only for a fall past the materiality
 * floor, and the floor is a share of the opening book rather than an amount, so it travels across
 * accounts of any size.
 */
final class RecurringRevenueShift implements Detector
{
    /** A fall smaller than this share of the opening book is noise, not news. */
    private const MATERIAL_PERCENT = '2';

    /** At or past this share of the opening book, the fall leads the page. */
    private const URGENT_PERCENT = '10';

    public function __construct(private readonly SubscriptionMovement $movement) {}

    public function key(): string
    {
        return 'recurring_revenue_shift';
    }

    public function permission(): ?string
    {
        // §27's `sales.view_subscriptions`, not the broad `sales.view` this detector was written
        // on before that key existed. The card states a figure from the recurring-revenue book,
        // which is what the narrower key is described to the owner as covering, and the report and
        // the metrics behind the same figures moved with it — a key that gates the report and not
        // the card announcing the same number on the home screen gates nothing. It refines
        // `sales.view`, so no role loses the card: every role holding the parent holds this.
        return Permissions::SALES_VIEW_SUBSCRIPTIONS;
    }

    public function detect(MetricContext $context, User $user): array|Unavailable
    {
        $bridge = $this->movement->bridge($context, $context->range);

        if ($bridge['available'] !== true) {
            /** @var array<string, mixed> $coverage */
            $coverage = $bridge['coverage'];

            return Unavailable::noObservedHistory(
                'subscription value',
                'قيمة الاشتراكات',
                $coverage['observed_from'] === null ? null : (string) $coverage['observed_from'],
            );
        }

        $opening = BigDecimal::of((string) $bridge['opening']);
        $closing = BigDecimal::of((string) $bridge['closing']);

        // Nothing was billing at either end: there is no book, so there is no decline in one.
        if ($opening->isZero() && $closing->isZero()) {
            return [];
        }

        $change = $closing->minus($opening);

        // §39 asks for declining recurring revenue. Growth is not a finding.
        if (! $change->isNegative()) {
            return [];
        }

        // A book that opened at nothing cannot fall; it can only have been nothing throughout,
        // which the branch above already returned. Guarded anyway because a share of nought is
        // not a number and this is the one place that could ask for one.
        if ($opening->isZero()) {
            return [];
        }

        $fall = $change->abs();
        $percent = $fall->multipliedBy(100)->dividedBy($opening, 1, RoundingMode::HalfUp);

        if ($percent->isLessThan(BigDecimal::of(self::MATERIAL_PERCENT))) {
            return [];
        }

        return [$this->insight($bridge, $fall, $percent)];
    }

    /**
     * @param  array<string, mixed>  $bridge
     */
    private function insight(array $bridge, BigDecimal $fall, BigDecimal $percent): Insight
    {
        $currency = (string) $bridge['currency'];
        /** @var array{opening:int, closing:int, new:int, expanded:int, contracted:int, churned:int, unchanged:int, customers_opening:int, customers_closing:int, customers_with_a_churned_contract:int, customers_lost:int} $counts */
        $counts = $bridge['counts'];
        $churned = BigDecimal::of((string) $bridge['churned']);
        $contraction = BigDecimal::of((string) $bridge['contraction']);

        // Which of the two took the most. The bridge reconciles, so this is arithmetic rather
        // than attribution: it says what the movement was made of and never why it happened.
        $driver = match (true) {
            $churned->isGreaterThan($contraction) => 'churn',
            $contraction->isGreaterThan($churned) => 'contraction',
            $churned->isZero() && $contraction->isZero() => 'none',
            default => 'both',
        };

        $money = static fn (BigDecimal $amount): string => (string) Figures::money((string) $amount, $currency);
        $share = (string) Figures::percent((string) $percent, 1);

        $cause = match ($driver) {
            'churn' => $counts['churned'].' subscription'.($counts['churned'] === 1 ? '' : 's')
                .' stopped billing, taking '.$money($churned).' a month with them'
                .($contraction->isPositive()
                    ? ', and a further '.$money($contraction).' went out of contracts that are '
                        .'still billing.'
                    : '.'),
            'contraction' => $money($contraction).' went out of contracts that are still billing'
                .($churned->isPositive()
                    ? ', and '.$counts['churned'].' stopped billing altogether, taking '
                        .$money($churned).' a month.'
                    : ' — none stopped billing.'),
            'both' => 'Churn and contraction each took '.$money($churned).' a month.',
            default => 'Neither churn nor contraction accounts for it, so the fall is in what was '
                .'added: fewer new subscriptions than the period opened with.',
        };

        $causeAr = match ($driver) {
            'churn' => 'توقّف '.Figures::inline((string) $counts['churned']).' اشتراكاً عن الفوترة، '
                .'فأخذت معها '.Figures::inline($money($churned)).' شهرياً'
                .($contraction->isPositive()
                    ? '، وخرج '.Figures::inline($money($contraction)).' أخرى من عقود ما تزال تُفوتر.'
                    : '.'),
            'contraction' => 'خرج '.Figures::inline($money($contraction)).' من عقود ما تزال تُفوتر'
                .($churned->isPositive()
                    ? '، وتوقّف '.Figures::inline((string) $counts['churned']).' عن الفوترة بالكلّية، '
                        .'فأخذ '.Figures::inline($money($churned)).' شهرياً.'
                    : ' — ولم يتوقّف أيٌّ منها عن الفوترة.')
                .'',
            'both' => 'أخذ كلٌّ من الانتهاء والانكماش '.Figures::inline($money($churned)).' شهرياً.',
            default => 'لا الانتهاء ولا الانكماش يفسّره، فالانخفاض في ما أُضيف: اشتراكات جديدة أقلّ '
                .'مما افتتحت به المدة.',
        };

        return new Insight(
            kind: $this->key(),
            severity: $percent->isGreaterThanOrEqualTo(BigDecimal::of(self::URGENT_PERCENT))
                ? Insight::URGENT
                : Insight::NOTABLE,
            title: [
                'en' => 'Recurring revenue fell '.$share.' over the period',
                'ar' => 'انخفض الإيراد المتكرر '.Figures::inline($share).' خلال المدة',
            ],
            body: [
                'en' => 'From '.$money(BigDecimal::of((string) $bridge['opening'])).' a month to '
                    .$money(BigDecimal::of((string) $bridge['closing'])).', a fall of '
                    .$money($fall).'. '.$cause,
                'ar' => 'من '.Figures::inline($money(BigDecimal::of((string) $bridge['opening'])))
                    .' شهرياً إلى '.Figures::inline($money(BigDecimal::of((string) $bridge['closing'])))
                    .'، بانخفاض '.Figures::inline($money($fall)).'. '.$causeAr,
            ],
            figures: [
                'opening_recurring' => (string) $bridge['opening'],
                'closing_recurring' => (string) $bridge['closing'],
                'recurring_change' => (string) $fall->negated(),
                'recurring_change_percent' => (string) $percent->negated(),
                'currency' => $currency,
                'new_recurring' => (string) $bridge['new'],
                'expansion_recurring' => (string) $bridge['expansion'],
                'contraction_recurring' => (string) $bridge['contraction'],
                'churned_recurring' => (string) $bridge['churned'],
                'subscriptions_churned' => $counts['churned'],
                'net_revenue_retention' => $bridge['rates']['net_revenue_retention'] ?? null,
                'gross_revenue_retention' => $bridge['rates']['gross_revenue_retention'] ?? null,
                // Which part of the bridge accounts for most of the fall. Arithmetic, not cause.
                'largest_component' => $driver,
            ],
            where: [
                'route' => '/subscriptions',
                'query' => [],
            ],
            method: [
                'en' => 'The opening and closing recurring book, measured from what this platform '
                    .'observed on '.$bridge['measured_from'].' and on '.$bridge['measured_to']
                    .'. Odoo keeps no history of what a subscription was worth, so the history is '
                    .'observed from each synchronisation onwards and never reconstructed: a period '
                    .'beginning before the first observation is refused rather than measured from a '
                    .'shorter one. Both ends are converted at the closing date\'s exchange rate so '
                    .'that a currency movement is not reported as a fall. New, expansion, '
                    .'contraction and churn reconcile the two ends exactly, which is how the '
                    .'largest component is identified — the card says what the movement was made '
                    .'of and never why it happened. Reported from a fall of '
                    .self::MATERIAL_PERCENT.'% of the opening book, and led as urgent from '
                    .self::URGENT_PERCENT.'%.',
                'ar' => 'دفتر الاشتراكات المتكرر عند الافتتاح والإقفال، مقيساً مما لاحظته هذه '
                    .'المنصة في '.Figures::inline((string) $bridge['measured_from']).' وفي '
                    .Figures::inline((string) $bridge['measured_to']).'. وأودو لا يحتفظ بتاريخ ما '
                    .'كان يساويه الاشتراك، فالتاريخ يُلاحَظ من كل مزامنة فصاعداً ولا يُعاد بناؤه: '
                    .'والمدة التي تبدأ قبل أول ملاحظة تُرفَض بدل قياسها على مدة أقصر. ويُحوَّل '
                    .'الطرفان بسعر الصرف في تاريخ الإقفال حتى لا يُعرض تحرّك العملة انخفاضاً. '
                    .'والجديد والتوسّع والانكماش والانتهاء تطابق الطرفين تماماً، وبذلك يُعرف أكبر '
                    .'مكوّن — فالبطاقة تقول ممّ تألّف التحرّك ولا تقول لماذا وقع. ويُعرض من انخفاض '
                    .Figures::inline(self::MATERIAL_PERCENT).'% من دفتر الافتتاح، ويتصدّر عاجلاً من '
                    .Figures::inline(self::URGENT_PERCENT).'%.',
            ],
            direction: Insight::DOWN,
            companyIds: [],
            weight: (float) (string) $percent,
            period: [
                'start' => (string) $bridge['measured_from'],
                'end' => (string) $bridge['measured_to'],
            ],
            action: match ($driver) {
                'churn' => [
                    'en' => 'Read which accounts stopped billing and when each was last invoiced '
                        .'before concluding anything about why.',
                    'ar' => 'اقرأ أيّ الحسابات توقّفت عن الفوترة ومتى فُوتر كلٌّ منها آخر مرة قبل '
                        .'استنتاج أيّ شيء عن السبب.',
                ],
                'contraction' => [
                    'en' => 'Read which contracts shrank and whether a plan change or a discount '
                        .'was recorded against each.',
                    'ar' => 'اقرأ أيّ العقود انكمشت وهل سُجّل تغيير خطة أو خصم على كلٍّ منها.',
                ],
                default => [
                    'en' => 'Read the movement breakdown to see which part of the book moved.',
                    'ar' => 'اقرأ تفصيل الحركة لترى أيّ جزء من الدفتر تحرّك.',
                ],
            },
            report: ['id' => 'sales_orders'],
            limitations: self::limitations($bridge),
        );
    }

    /**
     * @param  array<string, mixed>  $bridge
     * @return list<array{en: string, ar: string}>
     */
    private static function limitations(array $bridge): array
    {
        /** @var array<string, mixed> $coverage */
        $coverage = $bridge['coverage'];

        $limitations = [
            [
                'en' => 'Measured from observations this platform records as it synchronises, '
                    .'because Odoo keeps no history of a subscription\'s value. Nothing before the '
                    .'first observation is reconstructed.',
                'ar' => 'مقيس من ملاحظات تسجّلها هذه المنصة أثناء المزامنة، لأن أودو لا يحتفظ بتاريخ '
                    .'قيمة الاشتراك. ولا يُعاد بناء شيء قبل أول ملاحظة.',
            ],
            [
                'en' => 'A contract Odoo has paused is out of the billing book and leaves it as '
                    .'churn, because a paused contract bills nothing. It returns as new if it '
                    .'resumes.',
                'ar' => 'والعقد الذي أوقفه أودو خارج دفتر الفوترة ويغادره انتهاءً، لأن العقد '
                    .'الموقوف لا يُفوتر شيئاً. ويعود جديداً إن استؤنف.',
            ],
            [
                'en' => 'A contract Odoo has renewed into a successor does not leave the book as '
                    .'churn where Odoo records the link between the two: the pair is read as one '
                    .'continuing contract and only the difference between them is reported, as '
                    .'expansion or contraction. `counts.renewed` is how many were read that way. '
                    .'Where the link is not recorded — a database whose Odoo does not carry the '
                    .'field, or a successor outside the companies being measured — the whole '
                    .'amount still leaves as churn and arrives as new; `counts.renewed_unlinked` '
                    .'is how many, and where that residue reaches a tenth of the contracts that '
                    .'closed the four retention rates are withheld rather than published.',
                'ar' => 'والعقد الذي جدّده أودو إلى عقد لاحق لا يغادر الدفتر انتهاءً حيث يسجّل '
                    .'أودو الرابط بينهما: فيُقرأ الزوج عقداً واحداً مستمراً ولا يُعرض إلا الفرق '
                    .'بينهما توسّعاً أو انكماشاً. و`counts.renewed` هو عدد ما قُرئ هكذا. وحيث لا '
                    .'يكون الرابط مسجّلاً — قاعدة لا يحمل أودو فيها الحقل، أو خلف خارج الشركات '
                    .'المقيسة — يغادر المبلغ كاملاً انتهاءً ويصل جديداً، و'
                    .'`counts.renewed_unlinked` هو عددها، وحيث يبلغ هذا الباقي عُشر العقود التي '
                    .'أُقفلت تُحجَب معدّلات الاحتفاظ الأربعة بدل نشرها.',
            ],
            [
                'en' => 'Contractual recurring revenue, which is not recognised revenue, invoices '
                    .'or cash collected.',
                'ar' => 'إيراد متكرر تعاقدي، وليس إيراداً معترَفاً به ولا فواتير ولا نقداً محصَّلاً.',
            ],
        ];

        /*
         * The two retention rates on this card are null because the bridge withheld all four —
         * the owner's decision of 2026-12-19, applied where more than a tenth of the contracts
         * that closed are renewals with no matchable successor. The card itself stands: its
         * subject is the opening and closing book and the four amounts that reconcile them, none
         * of which the residue touches. What the reader must not do is read two empty rates as
         * two measured noughts, so the bridge's own sentence is carried through verbatim.
         */
        if (($bridge['rates_withheld'] ?? false) === true) {
            $limitations[] = [
                'en' => 'The retention rates beside this card are withheld, not nought. '
                    .(string) $bridge['rates_reason'],
                'ar' => 'ومعدّلات الاحتفاظ المجاورة لهذه البطاقة محجوبة لا صفر. '
                    .(string) $bridge['rates_reason_ar'],
            ];
        }

        if (($coverage['state'] ?? null) === 'partial') {
            $limitations[] = [
                'en' => 'The record does not cover the whole period: it is measured from '
                    .$bridge['measured_from'].' rather than from the start of the period, and '
                    .$coverage['gap_days'].' days inside it were not observed at all.',
                'ar' => 'والسجلّ لا يغطّي المدة كلها: فهو مقيس من '
                    .Figures::inline((string) $bridge['measured_from']).' لا من بداية المدة، و'
                    .Figures::inline((string) $coverage['gap_days']).' يوماً داخلها لم تُلاحَظ أصلاً.',
            ];
        }

        /*
         * `subscriptions`, not `count`. Both subscription engines spell it that way — see
         * `SubscriptionMovement::listUnconvertible()` and the docblock on `RenewalSchedule`'s —
         * and reading the wrong key here did not misreport anything, it threw: PHP raises a
         * warning for an undefined array key, Laravel's handler turns a reported warning into an
         * `ErrorException`, and `InsightEngine` catches every `Throwable` and substitutes "this
         * check failed to run". The card vanished, on exactly the accounts holding a currency
         * with no rate. The annotation below used to say `count`, which is how the mistake
         * survived static analysis.
         *
         * @var list<array{currency: string, subscriptions: int}> $unconvertible
         */
        $unconvertible = $bridge['unconvertible'];

        if ($unconvertible !== []) {
            $named = implode(', ', array_map(
                static fn (array $row): string => $row['subscriptions'].' in '.$row['currency'],
                $unconvertible,
            ));

            $limitations[] = [
                'en' => 'Some contracts had no exchange rate on the dates measured ('.$named
                    .') and are left out of every figure here rather than converted at a rate '
                    .'nobody recorded.',
                'ar' => 'وبعض العقود بلا سعر صرف في التواريخ المقيسة ('.Figures::inline($named)
                    .') وهي مستبعَدة من كل رقم هنا بدل تحويلها بسعر لم يسجّله أحد.',
            ];
        }

        if ($bridge['reconciles'] !== true) {
            $limitations[] = [
                'en' => 'The five components do not reconcile to the two ends exactly, which '
                    .'should not happen: treat the breakdown as indicative and report it.',
                'ar' => 'والمكوّنات الخمسة لا تطابق الطرفين تماماً، وهذا ما لا ينبغي أن يقع: '
                    .'فعامِل التفصيل كاستئناس وأبلِغ عنه.',
            ];
        }

        return $limitations;
    }
}
