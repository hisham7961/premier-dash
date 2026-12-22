<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Workspace\LegalSearch;
use App\Models\AiAttachment;
use App\Models\Company;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalGovernanceAct;
use App\Models\LegalRisk;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The search box over the legal registers.
 *
 * Typing a word and seeing whether anything answers is a way of reading, so what a register keeps
 * back from a reader is neither found nor counted for them here, and nothing of a legal person they
 * do not reach is.
 */
final class LegalSearchTest extends TestCase
{
    use RefreshDatabase;

    private Company $first;

    private Company $second;

    private LegalEntity $mine;

    private LegalEntity $theirs;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->mine = $this->entityOf($this->first, 'Falcon Northern');
        $this->theirs = $this->entityOf($this->second, 'Falcon Southern');

        foreach ([$this->mine, $this->theirs] as $entity) {
            $this->oneOfEach($entity);
        }
    }

    #[Test]
    public function every_register_answers_somebody_who_may_read_its_words_and_opens_the_record(): void
    {
        $answer = $this->look($this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]), 'falcon');

        self::assertSame([
            'legal_entity' => 1, 'legal_document' => 2, 'legal_governance_act' => 2, 'legal_correspondence' => 1, 'legal_case' => 1, 'legal_risk' => 1,
        ], array_column($answer['data']['groups'], 'total', 'type'));

        $case = collect($answer['data']['groups'])->firstWhere('type', 'legal_case')['results'][0];
        self::assertSame(["/legal/cases/{$case['id']}?entity={$this->mine->id}", 'Falcon Northern', (int) $this->mine->id], [$case['to'], $case['subtitle'], $case['legal_entity_id']]);

        foreach (collect($answer['data']['groups'])->pluck('results')->flatten(1) as $hit) {
            self::assertStringStartsWith('/legal/', $hit['to']);
            self::assertMatchesRegularExpression("~^/legal/(entities/{$this->mine->id}$|[^?]+\\?entity={$this->mine->id}$)~", $hit['to'], 'a page shows one legal person, so the address says which');
            self::assertSame([], array_filter(array_keys($hit), static fn (string $key): bool => preg_match('/amount|exposure|penalty|value/', $key) === 1));
        }
    }

    /** The counts are asserted as well as the hits: "2 results, none shown" is an answer. */
    #[Test]
    public function words_a_register_keeps_back_cannot_be_found_by_typing_them(): void
    {
        $answer = $this->look($this->reader([Permissions::LEGAL_VIEW]), 'falcon');

        // The licence and not the contract, the plain resolution and not the share transfer.
        self::assertSame(['legal_entity' => 1, 'legal_document' => 1, 'legal_governance_act' => 1], array_column($answer['data']['groups'], 'total', 'type'));
        self::assertEqualsCanonicalizing(
            ['legal_case', 'legal_risk', 'legal_correspondence'],
            array_values(array_filter(array_column($answer['meta']['skipped'], 'type'), static fn (string $type): bool => str_starts_with($type, 'legal'))),
        );
        self::assertStringNotContainsString('contract', json_encode($answer['data']));
        self::assertStringNotContainsString('transfer', json_encode($answer['data']));
    }

    /** One definition: whatever the register shows with its words is found, and nothing else is. */
    #[Test]
    public function the_search_finds_exactly_the_documents_the_register_shows_with_their_words(): void
    {
        foreach (DocumentCategory::CATEGORIES as $category) {
            $this->documentOf($this->mine, $category, 'Falcon '.$category);
        }

        $lost = $this->documentOf($this->mine, DocumentCategory::COMMERCIAL_LICENCE, 'Falcon licence kept with a file of the other company');
        $lost->update(['ai_attachment_id' => $this->fileOf([$this->first->id, $this->second->id])->id]);
        $kept = $this->documentOf($this->mine, DocumentCategory::COMMERCIAL_LICENCE, 'Falcon licence kept with a file of this company');
        $kept->update(['ai_attachment_id' => $this->fileOf([$this->first->id])->id]);

        $words = [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES];

        // The last holds both companies and is looking at one, which takes nothing off the register.
        foreach ([[[Permissions::LEGAL_VIEW], false], [$words, false], [$words, true]] as [$permissions, $both]) {
            $reader = $this->userWith($permissions, $both ? [$this->first->id, $this->second->id] : [$this->first->id]);
            $register = $this->actingAs($reader)->getJson("/api/v1/legal/entities/{$this->mine->id}/documents")->assertOk()->json('data');
            $readable = array_column(array_filter($register, static fn (array $row): bool => ($row['withheld'] ?? false) === false && $row['masked'] === false), 'id');
            $group = collect($this->look($reader, 'falcon', 20)['data']['groups'])->firstWhere('type', 'legal_document');

            self::assertEqualsCanonicalizing($readable, array_column($group['results'], 'id'));
            self::assertSame(count($readable), $group['total']);
            self::assertSame($both, in_array((int) $lost->id, $readable, true), 'the premise: a file of a company this reader does not hold is kept back');
            self::assertContains((int) $kept->id, $readable);
        }
    }

    #[Test]
    public function another_legal_persons_records_are_neither_found_nor_counted(): void
    {
        $reader = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        $answer = $this->look($reader, 'southern');
        self::assertSame([], $answer['data']['groups']);
        self::assertStringNotContainsString('Southern', json_encode($answer['data']));

        // And as soon as the company is taken away, nothing of its legal person is left either.
        $reader->companies()->sync([$this->second->id]);
        self::assertSame([], $this->look($reader->fresh(), 'northern')['data']['groups']);
        self::assertNotSame([], $this->look($reader->fresh(), 'southern')['data']['groups']);
    }

    #[Test]
    public function somebody_who_may_not_open_the_legal_centre_is_told_so_once(): void
    {
        $answer = $this->look($this->reader([Permissions::SALES_VIEW]), 'falcon');

        self::assertSame([], $answer['data']['groups']);
        self::assertSame(['legal'], array_values(array_filter(array_column($answer['meta']['skipped'], 'type'), static fn (string $type): bool => str_starts_with($type, 'legal'))));
    }

    #[Test]
    public function a_hit_is_named_in_the_readers_language(): void
    {
        $reader = $this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]);
        $case = fn (string $locale): array => collect($this->withHeader('X-Locale', $locale)->look($reader, 'falcon')['data']['groups'])->firstWhere('type', 'legal_case')['results'][0];

        self::assertSame(['Falcon dispute', 'نزاع فالكون'], [$case('en')['title'], $case('ar')['title']]);
    }

    /** A group that arrives with no name is drawn as its code. */
    #[Test]
    public function both_clients_have_a_name_for_every_kind_of_legal_record(): void
    {
        $kinds = ['legal', ...array_keys(app(LegalSearch::class)->definitions($this->reader([])))];
        $phone = (string) file_get_contents(base_path('../mobile/lib/l10n/strings.dart'));

        foreach (['en', 'ar'] as $locale) {
            $web = (string) file_get_contents(resource_path("js/i18n/{$locale}.js"));
            self::assertSame(1, preg_match('/\n    search: \{.*?\n    \},/s', $web, $section), $locale);

            foreach ($kinds as $kind) {
                self::assertMatchesRegularExpression("/\\b{$kind}: '[^']+'/u", $section[0], "{$locale}.js has no name for {$kind}");
            }
        }

        foreach ($kinds as $kind) {
            self::assertSame(2, substr_count($phone, "'search.groups.{$kind}':"), "strings.dart needs {$kind} in both tables");
        }
    }

    /** @return array<string, mixed> */
    private function look(User $reader, string $term, int $perGroup = 5): array
    {
        return $this->actingAs($reader)->getJson('/api/v1/search?per_group='.$perGroup.'&q='.urlencode($term))->assertOk()->json();
    }

    /** @param  list<string>  $permissions */
    private function reader(array $permissions): User
    {
        return $this->userWith($permissions, [$this->first->id]);
    }

    private function entityOf(Company $company, string $name): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => $name, 'country_code' => 'KW']);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now(),
        ]);

        return $entity;
    }

    private function oneOfEach(LegalEntity $entity): void
    {
        $this->documentOf($entity, DocumentCategory::COMMERCIAL_LICENCE, 'Falcon licence');
        $this->documentOf($entity, DocumentCategory::CONTRACT, 'Falcon contract');

        $plain = array_values(array_diff(GovernanceActKind::all(), GovernanceActKind::sensitiveKinds()))[0];

        foreach ([$plain => 'Falcon resolution', GovernanceActKind::sensitiveKinds()[0] => 'Falcon transfer'] as $kind => $title) {
            LegalGovernanceAct::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id, 'kind' => $kind, 'record_state' => LegalGovernanceAct::DRAFTED, 'title' => $title, 'title_ar' => 'قرار فالكون',
                'particulars' => [], 'content_digest' => hash('sha256', $kind.$entity->id), 'decision_mode' => 'meeting', 'decided_on' => '2026-06-01', 'minute_reference' => 'BM-'.$kind,
            ]);
        }

        $words = ['legal_entity_id' => $entity->id, 'title' => 'Falcon dispute', 'title_ar' => 'نزاع فالكون', 'description' => 'Invented', 'description_ar' => 'تجربة', 'recorded_at' => now()];
        LegalCase::query()->withoutLegalEntityScope()->create([...$words, 'type' => CaseVocabulary::DISPUTE, 'forum' => CaseVocabulary::BETWEEN_THE_PARTIES, 'posture' => CaseVocabulary::BROUGHT_AGAINST_US]);
        LegalRisk::query()->withoutLegalEntityScope()->create([...$words, 'severity' => RiskVocabulary::LOW, 'likelihood' => RiskVocabulary::RARE, 'provenance' => 'observed', 'detected_on' => '2026-06-01']);
        LegalCorrespondence::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'direction' => CorrespondenceVocabulary::INCOMING, 'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST,
            'subject' => 'Falcon records asked for', 'subject_ar' => 'طلب سجلات فالكون', 'received_on' => '2026-06-01',
            'state' => CorrespondenceVocabulary::RECEIVED, 'response_due_state' => CorrespondenceVocabulary::DEADLINE_NOT_READ,
        ]);
    }

    private function documentOf(LegalEntity $entity, string $category, string $title): LegalDocument
    {
        return LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'classification' => $category, 'title' => $title, 'title_ar' => 'وثيقة فالكون',
            'reference' => 'REF-'.$entity->id, 'issued_on' => '2026-01-04', 'state' => LegalDocument::ACTIVE,
        ]);
    }

    /** @param  list<int>  $companies */
    private function fileOf(array $companies): AiAttachment
    {
        return AiAttachment::query()->create([
            'user_id' => $this->userWith([])->id, 'legal_entity_id' => $this->mine->id, 'company_ids' => $companies, 'original_name' => 'invented.pdf',
            'mime' => 'application/pdf', 'extension' => 'pdf', 'bytes' => 10, 'sha256' => str_repeat('a', 64), 'kind' => 'document', 'state' => AiAttachment::EMPTY, 'created_at' => now(),
        ]);
    }
}
