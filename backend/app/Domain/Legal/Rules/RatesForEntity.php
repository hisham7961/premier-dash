<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Tax\RateBasis;
use App\Domain\Legal\Tax\TaxType;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * The approved percentages of one kind that cover a legal entity on a day.
 *
 * For the shares a law states about the entity as a whole: how much purchase tax it may recover, how
 * much of a cost it may not deduct, what its profit is charged at. The rate on a sale turns on the
 * sale and is decided line by line elsewhere.
 *
 * Read from the rules that governed the day, replaced ones included, so a past year is worked out
 * under its own law.
 */
final readonly class RatesForEntity
{
    public function __construct(private RulesInForce $rules = new RulesInForce) {}

    /**
     * Every such rule in force that day, with whether it covers the entity.
     *
     * `verdict` is `yes`, `no` or `unknown`; `clash` names a rule two of whose versions start on one
     * day with nothing to say which governs.
     *
     * @return list<array{key: string, title: string, title_ar: string, version_id: int|null, rate: string|null, verdict: string, missing: list<string>, clash: bool}>
     */
    public function all(LegalEntity $entity, int $jurisdictionId, string $on, string $tax, ?string $basis): array
    {
        $found = $this->rules->governingOn($jurisdictionId, $on, [RuleOutcome::RATE]);
        $rows = [];

        foreach ($found['ambiguous'] as $clash) {
            $versions = LegalRuleVersion::query()->with('rule')->whereKey($clash['version_ids'])->get();
            $about = $versions->first(static fn (LegalRuleVersion $version): bool => self::isAbout($version, $clash['rule_key'], $tax, $basis));

            if ($about instanceof LegalRuleVersion) {
                $rows[] = self::row($about->rule, $clash['rule_key'], null, null, RuleEvaluator::UNKNOWN, clash: true);
            }
        }

        foreach ($found['governing'] as [$rule, $version]) {
            if (! self::isAbout($version, (string) $rule->key, $tax, $basis)) {
                continue;
            }

            $verdict = self::verdict($entity, $version, $on);

            $rows[] = self::row(
                $rule, (string) $rule->key, (int) $version->id, (string) $version->outcome['rate'],
                $verdict->answer, $verdict->isUnknown() ? $verdict->missing : [],
            );
        }

        return $rows;
    }

    /**
     * The one percentage that covers the entity, or why there is none to cite.
     *
     * Two rules that agree on the number are one answer. Two that do not are a doubt, and a doubt is
     * refused and never settled by taking the first.
     *
     * @param  array{0: string, 1: string}  $none  what it means that no approved rule states one
     * @return array{rate: string, rule_key: string, rule_version_id: int, title: string, title_ar: string}|Metric
     */
    public function one(LegalEntity $entity, int $jurisdictionId, string $on, string $tax, ?string $basis, array $none): array|Metric
    {
        $settled = null;

        foreach ($this->all($entity, $jurisdictionId, $on, $tax, $basis) as $row) {
            if ($row['verdict'] === RuleEvaluator::NO) {
                continue;
            }

            if ($row['verdict'] !== RuleEvaluator::YES || $row['version_id'] === null) {
                return self::notSettled($row);
            }

            if ($settled !== null && $settled['rate'] !== $row['rate']) {
                return Metric::unavailable(
                    Unavailable::RATE_NOT_SETTLED,
                    'Two approved rules cover this entity and state different percentages: '.$settled['rule_key'].' and '.$row['key'].'.',
                    ['rule_version_ids' => [$settled['rule_version_id'], $row['version_id']]],
                    'تنطبق على هذا الكيان قاعدتان معتمدتان بنسبتين مختلفتين: '.$settled['rule_key'].' و'.$row['key'].'.',
                );
            }

            $settled ??= [
                'rate' => (string) $row['rate'], 'rule_key' => $row['key'], 'rule_version_id' => $row['version_id'],
                'title' => $row['title'], 'title_ar' => $row['title_ar'],
            ];
        }

        return $settled ?? Metric::unavailable(Unavailable::NO_RATE_RULE_IN_FORCE, $none[0], [], $none[1]);
    }

    /** @param  array{key: string, version_id: int|null, missing: list<string>, clash: bool}  $row */
    public static function notSettled(array $row): Metric
    {
        [$why, $whyAr] = match (true) {
            $row['clash'] => [
                'Two approved versions of '.$row['key'].' start on one day and neither replaces the other.',
                'نسختان معتمدتان من '.$row['key'].' تبدآن في يوم واحد ولا تحلّ إحداهما محلّ الأخرى.',
            ],
            $row['missing'] !== [] => [
                'Whether '.$row['key'].' covers this entity turns on what nobody has recorded: '.implode(', ', $row['missing']).'.',
                'يتوقف انطباق '.$row['key'].' على هذا الكيان على ما لم يسجّله أحد: '.implode('، ', $row['missing']).'.',
            ],
            default => [
                'The approved rule '.$row['key'].' could not be read for this entity.',
                'تعذّرت قراءة القاعدة المعتمدة '.$row['key'].' لهذا الكيان.',
            ],
        };

        return Metric::unavailable(Unavailable::RATE_NOT_SETTLED, $why, array_filter(['rule_version_id' => $row['version_id']]), $whyAr);
    }

    private static function isAbout(LegalRuleVersion $version, string $key, string $tax, ?string $basis): bool
    {
        $outcome = (array) ($version->outcome ?? []);

        return ($outcome['unit'] ?? null) === 'percent'
            && isset($outcome['rate'])
            && TaxType::of($outcome, $key) === $tax
            && RateBasis::of($outcome) === $basis;
    }

    /**
     * Whether the rule covers the entity, by what was on record that day.
     *
     * One that cannot be run is unknown and never a no: a no would drop it without a word.
     */
    private static function verdict(LegalEntity $entity, LegalRuleVersion $version, string $on): RuleVerdict
    {
        [$evidence] = FactEvidence::gather(
            $entity,
            is_array($version->inputs) ? $version->inputs : [],
            CarbonImmutable::parse($on),
        );

        try {
            return $version->evaluate($evidence);
        } catch (Throwable) {
            return RuleVerdict::couldNotBeEvaluated();
        }
    }

    /**
     * @param  list<string>  $missing
     * @return array{key: string, title: string, title_ar: string, version_id: int|null, rate: string|null, verdict: string, missing: list<string>, clash: bool}
     */
    private static function row(?LegalRule $rule, string $key, ?int $versionId, ?string $rate, string $verdict, array $missing = [], bool $clash = false): array
    {
        return [
            'key' => $key,
            'title' => (string) ($rule->title ?? $key),
            'title_ar' => (string) ($rule->title_ar ?? $rule->title ?? $key),
            'version_id' => $versionId,
            'rate' => $rate,
            'verdict' => $verdict,
            'missing' => $missing,
            'clash' => $clash,
        ];
    }
}
