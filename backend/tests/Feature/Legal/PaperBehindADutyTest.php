<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tower\References;
use App\Models\Jurisdiction;
use App\Models\LegalObligationEvidence;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * What the first page of the centre says of the paper behind a duty, to somebody who may not see
 * who a paper names. A machine that called it a licence has not settled that it names nobody.
 */
final class PaperBehindADutyTest extends TestCase
{
    use BuildsAnApprovedRule;
    use LinksALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    #[Test]
    public function a_kind_only_a_machine_chose_keeps_the_paper_from_whoever_may_not_see_parties(): void
    {
        $this->travelTo('2026-12-15 09:00:00');
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $place = Jurisdiction::query()->create(['code' => 'ZZ', 'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Place ZZ', 'name_ar' => 'مكان ZZ', 'timezone' => 'Asia/Kuwait']);
        $entity = $this->legalEntity($company, ['country_code' => 'ZZ', 'jurisdiction_id' => $place->id]);
        $late = $this->duty($entity, $place, $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent']), '2026-12-10');
        $paper = $this->paper($entity, null, ['classification_method' => 'keywords', 'classification_version' => '1']);
        $evidence = LegalObligationEvidence::query()->withoutLegalEntityScope()->create([
            'legal_obligation_id' => $late->id, 'legal_entity_id' => $entity->id, 'legal_document_id' => $paper->id,
            'kind' => LegalObligationEvidence::FILING_RECEIPT, 'reference' => 'FIXTURE-1', 'description' => 'Written by a fixture.',
            'occurred_on' => '2026-12-09', 'recorded_at' => now(),
        ]);
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $company->id]);
        $sees = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES], [(int) $company->id]);

        self::assertSame(References::withheld(), $this->behindWhatIsLate($reader));
        self::assertSame([References::NAMED, [(int) $evidence->id]], $this->named($this->behindWhatIsLate($sees)));

        // Settled by a person: a licence names nobody but the company it was given to.
        $paper->forceFill(['classification_method' => null, 'classification_version' => null])->save();
        self::assertSame([References::NAMED, [(int) $evidence->id]], $this->named($this->behindWhatIsLate($reader)));
    }

    /** @return array<string, mixed> */
    private function behindWhatIsLate(User $reader): array
    {
        return $this->actingAs($reader)->getJson('/api/v1/legal/control-tower')->assertOk()->json('data.figures.obligations_overdue.meta.references.evidence');
    }

    /**
     * @param  array<string, mixed>  $evidence
     * @return array{string, list<int>}
     */
    private function named(array $evidence): array
    {
        return [$evidence['state'], $evidence['ids']];
    }
}
