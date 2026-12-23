<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

/**
 * One entity that keeps its books in two companies, and two people with every permission there is: one
 * holds both companies and the other the first alone.
 *
 * What is filed for the entity is filed under both. So the second person sees that it is there and is
 * told nothing of what it says, whatever they may do otherwise. Every name here is invented.
 */
trait FilesUnderTwoCompanies
{
    use RecordsALegalEntity;
    use SignsInAfresh;

    private Company $first;

    private Company $second;

    private Jurisdiction $place;

    private LegalEntity $entity;

    private User $holdsBoth;

    private User $holdsTheFirst;

    private function keepBooksInTwoCompanies(): void
    {
        $this->withoutMiddleware(ThrottleRequests::class);
        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->place = $this->placeOnTheMap('XA', 'XA');
        $this->entity = $this->entityOf($this->first, ['jurisdiction_id' => $this->place->id, 'country_code' => 'XA', 'functional_currency' => 'KWD', 'status' => 'active']);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->second->id, 'odoo_connection_id' => $this->second->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->someone()->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $this->entity->id);
        $this->holdsBoth = $this->userWithEverything([(int) $this->first->id, (int) $this->second->id]);
        $this->holdsTheFirst = $this->userWithEverything([(int) $this->first->id]);
    }

    /**
     * A paper on the entity's file, whose file arrived under both companies.
     *
     * @param  array<string, mixed>  $more
     */
    private function filedPaper(string $word, User $by, array $more = []): LegalDocument
    {
        $file = DB::table('ai_attachments')->insertGetId([
            'legal_entity_id' => $this->entity->id, 'user_id' => $by->id, 'company_ids' => json_encode([(int) $this->first->id, (int) $this->second->id]),
            'original_name' => $word.'.pdf', 'mime' => 'application/pdf', 'extension' => 'pdf', 'kind' => 'document', 'bytes' => 10,
            'sha256' => hash('sha256', $word), 'path' => 'fixtures/'.$word.'.pdf', 'state' => 'ready', 'created_at' => now(),
        ]);

        return LegalDocument::query()->withoutLegalEntityScope()->create($more + [
            'legal_entity_id' => $this->entity->id, 'jurisdiction_id' => $this->place->id, 'classification' => DocumentCategory::COMMERCIAL_LICENCE,
            'title' => $word.' licence', 'title_ar' => 'رخصة '.$word, 'reference' => 'REF-'.$word, 'state' => LegalDocument::ACTIVE,
            'ai_attachment_id' => $file, 'recorded_by' => $by->id,
        ]);
    }

    /**
     * A letter of the second company.
     *
     * @param  array<string, mixed>  $more
     */
    private function filedLetter(string $word, User $by, array $more = []): LegalCorrespondence
    {
        return LegalCorrespondence::query()->withoutLegalEntityScope()->create($more + [
            'legal_entity_id' => $this->entity->id, 'company_id' => $this->second->id, 'jurisdiction_id' => $this->place->id,
            'direction' => CorrespondenceVocabulary::INCOMING, 'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST,
            'subject' => $word.' records asked for', 'subject_ar' => 'طلب '.$word, 'received_on' => '2026-12-01',
            'state' => CorrespondenceVocabulary::RECEIVED, 'response_due_state' => CorrespondenceVocabulary::DEADLINE_NOT_READ, 'recorded_by' => $by->id,
        ]);
    }

    /** @param  array<string, mixed>  $body */
    private function send(User $by, string $method, string $address, array $body = []): TestResponse
    {
        return $this->callAs($by->fresh(), $method, $this->entityUrl($this->entity, $address), $body);
    }
}
