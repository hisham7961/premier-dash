<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Closure;

/**
 * The one approved rule of a kind that covers a legal entity over a period, for what a law can only
 * say once: how a profit is divided, how a profit taxed twice is relieved.
 *
 * Two rules that say the same are one answer. Two that do not, one that turns on a fact nobody
 * recorded and one that changed inside the period are each a doubt, and a doubt says which it is.
 * Nothing takes the first of several.
 */
final readonly class RuleForEntity
{
    public function __construct(private RulesInForce $rules = new RulesInForce) {}

    /**
     * @template TStated of object
     *
     * @param  int|list<int>  $jurisdiction
     * @param  Closure(LegalRule, LegalRuleVersion): bool  $about  which rules of the kind the question is about
     * @param  Closure(LegalRule, LegalRuleVersion): ?TStated  $read  what one states, or null where it cannot be read
     * @param  Closure(TStated, TStated): bool  $saysTheSame
     * @return TStated|Metric|null null where no approved rule speaks to the entity, and a figure that is unavailable where it is in doubt
     */
    public function one(LegalEntity $entity, int|array $jurisdiction, string $from, string $to, string $kind, Closure $about, Closure $read, Closure $saysTheSame): ?object
    {
        $stretches = $this->rules->stretchesOf($jurisdiction, $from, $to, [$kind], $about);
        $last = $stretches[array_key_last($stretches)];
        $settled = null;

        foreach ($last['ambiguous'] as $clash) {
            return RatesForEntity::notSettled(['key' => $clash['rule_key'], 'version_id' => null, 'missing' => null, 'clash' => true] + $clash);
        }

        foreach ($last['governing'] as [$rule, $version]) {
            $verdict = EntityVerdict::of($entity, $version, $to);

            if ($verdict->isNo()) {
                continue;
            }

            $stated = $verdict->isYes() ? $read($rule, $version) : null;

            if ($stated === null) {
                return RatesForEntity::notSettled([
                    'key' => (string) $rule->key, 'title' => (string) $rule->title, 'title_ar' => (string) ($rule->title_ar ?? $rule->title),
                    'version_id' => (int) $version->id, 'clash' => false,
                    'missing' => $verdict->missing === [] || ! $verdict->isUnknown() ? null
                        : SuppositionName::listed(SuppositionName::each($verdict->missing, $version->inputs)),
                ]);
            }

            if ($settled !== null && ! $saysTheSame($settled[1], $stated)) {
                [$named, $namedAr] = RuleName::several([$settled[0], $rule]);

                return Metric::unavailable(
                    Unavailable::RULES_DO_NOT_SETTLE_IT,
                    'Two approved rules cover this entity and do not say the same: '.$named.'.',
                    [],
                    'تنطبق على هذا الكيان قاعدتان معتمدتان ولا تقولان الشيء نفسه: '.$namedAr.'.',
                );
            }

            $settled ??= [$rule, $stated];
        }

        return $settled !== null && count($stretches) > 1 ? self::changedInside($settled[0], $last['from']) : ($settled[1] ?? null);
    }

    /** A period that straddles two wordings is under a rule of its own, and none here states one. */
    private static function changedInside(LegalRule $rule, string $on): Metric
    {
        [$named, $namedAr] = RuleName::of($rule);

        return Metric::unavailable(
            Unavailable::RULES_DO_NOT_SETTLE_IT,
            'The approved rule '.$named.' applies as it stands from '.PeriodName::day($on, 'en').', inside this period, and no approved rule says how a period that straddles the change is treated.',
            [],
            'تسري القاعدة المعتمدة '.$namedAr.' بصيغتها الحالية من '.PeriodName::day($on, 'ar').' داخل هذه الفترة، ولا توجد قاعدة معتمدة تبيّن كيف تُعامل فترة يتخلّلها التغيير.',
        );
    }
}
