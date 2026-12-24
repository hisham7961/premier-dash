<?php

declare(strict_types=1);

namespace App\Domain\Legal\Derived;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Obligations\FilingCycles;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleInputs;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulePlace;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Legal\WindowOfBooks;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Where a legal entity stands against each registration threshold in force — V4 §10.
 *
 * §10 asks this platform to support "monitoring registration thresholds and forecasting when they
 * will be reached". This is the first half: what the books say, against what an approved rule
 * says the limit is, as at a date. **The forecast is still not here**, and that is deliberate.
 *
 * R10.13 since built it — `ThresholdCrossing` folds a projection into each rule's own window, and
 * the threshold forecast route composes the two — but it is a separate class behind a separate
 * route, measured against a separate permission, and nothing in this file knows it exists. §10
 * qualifies the forecast with "only with appropriate assumptions and coverage", and the way to
 * honour that qualification is for the measurement to be incapable of carrying a projection: a
 * screen cannot accidentally render a measured figure and an extrapolated date in the same row,
 * in the same weight, if the payload that holds the figure has no projected date in it. A date this
 * platform projected, printed beside a statutory limit without being marked as one, is the kind
 * of figure a business plans a registration around.
 *
 * The day a limit was passed is here, because it is measured as the figure is: {@see LimitPassages}
 * reads it out of the same documents.
 *
 * ## A comparison needs a figure, a limit, and the same unit
 *
 * All three are refused rather than coerced.
 *
 * - **Which figure.** The rule's outcome names it with `measures`. Where it does not — thresholds
 *   were storable before {@see DerivedFigure} existed — the rule's own expression is read: a rule
 *   that tests exactly one derived input is testing that figure, which the curator wrote, so it
 *   is evidence rather than a guess. Two of them, or none, and nothing is compared.
 * - **Where.** What was sold to one country or one state is measured in the one whose law the limit
 *   is, and how often something was sold is held against a number and never against an amount.
 * - **Which window.** The outcome's `measured_over`, which every threshold must state.
 * - **Which unit.** A limit in dirhams is held against turnover in dinars only where the rule says at
 *   which day's exchange rate and whose, which is what {@see LimitCurrency} reads out of it. Where it
 *   does not, the two are **not converted**: a statutory limit crossed on the strength of an unstated
 *   rate is a registration obligation this platform invented. Refused with both currencies named, and
 *   with what the rule would have to say.
 *
 * ## Part of a figure may be uncertain
 *
 * A customer with no state in Odoo may be in the state the limit is of, and may not. So a figure can
 * be at least this much and at most that much. The limit is passed when the least is over it, not
 * passed when the most is under it, and between the two nobody knows.
 *
 * ## Crossed is a fact, not an obligation
 *
 * A figure over a limit means the figure is over the limit. Whether the entity must register
 * depends on the rule's own applicability — residency, activity, exemptions — which is
 * {@see ObligationEngine}'s question and is decided from evidence
 * this class does not gather. So every answer says `crossed` or not, and none of them says
 * *registered* or *must register*. §10's own words: thresholds are monitored, obligations are
 * discovered, and conflating them would have this screen telling an owner to register on the
 * strength of a sum.
 */
final class ThresholdPosition
{
    /** The rule kinds that state a limit. */
    private const THRESHOLD_KINDS = [RuleOutcome::REGISTRATION_THRESHOLD];

    /**
     * From this share of a limit on, in per cent, a business is said to be near it.
     *
     * This platform's own mark and no law's, so an answer says so wherever it uses the word.
     */
    public const NEAR_FROM = '80';

    public const BELOW = 'below';

    public const APPROACHING = 'approaching';

    public const CROSSED = 'crossed';

    /** Not compared, for the reason beside it. Never the same as below. */
    public const UNKNOWN = 'unknown';

    /** @var list<string> */
    public const POSITIONS = [self::BELOW, self::APPROACHING, self::CROSSED, self::UNKNOWN];

    public function __construct(
        private readonly RulesInForce $rules = new RulesInForce,
        private readonly ?DerivedFigures $figures = null,
    ) {}

    /**
     * A figure this reader may not see, named rather than dropped.
     *
     * An approved limit is public legal knowledge — it is already readable through the rule
     * registry — and the business's own turnover is not. So a reader holding `legal.view` alone
     * sees which limits exist and what they say, and the figure beside each is withheld with the
     * grant that would open it. That is a screen worth opening and it leaks nothing: `crossed`
     * goes with the figure, because a single bit saying *this business is over 375,000* is the
     * same disclosure in one character.
     */
    public static function withheld(): Metric
    {
        return TaxDisclosure::withheld(Permissions::FINANCE_VIEW);
    }

    /**
     * Every threshold in force in the places of this entity, with where it stands: where it is, where it
     * has a branch or a registration, and where it only sells.
     *
     * @param  bool  $sinceWhen  whether to look in the documents for the day each limit was passed as well
     * @param  bool  $maySeeRegistrations  whether the registration on record for the tax of a limit may be told
     * @param  ?Metric  $closed  what stands in place of every figure, where part of them is made of accounts closed to the reader
     * @return array{
     *     entity: array<string, mixed>,
     *     as_of: string,
     *     companies_counted: int,
     *     companies_excluded_unverified: int,
     *     books: array{read_from: string, said: ?string, said_ar: ?string, entries_from: ?string, entries_to: ?string},
     *     thresholds: list<array<string, mixed>>,
     *     left_out: list<array<string, mixed>>,
     *     may_miss: array{code: string, en: string, ar: string}|null,
     *     rules_ambiguous: list<array{rule_key: string, rule_id: int, version_ids: list<int>}>,
     *     problem: ?string,
     *     problem_ar: ?string,
     * }
     */
    public function for(LegalEntity $entity, CarbonImmutable $asOf, bool $mayReadFigures = true, bool $sinceWhen = false, bool $maySeeRegistrations = true, ?Metric $closed = null): array
    {
        $mayReadFigures = $mayReadFigures && $closed === null;
        $companies = EntityBooks::verifiedCompanies($entity);

        $answer = [
            'entity' => [
                'id' => (int) $entity->id,
                'name' => (string) $entity->name,
                'country_code' => (string) $entity->country_code,
            ],
            'as_of' => $asOf->toDateString(),
            'companies_counted' => count($companies),
            'companies_excluded_unverified' => EntityBooks::proposedCompanyCount($entity),
            // Which books the figures come from, and what is left out of them.
            'books' => OwnBooks::standing($entity, $mayReadFigures),
        ];

        $figures = $this->figures ?? new DerivedFigures;
        $places = LimitPlaces::of($entity, $asOf, self::THRESHOLD_KINDS, $figures, $mayReadFigures);
        $mayMiss = $places->mayMiss === null ? null : self::worded($places->mayMiss, 'limits_may_be_missing', [
            'because' => self::said('rule_gap_'.$places->mayMiss),
        ]);

        if ($places->because === []) {
            return $answer + [
                'thresholds' => [],
                'left_out' => [],
                'may_miss' => $mayMiss,
                'rules_ambiguous' => [],
                'problem' => 'This legal entity names no jurisdiction, so no rule applies to it.',
                'problem_ar' => 'لا يحدّد هذا الكيان القانوني ولاية قضائية، فلا تنطبق عليه قاعدة.',
            ];
        }

        ['held' => $inForce, 'left_out' => $leftOut, 'ambiguous' => $ambiguous] = $this->limitsOf($places, $asOf->toDateString());
        $thresholds = [];
        $passages = new LimitPassages($figures);
        $registrations = new FilingCycles($entity);

        foreach ($inForce as [$rule, $version]) {
            $row = $this->stand($rule, $version, $entity, $asOf, $figures);
            $row['known_from'] = self::knownFrom($places, $version);
            // Where it may not be told, everything below is answered as if there were none.
            $row['registered'] = $maySeeRegistrations ? self::registered($registrations, $rule, $version, $asOf) : null;

            if ($sinceWhen && $mayReadFigures && $row['figure']?->isAvailable() === true) {
                // Of an entity that is registered nothing hangs on the day any more, so nobody goes back
                // further for it than the look back does.
                $passed = $passages->of($entity, $rule, $asOf, $row['registered'] === null);
                $row['passed'] = self::passed($passed, $row) + ['asks' => $maySeeRegistrations && $row['registered'] === null
                    ? self::asks($passed, $registrations->registeredFor(self::theTaxOf($rule, $version), LimitPlaces::placeOf($version)), $asOf) : null];
            }

            if (! $mayReadFigures) {
                $row['figure'] = $closed ?? self::withheld();
                $row['at_least'] = false;
                $row['up_to'] = null;
                $row['because'] = null;
                $row['because_ar'] = null;
                $row['crossed'] = null;
                $row['position'] = null;
                $row['headroom'] = null;
                $row['share_used'] = null;
                $row['window_from'] = null;
                // Which currency the books are kept in is not a figure, and what they came to at a rate is.
                $row['converted'] = $row['converted'] === null ? null : [...$row['converted'], 'rates' => null];
                $row['reason'] = 'The limit is shown; what this business has done against it needs permission to view finance.';
                $row['reason_ar'] = 'الحدّ معروض؛ أما ما حقّقته هذه المنشأة مقابله فيتطلب صلاحية عرض المالية.';
            }

            $thresholds[] = $row;
        }

        // A limit two approved versions disagree about is a limit nobody can state, which is not the
        // same as there being none. It is said beside the limits that are settled as well, or a list
        // one row short reads as the whole of the law.
        [$problem, $problemAr] = match (true) {
            $ambiguous !== [] => RulesInForce::whyAmbiguous($ambiguous),
            $thresholds === [] && $leftOut !== [] => self::said('limits_on_file_are_all_left_out'),
            $thresholds === [] => [
                'No approved rule states a registration threshold for a place this entity is in or sells into on this date.',
                'لا توجد قاعدة معتمدة تنصّ على حدّ تسجيل في مكان يوجد فيه هذا الكيان أو يبيع فيه في هذا التاريخ.',
            ],
            default => [null, null],
        };

        return $answer + [
            'thresholds' => $thresholds,
            // The limits on file for places on the list that say nothing about this entity, so that none
            // is left out without a word.
            'left_out' => array_map(static fn (array $limit): array => self::leftOut($places, ...$limit), $leftOut),
            'may_miss' => $mayMiss,
            'rules_ambiguous' => $ambiguous,
            'problem' => $problem,
            'problem_ar' => $problemAr,
        ];
    }

    /**
     * The limits in force in these places, those of the nearest place first: the ones held against the
     * entity, the ones left out, and the ones nobody can settle.
     *
     * @return array{
     *     held: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     left_out: list<array{0: LegalRule, 1: LegalRuleVersion}>,
     *     ambiguous: list<array<string, mixed>>,
     * }
     */
    private function limitsOf(LimitPlaces $places, string $date): array
    {
        $ids = array_keys($places->because);
        $isHeld = static fn (LegalRule $rule, LegalRuleVersion $version): bool => $places->whyNot($version) === null;
        $byPlace = array_fill_keys($ids, []);

        foreach ($this->rules->governingOn($ids, $date, self::THRESHOLD_KINDS)['governing'] as $limit) {
            $byPlace[LimitPlaces::placeOf($limit[1])][] = $limit;
        }

        $limits = array_merge(...array_values($byPlace));

        return [
            'held' => array_values(array_filter($limits, static fn (array $limit): bool => $isHeld(...$limit))),
            'left_out' => array_values(array_filter($limits, static fn (array $limit): bool => ! $isHeld(...$limit))),
            'ambiguous' => $this->rules->governingOn($ids, $date, self::THRESHOLD_KINDS, $isHeld)['ambiguous'],
        ];
    }

    /** @return array{code: string, en: string, ar: string} what puts the place of a limit on the list */
    private static function knownFrom(LimitPlaces $places, LegalRuleVersion $version): array
    {
        $because = $places->because[LimitPlaces::placeOf($version)];

        return self::worded($because, 'limit_place_'.$because);
    }

    /** @return array<string, mixed> a limit that is not held against the entity, with why */
    private static function leftOut(LimitPlaces $places, LegalRule $rule, LegalRuleVersion $version): array
    {
        $why = (string) $places->whyNot($version);

        return [
            'rule_key' => (string) $rule->key,
            'rule_id' => (int) $rule->id,
            'rule_version_id' => (int) $version->id,
            'title' => $rule->title,
            'title_ar' => $rule->title_ar,
            'jurisdiction' => self::placeOf($version),
            'known_from' => self::knownFrom($places, $version),
            'because' => self::worded($why, 'limit_left_out_'.$why),
        ];
    }

    /**
     * @param  array<string, array{0: string, 1: string}>  $with  what is put into the sentence, in both languages
     * @return array{code: string, en: string, ar: string}
     */
    private static function worded(string $code, string $key, array $with = []): array
    {
        $in = static fn (string $locale, int $of): string => (string) __('legal.'.$key, array_map(static fn (array $said): string => $said[$of], $with), $locale);

        return ['code' => $code, 'en' => $in('en', 0), 'ar' => $in('ar', 1)];
    }

    /**
     * One threshold, and where this entity's books stand against it.
     *
     * @return array<string, mixed>
     */
    private function stand(
        LegalRule $rule,
        LegalRuleVersion $version,
        LegalEntity $entity,
        CarbonImmutable $asOf,
        DerivedFigures $figures,
    ): array {
        $outcome = (array) ($version->outcome ?? []);

        $unit = isset($outcome['unit']) ? (string) $outcome['unit'] : '';
        $currency = str_starts_with($unit, 'currency:') ? substr($unit, 9) : null;

        $row = [
            'rule_key' => (string) $rule->key,
            'rule_id' => (int) $rule->id,
            'rule_version_id' => (int) $version->id,
            'pack_version' => (string) $version->packVersion?->version_label,
            'title' => $rule->title,
            'title_ar' => $rule->title_ar,
            'tax' => self::taxOf($rule, $outcome),
            'jurisdiction' => self::placeOf($version),
            // What puts that place on the list: the company is there, or only sells there.
            'known_from' => null,
            'amount' => isset($outcome['amount']) ? (string) $outcome['amount'] : null,
            'unit' => isset($outcome['unit']) ? (string) $outcome['unit'] : null,
            // The limit is the statute's own number, stored as the curator typed it — `375000`,
            // with no decimal point. A client that guessed its scale from the digits would print
            // a dinar limit to two places, so the currency and its scale travel with it.
            'currency' => $currency,
            'decimals' => match (true) {
                $currency !== null => CurrencyPrecision::for($currency),
                $unit === 'count' => 0,
                default => null,
            },
            'measured_over' => isset($outcome['measured_over']) ? (string) $outcome['measured_over'] : null,
            'basis' => $outcome['basis'] ?? null,
            'measures' => null,
            'measures_name' => null,
            // The country or the state it is counted in, where it is counted in one.
            'measured_in' => null,
            'window_from' => null,
            'window_to' => $asOf->toDateString(),
            'figure' => null,
            // Whether the figure is what is certain and there may be more, up to how much where that is
            // known, and why.
            'at_least' => false,
            'up_to' => null,
            'because' => null,
            'because_ar' => null,
            'position' => self::UNKNOWN,
            'crossed' => null,
            'headroom' => null,
            'share_used' => null,
            // Since when it is over the limit, where the documents were asked for the day.
            'passed' => null,
            // The registration on record for this tax here, where there is one today.
            'registered' => null,
            // How the books are brought into the currency of the limit, where they are kept in another.
            'converted' => null,
            'reason' => null,
            'reason_ar' => null,
        ];

        [$measures, $why, $there] = self::figureMeasured($version, $outcome);

        if ($measures === null) {
            return $this->undecided($row, $why[0], $why[1]);
        }

        $row['measures'] = $measures;
        $row['measures_name'] = FigureName::of($measures, $there['country'], $there['state']);
        $row['measured_in'] = $there;
        $window = $row['measured_over'];

        if (! is_string($window) || $window === '') {
            return $this->undecided(
                $row,
                'This threshold does not state the window it is measured over, so there is nothing to add up.',
                'لا ينصّ هذا الحدّ على الفترة التي يُقاس عليها، فلا شيء يُجمع.',
            );
        }

        $in = LimitCurrency::of($version, $asOf);
        $computed = $figures->for($entity, $measures, $window, $asOf, ...$there, in: $in);

        /** @var Metric $metric */
        $metric = $computed['metric'];
        $row['window_from'] = $computed['from'];
        $row['figure'] = $metric;
        $row['converted'] = $in === null || $computed['books_currency'] === $in->code ? null : $in->shown($computed['books_currency']);

        if (! $metric->isAvailable()) {
            // Those that say what to do about it in their own words.
            return $this->undecided($row, ...match (true) {
                $metric->detail !== null && in_array($metric->reason, [
                    Unavailable::NOT_PERMITTED, Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS,
                    Unavailable::NOT_SAID_BY_OWN_ENTRIES, Unavailable::MONTHS_WITHOUT_ENTRIES,
                    // Which rate is missing is what somebody has to know to bring it.
                    ...($in === null ? [] : [Unavailable::MISSING_EXCHANGE_RATE]),
                ], true) => [(string) $metric->detail, (string) $metric->detailAr],
                in_array($computed['gap'], WindowOfBooks::CODES, true) => [(string) $metric->detail, (string) $metric->detailAr],
                DealingFigure::exists($measures) => self::said('rule_gap_'.$computed['gap']),
                default => [
                    'The figure this threshold is measured on could not be worked out, so it is not compared.',
                    'تعذّر استخراج الرقم الذي يُقاس عليه هذا الحدّ، فلا يُقارَن.',
                ],
            });
        }

        $limitUnit = $row['unit'];
        $figureUnit = DealingFigure::unitOf($measures, $computed['currency']);

        if ($limitUnit !== $figureUnit && in_array('count', [$limitUnit, $figureUnit], true)) {
            return $this->undecided($row, ...self::said('threshold_is_in_another_unit'));
        }

        if ($limitUnit !== $figureUnit) {
            // Not converted. A statutory limit crossed on the strength of a rate nobody stated is
            // a registration obligation this platform invented, and the rate would have to be
            // chosen for a date and a source neither the rule nor the figure names.
            return $this->undecided(
                $row,
                ...self::said('threshold_is_in_another_currency', [
                    'limit' => (string) $currency, 'figure' => str_starts_with($figureUnit, 'currency:') ? substr($figureUnit, 9) : $figureUnit,
                ]),
            );
        }

        if ($row['amount'] === null) {
            return $this->undecided(
                $row,
                'This threshold states no amount, so there is nothing to compare the figure with.',
                'لا ينصّ هذا الحدّ على مبلغ، فلا شيء يُقارَن به الرقم.',
            );
        }

        $limit = BigDecimal::of($row['amount']);
        $figure = BigDecimal::of($metric->decimal());

        $known = $computed['known'] ?? null;
        $row['at_least'] = ! ($known->isExact ?? true);
        $row['share_used'] = self::shareOf($figure, $limit);

        if ($row['at_least']) {
            $row['up_to'] = $known?->most();
            $lacks = $computed['lacks'] ?? [];
            // Every reason there may be more, each with the day or the number it names.
            [$row['because'], $row['because_ar']] = $lacks === []
                ? self::said('rule_gap_'.$computed['gap'])
                : [implode(' ', array_column($lacks, 'en')), implode(' ', array_column($lacks, 'ar'))];
        }

        // The most it can be, or null where nobody can say. What is certain may be past the limit
        // already, and then whatever is missing changes nothing. Where the most is short of it, so is
        // the rest. Between the two nobody knows, and that is not the same as being below.
        $most = match (true) {
            ! $row['at_least'] => $figure,
            $row['up_to'] === null => null,
            default => BigDecimal::of($row['up_to']),
        };

        if ($figure->isLessThan($limit) && ($most === null || $most->isGreaterThanOrEqualTo($limit))) {
            return $this->undecided($row, ...self::said(match (true) {
                isset($computed['lacks']) => 'threshold_known_apart_from_what_is_missing',
                DealingFigure::exists($measures) => 'threshold_known_apart_from_some_sales',
                default => 'threshold_known_in_part',
            }));
        }

        $row['crossed'] = $figure->isGreaterThanOrEqualTo($limit);

        // Below the limit it is held against by the most it can be: room that may be used is not room.
        $stands = $row['crossed'] ? $figure : $most;

        // How far there is to go, or how far past. Signed from the entity's point of view: a
        // positive headroom is room left, and a negative one is the amount it is over by — which
        // is the question an owner asks in both directions and the one a bare boolean cannot
        // answer.
        $row['headroom'] = (string) $limit->minus($stands);
        $row['position'] = match (true) {
            $row['crossed'] => self::CROSSED,
            $stands->multipliedBy(100)->isGreaterThanOrEqualTo($limit->multipliedBy(self::NEAR_FROM)) => self::APPROACHING,
            default => self::BELOW,
        };

        return $row;
    }

    /**
     * Since when the entity is over the limit, and the times before that it was over it and fell back.
     *
     * @param  array<string, mixed>  $row
     * @return array{on: ?string, is_exact: bool, because: ?string, because_ar: ?string, figure: ?Metric, at_least: bool,
     *     limit: ?Metric, earlier: list<array{from: string, to: string, from_is_exact: bool, to_is_exact: bool}>, looked_from: string}
     */
    private static function passed(LimitPassage $passed, array $row): array
    {
        $says = (array) ($passed->law->outcome ?? []);
        $unit = (string) ($says['unit'] ?? '');
        $stated = static fn (BigDecimal $much): Metric => Metric::ok($unit === 'count' ? $much->toInt() : Money::of($much, substr($unit, 9)));
        $because = $passed->on === null || $passed->because === null ? null : LimitPassages::said($passed->because);

        return [
            'on' => $passed->on?->toDateString(),
            'is_exact' => $passed->isExact(),
            // Why it may have been earlier, or what else is known of the day.
            'because' => $because['en'] ?? null,
            'because_ar' => $because['ar'] ?? null,
            'figure' => $passed->figure === null ? null : $stated($passed->figure),
            'at_least' => $passed->isAtLeast,
            // What the limit was on that day, where it was another one than it is now.
            'limit' => $passed->on === null || [(string) $says['amount'], $unit] === [$row['amount'], $row['unit']] ? null : $stated(BigDecimal::of((string) $says['amount'])),
            'earlier' => $passed->earlier,
            'looked_from' => $passed->lookedFrom,
        ];
    }

    /**
     * The passing a duty to register counts from, where that is another one than the last, or the entity is
     * under the limit again.
     *
     * @param  Collection<int, LegalEntityRegistration>  $registrations
     * @return array{on: string, is_exact: bool, ended_on: string, en: string, ar: string}|null
     */
    private static function asks(LimitPassage $passed, Collection $registrations, CarbonImmutable $asOf): ?array
    {
        $first = $passed->unanswered($registrations, $asOf->toDateString());

        if ($first?->on === null || $first->endedOn === null) {
            return null;
        }

        $said = static fn (string $locale): string => (string) __('legal.'.($passed->on === null ? 'limit_passed_and_under_it_again' : 'limit_passed_before_and_again'), [
            'day' => PeriodName::day($first->on->toDateString(), $locale), 'until' => PeriodName::day($first->endedOn, $locale),
        ], $locale);

        return ['on' => $first->on->toDateString(), 'is_exact' => $first->isExact(), 'ended_on' => $first->endedOn, 'en' => $said('en'), 'ar' => $said('ar')];
    }

    private static function theTaxOf(LegalRule $rule, LegalRuleVersion $version): string
    {
        return TaxType::of((array) $version->outcome, (string) $rule->key);
    }

    /** @return array{since: string|null}|null the registration on record for the tax of a limit in its place, or null */
    private static function registered(FilingCycles $registrations, LegalRule $rule, LegalRuleVersion $version, CarbonImmutable $asOf): ?array
    {
        $place = $version->loadMissing('packVersion.pack')->packVersion?->pack?->jurisdiction_id;
        $here = $place === null ? null : $registrations
            ->registeredFor(self::theTaxOf($rule, $version), (int) $place)
            ->first(static fn (LegalEntityRegistration $row): bool => $row->coveredOn($asOf->toDateString()));

        return $here === null ? null : ['since' => ($here->effective_from ?? $here->registered_on)?->toDateString()];
    }

    /**
     * @param  array<string, string>  $with
     * @return array{0: string, 1: string} one sentence in both languages
     */
    private static function said(string $key, array $with = []): array
    {
        return [(string) __('legal.'.$key, $with, 'en'), (string) __('legal.'.$key, $with, 'ar')];
    }

    /**
     * How much of a limit is used, in per cent to one place, or null where the limit is nought.
     *
     * Cut and never rounded up: a limit with a dinar left would otherwise read as used in full.
     */
    private static function shareOf(BigDecimal $figure, BigDecimal $limit): ?string
    {
        return $limit->isPositive()
            ? (string) BigDecimal::max(BigDecimal::zero(), $figure->multipliedBy(100))->dividedBy($limit, 1, RoundingMode::Down)
            : null;
    }

    /**
     * Which tax the limit is one of, or null where neither the rule nor its name says.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{key: string, label: string, label_ar: string}|null
     */
    private static function taxOf(LegalRule $rule, array $outcome): ?array
    {
        $tax = TaxType::of($outcome, (string) $rule->key);

        return TaxDomain::valid($tax) ? ['key' => $tax, 'label' => TaxDomain::label($tax), 'label_ar' => TaxDomain::labelAr($tax)] : null;
    }

    /** @return array{id: int, name: string, name_ar: string|null}|null */
    private static function placeOf(LegalRuleVersion $version): ?array
    {
        $place = $version->loadMissing('packVersion.pack.jurisdiction')->packVersion?->pack?->jurisdiction;

        return $place === null ? null : ['id' => (int) $place->id, 'name' => (string) $place->name, 'name_ar' => $place->name_ar];
    }

    /**
     * Which computed figure this threshold is tested against and where, or why that is not settled.
     *
     * @param  array<string, mixed>  $outcome
     * @return array{0: ?string, 1: array{0: string, 1: string}, 2: array{country: ?string, state: ?string}}
     */
    public static function figureMeasured(LegalRuleVersion $version, array $outcome): array
    {
        $named = $outcome['measures'] ?? null;
        $everywhere = ['country' => null, 'state' => null];

        if (is_string($named) && (DerivedFigure::exists($named) || DealingFigure::isALimit($named))) {
            return [$named, ['', ''], [
                'country' => DealingFigure::namesACountry($named) ? RulePlace::of($version)?->country : null,
                'state' => DealingFigure::namesAState($named) ? RulePlace::of($version)?->state() : null,
            ]];
        }

        // Nothing named, so read what the rule itself asks about. A threshold whose expression
        // tests one derived figure is testing that figure — the curator wrote it — and that is
        // evidence rather than a guess. Two of them is a guess, and so is none.
        $inputs = is_array($version->inputs) ? $version->inputs : [];
        [$found, $sold, $called, $readsAPart] = [[], [], [], false];

        foreach (RuleExpression::inputsRead($version->expression) as $name) {
            $input = $inputs[$name] ?? null;

            if (! is_array($input) || ($input['source'] ?? null) !== RuleInputs::FROM_DERIVED) {
                continue;
            }

            $key = $input['derived_key'] ?? null;
            $called[] = FigureName::read($input);

            if (PartOfTrade::read($input) !== null) {
                // A limit on the sales of goods alone is not to be held against everything sold.
                $readsAPart = true;
            } elseif (is_string($key) && DerivedFigure::exists($key)) {
                $found[$key] = $everywhere;
            } elseif (is_string($key) && DealingFigure::isALimit($key)) {
                // Said by the rule itself, so it need not be the place whose law this is.
                $sold[$key.($input['country'] ?? '').($input['state'] ?? '')] = [$key, ['country' => $input['country'] ?? null, 'state' => $input['state'] ?? null]];
            }
        }

        if (count($found) === 1 && ! $readsAPart) {
            return [(string) array_key_first($found), ['', ''], $everywhere];
        }

        // What was sold somewhere is what a rule asks beside a figure of the whole company, so it is the
        // measure only where the rule asks nothing else.
        if ($found === [] && count($sold) === 1 && ! $readsAPart) {
            [$key, $there] = array_values($sold)[0];

            return [$key, ['', ''], $there];
        }

        $called = array_values(array_unique(array_filter($called), SORT_REGULAR));

        return [null, match (count($called)) {
            0 => [
                'This threshold does not say which figure it is measured on, and its rule reads none this platform computes.',
                'لا يحدّد هذا الحدّ الرقم الذي يُقاس عليه، ولا تقرأ قاعدته رقماً يحتسبه هذا النظام.',
            ],
            1 => [
                'The rule of this limit reads one figure, "'.$called[0]['en'].'", and that one is not held against a limit here.',
                'تقرأ قاعدة هذا الحدّ رقماً واحداً هو «'.$called[0]['ar'].'»، وهو لا يُقارَن هنا بحدّ.',
            ],
            default => [
                'This threshold does not say which figure it is measured on, and its rule reads more than one: '.implode('; ', array_column($called, 'en')).'. Which one the limit applies to is a question about the rule, not about the records.',
                'لا يحدّد هذا الحدّ الرقم الذي يُقاس عليه، وتقرأ قاعدته أكثر من رقم: '.implode('؛ ', array_column($called, 'ar')).'. وأيُّها يخضع له الحدّ سؤال عن القاعدة لا عن السجلات.',
            ],
        }, $everywhere];
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function undecided(array $row, string $reason, string $reasonAr): array
    {
        $row['crossed'] = null;
        $row['position'] = self::UNKNOWN;
        $row['headroom'] = null;
        $row['reason'] = $reason;
        $row['reason_ar'] = $reasonAr;
        $row['figure'] ??= Metric::unavailable(
            Unavailable::DATA_NOT_AVAILABLE,
            $reason,
            [],
            $reasonAr,
        );

        return $row;
    }
}
