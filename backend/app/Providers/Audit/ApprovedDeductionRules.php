<?php

declare(strict_types=1);

namespace App\Providers\Audit;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Intelligence\Audit\DeductionLaw;
use App\Domain\Intelligence\Audit\DeductionRule;
use App\Domain\Intelligence\Audit\DeductionRules;
use App\Domain\Legal\Tax\DeductibleCost;
use App\Domain\Legal\Tax\DeductibleCostsInForce;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use Illuminate\Support\Facades\DB;

/**
 * The approved rules on deductible costs, asked for the legal entity whose books a company's are.
 *
 * Here because it joins two modules that may not import each other. The audit runs for a company
 * and on nobody's behalf, so the entity behind its verified link is read with the scope lifted, and
 * what comes out is the law: which rules covered it and for which days, and never the facts about
 * the entity that decided it.
 */
final readonly class ApprovedDeductionRules implements DeductionRules
{
    public function __construct(private DeductibleCostsInForce $costs, private LegalEntityContext $entities) {}

    public function during(int $companyId, string $from, string $to): DeductionLaw
    {
        // A company has one live link at most, which the database holds to.
        $legalEntityId = DB::table('legal_entity_companies')
            ->where('company_id', $companyId)
            ->where('link_state', 'verified')
            ->value('legal_entity_id');

        if ($legalEntityId === null) {
            return new DeductionLaw(unknown: [
                'en' => 'These books are not linked to a legal entity with a verified link, so no country\'s rules can be applied to them.',
                'ar' => 'هذه الدفاتر غير مرتبطة بكيان قانوني برابط موثَّق، فلا يمكن تطبيق قواعد أي دولة عليها.',
            ]);
        }

        return $this->of((int) $legalEntityId, $from, $to);
    }

    private function of(int $legalEntityId, string $from, string $to): DeductionLaw
    {
        return $this->entities->runUnscoped(function () use ($legalEntityId, $from, $to): DeductionLaw {
            $entity = LegalEntity::query()->with('jurisdiction')->findOrFail($legalEntityId);

            if ($entity->jurisdiction === null) {
                return new DeductionLaw(unknown: [
                    'en' => 'The country this company\'s legal entity answers to is not recorded, so no country\'s rules can be applied to its costs.',
                    'ar' => 'لم تُسجَّل الدولة التي يخضع لها الكيان القانوني لهذه الشركة، فلا يمكن تطبيق قواعد أي دولة على تكاليفها.',
                ]);
            }

            $found = $this->costs->during($entity, $from, $to);

            return new DeductionLaw(
                array_map(static fn (DeductibleCost $cost): DeductionRule => new DeductionRule(
                    $cost->ruleVersionId, $cost->title, $cost->cost, $cost->evidence, $cost->restriction, $cost->days,
                ), $found['costs']),
                array_map(static fn (LegalRule $rule): array => [
                    'en' => $rule->titleIn('en'), 'ar' => $rule->titleIn('ar'),
                ], $found['not_settled']),
            );
        });
    }
}
