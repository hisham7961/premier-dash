<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Domain\Legal\Tax\ProfitBands;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\RatesInForce;
use App\Domain\Legal\Tax\RateTerms;
use App\Domain\Legal\Tax\SupposedRelief;
use App\Domain\Legal\Tax\TaxRelief;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The approved percentages of one kind that cover a legal entity on a day.
 *
 * For the shares a law states about the entity as a whole: how much purchase tax it may recover, how
 * much of a cost it may not deduct, what its profit is charged at. The rate on a sale turns on the
 * sale and is decided line by line elsewhere.
 *
 * Read from the rules that governed the day, replaced ones included, so a past year is worked out
 * under its own law.
 *
 * @phpstan-type Settled array{rate: string|null, rule_key: string, rule_version_id: int, pack_version: string, title: string, title_ar: string, terms: RateTerms, relief: array<string, mixed>|null}
 */
final readonly class RatesForEntity
{
    public function __construct(private RulesInForce $rules = new RulesInForce) {}

    /**
     * Every such rule in force that day, with whether it covers the entity.
     *
     * Asked of one place, or of a place and everything it is part of: {@see LawOfAPlace::reaching()}.
     *
     * `verdict` is `yes`, `no` or `unknown`, and `missing` what nobody recorded, in words; `clash`
     * names a rule two of whose versions start on one day with nothing to say which governs.
     *
     * @param  int|list<int>  $jurisdiction
     * @return list<array{key: string, title: string, title_ar: string, version_id: int|null, pack_version: string|null, rate: string|null, terms: RateTerms|null, verdict: string, missing: array{0: string, 1: string}|null, clash: bool}>
     */
    public function all(LegalEntity $entity, int|array $jurisdiction, string $on, string $tax, ?string $basis): array
    {
        $found = $this->rules->governingOn($jurisdiction, $on, [RuleOutcome::RATE], self::about($tax, $basis));
        $rows = [];

        foreach ($found['ambiguous'] as $clash) {
            $rows[] = self::row(LegalRule::query()->find($clash['rule_id']), $clash['rule_key'], null, $tax, RuleEvaluator::UNKNOWN, clash: true);
        }

        foreach ($found['governing'] as [$rule, $version]) {
            $verdict = EntityVerdict::of($entity, $version, $on);

            $rows[] = self::row($rule, (string) $rule->key, $version, $tax, $verdict->answer, $verdict->isUnknown() ? $verdict->missing : []);
        }

        return $rows;
    }

    /**
     * The one percentage that covers the entity, or why there is none to cite.
     *
     * Two rules that agree on the number are one answer. Two that do not are a doubt, and a doubt is
     * refused and never settled by taking the first. A percentage of something this platform does not
     * hold, turnover where it holds profit, is not one it may apply to what it does hold.
     *
     * A relief that covers the entity is an exception to the rate, so it is asked first and stands
     * whatever the rate would have been. `rate` is then what it leaves, or null where it leaves the
     * entity out of the tax altogether.
     *
     * @param  int|list<int>  $jurisdiction
     * @param  array{0: string, 1: string}  $none  what it means that no approved rule states one
     * @param  SupposedRelief|null  $supposing  a relief to be taken another way, to see what it is worth
     * @return Settled|Metric
     */
    public function one(LegalEntity $entity, int|array $jurisdiction, string $on, string $tax, ?string $basis, array $none, ?SupposedRelief $supposing = null): array|Metric
    {
        $relief = $basis === null ? $this->reliefOn($entity, $jurisdiction, $on, $tax, supposing: $supposing) : null;

        if ($relief instanceof Metric) {
            return $relief;
        }

        $settled = self::settled($this->all($entity, $jurisdiction, $on, $tax, $basis), $tax, $basis, $none);

        if ($relief === null) {
            return $settled;
        }

        return self::under($relief, is_array($settled) ? $settled['terms'] : RateTerms::of([], $tax));
    }

    /**
     * What the entity's profit is charged at: one percentage on all of it, or one for each band of it.
     *
     * As {@see self::one()} otherwise. A relief that covers the entity stands in place of every band.
     *
     * @param  int|list<int>  $jurisdiction
     * @param  array{0: string, 1: string}  $none
     * @return Settled|ProfitBands|Metric
     */
    public function onProfit(LegalEntity $entity, int|array $jurisdiction, string $on, array $none, ?SupposedRelief $supposing = null): array|ProfitBands|Metric
    {
        $relief = $this->reliefOn($entity, $jurisdiction, $on, TaxType::CORPORATE_INCOME, supposing: $supposing);

        if ($relief instanceof Metric) {
            return $relief;
        }

        $rates = array_values(array_filter(
            $this->all($entity, $jurisdiction, $on, TaxType::CORPORATE_INCOME, null),
            static fn (array $row): bool => $row['verdict'] !== RuleEvaluator::NO,
        ));
        $isInBands = array_filter($rates, static fn (array $row): bool => $row['terms'] !== null && ! $row['terms']->isOnTheWholeProfit()) !== [];
        $charged = $isInBands ? self::inBands($rates) : self::settled($rates, TaxType::CORPORATE_INCOME, null, $none);

        return $relief === null ? $charged : self::under($relief, is_array($charged) ? $charged['terms'] : RateTerms::of([], TaxType::CORPORATE_INCOME));
    }

    /**
     * @param  non-empty-list<array<string, mixed>>  $rows  as {@see self::all()} gives them, without those that say no
     */
    private static function inBands(array $rows): ProfitBands|Metric
    {
        foreach ($rows as $row) {
            if ($row['verdict'] !== RuleEvaluator::YES || $row['version_id'] === null) {
                return self::notSettled($row);
            }
        }

        return ProfitBands::of(array_map(self::cited(...), $rows));
    }

    /**
     * What is left of a tax under a relief that covers the case, in the shape of a settled rate.
     *
     * @return Settled
     */
    public static function under(TaxRelief $relief, RateTerms $terms): array
    {
        return [
            'rate' => $relief->leavesARate ? $relief->rate : null,
            'rule_key' => $relief->key, 'rule_version_id' => $relief->versionId, 'pack_version' => $relief->packVersion,
            'title' => $relief->title, 'title_ar' => $relief->titleAr,
            'terms' => $terms,
            'relief' => $relief->toArray(),
        ];
    }

    /**
     * The relief from a tax that covers the entity on a day, null where none does, or the doubt.
     *
     * One that may cover it and could not be answered leaves the tax open: it might be nothing.
     *
     * @param  int|list<int>  $jurisdiction
     * @param  array<string, mixed>  $record  of the payment asked about, keyed by {@see RecordAttribute}
     */
    public function reliefOn(LegalEntity $entity, int|array $jurisdiction, string $on, string $tax, array $record = [], ?SupposedRelief $supposing = null): TaxRelief|Metric|null
    {
        $found = $this->rules->governingOn($jurisdiction, $on, [RuleOutcome::EXEMPTION], TaxRelief::from($tax));
        $covering = null;
        $doubt = null;

        foreach ($found['ambiguous'] as $clash) {
            $doubt ??= self::notSettled(['key' => $clash['rule_key'], 'version_id' => null, 'missing' => null, 'clash' => true] + $clash);
        }

        foreach ($found['governing'] as [$rule, $version]) {
            $relief = TaxRelief::of($rule, $version);
            $verdict = self::askedOf($version, $entity, $on, $record);

            if ($relief === null) {
                continue;
            }

            $answer = $supposing?->read($relief->key, $verdict->answer) ?? $verdict->answer;

            if ($answer === RuleEvaluator::NO) {
                continue;
            }

            if ($answer === RuleEvaluator::UNKNOWN) {
                $doubt ??= self::notSettled([
                    'key' => $relief->key, 'title' => $relief->title, 'title_ar' => $relief->titleAr, 'version_id' => null,
                    'missing' => self::missing($version, $verdict->missing), 'clash' => false,
                ]);

                continue;
            }

            if ($relief->rate === null || ($covering !== null && ! RatesInForce::isTheSameRate((string) $covering->rate, $relief->rate))) {
                [$named, $namedAr] = RuleName::withRates(array_map(
                    static fn (TaxRelief $one): array => [get_object_vars($one)],
                    $relief->rate === null || $covering === null ? [$relief] : [$covering, $relief],
                ));

                return Metric::unavailable(
                    Unavailable::RULES_DO_NOT_SETTLE_IT,
                    $relief->rate === null
                        ? 'The approved relief '.$named.' covers this entity and does not say how much of the tax it leaves.'
                        : 'Two approved reliefs cover this entity and leave different percentages: '.$named.'.',
                    ['rule_version_ids' => array_values(array_filter([$covering?->versionId, $relief->versionId]))],
                    $relief->rate === null
                        ? 'يشمل الإعفاء المعتمد '.$namedAr.' هذا الكيان ولا يبيّن كم يُبقي من الضريبة.'
                        : 'يشمل هذا الكيانَ إعفاءان معتمدان ولا يتركان النسبة نفسها: '.$namedAr.'.',
                );
            }

            $covering ??= $relief;
        }

        return $doubt ?? $covering;
    }

    /**
     * What a rule says of the entity, and of one payment where it asks about one.
     *
     * @param  array<string, mixed>  $record
     */
    public static function askedOf(LegalRuleVersion $version, LegalEntity $entity, string $on, array $record = []): RuleVerdict
    {
        return $record === []
            ? EntityVerdict::of($entity, $version, $on)
            : RecordQuestion::ask($version, $record, $entity, CarbonImmutable::parse($on))['verdict'];
    }

    /**
     * @param  list<array<string, mixed>>  $rows  as {@see self::all()} gives them
     * @param  array{0: string, 1: string}  $none
     * @return Settled|Metric
     */
    private static function settled(array $rows, string $tax, ?string $basis, array $none): array|Metric
    {
        $settled = null;

        foreach ($rows as $row) {
            if ($row['verdict'] === RuleEvaluator::NO) {
                continue;
            }

            if ($row['verdict'] !== RuleEvaluator::YES || $row['version_id'] === null) {
                return self::notSettled($row);
            }

            if ($settled !== null && ! RatesInForce::isTheSameRate($settled['rate'], (string) $row['rate'])) {
                [$named, $namedAr] = RuleName::withRates([[$settled], [$row]]);

                return Metric::unavailable(
                    Unavailable::RULES_DO_NOT_SETTLE_IT,
                    'Two approved rules cover this entity and state different percentages: '.$named.'.',
                    ['rule_version_ids' => [$settled['rule_version_id'], $row['version_id']]],
                    'تنطبق على هذا الكيان قاعدتان معتمدتان بنسبتين مختلفتين: '.$namedAr.'.',
                );
            }

            if ($basis === null && ! $row['terms']->isOnTheUsualBase($tax)) {
                [$why, $whyAr] = $row['terms']->whyNotApplied(RuleName::of($row));

                return Metric::unavailable(Unavailable::BASE_NOT_MIRRORED, $why, ['rule_version_id' => $row['version_id']], $whyAr);
            }

            $settled ??= self::cited($row);
        }

        return $settled ?? Metric::unavailable(Unavailable::NO_RATE_RULE_IN_FORCE, $none[0], [], $none[1]);
    }

    /**
     * @param  array<string, mixed>  $row
     * @return Settled
     */
    private static function cited(array $row): array
    {
        return [
            'rate' => (string) $row['rate'], 'rule_key' => $row['key'], 'rule_version_id' => $row['version_id'],
            'pack_version' => (string) $row['pack_version'], 'title' => $row['title'], 'title_ar' => $row['title_ar'],
            'terms' => $row['terms'], 'relief' => null,
        ];
    }

    /** @param  array{key: string, title: string, title_ar: string, version_id: int|null, missing: array{0: string, 1: string}|null, clash: bool, ...}  $row */
    public static function notSettled(array $row): Metric
    {
        [$named, $namedAr] = RuleName::of($row);

        [$why, $whyAr] = match (true) {
            $row['clash'] => RulesInForce::whyAmbiguous([$row]),
            $row['missing'] !== null => [
                'Whether '.$named.' covers this entity turns on what nobody has recorded: '.$row['missing'][0].'.',
                'يتوقف انطباق '.$namedAr.' على هذا الكيان على ما لم يسجّله أحد: '.$row['missing'][1].'.',
            ],
            default => [
                'The approved rule '.$named.' could not be read for this entity.',
                'تعذّرت قراءة القاعدة المعتمدة '.$namedAr.' لهذا الكيان.',
            ],
        };

        return Metric::unavailable(Unavailable::RULES_DO_NOT_SETTLE_IT, $why, array_filter(['rule_version_id' => $row['version_id']]), $whyAr);
    }

    /**
     * Which rules a share of this kind, of this tax, is stated by.
     *
     * @return Closure(LegalRule, LegalRuleVersion): bool
     */
    public static function about(string $tax, ?string $basis): Closure
    {
        return static function (LegalRule $rule, LegalRuleVersion $version) use ($tax, $basis): bool {
            $outcome = (array) $version->outcome;

            return ($outcome['unit'] ?? null) === 'percent'
                && isset($outcome['rate'])
                && TaxType::of($outcome, (string) $rule->key) === $tax
                && RateBasis::of($outcome) === $basis;
        };
    }

    /**
     * @param  list<string>  $missing
     * @return array{key: string, title: string, title_ar: string, version_id: int|null, pack_version: string|null, rate: string|null, terms: RateTerms|null, verdict: string, missing: array{0: string, 1: string}|null, clash: bool}
     */
    private static function row(?LegalRule $rule, string $key, ?LegalRuleVersion $version, string $tax, string $verdict, array $missing = [], bool $clash = false): array
    {
        $outcome = $version === null ? null : (array) $version->outcome;

        return [
            'key' => $key,
            'title' => (string) ($rule->title ?? $key),
            'title_ar' => (string) ($rule->title_ar ?? $rule->title ?? $key),
            'version_id' => $version === null ? null : (int) $version->id,
            'pack_version' => $version?->packVersion?->version_label,
            'rate' => $outcome === null ? null : (string) $outcome['rate'],
            'terms' => $outcome === null ? null : RateTerms::of($outcome, $tax),
            'verdict' => $verdict,
            'missing' => $version === null ? null : self::missing($version, $missing),
            'clash' => $clash,
        ];
    }

    /**
     * What nobody recorded of what a rule asks, in the words it is recorded under.
     *
     * @param  list<string>  $inputs
     * @return array{0: string, 1: string}|null
     */
    private static function missing(LegalRuleVersion $version, array $inputs): ?array
    {
        return $inputs === [] ? null : SuppositionName::listed(SuppositionName::each($inputs, $version->inputs));
    }
}
