<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleForEntity;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * Which approved rule says how much of an entity's profit one place taxes.
 *
 * A place says it of its own tax, and the country above it may say it of the taxes of its parts. Both
 * are asked, and where they do not say the same nothing here decides which of them stands.
 */
final readonly class DivisionInForce
{
    public function __construct(private RuleForEntity $rules = new RuleForEntity) {}

    /** The rule, null where none speaks to it, or the doubt that stands wherever a part of the profit was needed. */
    public function for(LegalEntity $entity, Jurisdiction $place, string $from, string $to, string $tax = TaxType::CORPORATE_INCOME): ProfitDivision|Metric|null
    {
        $here = (int) $place->id;

        return $this->rules->one(
            $entity, LawOfAPlace::reaching($here), $from, $to, RuleOutcome::PROFIT_DIVISION,
            static function (LegalRule $rule, LegalRuleVersion $version) use ($here, $tax): bool {
                $outcome = (array) $version->outcome;
                $isOfThisPlace = (int) $version->packVersion?->pack?->jurisdiction_id === $here;

                return ($outcome['tax'] ?? null) === $tax && $isOfThisPlace !== (($outcome['for_its_parts'] ?? null) === true);
            },
            ProfitDivision::statedBy(...),
            static fn (ProfitDivision $one, ProfitDivision $other): bool => $one->saysTheSameAs($other),
        );
    }
}
