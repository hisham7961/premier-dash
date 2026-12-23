<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\Book;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleEvaluator;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Simulation\LawfulPlanning;
use App\Domain\Legal\Tax\CorporateTaxComputation;
use App\Domain\Legal\Tax\ProfitTaxPlaces;
use App\Domain\Legal\Tax\RatesInForce;
use App\Domain\Legal\Tax\ReliefOnSales;
use App\Domain\Legal\Tax\SalesTaxByPlace;
use App\Domain\Legal\Tax\SoldTo;
use App\Domain\Legal\Tax\SupposedRelief;
use App\Domain\Legal\Tax\TaxCurrency;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\Tax\TreatyClaims;
use App\Domain\Legal\Tax\VatReturn;
use App\Domain\Legal\Tax\WithholdingReturn;
use App\Domain\Legal\Tax\WithholdingSchedule;
use App\Domain\Legal\WindowOfBooks;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Models\Company;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\TaxTreatyVersion;
use App\Models\User;

/**
 * What approved rules and treaties offer in place of the ordinary tax, beside what is on record.
 *
 * Every one of them is something the law grants whoever meets its conditions, and none is a way of
 * arranging affairs to meet them. A condition nobody has shown leaves the alternative not
 * established, and what it would come to is then said to be an if: it is in no tax worked out here.
 *
 * The figures are differences between two answers of the engines that work the taxes out.
 */
final readonly class TaxAlternatives
{
    private const PROFIT = 'profit';

    private const SALES = 'sales';

    private const WITHHOLDING = 'withholding';

    public function __construct(
        private RulesInForce $rules,
        private RuleWorkings $workings,
        private ReliefOnSales $onSales,
        private SalesTaxByPlace $byPlace,
        private LawfulPlanning $planning,
    ) {}

    /** @return list<array<string, mixed>> */
    public function of(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, User $reader): array
    {
        return [
            ...$this->fromProfit($entity, $book, $from, $to, $reader),
            ...$this->fromSales($entity, $book, $from, $to, $reader),
            ...$this->fromTreaties($entity, $book, $from, $to, $reader),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function fromProfit(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, User $reader): array
    {
        $places = ProfitTaxPlaces::of($entity, $to);
        $withheld = self::withheld(CorporateTaxComputation::KIND, $reader);
        $found = [];

        foreach ($places->taxing as $place) {
            foreach ($this->reliefsIn($place, TaxType::CORPORATE_INCOME, $to) as [$rule, $version, $relief]) {
                [$verdict] = EntityVerdict::explained($entity, $version, $to);
                $open = $verdict->isUnknown();
                $due = fn (SupposedRelief $supposing): Metric => $this->workings
                    ->of(CorporateTaxComputation::KIND, $book, $from, $to, supposing: $supposing)
                    ->figure((string) CorporateTaxComputation::keyIn($places, $place, CorporateTaxComputation::DUE));
                $figure = match (true) {
                    $verdict->isNo() => null,
                    $withheld !== null => $withheld,
                    default => ReliefOnSales::less(
                        $due(SupposedRelief::absent($relief->key)),
                        $due($open ? SupposedRelief::whereverItMay($relief->key) : SupposedRelief::whereProved($relief->key)),
                        $open,
                    ),
                };

                $found[] = $this->alternative(self::PROFIT, $place, TaxType::CORPORATE_INCOME, $rule, $version, $relief, match ($verdict->answer) {
                    RuleEvaluator::YES => LawfulPlanning::RECORD_MEETS_IT,
                    RuleEvaluator::NO => LawfulPlanning::RECORD_DOES_NOT_MEET_IT,
                    default => LawfulPlanning::NOT_ESTABLISHED,
                }, LawfulPlanning::recordIn($verdict), $figure, null);
            }
        }

        return $found;
    }

    /** @return list<array<string, mixed>> */
    private function fromSales(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, User $reader): array
    {
        $home = $entity->jurisdiction;

        if (! $home instanceof Jurisdiction) {
            return [];
        }

        [$tax, $rates] = RatesInForce::onValueAdded($this->rules, $entity, $from, $to);
        $found = $this->onSalesIn($home, $tax, $rates, $entity, $book, $from, $to, $reader);

        foreach ($this->byPlace->placesCharging($home, $from, $to) as $place) {
            $found = [...$found, ...$this->onSalesIn(
                $place, TaxType::SALES, RatesInForce::in($this->rules, (int) $place->id, TaxType::SALES, $from, $to), $entity, $book, $from, $to, $reader,
                $this->byPlace->madeTo($place, strtoupper((string) $home->country_code)),
            )];
        }

        return $found;
    }

    /**
     * A relief from a tax on sales is asked of each sale, so one rule may stand in two places: shown
     * for some sales of the period and not established for others.
     *
     * @return list<array<string, mixed>>
     */
    private function onSalesIn(Jurisdiction $place, string $tax, RatesInForce $rates, LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, User $reader, ?SoldTo $only = null): array
    {
        $companies = Book::of($book)->companyIds();
        $in = TaxCurrency::statedBy($rates->governing(), (string) EntityBooks::currencyOf($book), $to);
        $withheld = self::withheld($tax === TaxType::SALES ? SalesTaxByPlace::KIND : VatReturn::KIND, $reader);
        $refused = match (true) {
            $withheld !== null => $withheld,
            $companies === [] => EntityBooks::whyNotOnOdoo($entity, OwnBooks::DEALINGS),
            $in instanceof Metric => $in,
            default => WindowOfBooks::of($entity, $companies)->whyNotWhole($from, $to, linesOf: Invoice::CUSTOMER_TYPES),
        };
        $found = [];

        foreach ($rates->governing() as [$rule, $version]) {
            $relief = TaxRelief::of($rule, $version);

            if ($relief === null) {
                continue;
            }

            $say = fn (string $standing, array $record, ?Metric $figure, ?array $part): array => $this->alternative(
                self::SALES, $place, $tax, $rule, $version, $relief, $standing, $record, $figure, $part === null ? null : [
                    'kind' => self::SALES,
                    'count' => $part['lines'],
                    ...($part['kind_not_said'] === 0 ? [] : ['kind_not_said' => $part['kind_not_said']]),
                ],
            );

            if ($refused !== null) {
                // Which sales it covers is read from the books, and they cannot be read here.
                $found[] = $say(LawfulPlanning::NOT_ESTABLISHED, [], $refused, null);

                continue;
            }

            $parts = $this->onSales->of($relief->key, $rates, $tax, $entity, $companies, $in, $only);

            if ($parts['covered'] !== null) {
                $found[] = $say(LawfulPlanning::RECORD_MEETS_IT, array_fill_keys(array_keys($relief->inputs), LawfulPlanning::MEETS), $parts['covered']['figure'], $parts['covered']);
            }

            if ($parts['open'] !== null) {
                $found[] = $say(LawfulPlanning::NOT_ESTABLISHED, array_fill_keys($parts['open']['not_recorded'], LawfulPlanning::NOT_RECORDED), $parts['open']['figure'], $parts['open']);
            }

            if ($parts['covered'] === null && $parts['open'] === null) {
                $found[] = $say(LawfulPlanning::RECORD_DOES_NOT_MEET_IT, [], null, ['lines' => 0, 'kind_not_said' => 0]);
            }
        }

        return $found;
    }

    /**
     * The rates that treaties allow on what was paid to suppliers abroad.
     *
     * @return list<array<string, mixed>>
     */
    private function fromTreaties(LegalEntity $entity, Company|LegalEntity $book, string $from, string $to, User $reader): array
    {
        $home = $entity->jurisdiction;

        if (! $home instanceof Jurisdiction) {
            return [];
        }

        $schedule = WithholdingSchedule::of($this->rules, $entity, Book::of($book)->companyIds(), $from, $to, EntityBooks::currencyOf($book));
        $withheld = self::withheld(WithholdingReturn::KIND, $reader);
        $groups = [];

        foreach ($schedule->lines as $line) {
            $state = $line['treaty']['state'] ?? null;
            $treaty = $line['treaty']['treaty_version_id'] ?? null;

            // What a treaty does not lower is no alternative to anything.
            if ($treaty === null || $state === TreatyClaims::NO_LOWER_RATE) {
                continue;
            }

            $groups[$treaty.'|'.match ($state) {
                TreatyClaims::APPLIED => LawfulPlanning::RECORD_MEETS_IT,
                TreatyClaims::REFUSED => LawfulPlanning::RECORD_DOES_NOT_MEET_IT,
                default => LawfulPlanning::NOT_ESTABLISHED,
            }][] = $line;
        }

        $versions = TaxTreatyVersion::query()->with(['treaty', 'rates'])->findMany(array_map(static fn (string $at): int => (int) $at, array_keys($groups)))->keyBy('id');
        $found = [];

        foreach ($groups as $at => $lines) {
            [$id, $standing] = explode('|', $at);
            $found[] = $this->byTreaty($versions[(int) $id], $standing, $lines, $schedule, $home, $withheld);
        }

        return $found;
    }

    /**
     * @param  non-empty-list<array<string, mixed>>  $lines
     * @return array<string, mixed>
     */
    private function byTreaty(TaxTreatyVersion $treaty, string $standing, array $lines, WithholdingSchedule $schedule, Jurisdiction $home, ?Metric $withheld): array
    {
        $open = $standing === LawfulPlanning::NOT_ESTABLISHED;
        $figure = null;
        $articles = [];
        $needsTheOwner = false;
        $unnamed = 0;

        foreach ($lines as $line) {
            $rate = $line['paid_for'] === null ? null : TreatyClaims::allowedBy($treaty, $line['paid_for'], (string) $line['domestic_rate']);
            $articles[] = $line['treaty']['article'] ?? $rate?->article;
            $needsTheOwner = $needsTheOwner || (bool) $rate?->requires_beneficial_owner;
            $lower = $line['treaty']['rate'] ?? ($rate === null ? null : (string) $rate->rate_percent);

            if ($lower === null) {
                $unnamed++;

                continue;
            }

            $figure = ReliefOnSales::together($figure, ReliefOnSales::less(
                $schedule->taxAt($line, (string) $line['domestic_rate']), $schedule->taxAt($line, $lower), $open,
            ), $open);
        }

        if ($unnamed > 0) {
            $figure = Metric::unavailable(
                Unavailable::NOBODY_RECORDED_IT,
                'What some of these suppliers are paid for is not on record, or the treaty states no lower rate for it that holds without a share in the payer. A treaty allows a rate for each kind of payment.', [],
                'لم يُسجَّل ما يُدفع لبعض هؤلاء المورّدين مقابله، أو لا تذكر المعاهدة له نسبة أقل تسري بغير حصة في الدافع. فالمعاهدة تحدّد نسبة لكل نوع من المدفوعات.',
            );
        }

        $said = match ($standing) {
            LawfulPlanning::RECORD_MEETS_IT => LawfulPlanning::MEETS,
            LawfulPlanning::RECORD_DOES_NOT_MEET_IT => LawfulPlanning::DOES_NOT_MEET,
            default => LawfulPlanning::NOT_RECORDED,
        };

        return [
            'id' => 'treaty:'.$treaty->id.':'.$standing,
            'kind' => self::WITHHOLDING,
            ...self::placed($home, TaxType::WITHHOLDING),
            'title' => (string) $treaty->treaty?->title,
            'title_ar' => (string) $treaty->treaty?->title_ar,
            'scope' => null,
            'treatment' => ['key' => TaxRelief::REDUCED, 'label' => 'A lower rate under a treaty', 'label_ar' => 'نسبة أقل بموجب معاهدة'],
            'rule' => null,
            'treaty' => [
                'treaty_version_id' => (int) $treaty->id,
                'version' => (string) $treaty->version_label,
                'articles' => array_values(array_unique(array_filter($articles))),
            ],
            'conditions' => [
                [
                    'input' => 'recipient_country', 'label' => 'The supplier is resident for tax in the other country', 'label_ar' => 'المورّد مقيم لأغراض الضريبة في الدولة الأخرى',
                    ...LawfulPlanning::said($said),
                ],
                ...($needsTheOwner ? [[
                    'input' => 'recipient_is_beneficial_owner', 'label' => 'The income is the supplier\'s own', 'label_ar' => 'الدخل يخصّ المورّد نفسه',
                    ...LawfulPlanning::said($said),
                ]] : []),
            ],
            ...LawfulPlanning::standing($standing),
            'covers' => ['kind' => 'documents', 'count' => $withheld === null ? count($lines) : null],
            ...self::worth($standing, $withheld ?? $figure),
            'rests_on' => self::restsOn(self::WITHHOLDING, $open),
        ];
    }

    /**
     * @param  array<string, string>  $record
     * @param  array{kind: string, count: int, kind_not_said?: int}|null  $covers
     * @return array<string, mixed>
     */
    private function alternative(string $kind, Jurisdiction $place, string $tax, LegalRule $rule, LegalRuleVersion $version, TaxRelief $relief, string $standing, array $record, ?Metric $figure, ?array $covers): array
    {
        $option = $this->planning->besideTheRecord($rule, $version, (int) $place->id, $standing, $record);
        $called = TaxRelief::called($relief->treatment);

        return [
            'id' => $kind.':'.$version->id.':'.$standing,
            'kind' => $kind,
            ...self::placed($place, $tax),
            'title' => $option['title'],
            'title_ar' => $option['title_ar'],
            'scope' => $option['scope'],
            'treatment' => $called === null ? null : ['key' => $relief->treatment, 'label' => $called['en'], 'label_ar' => $called['ar'], 'leaves_percent' => $relief->rate],
            'rule' => array_diff_key($option, array_flip([
                'title', 'title_ar', 'scope', 'conditions', 'standing', 'standing_label', 'standing_label_ar', 'review',
            ])),
            'treaty' => null,
            'conditions' => $option['conditions'],
            'standing' => $option['standing'],
            'standing_label' => $option['standing_label'],
            'standing_label_ar' => $option['standing_label_ar'],
            'review' => $option['review'],
            'covers' => $covers,
            ...self::worth($standing, $figure),
            'rests_on' => self::restsOn($kind, $standing === LawfulPlanning::NOT_ESTABLISHED),
        ];
    }

    /**
     * What it takes off, or what it would. The two are never one field: a client that showed the
     * second as the first would be telling somebody of a saving nobody has shown.
     *
     * @return array{takes_off: ?Metric, would_take_off: ?Metric}
     */
    private static function worth(string $standing, ?Metric $figure): array
    {
        return [
            'takes_off' => $standing === LawfulPlanning::RECORD_MEETS_IT ? $figure : null,
            'would_take_off' => $standing === LawfulPlanning::NOT_ESTABLISHED ? $figure : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function placed(Jurisdiction $place, string $tax): array
    {
        $called = RuleCitation::taxes()[$tax];

        return [
            'place' => ['id' => (int) $place->id, 'name' => $place->name, 'name_ar' => $place->name_ar ?? $place->name],
            'tax' => $tax, 'tax_label' => $called['en'], 'tax_label_ar' => $called['ar'],
        ];
    }

    /**
     * What the figure takes as given.
     *
     * @return list<array{en: string, ar: string}>
     */
    private static function restsOn(string $kind, bool $open): array
    {
        return [
            match ($kind) {
                self::PROFIT => [
                    'en' => 'The profit in these books for the period, with the adjustments, losses and credits on record.',
                    'ar' => 'ربح هذه الدفاتر عن الفترة، مع التعديلات والخسائر والائتمانات المسجَّلة.',
                ],
                self::SALES => [
                    'en' => 'The sales these books hold for the period, each at the approved rate of its own day.',
                    'ar' => 'مبيعات هذه الدفاتر عن الفترة، كلٌّ بالنسبة المعتمدة في يومها.',
                ],
                default => [
                    'en' => 'The suppliers\' documents of the period, beside the approved rate that stands without a treaty.',
                    'ar' => 'مستندات المورّدين في الفترة، مقارنةً بالنسبة المعتمدة السارية بغير معاهدة.',
                ],
            },
            ...($open ? [[
                'en' => 'That every condition below is shown to hold. That has not been done.',
                'ar' => 'أن يثبت تحقّق كل شرط أدناه، ولم يثبت ذلك بعد.',
            ]] : []),
        ];
    }

    /** @return list<array{0: LegalRule, 1: LegalRuleVersion, 2: TaxRelief}> */
    private function reliefsIn(Jurisdiction $place, string $tax, string $on): array
    {
        $found = [];

        foreach ($this->rules->governingOn((int) $place->id, $on, [RuleOutcome::EXEMPTION], TaxRelief::from($tax)(...))['governing'] as [$rule, $version]) {
            $relief = TaxRelief::of($rule, $version);

            if ($relief !== null) {
                $found[] = [$rule, $version, $relief];
            }
        }

        return $found;
    }

    /** What an alternative is worth is read off a report's figure, so it costs what the report costs. */
    private static function withheld(string $kind, User $reader): ?Metric
    {
        $missing = ReportCatalogue::get($kind)->whatIsMissing($reader);

        return $missing === null ? null : TaxDisclosure::withheld($missing, $reader);
    }
}
