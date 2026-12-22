<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\CrossBorder\CrossingView;
use App\Domain\Legal\CrossBorder\RelatedParties;
use App\Domain\Legal\Documents\DocumentPrivilege;
use App\Domain\Legal\Products\ProductClaims;
use App\Domain\Legal\Products\ProductFileView;
use App\Domain\Notifications\NotificationTypes;
use App\Http\Support\EntityLifecycle;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalBankOpening;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\ProductClaimVerdict;
use App\Models\ProductFormulation;
use App\Models\RelatedParty;
use App\Models\RelatedPartyFact;
use App\Models\SupplyClassification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * Another record that rests on a privileged paper does not give its number to somebody without the key,
 * and the day the paper ends is told to those who hold it.
 */
final class PrivilegedPaperElsewhereTest extends TestCase
{
    use LinksALegalEntity;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private Company $books;

    private LegalEntity $entity;

    private User $counsel;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->books] = $this->seedCompanies();
        $place = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت', 'timezone' => 'Asia/Kuwait',
        ]);
        $this->entity = $this->legalEntity($this->books, ['jurisdiction_id' => $place->id, 'country_code' => 'KW', 'functional_currency' => 'KWD']);

        $both = [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::LEGAL_APPROVE_ACTIONS];
        $this->clerk = $this->userWith($both, [(int) $this->books->id]);
        $this->counsel = $this->userWith([...$both, Permissions::LEGAL_VIEW_PRIVILEGED], [(int) $this->books->id]);
        Queue::fake();
    }

    #[Test]
    public function a_record_that_rests_on_it_gives_its_number_only_to_somebody_with_the_key(): void
    {
        $paper = $this->marked($this->paper($this->entity, '2027-03-01'));

        foreach ([[$this->clerk, null], [$this->counsel, $paper]] as [$reader, $number]) {
            app(LegalEntityContext::class)->resolve($reader->fresh());

            foreach ($this->numbersShownTo($reader, $paper) as $where => $shown) {
                self::assertSame($number, $shown, $where);
            }
        }

        // An ordinary paper keeps its number on all of them, for either reader.
        $ordinary = (int) $this->paper($this->entity, '2027-03-01')->id;
        app(LegalEntityContext::class)->resolve($this->clerk->fresh());

        foreach ($this->numbersShownTo($this->clerk, $ordinary) as $where => $shown) {
            self::assertSame($ordinary, $shown, $where);
        }
    }

    #[Test]
    public function a_request_shows_the_paper_it_names_only_to_somebody_with_the_key_and_stays_the_same_request(): void
    {
        $paper = $this->marked($this->paper($this->entity, null));
        app(LegalEntityContext::class)->resolve($this->counsel->fresh());

        $asked = fn (string $operation, array $payload): int => (int) tap(
            app(ApprovalGate::class)->request($operation, $this->counsel, $payload, legalEntityId: (int) $this->entity->id),
            static fn (array $answer) => self::assertSame([], $answer[1]),
        )[0]->id;
        $claim = $asked(ApprovalOperation::PRODUCT_CLAIM_DECIDE, ['verdict' => 'allowed', 'legal_document_id' => $paper]);
        $step = $asked(ApprovalOperation::WORKFLOW_STEP_APPROVE, ['step' => 'review', 'documents' => [[$paper, 1, hash('sha256', 'x')]]]);

        $shown = fn (User $reader, int $request): array => $this->actingAs($reader)
            ->getJson('/api/v1/legal/approvals/'.$request)->assertOk()->json('data');

        self::assertSame($paper, $shown($this->counsel, $claim)['payload']['legal_document_id']);
        self::assertCount(1, $shown($this->counsel, $step)['payload']['documents']);
        self::assertNull($shown($this->clerk, $claim)['payload']['legal_document_id']);
        self::assertSame('allowed', $shown($this->clerk, $claim)['payload']['verdict']);
        self::assertSame([], $shown($this->clerk, $step)['payload']['documents']);
        // What is decided on is the whole request, whoever reads it.
        self::assertSame($shown($this->counsel, $claim)['payload_digest'], $shown($this->clerk, $claim)['payload_digest']);
    }

    #[Test]
    public function the_day_it_ends_is_told_to_those_with_the_key_and_without_its_name(): void
    {
        $this->marked($this->paper($this->entity, '2027-01-19'));
        $this->tell('2026-12-20');

        self::assertSame(0, Notification::query()->where('user_id', $this->clerk->id)->count());
        $told = Notification::query()->where('user_id', $this->counsel->id)->sole();
        self::assertSame([Permissions::LEGAL_VIEW_PRIVILEGED], $told->also_requires);
        self::assertStringNotContainsString('Fixture licence', (string) json_encode($told->getAttributes()));
        self::assertStringNotContainsString('رخصة اختبارية', $told->title_ar.$told->body_ar);
    }

    #[Test]
    public function a_notice_already_given_goes_with_the_paper_when_it_is_marked_and_comes_back_when_that_is_lifted(): void
    {
        $paper = $this->paper($this->entity, '2027-01-19');
        $this->tell('2026-12-20');
        $inbox = fn (User $reader): int => (int) $this->actingAs($reader->fresh())->getJson('/api/v1/notifications')->assertOk()->json('meta.total');
        self::assertSame([1, 1], [$inbox($this->clerk), $inbox($this->counsel)]);

        $this->marked($paper);
        self::assertSame([0, 1], [$inbox($this->clerk), $inbox($this->counsel)]);

        app(LegalEntityContext::class)->resolve($this->counsel->fresh());
        [, $problems] = app(DocumentPrivilege::class)->lift($paper->fresh(), 'The case is closed', $this->counsel);
        self::assertSame([], $problems);
        self::assertSame([1, 1], [$inbox($this->clerk), $inbox($this->counsel)]);
    }

    /** @return array<string, int|null> */
    private function numbersShownTo(User $reader, int $paper): array
    {
        $rests = ['legal_entity_id' => $this->entity->id, 'legal_document_id' => $paper, 'provenance' => 'asserted'];
        $party = RelatedParty::query()->withoutLegalEntityScope()->create($rests + [
            'name' => 'Fernhollow Holdings '.uniqid(), 'basis' => 'control', 'effective_from' => '2025-01-01', 'recorded_at' => now(),
        ]);
        $opening = (new LegalBankOpening)->forceFill([
            'legal_entity_id' => $this->entity->id, 'bank_name' => 'Example Bank', 'status' => 'requested', 'requested_on' => '2026-12-01',
            'jurisdiction_id' => $this->entity->jurisdiction_id, 'checklist' => [['what' => 'A letter of advice', 'sent_on' => null, 'document_id' => $paper]],
        ]);
        $register = collect(app(RelatedParties::class)->rows($this->entity, CarbonImmutable::parse('2026-12-20'), $reader));

        return [
            'a request to a bank' => EntityLifecycle::for($reader)->opening($opening)['checklist'][0]['document_id'],
            'a related party' => $register->firstWhere('id', $party->id)['legal_document_id'],
            'a fact about one' => RelatedParties::fact((new RelatedPartyFact)->forceFill($rests + ['kind' => 'tax_residency']), true)['legal_document_id'],
            'what a product is in law' => CrossingView::classification((new SupplyClassification)->forceFill($rests))['legal_document_id'],
            'a claim' => ProductClaims::present((new ProductClaimVerdict)->forceFill($rests))['legal_document_id'],
            'a formulation' => ProductFileView::formulation((new ProductFormulation)->forceFill(['legal_document_id' => $paper])->setRelation('ingredients', collect()))['legal_document_id'],
        ];
    }

    private function marked(LegalDocument $paper): int
    {
        app(LegalEntityContext::class)->resolve($this->counsel->fresh());
        [, $problems] = app(DocumentPrivilege::class)->mark($paper->fresh(), 'Written by counsel', null, $this->counsel);
        self::assertSame([], $problems);

        return (int) $paper->id;
    }

    private function tell(string $day): void
    {
        $this->travelTo(CarbonImmutable::parse($day.' 07:05:00', 'Asia/Kuwait'));
        $this->artisan('notifications:evaluate --type='.NotificationTypes::LEGAL_RENEWAL_DUE)->assertSuccessful();
    }
}
