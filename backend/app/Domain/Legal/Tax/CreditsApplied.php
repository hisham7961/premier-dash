<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\LegalTaxCredit;
use Illuminate\Database\Eloquent\Collection;

/**
 * What the credits on the register do to a computed liability — V4 R10.16, the half that is read.
 *
 * Three figures and never one: the liability before any credit, the credit applied, and the
 * liability after it. A reader handed only the last cannot tell a small liability from a large one
 * that a great deal was claimed against, and an auditor asks a different question about each.
 *
 * ## A credit counts only when nothing about it is in doubt
 *
 * Approved and still carried, claimed against this tax in the jurisdiction whose rules made the
 * estimate, stated in the estimate's currency, wholly inside its period, and settled as eligible.
 * Anything else is set aside and **listed with every reason it was**. A credit that only went
 * missing from the arithmetic would read as one nobody had recorded.
 *
 * A credit whose eligibility nobody has settled is listed on its own, because it is the one that
 * asks somebody for something. The others are answers.
 *
 * ## A credit that runs outside the period is left out whole
 *
 * Nothing recorded says how much of a year's credit belongs to its first quarter, and dividing it
 * by the day would be a rule nobody approved. Asked for a period that holds all of it, it counts.
 *
 * ## A liability is not taken below nought
 *
 * What the estimate could not absorb is its own figure. Whether an unused credit carries forward,
 * is paid back or lapses is a law's to say, and no kind of rule here states it.
 *
 * ## The three figures add up as they are read
 *
 * The arithmetic is done on the figures as published, at the currency's own scale. Subtracting at
 * six places and rounding each result on its own prints three numbers that miss by a thousandth,
 * on the one block whose whole purpose is that a reader can check the subtraction.
 *
 * ## Tax paid in another country counts up to the limit of an approved rule
 *
 * Where the tax is one on a profit, {@see CreditsAbroad} says of each credit that names a country
 * whether it counts, and of each country how much at most.
 */
final class CreditsApplied
{
    /** Nobody has settled whether the business is entitled to it. The one reason that asks for work. */
    public const ELIGIBILITY_UNCERTAIN = 'eligibility_uncertain';

    /** Settled, and the answer was no. */
    public const INELIGIBLE = 'ineligible';

    public const ANOTHER_JURISDICTION = 'another_jurisdiction';

    public const ANOTHER_CURRENCY = 'another_currency';

    /** The estimate has no currency of its own, so nothing can be said to be in the same one. */
    public const LIABILITY_CURRENCY_UNKNOWN = 'liability_currency_unknown';

    /** Some of the credit's days are outside the period asked about. */
    public const COVERS_A_DIFFERENT_PERIOD = 'covers_a_different_period';

    /** @var array<string, array{0: string, 1: string}> Why a credit was set aside, in both languages. */
    private const WHY = [
        self::ELIGIBILITY_UNCERTAIN => [
            'Nobody has settled whether the business is entitled to this credit, so it reduces nothing until somebody does.',
            'لم يحسم أحدٌ أهلية المنشأة لهذا الائتمان، فلا يخفّض شيئاً حتى تُحسم.',
        ],
        self::INELIGIBLE => [
            'It was settled that the business is not entitled to this credit.',
            'حُسم أن المنشأة غير مؤهلة لهذا الائتمان.',
        ],
        self::ANOTHER_JURISDICTION => [
            'This entity is not recorded in the jurisdiction the credit is claimed in, so this estimate was not made under that jurisdiction\'s rules.',
            'هذا الكيان غير مسجَّل في الولاية القضائية التي يُطالَب فيها بالائتمان، فلم يُحتسب هذا التقدير بقواعدها.',
        ],
        self::ANOTHER_CURRENCY => [
            'The credit is stated in another currency than the estimate, and a claim is not converted here.',
            'الائتمان مذكور بعملة غير عملة التقدير، ولا تُحوَّل المطالبات هنا.',
        ],
        self::LIABILITY_CURRENCY_UNKNOWN => [
            'The entity has no single currency an estimate could be stated in, so nothing can be taken from it.',
            'لا توجد للكيان عملة واحدة يُذكر بها التقدير، فلا يمكن خصم شيء منه.',
        ],
        self::COVERS_A_DIFFERENT_PERIOD => [
            'The credit covers days outside this period, and nothing recorded says how much of it belongs inside.',
            'يغطّي الائتمان أياماً خارج هذه الفترة، ولا يبيّن أي سجل كم منه يخصّها.',
        ],
    ];

    /** What an after figure is not, where the tax is one a business also pays on what it buys. */
    private const SALES_TAX_NOTE = [
        'This estimate is the tax on the period\'s sales alone. Tax already paid on purchases is not in it, so what is left after credits is not the amount payable.',
        'هذا التقدير هو الضريبة على مبيعات الفترة وحدها، ولا تدخل فيه الضريبة المدفوعة على المشتريات، فما يبقى بعد الائتمانات ليس المبلغ الواجب سداده.',
    ];

    /**
     * One liability, the credits against it, and what is left.
     *
     * `$liability` is the figure before it is withheld from anybody, because whether a reader may
     * see it is settled here for the whole block.
     *
     * @param  ?string  $currency  what a figure about this entity is stated in, where the liability
     *                             itself is unavailable and so cannot say
     * @param  ?int  $place  the jurisdiction the liability is owed in, where it is not the entity's own
     * @param  list<int>|null  $elsewhere  jurisdictions whose credits are listed with a liability of
     *                                     their own; null where every other one's are
     * @param  CreditsAbroad|null  $abroad  what a rule says of tax paid in other countries, for a tax on a profit
     * @return array{
     *     liability_before_credits: Metric, credits_applied: Metric, liability_after_credits: Metric,
     *     credit_unused: Metric, counted: ?list<array<string, mixed>>,
     *     review_required: ?list<array<string, mixed>>, excluded: ?list<array<string, mixed>>,
     *     limits: ?list<array<string, mixed>>, note: ?string, note_ar: ?string,
     * }
     */
    public function against(
        LegalEntity $entity,
        string $tax,
        string $from,
        string $to,
        Metric $liability,
        ?string $currency,
        TaxDisclosure $disclosure,
        ?int $place = null,
        ?array $elsewhere = [],
        ?CreditsAbroad $abroad = null,
    ): array {
        $place ??= $entity->jurisdiction_id === null ? null : (int) $entity->jurisdiction_id;
        [$note, $noteAr] = in_array($tax, TaxType::VALUE_ADDED, true) ? self::SALES_TAX_NOTE : [null, null];

        if (! $disclosure->modelled) {
            $withheld = $disclosure->withheldFromTheEstimate();

            return [
                'liability_before_credits' => $withheld,
                'credits_applied' => $withheld,
                'liability_after_credits' => $withheld,
                'credit_unused' => $withheld,

                // The lists too, and as null. A credit set aside still states an amount, and an
                // empty list would tell this reader that there are none.
                'counted' => null,
                'review_required' => null,
                'excluded' => null,
                'limits' => null,
                'note' => $note,
                'note_ar' => $noteAr,
            ];
        }

        $before = $liability->isAvailable() ? $liability->money()?->rounded() : null;
        $currency = $before?->currency ?? $currency;

        $counted = [];
        $review = [];
        $excluded = [];
        $standing = [];
        $asked = [];

        foreach ($this->creditsOn($entity, $tax, $from, $to) as $credit) {
            $in = (int) $credit->jurisdiction_id;

            if ($in !== $place && ($elsewhere === null || in_array($in, $elsewhere, true))) {
                continue;
            }

            $asked[] = [$credit, self::reasonsAgainst($credit, $place, $from, $to, $currency)];
        }

        // Those nothing on the register itself keeps out. A limit for all other countries is of all of them.
        $claims = array_column(array_filter($asked, static fn (array $one): bool => $one[1] === []), 0);

        foreach ($asked as [$credit, $reasons]) {
            // Only this place's rules are asked, so one claimed elsewhere is not held against them.
            $reasons = [...$reasons, ...((int) $credit->jurisdiction_id === $place ? $abroad?->whyNot($credit, $claims) ?? [] : [])];
            $row = self::publish($credit, $reasons, $reasons === [] ? $abroad?->remarkOn($credit) : null);

            if ($reasons === []) {
                $counted[] = $row;
                $standing[] = $credit;
            } elseif (in_array(self::ELIGIBILITY_UNCERTAIN, array_column($reasons, 'code'), true)) {
                $review[] = $row;
            } else {
                $excluded[] = $row;
            }
        }

        [$claimed, $limits] = $abroad?->within($standing) ?? [array_map(static fn (LegalTaxCredit $credit): Money => $credit->money()->rounded(), $standing), []];

        return [
            // The estimate again, without the rates behind it: those are on the estimate itself, and
            // a period of many kinds of sale would send them twice.
            'liability_before_credits' => $before === null
                ? $liability
                : Metric::estimated($before, (string) $liability->basis, basisAr: $liability->basisAr),
            ...self::figures($liability, $before, $claimed, self::beyond($limits), [count($counted), count($review), count($excluded)], [$note, $noteAr]),
            'counted' => $counted,
            'review_required' => $review,
            'excluded' => $excluded,
            'limits' => $limits,
            'note' => $note,
            'note_ar' => $noteAr,
        ];
    }

    /**
     * What was claimed above the limits of approved rules, or null where that is nothing.
     *
     * @param  list<array<string, mixed>>  $limits
     */
    private static function beyond(array $limits): ?Money
    {
        $beyond = null;

        foreach ($limits as $limit) {
            $over = $limit['claimed']->money()->minus($limit['counted']->money());
            $beyond = $over->isZero() ? $beyond : ($beyond?->plus($over) ?? $over);
        }

        return $beyond;
    }

    /**
     * What was taken, what is left, and what could not be used.
     *
     * @param  list<Money>  $claimed  what counts, once the limits were looked at
     * @param  Money|null  $beyond  what was claimed above them
     * @param  array{0: int, 1: int, 2: int}  $howMany  counted, waiting for their eligibility, set aside
     * @param  array{0: ?string, 1: ?string}  $note
     * @return array{credits_applied: Metric, liability_after_credits: Metric, credit_unused: Metric}
     */
    private static function figures(
        Metric $liability,
        ?Money $before,
        array $claimed,
        ?Money $beyond,
        array $howMany,
        array $note,
    ): array {
        [$counted, $toReview, $excluded] = $howMany;
        $nothingOnTheRegister = $claimed === [] && $toReview === 0 && $excluded === 0;
        $noCredit = Metric::unavailable(Unavailable::NO_CREDIT_ON_REGISTER);

        if ($before === null) {
            // Nothing to take a credit from. The liability's own reason stands for all of it: it is
            // the sentence that says what is missing, and "no credit applied" would not be.
            return [
                'credits_applied' => $nothingOnTheRegister ? $noCredit : $liability,
                'liability_after_credits' => $liability,
                'credit_unused' => $nothingOnTheRegister ? $noCredit : $liability,
            ];
        }

        $total = array_reduce(
            $claimed,
            static fn (Money $sum, Money $credit): Money => $sum->plus($credit),
            Money::zero($before->currency),
        );
        $room = $before->isPositive() ? $before : Money::zero($before->currency);
        $applied = $total->compareTo($room) > 0 ? $room : $total;
        $unused = $total->minus($applied);

        [$basis, $basisAr] = self::estimateBasis($liability, $note);

        $after = $nothingOnTheRegister
            ? Metric::estimated(
                $before,
                'No credit against this tax is on the register for this period, so this is the estimate itself. '.$basis,
                basisAr: 'لا يوجد في السجل ائتمان على هذه الضريبة لهذه الفترة، فهذا هو التقدير نفسه. '.$basisAr,
            )
            : Metric::estimated(
                $before->minus($applied),
                'The estimate less the credits applied to it, and no more certain than the estimate. '.$basis,
                basisAr: 'التقدير ناقص الائتمانات المطبَّقة عليه، وليس أوثق من التقدير نفسه. '.$basisAr,
            );

        if ($nothingOnTheRegister) {
            return ['credits_applied' => $noCredit, 'liability_after_credits' => $after, 'credit_unused' => $noCredit];
        }

        $taken = 'Approved credits counted: '.$counted.'. Waiting for their eligibility to be settled: '
            .$toReview.'. Set aside for another reason: '.$excluded.'.';
        $takenAr = 'الائتمانات المعتمدة المحتسبة: '.$counted.'. المنتظرة حسم أهليتها: '.$toReview
            .'. المستبعدة لسبب آخر: '.$excluded.'.';

        if (! $total->isZero() && ! $before->isPositive()) {
            $taken .= ' The estimate is not above nought, so there is nothing for a credit to reduce.';
            $takenAr .= ' والتقدير ليس فوق الصفر، فلا شيء ليخفّضه ائتمان.';
        } elseif (! $unused->isZero()) {
            $taken .= ' They come to more than the estimate, so only as much as it holds was taken.';
            $takenAr .= ' ويتجاوز مجموعها التقدير، فلم يُؤخذ منها إلا بقدره.';
        }

        if ($beyond !== null) {
            $taken .= ' Of the tax paid in other countries, only what an approved rule lets count was taken.';
            $takenAr .= ' ومن الضريبة المدفوعة في دول أخرى لم يُؤخذ إلا ما تسمح قاعدة معتمدة باحتسابه.';
            $unused = $unused->plus($beyond);
        }

        return [
            'credits_applied' => Metric::estimated($applied, $taken, basisAr: $takenAr),
            'liability_after_credits' => $after,
            'credit_unused' => $unused->isZero()
                ? Metric::estimated(
                    $unused,
                    'Nothing that counted was left over.',
                    basisAr: 'لم يتبقَّ شيء مما احتُسب.',
                )
                : Metric::estimated(
                    $unused,
                    ($beyond === null ? 'What was claimed and the estimate could not take.' : 'What was claimed and could not be taken: it is above the limit of an approved rule, or more than the estimate holds.')
                        .' Whether it carries forward, is paid back or lapses is not stated by any approved rule here.',
                    basisAr: ($beyond === null ? 'ما جرت المطالبة به ولم يستوعبه التقدير.' : 'ما جرت المطالبة به ولم يمكن أخذه، لأنه فوق حدّ قاعدة معتمدة أو أكثر مما في التقدير.')
                        .' ولا توجد هنا قاعدة معتمدة تبيّن هل يُرحَّل أم يُردّ أم يسقط.',
                ),
        ];
    }

    /**
     * The estimate's own basis, and what the figure is not.
     *
     * On the after figure as well as beside it. An estimate that covered part of a period says so
     * in its basis, and a figure copied out of this block has to carry that with it.
     *
     * @param  array{0: ?string, 1: ?string}  $note
     * @return array{0: string, 1: string}
     */
    private static function estimateBasis(Metric $liability, array $note): array
    {
        return [
            trim($liability->basis.' '.$note[0]),
            trim(($liability->basisAr ?? $liability->basis).' '.$note[1]),
        ];
    }

    /**
     * The credits a reader of this period is owed an answer about.
     *
     * Those that share a day with it, and not only those that fit it: one that fits badly has to be
     * named as left out. Read through the model, so the legal scope decides what is reachable here
     * exactly as it does on the register.
     *
     * @return Collection<int, LegalTaxCredit>
     */
    private function creditsOn(LegalEntity $entity, string $tax, string $from, string $to): Collection
    {
        // Read for all taxes and periods at once: a page asks for each of them, and most entities have none.
        return app(LegalEntityContext::class)->once('credits of '.$entity->id, static fn (): Collection => LegalTaxCredit::query()
            ->where('legal_entity_id', $entity->id)
            ->current()
            ->with('taxedIn')
            ->orderBy('period_from')
            ->orderBy('id')
            ->get())
            ->filter(static fn (LegalTaxCredit $credit): bool => $credit->tax_type === $tax
                && $credit->period_from->toDateString() <= $to && $credit->period_to->toDateString() >= $from)
            ->values();
    }

    /**
     * Everything that keeps this credit out of the figure. Empty when it counts.
     *
     * All of them and not the first. Settling the eligibility of a credit that is also in another
     * currency changes nothing here, and somebody about to go and settle it should know.
     *
     * @return list<array{code: string, reason: string, reason_ar: string}>
     */
    private static function reasonsAgainst(
        LegalTaxCredit $credit,
        ?int $place,
        string $from,
        string $to,
        ?string $currency,
    ): array {
        $eligibility = match ($credit->eligibility) {
            LegalTaxCredit::ELIGIBLE => null,
            LegalTaxCredit::INELIGIBLE => self::INELIGIBLE,

            // `uncertain`, and anything this does not recognise: neither is a yes.
            default => self::ELIGIBILITY_UNCERTAIN,
        };

        return array_map(static fn (string $reason): array => [
            'code' => $reason,
            'reason' => self::WHY[$reason][0],
            'reason_ar' => self::WHY[$reason][1],
        ], array_values(array_filter([
            $eligibility,
            (int) $credit->jurisdiction_id === $place ? null : self::ANOTHER_JURISDICTION,
            match (true) {
                $currency === null => self::LIABILITY_CURRENCY_UNKNOWN,
                strtoupper((string) $credit->currency_code) !== $currency => self::ANOTHER_CURRENCY,
                default => null,
            },
            $credit->period_from->toDateString() >= $from && $credit->period_to->toDateString() <= $to
                ? null
                : self::COVERS_A_DIFFERENT_PERIOD,
        ])));
    }

    /**
     * @param  list<array{code: string, reason: string, reason_ar: string}>  $reasons
     * @param  array{en: string, ar: string}|null  $remark  what is said of one that counts
     * @return array<string, mixed>
     */
    private static function publish(LegalTaxCredit $credit, array $reasons, ?array $remark): array
    {
        return [
            'credit_id' => (int) $credit->id,
            'period' => [
                'from' => $credit->period_from->toDateString(),
                'to' => $credit->period_to->toDateString(),
            ],
            'amount' => Metric::estimated(
                $credit->money(),
                (string) $credit->eligibility_basis,
                basisAr: (string) $credit->eligibility_basis_ar,
            ),
            'eligibility' => (string) $credit->eligibility,

            // What kind of document proves it, and whether anybody wrote down where it is. The
            // reference itself stays on the row: it is usually the number on an authority's letter.
            'evidence_kind' => $credit->evidence_kind,
            'evidence_is_referenced' => $credit->evidence_reference !== null,
            'taxed_in' => $credit->taxedIn === null ? null : [
                'id' => (int) $credit->taxedIn->id, 'name' => (string) $credit->taxedIn->name, 'name_ar' => (string) ($credit->taxedIn->name_ar ?? $credit->taxedIn->name),
            ],
            'reasons' => $reasons,
            'remark' => $remark['en'] ?? null,
            'remark_ar' => $remark['ar'] ?? null,
        ];
    }
}
