<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleName;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * Which approved relief governs an entity's losses on a day, or why none can be said to — V4 R10.17.
 *
 * Read from the rules that **governed** the day, replaced ones included
 * ({@see RulesInForce::governingOn()}), of the place and of everything it is part of: a country's
 * relief covers a company in one of its cities. The walk that answers for today forgets a version
 * the moment its successor is activated, and a schedule built on it would stop at every year whose
 * law has since changed, which are the years a carried balance rests on.
 *
 * ## A doubt is an answer and never a choice
 *
 * Two reliefs that disagree, a version whose place in its own history is unclear, a condition that
 * turns on a fact nobody recorded: each is a refusal that says which it was. Taking whichever row
 * the database returned first would cite a real rule under a balance nobody could defend.
 */
final readonly class LossReliefInForce
{
    public function __construct(private LawOfAPlace $rules = new LawOfAPlace) {}

    /** The relief, or the unavailable figure that stands wherever a balance needed one. */
    public function for(LegalEntity $entity, int $jurisdictionId, string $taxType, string $on): LossRelief|Metric
    {
        $found = $this->rules->governingOn($jurisdictionId, $on, [RuleOutcome::LOSS_RELIEF]);

        foreach ($found['ambiguous'] as $clash) {
            if (self::isAbout($taxType, $clash)) {
                [$named, $namedAr] = RuleName::of($clash);

                return self::notSettled(
                    'Two approved versions of '.$named.' start on one day and neither replaces the other.',
                    'نسختان معتمدتان من '.$namedAr.' تبدآن في يوم واحد ولا تحلّ إحداهما محلّ الأخرى.',
                    $clash['version_ids'],
                );
            }
        }

        $settled = null;
        $doesNotCover = [];

        foreach ($found['governing'] as [$rule, $version]) {
            if (TaxType::of((array) $version->outcome, (string) $rule->key) !== $taxType) {
                continue;
            }

            $verdict = EntityVerdict::of($entity, $version, $on);

            if ($verdict->isNo()) {
                $doesNotCover[] = $rule;

                continue;
            }

            $stated = $verdict->isYes() ? LossRelief::statedBy($rule, $version) : null;

            if ($stated === null) {
                return self::undecided($rule, $version, $verdict->isUnknown() ? $verdict->missing : []);
            }

            if ($settled !== null && ! $settled->saysTheSameAs($stated)) {
                return self::notSettled(
                    'More than one approved rule covers this entity, and they state different reliefs.',
                    'تنطبق على هذا الكيان أكثر من قاعدة معتمدة، وتنصّ على ترحيل مختلف.',
                    array_column([...$settled->toArray()['rules'], ...$stated->toArray()['rules']], 'rule_version_id'),
                );
            }

            $settled = $settled?->alsoStatedBy($stated) ?? $stated;
        }

        [$named, $namedAr] = RuleName::several($doesNotCover);

        return $settled ?? Metric::unavailable(
            Unavailable::NO_LOSS_RELIEF_RULE_IN_FORCE,
            $doesNotCover === [] ? null : 'In force, and not covering this entity: '.$named.'.',
            detailAr: $doesNotCover === [] ? null : 'ومن القواعد السارية ما لا ينطبق على هذا الكيان: '.$namedAr.'.',
        );
    }

    /** @param  array{rule_key: string, title: string, title_ar: string, rule_id: int, version_ids: list<int>}  $clash */
    private static function isAbout(string $taxType, array $clash): bool
    {
        return LegalRuleVersion::query()->whereKey($clash['version_ids'])->get()->contains(
            static fn (LegalRuleVersion $version): bool => TaxType::of((array) $version->outcome, $clash['rule_key']) === $taxType,
        );
    }

    /**
     * What the rule turned on where that is something a person can go and record, and otherwise that
     * it could not be read.
     *
     * @param  list<string>  $missing  the inputs of the rule that nothing on record answers
     */
    private static function undecided(LegalRule $rule, LegalRuleVersion $version, array $missing): Metric
    {
        [$named, $namedAr] = RuleName::of($rule);
        [$needed, $neededAr] = SuppositionName::listed(SuppositionName::each($missing, $version->inputs));

        return $missing === []
            ? self::notSettled(
                'The approved rule '.$named.' could not be read for this entity.',
                'تعذّرت قراءة القاعدة المعتمدة '.$namedAr.' لهذا الكيان.',
                [(int) $version->id],
            )
            : self::notSettled(
                'Whether '.$named.' covers this entity turns on what nobody has recorded: '.$needed.'.',
                'يتوقف انطباق '.$namedAr.' على هذا الكيان على ما لم يسجّله أحد: '.$neededAr.'.',
                [(int) $version->id],
            );
    }

    /** @param  list<int>  $versions */
    private static function notSettled(string $why, string $whyAr, array $versions): Metric
    {
        return Metric::unavailable(Unavailable::LOSS_RELIEF_NOT_SETTLED, $why, ['rule_version_ids' => $versions], $whyAr);
    }
}
