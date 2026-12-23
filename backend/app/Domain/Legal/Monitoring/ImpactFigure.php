<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\FiscalAnchor;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Packs\DraftEvidence;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleChange;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleWords;
use App\Domain\Legal\Rules\SupposedLaw;
use App\Domain\Legal\Tax\DoubleTaxRelief;
use App\Domain\Legal\Tax\ProfitBand;
use App\Domain\Legal\Tax\ProfitDivision;
use App\Domain\Legal\Tax\ProfitTaxPlaces;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxByRule;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxesByRule;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Money\Money;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalChangeRecommendation;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\LegalSourceChange;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What changed rules would have come to for one entity, on what it already has on record.
 *
 * Each tax is worked out twice by the code that works it out everywhere else, once under the wording in
 * force and once under the one proposed, and the figure is the difference. A rate nobody wrote down, a
 * limit, a penalty or a rate that ends has no such figure, and each is named with the reason: a change
 * nobody can put an amount on has an unknown cost, not a cost of nothing.
 */
final readonly class ImpactFigure
{
    public function __construct(private TaxesByRule $taxes, private EntityClock $clock) {}

    /** @return array<string, mixed> as {@see self::ofChanges()} gives it */
    public function for(LegalSourceChange $change, LegalEntity $entity, ?string $from, ?string $to, User $reader): array
    {
        return $this->ofChanges($this->proposed($change), $entity, $from, $to, $reader, [
            'Nobody has recorded a new rate for this change.',
            'لم يسجّل أحد نسبة جديدة لهذا التغيير.',
        ]);
    }

    /**
     * What several changes would have come to together, each of them, and the ones no amount is worked out for.
     *
     * @param  list<RuleChange>  $changes
     * @param  ?string  $from  the period to look at, or null for a year: the last twelve whole months, and for a
     *                         tax on profit the company's last whole year where it is known when that opens
     * @param  array{0: string, 1: string}  $none  what to say where nothing changes, in English and in Arabic
     * @return array{
     *     period: array{from: string, to: string}, law_of: string|null, currency: string|null, total: Metric,
     *     taxes: list<array<string, mixed>>, rules: list<array<string, mixed>>, without_an_amount: list<array<string, mixed>>,
     * }
     */
    public function ofChanges(array $changes, LegalEntity $entity, ?string $from, ?string $to, User $reader, array $none): array
    {
        $today = $this->clock->today($entity);
        $asked = $from !== null && $to !== null;
        $period = $asked ? ['from' => $from, 'to' => $to] : [
            'from' => $today->startOfMonth()->subMonths(12)->toDateString(), 'to' => $today->startOfMonth()->subDay()->toDateString(),
        ];
        $counted = [];
        $without = [];

        foreach ($changes as $change) {
            $why = $change->whyNoAmount()
                ?? ($this->asksWhatIsKept($change, $entity, $reader, $today) ? 'withheld' : $this->taxes->withheldFrom($change->tax(), $reader));

            if ($why === null) {
                $counted[] = $change;
            } else {
                $without[] = self::withoutAnAmount($change, $why);
            }
        }

        $may = TaxDisclosure::visibleTo($reader);
        $day = self::dayOf($counted, $today);
        $answer = static fn (Metric $total, ?string $currency = null, array $taxes = []): array => [
            'period' => count($taxes) === 1 ? $taxes[0]['period'] : $period,
            // Whose law stands for the rest of the rules, on both sides of the difference.
            'law_of' => $taxes === [] ? null : $day,
            'currency' => $currency,
            'total' => $total,
            'taxes' => array_map(static fn (array $tax): array => array_diff_key($tax, ['rules' => true]), $taxes),
            'rules' => array_merge(...array_column($taxes, 'rules')),
            'without_an_amount' => $without,
        ];

        if (! $may->recorded || ! $may->modelled) {
            return $answer($may->recorded ? $may->withheldFromTheEstimate() : $may->withheldFromTheRecord());
        }

        if ($counted === []) {
            return $answer($without === [] ? Metric::unavailable(Unavailable::NOTHING_TO_COMPARE, $none[0], [], $none[1]) : Metric::missing(
                Unavailable::NOTHING_TO_COMPARE,
                'No amount is worked out for what changes here. That is not a cost of nought: each change is listed with the reason.',
                'لا يُحتسب مبلغ لما يتغير هنا. وليس ذلك تكلفة صفراً، فكل تغيير مذكور مع سببه.',
            ));
        }

        $taxes = [];

        foreach (self::byTaxAndPlace($counted, $entity, $day) as [$place, $together]) {
            $isOnProfit = $together[0]->tax() === TaxType::CORPORATE_INCOME;

            $taxes[] = $this->compared($place, $together, $counted, $entity, ! $asked && $isOnProfit ? self::lastYearOf($entity, $today) ?? $period : $period, $day);
        }

        return $answer(...[...self::together($taxes), $taxes]);
    }

    /**
     * The changes that move one tax in one place, which are worked out at once: a rate that falls as a
     * relief ends is one difference and not two.
     *
     * @param  list<RuleChange>  $changes
     * @return array<string, array{0: Jurisdiction, 1: non-empty-list<RuleChange>}>
     */
    private static function byTaxAndPlace(array $changes, LegalEntity $entity, string $on): array
    {
        $found = [];

        foreach ($changes as $change) {
            foreach (self::placesMovedBy($change, $entity, $on) as $place) {
                $found[$change->tax().' '.$place->id] = [$place, [...($found[$change->tax().' '.$place->id][1] ?? []), $change]];
            }
        }

        return $found;
    }

    /**
     * Whose tax a change moves: that of the place whose rule it is, or, where a country says how a profit
     * is divided between its parts, the tax of each part this entity is taxed in and none of its own.
     *
     * @return non-empty-list<Jurisdiction>
     */
    private static function placesMovedBy(RuleChange $change, LegalEntity $entity, string $on): array
    {
        /** @var Jurisdiction $own */
        $own = $change->place();
        $found = [];

        foreach (array_filter([$change->was, $change->now]) as $wording) {
            if (($wording->outcome['for_its_parts'] ?? null) !== true) {
                $found[(int) $own->id] = $own;

                continue;
            }

            foreach (ProfitTaxPlaces::of($entity, $on)->taxing as $place) {
                if (in_array((int) $own->id, array_slice(LawOfAPlace::reaching((int) $place->id), 1), true)) {
                    $found[(int) $place->id] = $place;
                }
            }
        }

        return $found === [] ? [$own] : array_values($found);
    }

    /**
     * The last whole year of the company, or null where nobody has verified when its year opens.
     *
     * What is recorded for a tax on profit, an adjustment or a result, is recorded for a tax year.
     *
     * @return array{from: string, to: string}|null
     */
    private static function lastYearOf(LegalEntity $entity, CarbonImmutable $today): ?array
    {
        $book = Company::query()->whereKey(EntityBooks::verifiedCompanies($entity))->orderBy('id')->first();
        $anchor = $book instanceof Company ? FiscalAnchor::for($book, $today) : null;

        if ($anchor === null) {
            return null;
        }

        $opened = ClosingScope::containing(ClosingScope::YEAR, $today, $anchor)['start'];
        $year = ClosingScope::containing(ClosingScope::YEAR, $opened->subDay(), $anchor);

        return ['from' => $year['start']->toDateString(), 'to' => $year['end']->toDateString()];
    }

    /**
     * @param  non-empty-list<RuleChange>  $here  the changes to this tax in this place
     * @param  list<RuleChange>  $all  every change that is supposed at the same time
     * @param  array{from: string, to: string}  $period
     * @return array<string, mixed>
     */
    private function compared(Jurisdiction $place, array $here, array $all, LegalEntity $entity, array $period, string $day): array
    {
        $tax = $here[0]->tax();
        $where = ['id' => (int) $place->id, 'name' => (string) $place->name, 'name_ar' => (string) ($place->name_ar ?? $place->name)];
        $bases = array_values(array_unique(array_map(
            static fn (RuleChange $change): ?string => $tax === TaxType::CORPORATE_INCOME ? null : RateBasis::of((array) ($change->now ?? $change->was)?->outcome), $here,
        )));
        $worked = fn (string $side, array $changes): TaxByRule|Metric => SupposedLaw::during(
            $day,
            self::wordings($changes, $side) + self::wordings($all, 'was'),
            fn (): TaxByRule|Metric => $this->taxes->of($tax, $bases, $place, $entity, $period['from'], $period['to']),
        );

        $was = $worked('was', $all);
        $is = $worked('now', $all);
        $versions = array_map(static fn (RuleChange $change): int => $change->versionId(), $here);
        $difference = self::difference($tax, $was, $is, $versions);
        // A relief, a share of a cost and a division of the profit charge nothing themselves and move what
        // other rules charge, so what one comes to, and what a rate comes to beside it, is seen only by
        // changing each alone. Otherwise every rule charges lines of its own, and they add up.
        $byThemselves = array_filter($here, self::movesWhatOthersCharge(...)) !== [];
        $rows = [];

        foreach ($here as $change) {
            $rows[] = [...self::row($change, $was, $is, match (true) {
                ! $byThemselves => null,
                count($here) === 1 => $difference,
                default => self::difference($tax, $was, $worked('now', [$change]), [$change->versionId()]),
            }, $difference), 'by_itself' => $byThemselves && count($here) > 1];
        }

        // What another rule then charges is the change already told, and no second one.
        if (! $byThemselves) {
            foreach (self::movedAlong($was, $is, $versions) as $version) {
                $rows[] = self::movedRow($version, $was, $is, $difference);
            }
        }

        $tells = static fn (TaxByRule|Metric $side): Metric => $side instanceof Metric ? $side : self::estimate($tax, $side->total(), $side);

        return [
            'tax' => $tax,
            'label' => TaxDomain::label($tax),
            'label_ar' => TaxDomain::labelAr($tax),
            'place' => $where,
            'period' => $period,
            'currency' => $is instanceof TaxByRule ? $is->currency : ($was instanceof TaxByRule ? $was->currency : null),
            'now' => $tells($was),
            'then' => $tells($is),
            'difference' => $difference,
            'rules' => array_map(static fn (array $row): array => [...$row, 'tax' => $tax, 'place' => $where], $rows),
            // A share of the tax on purchases that is recovered belongs to a tax on sales and is no share of them.
            'on_sales' => ($tax === TaxType::DIGITAL_SERVICES || in_array($tax, TaxType::ON_SALES, true)) && $bases === [null],
        ];
    }

    private static function movesWhatOthersCharge(RuleChange $change): bool
    {
        return in_array($change->rule->kind, [RuleOutcome::EXEMPTION, RuleOutcome::PROFIT_DIVISION, RuleOutcome::DOUBLE_TAX_RELIEF], true)
            || in_array(RateBasis::of((array) ($change->now ?? $change->was)?->outcome), RateBasis::PROFIT_ADJUSTMENTS, true);
    }

    /**
     * @param  list<RuleChange>  $changes
     * @param  string  $side  `was` or `now`
     * @return array<int, LegalRuleVersion|null>
     */
    private static function wordings(array $changes, string $side): array
    {
        $found = [];

        foreach ($changes as $change) {
            $found[(int) $change->rule->id] = $side === 'was' ? $change->was : $change->supposed();
        }

        return $found;
    }

    /**
     * What the new wording adds to the tax or takes from it, or why that cannot be said.
     *
     * Records no rule settles are left out of both sides and counted. Where the new wording settles more of
     * them or fewer, the two sides are not of the same records, and their difference would be read as the
     * cost of the change.
     *
     * @param  list<int>  $versions  the rules that change
     */
    private static function difference(string $tax, TaxByRule|Metric $was, TaxByRule|Metric $is, array $versions): Metric
    {
        if ($was instanceof Metric) {
            return $was->reason === Unavailable::NO_RATE_RULE_IN_FORCE && $is instanceof TaxByRule ? Metric::missing(
                Unavailable::NOTHING_TO_COMPARE,
                'No approved rule stated this tax before, so what it came to until now is not known and there is nothing to compare with. Nothing here says that the business did not owe it.',
                'لم تنصّ قاعدة معتمدة على هذه الضريبة من قبل، فلا يُعرف كم كانت تبلغ حتى الآن ولا يوجد ما يُقارن به. ولا شيء هنا يقول إن المنشأة لم تكن مدينة بها.',
            ) : $was;
        }

        if ($is instanceof Metric) {
            return $is;
        }

        if ($was->currency !== $is->currency) {
            return Metric::missing(
                Unavailable::UNITS_DO_NOT_CONVERT,
                'The new wording works this tax out in '.$is->currency.' and the one in force in '.$was->currency.', so the two are not taken from one another.',
                'تُحتسب هذه الضريبة بعملة '.$is->currency.' في الصياغة الجديدة وبعملة '.$was->currency.' في السارية، فلا يُطرح أحدهما من الآخر.',
            );
        }

        $unsettled = $is->whyOpenBeside($was) ?? $was->whyOpenBeside($is);

        if ($unsettled !== null) {
            return Metric::missing(
                Unavailable::NOTHING_TO_COMPARE,
                'The two wordings do not settle the same records, so the difference between them is not the cost of the change. '.$unsettled->detail,
                'لا تحسم الصياغتان السجلات نفسها، فالفرق بينهما ليس تكلفة التغيير. '.$unsettled->detailAr,
            );
        }

        $reaches = array_filter($versions, static fn (int $id): bool => $was->under($id) !== null || $is->under($id) !== null) !== [];

        if (! $reaches && $was->countOpen() > 0 && $tax !== TaxType::CORPORATE_INCOME) {
            return Metric::missingAs($was->whyOpen() ?? Metric::unavailable(Unavailable::RATE_NOT_SETTLED));
        }

        return self::estimate($tax, $is->total()->minus($was->total()), $is, $reaches);
    }

    /** @return array<string, mixed> */
    private static function row(RuleChange $change, TaxByRule|Metric $was, TaxByRule|Metric $is, ?Metric $alone, Metric $together): array
    {
        $id = $change->versionId();
        [$before, $after] = [$was instanceof TaxByRule ? $was->under($id) : null, $is instanceof TaxByRule ? $is->under($id) : null];
        $currency = $is instanceof TaxByRule ? $is->currency : ($was instanceof TaxByRule ? $was->currency : null);
        $said = static fn (?LegalRuleVersion $version): ?array => $version === null ? null : self::inWords($change->rule->kind, (array) $version->outcome);
        $percent = static fn (?LegalRuleVersion $version): ?string => $change->rule->kind === RuleOutcome::RATE && isset($version?->outcome['rate']) ? (string) $version->outcome['rate'] : null;

        return [
            'rule_key' => $change->rule->key,
            'title' => (string) $change->rule->title,
            'title_ar' => (string) ($change->rule->title_ar ?? $change->rule->title),
            'rule_version_id' => $id,
            ...$change->also,
            'move' => ['code' => $change->move(), ...RuleWords::say('cost.'.$change->move())],
            'rate_now' => $percent($change->was),
            'rate_proposed' => $percent($change->now),
            'said_now' => $said($change->was),
            'said_proposed' => $said($change->now),
            // What the rule is put to under the new wording, or under the one in force where the new one reaches nothing.
            'base' => $currency === null ? $together : Metric::ok(($after ?? $before)['base'] ?? Money::zero($currency)),
            'difference' => $alone ?? self::onItsLines($before, $after, $together, $currency),
            'whole' => $together->isAvailable(),
        ];
    }

    /**
     * @param  array{rule_key: string, rate: string|null, base: Money, tax: Money}|null  $before
     * @param  array{rule_key: string, rate: string|null, base: Money, tax: Money}|null  $after
     */
    private static function onItsLines(?array $before, ?array $after, Metric $together, ?string $currency): Metric
    {
        if (! $together->isAvailable() || $currency === null) {
            return $together;
        }

        return Metric::estimated(
            ($after['tax'] ?? Money::zero($currency))->minus($before['tax'] ?? Money::zero($currency)),
            (string) $together->basis, [], (string) $together->basisAr,
        );
    }

    /**
     * The rules whose own words do not change and whose part of the tax does: a sale one rule lets go of is
     * another's.
     *
     * @param  list<int>  $changed
     * @return list<int>
     */
    private static function movedAlong(TaxByRule|Metric $was, TaxByRule|Metric $is, array $changed): array
    {
        if ($was instanceof Metric || $is instanceof Metric || $was->currency !== $is->currency) {
            return [];
        }

        return array_values(array_filter(
            array_diff(array_unique([...$was->versions(), ...$is->versions()]), $changed),
            static function (int $id) use ($was, $is): bool {
                $zero = Money::zero($was->currency);

                return ! ($is->under($id)['tax'] ?? $zero)->minus($was->under($id)['tax'] ?? $zero)->isZero();
            },
        ));
    }

    /** @return array<string, mixed> */
    private static function movedRow(int $version, TaxByRule $was, TaxByRule $is, Metric $together): array
    {
        $row = LegalRuleVersion::query()->with('rule')->find($version);
        [$before, $after] = [$was->under($version), $is->under($version)];
        $rate = $row?->rule?->kind === RuleOutcome::RATE ? (string) (($after ?? $before)['rate'] ?? '') : null;
        $said = self::inWords((string) $row?->rule?->kind, (array) $row?->outcome);

        return [
            'rule_key' => (string) ($after ?? $before)['rule_key'],
            'title' => (string) $row?->rule?->title,
            'title_ar' => (string) ($row?->rule?->title_ar ?? $row?->rule?->title),
            'rule_version_id' => $version,
            'move' => ['code' => 'moved_along', ...RuleWords::say('cost.moved_along')],
            'rate_now' => $rate,
            'rate_proposed' => $rate,
            'said_now' => $said,
            'said_proposed' => $said,
            'base' => Metric::ok(($after ?? $before)['base']),
            'difference' => self::onItsLines($before, $after, $together, $is->currency),
            'whole' => $together->isAvailable(),
            'by_itself' => false,
        ];
    }

    /**
     * What a wording charges or relieves, short enough to stand beside another.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{en: string, ar: string}
     */
    private static function inWords(string $kind, array $outcome): array
    {
        $rate = isset($outcome['rate']) ? $outcome['rate'].'%' : null;
        $band = $kind === RuleOutcome::RATE && ProfitBand::isNamedIn($outcome['basis'] ?? null) ? ProfitBand::read($outcome['basis'])?->inWords() : null;
        $relief = $kind === RuleOutcome::EXEMPTION ? TaxRelief::called($outcome['treatment'] ?? null) ?? RuleWords::say('cost.relieved') : null;

        return match (true) {
            $band !== null => ['en' => $rate.', '.$band[0], 'ar' => $rate.'، '.$band[1]],
            $relief !== null => $rate === null ? $relief : ['en' => $relief['en'].', '.$rate, 'ar' => $relief['ar'].'، '.$rate],
            $kind === RuleOutcome::PROFIT_DIVISION => ProfitDivision::said($outcome),
            $kind === RuleOutcome::DOUBLE_TAX_RELIEF => DoubleTaxRelief::said($outcome),
            default => ['en' => (string) $rate, 'ar' => (string) $rate],
        };
    }

    /**
     * @param  string|Metric  $why  the reason by its name, or a figure this reader may not see, which says what it takes
     * @return array<string, mixed>
     */
    private static function withoutAnAmount(RuleChange $change, string|Metric $why): array
    {
        return [
            'rule_key' => $change->rule->key,
            'title' => (string) $change->rule->title,
            'title_ar' => (string) ($change->rule->title_ar ?? $change->rule->title),
            'rule_version_id' => $change->versionId(),
            ...$change->also,
            'kind' => ['code' => $change->rule->kind, ...RuleWords::say('kind.'.$change->rule->kind)],
            'move' => ['code' => $change->move(), ...RuleWords::say('cost.'.$change->move())],
            'why' => $why instanceof Metric
                ? ['code' => (string) $why->reason, 'en' => (string) $why->detail, 'ar' => (string) $why->detailAr]
                : ['code' => $why, ...RuleWords::say('no_amount.'.$why)],
        ];
    }

    /**
     * One figure for every tax that moves, where one can be given.
     *
     * @param  non-empty-list<array<string, mixed>>  $taxes
     * @return array{0: Metric, 1: string|null}
     */
    private static function together(array $taxes): array
    {
        $total = null;
        // The same tax of two places is told apart by where it is charged.
        $isInSeveral = count(array_unique(array_column($taxes, 'tax'))) < count($taxes);

        foreach ($taxes as $tax) {
            /** @var Metric $difference */
            $difference = $tax['difference'];
            $money = $difference->money();

            if ($money === null) {
                return [count($taxes) === 1 ? $difference : Metric::missing(
                    $difference->reason ?? Unavailable::WORKED_OUT_FROM_AN_UNKNOWN,
                    'What changes in '.$tax['label'].($isInSeveral ? ' in '.$tax['place']['name'] : '').' is not known, so there is no figure for all of it. '.$difference->detail,
                    'لا يُعرف ما يتغير في '.$tax['label_ar'].($isInSeveral ? ' في '.$tax['place']['name_ar'] : '').'، فلا يوجد رقم لكل ما يتغير. '.$difference->detailAr,
                ), $tax['currency']];
            }

            if ($tax['period'] !== $taxes[0]['period']) {
                return [Metric::missing(
                    Unavailable::NOTHING_TO_COMPARE,
                    'The taxes that change are worked out over different periods, so they are not added together. Each is shown by itself.',
                    'الضرائب التي تتغير محسوبة عن فترات مختلفة، فلا تُجمع معاً. وتظهر كل منها على حدة.',
                ), null];
            }

            if ($total !== null && $total->currency !== $money->currency) {
                return [Metric::missing(
                    Unavailable::UNITS_DO_NOT_CONVERT,
                    'The taxes that change are charged in different currencies, so they are not added together. Each is shown by itself.',
                    'الضرائب التي تتغير تُحتسب بعملات مختلفة، فلا تُجمع معاً. وتظهر كل منها على حدة.',
                ), null];
            }

            $total = $total?->plus($money) ?? $money;
        }

        /** @var Money $total */
        return [count($taxes) === 1 ? $taxes[0]['difference'] : Metric::estimated(
            $total,
            'The same records worked out under both wordings, for every tax that changes. Nothing here is posted or owed.', [],
            'السجلات نفسها محسوبةً بالصياغتين لكل ضريبة تتغير. لا شيء هنا مُرحَّل أو مستحق.',
        ), $total->currency];
    }

    private static function estimate(string $tax, Money $money, TaxByRule $worked, bool $reaches = true): Metric
    {
        $open = $worked->countOpen();
        [$what, $whatAr] = match ($tax) {
            TaxType::CORPORATE_INCOME => ['The same profit in the books', 'الربح نفسه في الدفاتر محسوباً'],
            TaxType::WITHHOLDING => ['The same supplier documents', 'مستندات الموردين نفسها محسوبةً'],
            default => ['The same recorded sales and purchases', 'المبيعات والمشتريات المسجَّلة نفسها محسوبةً'],
        };

        return Metric::estimated(
            $money,
            ($reaches ? '' : 'Nothing on record in this period falls under what changes. ')
                .$what.' worked out under both wordings. Nothing here is posted or owed.'
                .($open === 0 ? '' : ' '.trans_choice('legal_rules.cost.left_open', $open, ['count' => $open], 'en')),
            $open === 0 ? [] : ['left_open' => $open],
            ($reaches ? '' : 'لا يقع شيء من سجلات هذه الفترة تحت ما يتغير. ')
                .$whatAr.' بالصياغتين. لا شيء هنا مُرحَّل أو مستحق.'
                .($open === 0 ? '' : ' '.trans_choice('legal_rules.cost.left_open', $open, ['count' => $open], 'ar')),
        );
    }

    /**
     * The day whose law stands for the rules that do not change: today, or the first day all the wordings
     * concerned have begun.
     *
     * @param  list<RuleChange>  $changes
     */
    private static function dayOf(array $changes, CarbonImmutable $today): string
    {
        $day = $today->toDateString();

        foreach ($changes as $change) {
            foreach ([$change->was, $change->now] as $version) {
                $day = max($day, $version?->effective_from?->toDateString() ?? $day);
            }
        }

        return $day;
    }

    /**
     * Whether the new wording asks something of this company that its reader may not see.
     *
     * A draft says whatever its writer has it say, so a tax that moves with the answer would tell it.
     */
    private function asksWhatIsKept(RuleChange $change, LegalEntity $entity, User $reader, CarbonImmutable $today): bool
    {
        if ($change->now === null || $change->was?->asking() === $change->now->asking()) {
            return false;
        }

        return (new DraftEvidence($reader))->for($entity, (array) $change->now->inputs, $today, $change->now)[1] !== [];
    }

    /**
     * What a change of law proposes for the rules that rest on it, the latest proposal for each rule.
     *
     * One that was accepted has been drafted, and the draft is what would go in force. A proposal that a
     * rule be read again changes nothing yet.
     *
     * @return list<RuleChange>
     */
    private function proposed(LegalSourceChange $change): array
    {
        $found = [];

        $proposals = $change->recommendations()
            ->whereIn('kind', [LegalChangeRecommendation::AMEND_RULE, LegalChangeRecommendation::END_RULE])
            ->where('state', '!=', LegalChangeRecommendation::REJECTED)
            ->with(['ruleVersion.rule.pack.jurisdiction', 'ruleVersion.packVersion', 'draftedVersion'])
            ->orderBy('id')
            ->get();

        foreach ($proposals as $row) {
            $version = $row->ruleVersion;

            if ($version?->rule === null) {
                continue;
            }

            $also = ['recommendation_id' => (int) $row->id];
            $said = (array) ($row->proposed ?? []);
            $isWorded = isset($said['outcome']) || isset($said['expression']) || isset($said['inputs']);

            $found[(int) $version->legal_rule_id] = match (true) {
                $row->kind === LegalChangeRecommendation::END_RULE => new RuleChange($version->rule, $version, null, $also, ends: true),
                $row->draftedVersion !== null => new RuleChange($version->rule, $version, $row->draftedVersion->setRelation('rule', $version->rule), $also),
                $isWorded => RuleChange::worded($version, $said, $also),
                default => new RuleChange($version->rule, $version, null, $also),
            };
        }

        return array_values($found);
    }
}
