<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Access\AuditLogger;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Modules\Records\Places;
use App\Domain\Legal\StatedAmount;
use App\Domain\Legal\StatedDays;
use App\Models\Currency;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Writing down what somebody found out about a place.
 *
 * A comparison is only as good as what stands behind each answer, so an answer with no day or no
 * source is refused here before the table refuses it. A place has one answer to each subject: a
 * later finding replaces the earlier one, whose text stays in the audit log.
 *
 * Taxes and reliefs are not written here. They are read from the approved rules of the place.
 */
final class PlaceResearch
{
    /** Who says so: a person read it in the source itself, or was told it. */
    public const STANDINGS = ['observed', 'asserted'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PlaceTaxRules $rules = new PlaceTaxRules,
    ) {}

    /**
     * @param  array<string, mixed>  $given
     * @return array{0: ExpansionFact|null, 1: list<string>}
     */
    public function record(int $jurisdictionId, string $dimension, array $given, User $by): array
    {
        if (! ExpansionDimension::known($dimension)) {
            return [null, ['subject_not_known']];
        }

        if (ExpansionDimension::isReadFromRules($dimension)) {
            return [null, ['taxes_come_from_the_approved_rules']];
        }

        [$row, $problems] = $this->read($jurisdictionId, $dimension, $given);

        if ($problems !== []) {
            return [null, array_values(array_unique($problems))];
        }

        return DB::transaction(function () use ($jurisdictionId, $dimension, $row, $by): array {
            // Two people writing about one place take turns, so neither overwrites what the other
            // has just found without its being in the log.
            if (Jurisdiction::query()->lockForUpdate()->find($jurisdictionId) === null) {
                return [null, ['place_not_found']];
            }

            $fact = ExpansionFact::query()->firstOrNew(['jurisdiction_id' => $jurisdictionId, 'dimension' => $dimension]);

            if ($fact->exists && $fact->as_of?->toDateString() > $row['as_of']) {
                return [null, ['something_newer_is_on_file']];
            }

            $before = $fact->getAttributes();
            $fact->forceFill([...$row, 'recorded_at' => now(), 'recorded_by' => $by->id])->save();
            $fact->refresh();
            $this->audit->logChange('legal.place_researched', $fact, $before, $by);

            return [$fact, []];
        });
    }

    /**
     * The whole row, every column of it: what is not said this time is not left over from the last.
     *
     * @param  array<string, mixed>  $given
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function read(int $jurisdictionId, string $dimension, array $given): array
    {
        $problems = [];
        $shape = ExpansionDimension::shapeOf($dimension);
        $said = self::words($given['statement'] ?? null);
        $saidAr = self::words($given['statement_ar'] ?? null);

        if ($said === '' || $saidAr === '') {
            $problems[] = 'say_what_was_found_in_both_languages';
        }

        $asOf = self::day($given['as_of'] ?? null);

        if ($asOf === null) {
            $problems[] = 'say_the_day_it_was_read';
        } elseif ($asOf > BusinessTime::today()->toDateString()) {
            $problems[] = 'read_on_a_day_yet_to_come';
        }

        $locator = self::words($given['source_locator'] ?? null);
        $version = $given['legal_source_version_id'] ?? null;

        if ($locator === '') {
            $problems[] = 'say_where_it_was_read';
        }

        if ($version !== null && ! LegalSourceVersion::query()->whereKey((int) $version)->exists()) {
            $problems[] = 'source_not_found';
        }

        if (! in_array($given['provenance'] ?? 'asserted', self::STANDINGS, true)) {
            $problems[] = 'read_it_or_was_told_it';
        }

        $row = [
            'statement' => $said,
            'statement_ar' => $saidAr,
            'amount' => null, 'amount_low' => null, 'amount_high' => null, 'currency' => null, 'items' => [],
            'days_low' => null, 'days_high' => null, 'risks' => [],
            'outcome' => null, 'cap_percent' => null, 'applicability' => [],
            'assumptions' => $this->assumptions($given['assumptions'] ?? [], $problems),
            // A person's reading is checked by nobody until somebody says it was.
            'needs_expert_verification' => (bool) ($given['needs_expert_verification'] ?? true),
            'legal_source_version_id' => $version === null ? null : (int) $version,
            'source_locator' => $locator,
            'provenance' => (string) ($given['provenance'] ?? 'asserted'),
            'as_of' => $asOf,
        ];

        if ($shape === ExpansionDimension::MONEY) {
            $row = [...$row, ...$this->cost($dimension, $given, (string) $asOf, $problems)];
        }

        if ($dimension === ExpansionDimension::DISSOLUTION) {
            $row = [...$row, ...self::length($given, $problems)];
        }

        if ($shape === ExpansionDimension::RISK_LIST) {
            $row['risks'] = PlaceRisks::read($given['risks'] ?? [], array_column($this->rules->penaltyRulesOf($jurisdictionId), 'rule_id'), $problems);
        }

        if ($shape === ExpansionDimension::PERMISSION) {
            $row = [...$row, ...$this->answer($dimension, $given, $problems)];
        }

        $row['applicability'] = [...$row['applicability'], ...$this->conditions($dimension, $given, $problems)];

        return [$row, $problems];
    }

    /**
     * One amount, a range, or the parts it is made of, whose sum is then the amount.
     *
     * The steps of the way out may be listed without what they cost, and one figure may then be
     * known for all of them together.
     *
     * @param  array<string, mixed>  $given
     * @param  list<string>  $problems
     * @return array<string, mixed>
     */
    private function cost(string $dimension, array $given, string $asOf, array &$problems): array
    {
        $parts = $this->parts($given['items'] ?? [], $dimension === ExpansionDimension::DISSOLUTION, $asOf, $problems);
        $priced = array_filter($parts, static fn (array $part): bool => $part['amount'] !== null);
        [$one, $low, $high] = array_map(static fn (string $key): mixed => $given[$key] ?? null, ['amount', 'amount_low', 'amount_high']);

        if (count(array_filter([$priced !== [], $one !== null, $low !== null || $high !== null])) > 1) {
            $problems[] = 'give_an_amount_or_a_range_or_the_parts';

            return [];
        }

        if ($priced !== []) {
            $currencies = array_values(array_unique(array_column($priced, 'currency')));

            // No one total to store where the parts are in several currencies, which the comparison
            // converts, or where one of them has no cost on file.
            return count($currencies) > 1 || count($priced) < count($parts) ? ['items' => $parts] : [
                'items' => $parts,
                'currency' => $currencies[0],
                'amount' => (string) array_reduce(
                    $parts,
                    static fn (BigDecimal $sum, array $part): BigDecimal => $sum->plus($part['amount']),
                    BigDecimal::zero(),
                ),
            ];
        }

        if ($one === null && $low === null && $high === null) {
            return ['items' => $parts];
        }

        [$amount, $from, $to] = array_map(StatedAmount::of(...), [$one, $low, $high]);

        if ($one !== null ? $amount === null : ($from === null || $to === null || $from->isGreaterThan($to))) {
            $problems[] = 'an_amount_or_a_range_from_low_to_high';
        }

        if (! in_array($given['currency'] ?? null, Currency::codes(), true)) {
            $problems[] = 'an_amount_needs_its_currency';
        }

        return [
            'items' => $parts,
            'amount' => $amount === null ? null : (string) $amount,
            'amount_low' => $from === null ? null : (string) $from,
            'amount_high' => $to === null ? null : (string) $to,
            'currency' => (string) ($given['currency'] ?? ''),
        ];
    }

    /**
     * @param  bool  $areSteps  the steps of the way out, which may be known before what they cost is
     * @param  list<string>  $problems
     * @return list<array<string, mixed>>
     */
    private function parts(mixed $given, bool $areSteps, string $asOf, array &$problems): array
    {
        $parts = [];

        foreach (is_array($given) ? $given : [] as $part) {
            $part = is_array($part) ? $part : [];
            $unpriced = $areSteps && ($part['amount'] ?? null) === null;
            $amount = StatedAmount::of($part['amount'] ?? null);
            [$label, $labelAr] = [self::words($part['label'] ?? null), self::words($part['label_ar'] ?? null)];
            $on = ($part['as_of'] ?? null) === null ? $asOf : self::day($part['as_of']);
            $costed = $amount !== null && in_array($part['currency'] ?? null, Currency::codes(), true);

            if ($label === '' || $labelAr === '' || $on === null || (! $unpriced && ! $costed)) {
                $problems[] = $areSteps ? 'each_step_has_a_name' : 'each_part_has_a_name_and_an_amount';

                continue;
            }

            $days = $areSteps && ($part['days'] ?? null) !== null ? StatedDays::of($part['days']) : null;

            if ($areSteps && ($part['days'] ?? null) !== null && $days === null) {
                $problems[] = 'a_length_is_in_whole_days';
            }

            $parts[] = [
                'label' => $label, 'label_ar' => $labelAr,
                'amount' => $unpriced ? null : (string) $amount, 'currency' => $unpriced ? null : $part['currency'],
                'as_of' => $on,
                ...$areSteps ? ['days' => $days] : [],
            ];
        }

        return $parts;
    }

    /**
     * How long the way out takes, from the shortest to the longest, as the source gives it.
     *
     * @param  array<string, mixed>  $given
     * @param  list<string>  $problems
     * @return array{days_low: int|null, days_high: int|null}
     */
    private static function length(array $given, array &$problems): array
    {
        [$from, $to] = [$given['days_low'] ?? null, $given['days_high'] ?? null];
        [$low, $high] = [StatedDays::of($from), StatedDays::of($to)];

        if (($from === null) !== ($to === null) || ($low !== null && $high !== null && $low > $high)) {
            $problems[] = 'a_length_has_two_ends';
        } elseif ($from !== null && ($low === null || $high === null)) {
            $problems[] = 'a_length_is_in_whole_days';
        }

        return ['days_low' => $low, 'days_high' => $high];
    }

    /**
     * What a place allows, in one of four words, and what the word needs beside it.
     *
     * @param  array<string, mixed>  $given
     * @param  list<string>  $problems
     * @return array<string, mixed>
     */
    private function answer(string $dimension, array $given, array &$problems): array
    {
        $outcome = $given['outcome'] ?? null;

        if (! in_array($outcome, ExpansionDimension::OUTCOMES, true)) {
            $problems[] = 'choose_the_answer';

            return [];
        }

        $share = StatedAmount::of($given['cap_percent'] ?? null);

        if ($outcome === ExpansionDimension::CAPPED && ($share === null || ! $share->isPositive() || $share->isGreaterThan(100))) {
            $problems[] = 'a_limit_needs_its_share';
        }

        // An audit owed from a certain size is a permission with a size on it.
        $measured = $dimension === ExpansionDimension::AUDIT_REQUIREMENTS && $outcome === ExpansionDimension::PERMITTED;
        $turnover = $measured ? StatedAmount::of($given['turnover_threshold'] ?? null) : null;
        $people = $measured ? filter_var($given['headcount_threshold'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) : false;

        if ($measured && $turnover === null && $people === false) {
            $problems[] = 'an_audit_limit_needs_its_size';
        }

        if ($turnover !== null && ! in_array($given['currency'] ?? null, Currency::codes(), true)) {
            $problems[] = 'an_amount_needs_its_currency';
        }

        return [
            'outcome' => $outcome,
            'cap_percent' => $outcome === ExpansionDimension::CAPPED && $share !== null ? (string) $share : null,
            'currency' => $turnover === null ? null : (string) ($given['currency'] ?? ''),
            'applicability' => [
                ...$turnover === null ? [] : ['turnover_threshold' => (string) $turnover],
                ...$people === false ? [] : ['headcount_threshold' => $people],
            ],
        ];
    }

    /**
     * What the answer holds under.
     *
     * @param  array<string, mixed>  $given
     * @param  list<string>  $problems
     * @return array<string, mixed>
     */
    private function conditions(string $dimension, array $given, array &$problems): array
    {
        $holds = [];
        $zone = $given['zone'] ?? null;

        if ($zone !== null && ! array_key_exists((string) $zone, Conditions::ZONES)) {
            $problems[] = 'zone_not_known';
        } elseif ($zone !== null) {
            $holds['zone'] = $zone;
        }

        if (($form = self::words($given['entity_form'] ?? null)) !== '') {
            $holds['entity_form'] = $form;
        }

        if ($dimension === ExpansionDimension::PERMITTED_ACTIVITIES) {
            $activities = array_values(array_unique(array_filter(array_map(self::words(...), (array) ($given['activities'] ?? [])))));

            // Without them the answer cannot be read against anybody's plans.
            if ($activities === []) {
                $problems[] = 'say_which_activities';
            }

            $holds['activities'] = $activities;
        }

        if (in_array($dimension, MarketRequirements::MARKET_DEPENDENT, true)) {
            $asked = [];

            foreach ((array) ($given['requirements'] ?? []) as $one) {
                $one = is_array($one) ? $one : [];
                $markets = array_values(array_unique(array_map(static fn (mixed $m): string => mb_strtoupper(self::words($m)), (array) ($one['markets'] ?? []))));
                [$said, $saidAr] = [self::words($one['statement'] ?? null), self::words($one['statement_ar'] ?? null)];

                if ($said === '' || $saidAr === '' || array_filter($markets, static fn (string $m): bool => ! Places::isKnown($m)) !== []) {
                    $problems[] = 'each_requirement_is_in_both_languages';

                    continue;
                }

                $asked[] = ['statement' => $said, 'statement_ar' => $saidAr, 'markets' => $markets];
            }

            if ($asked !== []) {
                $holds['requirements'] = $asked;
            }
        }

        return $holds;
    }

    /**
     * @param  list<string>  $problems
     * @return list<array{en: string, ar: string}>
     */
    private function assumptions(mixed $given, array &$problems): array
    {
        $assumed = [];

        foreach (is_array($given) ? $given : [] as $one) {
            $pair = ['en' => self::words($one['en'] ?? null), 'ar' => self::words($one['ar'] ?? null)];

            if (in_array('', $pair, true)) {
                $problems[] = 'each_assumption_is_in_both_languages';

                continue;
            }

            $assumed[] = $pair;
        }

        return $assumed;
    }

    private static function words(mixed $given): string
    {
        return is_string($given) ? trim($given) : '';
    }

    private static function day(mixed $given): ?string
    {
        try {
            return is_string($given) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $given) === 1
                && CarbonImmutable::createFromFormat('!Y-m-d', $given)?->toDateString() === $given ? $given : null;
        } catch (Throwable) {
            return null;
        }
    }
}
