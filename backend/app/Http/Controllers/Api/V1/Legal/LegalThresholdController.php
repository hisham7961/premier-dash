<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Forecast\ForecastEngine;
use App\Domain\Intelligence\Forecast\Series;
use App\Domain\Intelligence\Grain;
use App\Domain\Legal\Books\AccountsClosed;
use App\Domain\Legal\Derived\DerivedFigure;
use App\Domain\Legal\Derived\DerivedFigures;
use App\Domain\Legal\Derived\LimitCurrency;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Derived\ThresholdCrossing;
use App\Domain\Legal\Derived\ThresholdPosition;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Monitoring\RuleProvenance;
use App\Domain\Legal\Obligations\LimitDuties;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Support\PeriodName;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Where one legal entity stands against each registration threshold in force — V4 §10.
 *
 * The engine is {@see ThresholdPosition}; this is the date, the permission and the sentences.
 *
 * ## No period, because a threshold has none
 *
 * {@see LegalTaxPositionController} takes a filing period and
 * refuses to default it, because a tax position is *of* a period. A threshold is not: each rule
 * states its own window — twelve rolling months, a fiscal year — and the only question a caller
 * could ask is *as at when*, which is today. So nothing is taken from the caller, and §4's
 * Control Tower is the precedent: an as-at-now figure that accepted a period would imply one it
 * does not have.
 *
 * ## Two grants, and the split is not the tax position's
 *
 * `legal.view` reaches the route **and the limits**, because an approved limit is public legal
 * knowledge: it is already readable through the rule registry, and a reader who may open the
 * compliance centre may see what the law says. The **figure** beside each limit is this
 * business's own turnover, which is a finance disclosure, so it costs `finance.view` — and
 * `crossed` goes with it, because a single bit saying *this business is over 375,000* is the same
 * disclosure in one character.
 *
 * That is deliberately a different split from the tax position's, which uses `finance.view_tax`:
 * there the recorded figure *is* posted tax, and here it is turnover. Each surface costs what the
 * figure it serves costs elsewhere, which is the whole point of §2's rule against a parallel
 * system.
 *
 * The figure adds up every company of the entity, so it costs every one of those companies too. A
 * reader who holds only some of them is told so in the figure's place and still reads the limits.
 *
 * ## The day a limit was passed
 *
 * It is read out of the documents and shown with the figure it came to. By when the company has to
 * register is another matter: an approved rule counts it, on the duty that stands on the limit, and
 * what is shown here is that duty's own day or its own reason for having none.
 *
 * Whether the company is registered already for the tax of a limit, and since when, is its registration
 * with an authority and is told to whoever may see one. Anybody else is told that it is not said here,
 * whether there is one or not.
 */
class LegalThresholdController extends Controller
{
    public function __construct(
        private readonly ThresholdPosition $thresholds,
        private readonly DerivedFigures $figures = new DerivedFigures,
        private readonly ThresholdCrossing $crossings = new ThresholdCrossing,
        private readonly ForecastEngine $forecasts = new ForecastEngine,
        private readonly EntityClock $clock = new EntityClock,
    ) {}

    public function show(Request $request, LegalEntity $entity): JsonResponse
    {
        // `hasPermission`, which is how this platform asks: `can()` goes through Laravel's gate
        // and this codebase registers no ability by that name, so it would answer false for
        // everybody and withhold the figures from the readers entitled to them.
        $asOf = $this->clock->date($entity);
        $closed = $request->user()?->hasPermission(Permissions::FINANCE_VIEW) === true
            ? AccountsClosed::whyNotTheTurnoverTo($request->user(), $entity, null, $asOf->toDateString())
            : ThresholdPosition::withheld();
        $mayReadFigures = $closed === null;

        $everyBookIsOpen = EntityBooks::whyNotReadable(EntityBooks::verifiedCompanies($entity)) === null;
        $kept = RegistrationDisclosure::visibleTo($request->user())->why((int) $entity->id);
        $position = $this->thresholds->for(
            $entity, $asOf, $mayReadFigures, sinceWhen: $mayReadFigures && $everyBookIsOpen, maySeeRegistrations: $kept === null, closed: $closed,
        );

        // The last day to register is the duty's own, read from it. It says that the limit was passed as
        // plainly as the figure does, so it is told to whoever may read the figure.
        $duties = $mayReadFigures && $everyBookIsOpen
            ? LimitDuties::of($entity, array_column($position['thresholds'], 'rule_id'), $asOf->toDateString())
            : [];
        $position['thresholds'] = array_map(static fn (array $row): array => $row + [
            'duty' => isset($duties[$row['rule_id']]) ? LimitDuties::told($duties[$row['rule_id']]) : null,
        ], $position['thresholds']);
        $position['registrations_withheld'] = $kept === null || $position['thresholds'] === [] ? null : [
            'en' => __('legal.threshold_registration_is_not_said', [], 'en').' '.$kept['en'],
            'ar' => __('legal.threshold_registration_is_not_said', [], 'ar').' '.$kept['ar'],
        ];

        return response()->json([
            'data' => $position,
            'meta' => [
                'rule_trust' => (object) RuleProvenance::of(array_column($position['thresholds'] ?? [], 'rule_version_id')),
                'crossing_note' => __('legal.threshold_crossing_is_not_an_obligation'),
                'no_forecast_note' => __('legal.threshold_has_no_forecast'),
                'near_from' => ThresholdPosition::NEAR_FROM,
                'near_note' => __('legal.threshold_near_is_our_own_mark', ['share' => ThresholdPosition::NEAR_FROM]),
                'may_read_figures' => $mayReadFigures && $everyBookIsOpen,
                // What each figure is called. A row says so of its own, and the phone app of the release
                // before looks for it here.
                'figures' => [...DerivedFigure::catalogue(), ...array_map(
                    static fn (array $named): array => ['label' => $named['en'], 'label_ar' => $named['ar']],
                    array_filter(array_column($position['thresholds'] ?? [], 'measures_name', 'measures')),
                )],
            ],
        ]);
    }

    /**
     * When each monitored threshold is projected to be crossed — R10.13.
     *
     * **This is where three modules meet, and the composition is deliberately here.** The series
     * comes from `DerivedFigures`, the projecting from `ForecastEngine`, and the window folding
     * from `ThresholdCrossing` — and §2 lets `Legal` and `Intelligence` import neither each other
     * nor this controller's arithmetic. R21.21's penalty projection set the precedent for exactly
     * this shape: the engine-side classes exchange plain bucket maps and the controller is the one
     * place allowed to hold both.
     *
     * ## What the engine is asked, and what it is not
     *
     * The history ends at the **last complete month**, not today. The current month is part-traded
     * and a part-month at the end of a series is a dip the business never had — fitted to, it
     * drags every projected month down with it.
     *
     * A limit in another currency than the books is drawn towards in its own, at the exchange rate its
     * rule names. Where that is the rate of the last day of the period, the last day known is today, so
     * today's rate stands for the months to come as well and the answer says so.
     *
     * The engine's own refusal is carried through rather than reinterpreted. It knows how many
     * observations a method needed and how many it had, and that sentence — "eight months are
     * needed, five are measured" — is more use to a reader than a bare refusal, which is the same
     * reasoning `DemandRate` applies to the reorder engine.
     *
     * ## Why a crossing is a month and not a day
     *
     * The series is monthly, so a projection cannot locate a crossing inside a month, and a
     * precise day printed beside a statutory limit is the thing §10 was warning about. `bucket` is
     * the answer — `2027-10` — and `not_after` is that month's last day, published for sorting and
     * named so it cannot read as a deadline. Both travel under `is_estimate`.
     *
     * A threshold already crossed gets no projection at all: the position screen has the fact, and
     * a date for an event that has happened is a contradiction.
     */
    public function forecast(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'horizon' => ['sometimes', 'integer', 'between:1,24'],
            'history_months' => ['sometimes', 'integer', 'between:6,60'],
        ]);

        $mayReadFigures = $request->user()?->hasPermission(Permissions::FINANCE_VIEW) === true;

        if (! $mayReadFigures) {
            /*
             * Refused whole rather than served with the figures withheld. On the position screen a
             * limit without its figure is still worth reading — it says what the law requires. A
             * crossing DATE without the figure behind it is not: it is this business's own
             * turnover expressed as a date, which is the same disclosure in a different unit.
             */
            return self::refused('legal.threshold_forecast_needs_finance_view');
        }

        if (EntityBooks::whyNotReadable(EntityBooks::verifiedCompanies($entity)) !== null) {
            return self::refused('legal.threshold_forecast_needs_every_company');
        }

        $asOf = $this->clock->date($entity);

        // A day worked out of a figure that is closed would say what the figure is.
        if (AccountsClosed::whyNotTheTurnoverTo($request->user(), $entity, null, $asOf->toDateString()) !== null) {
            return self::refused('legal.threshold_forecast_needs_closed_accounts');
        }

        $horizon = (int) ($data['horizon'] ?? 12);
        $historyMonths = (int) ($data['history_months'] ?? 36);

        // The last complete month, and the history that ends with it.
        $to = $asOf->startOfMonth()->subDay();
        $from = $to->startOfMonth()->subMonthsNoOverflow($historyMonths - 1);

        $importedFrom = $this->figures->importedFromFor($entity);
        $position = $this->thresholds->for($entity, $asOf, true);

        // What books kept here rest on, for the months the line is drawn through.
        $kept = OwnBooks::areRead($entity) ? OwnBooks::over($entity, $from->toDateString(), $to->toDateString()) : null;
        $forecasts = [];

        foreach ($position['thresholds'] as $row) {
            $forecasts[] = $this->forecastOne($entity, $row, $from, $to, $asOf, $horizon, $importedFrom);
        }

        return response()->json([
            'data' => [
                'legal_entity_id' => (int) $entity->id,
                'as_of' => $asOf->toDateString(),
                'history_from' => $from->toDateString(),
                'history_to' => $to->toDateString(),
                'horizon_months' => $horizon,
                'imported_from' => $importedFrom?->toDateString(),
                // Why the list is empty or short of a limit, in the position's own words.
                'problem' => $position['problem'],
                'problem_ar' => $position['problem_ar'],
                'books' => [...$position['books'], 'completeness' => $kept?->state()],
                'forecasts' => $forecasts,
            ],
            'meta' => [
                'is_estimate' => true,
                'estimate_note' => __('legal.threshold_forecast_is_an_estimate')
                    .($kept === null || $kept->isApproved() ? '' : ' '.$kept->saidOfTheState(app()->getLocale())),
                'crossing_note' => __('legal.threshold_crossing_is_not_an_obligation'),
            ],
        ]);
    }

    private static function refused(string $why): JsonResponse
    {
        return response()->json([
            'error' => 'not_permitted',
            'message' => __($why, [], 'en'),
            'message_ar' => __($why, [], 'ar'),
        ], 403);
    }

    /**
     * One threshold's forecast, or the reason there is none.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function forecastOne(
        LegalEntity $entity,
        array $row,
        CarbonImmutable $from,
        CarbonImmutable $to,
        CarbonImmutable $asOf,
        int $horizon,
        ?CarbonImmutable $importedFrom,
    ): array {
        $answer = [
            'rule_key' => $row['rule_key'] ?? null,
            'rule_version_id' => $row['rule_version_id'] ?? null,
            'pack_version' => $row['pack_version'] ?? null,
            'title' => $row['title'] ?? null,
            'title_ar' => $row['title_ar'] ?? null,
            'jurisdiction' => $row['jurisdiction'] ?? null,
            'known_from' => $row['known_from'] ?? null,
            'measures' => $row['measures'] ?? null,
            'measures_name' => $row['measures_name'] ?? null,
            'measured_over' => $row['measured_over'] ?? null,
            'limit' => $row['amount'] ?? null,
            'unit' => $row['unit'] ?? null,
            'currency' => $row['currency'] ?? null,
            'decimals' => $row['decimals'] ?? null,
            'converted' => self::convertedFrom($row['converted'] ?? null, $asOf),
            'already_crossed' => $row['crossed'] ?? null,
        ];

        /*
         * Already over the limit, and the window cannot come back down.
         *
         * `since_inception` only ever accumulates, so a business over its limit is over it for
         * good and a projected date would be a date for an event that has happened. Every other
         * window can fall: a rolling twelve months over the limit today, with four heavy months
         * about to leave it, can be well under within five — and that is the fact the owner most
         * needs, so those windows are projected anyway and the trajectory published. What is not
         * published for them is a crossing: the fold would date it to the first projected month,
         * which is true and useless.
         */
        if (($row['crossed'] ?? null) === true && ($row['measured_over'] ?? null) === 'since_inception') {
            return $answer + [
                'projection' => null,
                'crossing' => null,
                'reason' => __('legal.threshold_already_crossed_so_no_forecast'),
                'reason_ar' => __('legal.threshold_already_crossed_so_no_forecast', [], 'ar'),
            ];
        }

        // A row the position could not state is a row there is nothing to project. Its own reason
        // travels, rather than a second sentence inventing a different cause.
        if (($row['measures'] ?? null) === null || ($row['measured_over'] ?? null) === null || ($row['amount'] ?? null) === null) {
            return $answer + [
                'projection' => null,
                'crossing' => null,
                'reason' => $row['reason'] ?? __('legal.threshold_not_comparable_so_no_forecast'),
                'reason_ar' => $row['reason_ar'] ?? __('legal.threshold_not_comparable_so_no_forecast', [], 'ar'),
            ];
        }

        $series = $this->figures->seriesFor(
            $entity, (string) $row['measures'], $from, $to, $importedFrom, ...(array) $row['measured_in'],
            in: LimitCurrency::of(LegalRuleVersion::query()->find($row['rule_version_id']), $asOf),
        );

        if ($series['unavailable_reason'] !== null) {
            // What keeps the figure from being stated keeps its history from being drawn, and the
            // position has said it.
            $apart = $row['reason'] !== null && in_array($series['unavailable_reason'], [
                Unavailable::BOOKS_IN_SEVERAL_ACCOUNTS, Unavailable::NOT_SAID_BY_OWN_ENTRIES, Unavailable::MONTHS_WITHOUT_ENTRIES,
                Unavailable::MISSING_EXCHANGE_RATE,
            ], true);
            // A month in which some of the sales cannot be placed, which is said in its own words.
            $why = isset($series['because']) ? 'legal.rule_gap_'.$series['because'] : 'legal.threshold_forecast_has_no_series';

            return $answer + [
                'projection' => null,
                'crossing' => null,
                'series' => null,
                'coverage' => $this->coverage($series),
                'reason' => $apart ? $row['reason'] : __($why),
                'reason_ar' => $apart ? $row['reason_ar'] : __($why, [], 'ar'),
            ];
        }

        // Months in one currency are not added up towards a limit in another. The position has said
        // why the two are not compared, and what the rule would have to say.
        if (($row['currency'] ?? null) !== null && $series['currency'] !== $row['currency']) {
            return $answer + [
                'projection' => null,
                'crossing' => null,
                'series' => null,
                'coverage' => $this->coverage($series),
                'reason' => $row['reason'] ?? __('legal.threshold_not_comparable_so_no_forecast'),
                'reason_ar' => $row['reason_ar'] ?? __('legal.threshold_not_comparable_so_no_forecast', [], 'ar'),
            ];
        }

        $projection = $this->forecasts->project(
            Series::of($series['buckets']),
            Grain::MONTH,
            $horizon,

            // A turnover or a taxable base cannot go below nought, and a line fitted to a
            // declining history is otherwise extrapolated straight through zero.
            nonNegative: true,
        );

        $answer += [
            'projection' => $projection,
            'series' => $series['buckets'],
            'coverage' => $this->coverage($series),
        ];

        if (! $projection->available) {
            // The engine's own sentences, which name what it would have needed.
            return $answer + [
                'crossing' => null,
                'reason' => $projection->reason,
                'reason_ar' => $projection->reasonAr,
            ];
        }

        // The engine buckets a month as its first day; the fold counts in `Y-m`.
        $projected = [];

        foreach ($projection->points as $point) {
            $projected[substr((string) $point['bucket'], 0, 7)] = (string) $point['value'];
        }

        /*
         * The projected months republished as the fold read them, keyed `Y-m`.
         *
         * The engine keys a month by its first day and this fold counts in `Y-m`, so a client
         * plotting the measured line against the projected one would otherwise have to reconcile
         * two formats inside one payload — `series` and `window_totals` in `Y-m`, the engine's own
         * `points` in `Y-m-d`. The engine's payload is left exactly as it is, because it is not
         * this route's to reshape; this is the same numbers under the keys the rest of this
         * answer uses.
         */
        $answer += ['projected' => $projected];

        $crossing = $this->crossings->fold(
            $entity,
            (string) $row['measured_over'],
            (string) $row['amount'],
            $series['buckets'],
            $projected,
            $asOf,
        );

        if (($row['crossed'] ?? null) === true) {
            return $answer + [
                // The totals, not a date. A business already over its limit is told where the
                // window is heading, which is the only new thing a projection can tell it.
                'crossing' => null,
                'window_totals' => $crossing['window_totals'],
                'still_rising_at_horizon' => $crossing['still_rising_at_horizon'],
                'reason' => __('legal.threshold_crossed_so_the_trajectory_is_shown'),
                'reason_ar' => __('legal.threshold_crossed_so_the_trajectory_is_shown', [], 'ar'),
            ];
        }

        return $answer + [
            'crossing' => $crossing,
            'reason' => $crossing['reason'],
            'reason_ar' => $crossing['reason_ar'],
        ];
    }

    /**
     * How the months are brought into the currency of the limit, and what is taken for those to come.
     *
     * @param  array<string, mixed>|null  $converted  as the position says it of its own figure
     * @return array<string, mixed>|null
     */
    private static function convertedFrom(?array $converted, CarbonImmutable $asOf): ?array
    {
        if ($converted === null || ! in_array($converted['conversion'], RateTerms::ON_THE_LAST_DAY, true)) {
            return $converted;
        }

        $at = static fn (string $locale): string => ' '.__('legal_exchange.months_to_come_at', ['day' => PeriodName::day($asOf->toDateString(), $locale)], $locale);

        return [...$converted, 'en' => $converted['en'].$at('en'), 'ar' => $converted['ar'].$at('ar')];
    }

    /*
     * ## There is no band on the crossing month, and that is a correction
     *
     * An earlier draft of this action folded the engine's per-month UPPER bounds into a second
     * window total and published the result as the earliest crossing the band admits. An
     * independent review refuted it with figures, and it was right.
     *
     * The engine's band is "1.96 times the spread of the backtest errors measured at that same
     * distance ahead" — a per-step quantity resting on those errors being independent. Summing
     * twelve upper bounds asserts that all twelve months simultaneously land at their own 97.5th
     * percentile, which is not a 2.5% event; on the independence assumption the band itself rests
     * on, a band on a twelve-month SUM is sqrt(12)/12 — about 0.29 — of the summed width. Measured
     * on a real 24-bucket `linear_trend` fit, the summed band came out roughly 3.5x too wide and
     * dated the crossing three months before the central estimate.
     *
     * Three months early, on a registration threshold, is the exact harm this whole requirement
     * exists to prevent, arriving through the one part of it that was not window arithmetic. And
     * the docblock that shipped with it claimed "no new statistics are invented — the engine's own
     * band through the engine's own arithmetic", which was false: the sum was a new statistic.
     *
     * So the central crossing month is published alone, with the engine's per-month `lower` and
     * `upper` travelling untouched inside the projection for whoever wants to see the spread of
     * the monthly line. A defensible band on the crossing would need `ForecastEngine::project()`
     * run over a series of window TOTALS, so the backtest measures the error of the quantity the
     * limit is actually compared against. That is a different design, and inventing it here to
     * keep a field would be the same mistake a second time.
     */

    /**
     * What the series rested on, published beside every answer drawn from it.
     *
     * R10.13 asks for "the coverage it relied on" in as many words, and a forecast that states a
     * date without it is the half of the requirement that is easy to meet.
     *
     * @param  array<string, mixed>  $series
     * @return array<string, mixed>
     */
    private function coverage(array $series): array
    {
        return [
            'months_in_span' => $series['months_in_span'],
            'months_measured' => $series['months_measured'],
            'months_not_imported' => $series['months_not_imported'],
            'months_before_formation' => $series['months_before_formation'],
            // An empty month inside coverage is either a month the business did not trade or one
            // whose rows never arrived, and nothing in `sync_checkpoints` tells them apart. Read
            // as a nought so a quiet season does not refuse the forecast, and counted here so a
            // reader can see how much of the fitted series was silence.
            'months_with_no_rows' => $series['months_with_no_rows'],
            'imported_from' => $series['imported_from'],
            'formation_date' => $series['formation_date'],
            'companies_counted' => $series['companies_counted'],
            'companies_excluded_unverified' => $series['companies_excluded_unverified'],
            'currency' => $series['currency'],
        ];
    }
}
