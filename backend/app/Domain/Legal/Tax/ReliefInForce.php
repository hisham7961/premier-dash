<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Rules\RuleForEntity;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;

/**
 * Which approved rules of a place say what becomes of a profit another country has taxed as well.
 *
 * A place may leave out what a branch earned abroad and give a credit for the tax on money received from
 * abroad, so the two ways are two questions. Only the place whose tax it is can answer them: a country
 * says nothing about the tax of its states here.
 */
final readonly class ReliefInForce
{
    public function __construct(private RuleForEntity $rules = new RuleForEntity) {}

    /** The rule for one way, null where none speaks to it, or the doubt that stands in its place. */
    public function for(LegalEntity $entity, Jurisdiction $place, string $method, string $from, string $to, string $tax = TaxType::CORPORATE_INCOME): DoubleTaxRelief|Metric|null
    {
        return $this->rules->one(
            $entity, (int) $place->id, $from, $to, RuleOutcome::DOUBLE_TAX_RELIEF,
            static fn (LegalRule $rule, LegalRuleVersion $version): bool => ($version->outcome['tax'] ?? null) === $tax
                && ($version->outcome['relief_method'] ?? null) === $method,
            DoubleTaxRelief::statedBy(...),
            static fn (DoubleTaxRelief $one, DoubleTaxRelief $other): bool => $one->saysTheSameAs($other),
        );
    }
}
