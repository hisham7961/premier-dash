<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Cases\CaseVocabulary;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Workspace\LegalSearch;
use App\Models\AiAttachment;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalCase;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalFiling;
use App\Models\LegalGovernanceAct;
use App\Models\LegalObligation;
use App\Models\LegalRisk;
use App\Models\User;
use App\Providers\Legal\FindingsInSearch;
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
            ['legal_case', 'legal_risk', 'legal_correspondence', 'legal_related_party', 'legal_agreement', 'legal_pricing_file'],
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

    /** Inside the center the same search reads its records alone, and each kind left out is named. */
    #[Test]
    public function the_centres_own_box_searches_its_records_and_nothing_else(): void
    {
        $look = fn (User $reader): array => $this->actingAs($reader)->getJson('/api/v1/legal/search?q=falcon')->assertOk()->json();
        $officer = $this->reader([Permissions::LEGAL_VIEW, Permissions::SALES_VIEW]);
        $answer = $look($officer);

        self::assertSame($this->look($officer, 'falcon')['data']['groups'], $answer['data']['groups'], 'one search, asked from two places');
        self::assertSame(['legal_entity', 'legal_place', 'legal_obligation', 'legal_filing', 'legal_document', 'legal_governance_act'], array_slice($answer['meta']['searched'], 0, 6));
        self::assertSame([], array_filter($answer['meta']['searched'], static fn (string $kind): bool => ! str_starts_with($kind, 'legal_')));
        self::assertEqualsCanonicalizing(['legal_correspondence', 'legal_case', 'legal_risk', 'legal_related_party', 'legal_agreement', 'legal_pricing_file'], array_column($answer['meta']['skipped'], 'type'));
        // Whom somebody let in from outside is not even said to be kept back.
        self::assertStringNotContainsString('legal_adviser', json_encode($answer));

        $all = $look($this->reader([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]));
        self::assertSame([], $all['meta']['skipped']);
        self::assertStringNotContainsString('Falcon Southern', json_encode($all['data']));

        $this->actingAs($this->reader([Permissions::SALES_VIEW]))->getJson('/api/v1/legal/search?q=falcon')->assertForbidden();
    }

    #[Test]
    public function a_place_is_found_by_either_name_and_says_what_it_is_part_of(): void
    {
        $country = $this->placeCalled('ZZ', 'country', 'Falconia', 'بلاد الصقر');
        $this->placeCalled('ZZ-1', 'emirate', 'Harbour of Falconia', 'ميناء الصقر', $country);
        $this->placeCalled('ZZ-2', 'emirate', 'Old Falconia', 'الصقر القديم', $country)->update(['is_active' => false]);
        $reader = $this->reader([Permissions::LEGAL_VIEW]);
        $places = fn (string $term): array => collect($this->look($reader, $term)['data']['groups'])->firstWhere('type', 'legal_place') ?? ['total' => 0, 'results' => []];

        self::assertSame(2, $places('falconia')['total'], 'one that is no longer used is not offered');
        self::assertSame(['Harbour of Falconia', 'Falconia'], [$places('ميناء')['results'][0]['title'], $places('ميناء')['results'][0]['subtitle']]);
        self::assertStringStartsWith('/legal/jurisdictions/', $places('ميناء')['results'][0]['to']);
    }

    /** A filing belongs to an entity and to one set of books, and is found by whoever reaches both. */
    #[Test]
    public function a_filing_is_found_by_its_form_and_by_nobody_who_does_not_reach_it(): void
    {
        $place = $this->placeCalled('ZZ', 'country', 'Fixtureland', 'بلاد التجربة');
        $authority = LegalAuthority::query()->create(['jurisdiction_id' => $place->id, 'code' => 'FX', 'kind' => 'tax', 'name' => 'Fixture office', 'name_ar' => 'مكتب التجربة']);
        $mine = $this->filingOf($this->mine, $this->first, $authority);
        $this->filingOf($this->theirs, $this->second, $authority);
        $found = fn (User $reader): array => collect($this->look($reader, 'FX-RETURN')['data']['groups'])->firstWhere('type', 'legal_filing') ?? ['total' => 0, 'results' => []];

        $group = $found($this->reader([Permissions::LEGAL_VIEW]));
        self::assertSame([1, [(int) $mine->id]], [$group['total'], array_column($group['results'], 'id')]);
        self::assertSame("/legal/filings/{$mine->id}?entity={$this->mine->id}", $group['results'][0]['to']);
        self::assertSame('2026-11-30', $group['results'][0]['date'], 'the same return is made every month');
        self::assertSame(0, $found($this->reader([Permissions::SALES_VIEW]))['total']);
    }

    /** What the menu leaves out the search leaves out, and does not blame a permission for it. */
    #[Test]
    public function a_part_of_the_centre_that_is_turned_off_is_not_searched(): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::REPORTS_VIEW_COMBINED], [$this->first->id, $this->second->id]);
        // Both entities are looked through together only by whoever may read several together, and asks for it.
        $look = fn (): array => $this->actingAs($reader)->getJson('/api/v1/search?q=dispute&companies=all&entities=all')->assertOk()->json();
        $cases = fn (): ?array => collect($look()['data']['groups'])->firstWhere('type', 'legal_case');
        self::assertSame(2, $cases()['total'], 'the premise');

        $switches = app(CapabilitySwitches::class);
        app(CompanyContext::class)->resolve($reader);
        app(LegalEntityContext::class)->resolve($reader);
        self::assertSame([], $switches->decide('cases', false, $reader, (int) $this->theirs->id));
        self::assertSame([1, 'Falcon Northern'], [$cases()['total'], $cases()['results'][0]['subtitle']]);

        self::assertSame([], $switches->decide('cases', false, $reader));
        self::assertSame([], $switches->decide('cases', false, $reader, (int) $this->mine->id));
        self::assertNull($cases());
        $answer = $look();
        self::assertNotContains('legal_case', [...$answer['meta']['searched'], ...array_column($answer['meta']['skipped'], 'type')]);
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
        $nobody = $this->reader([]);
        $kinds = ['legal', 'consolidation_group', ...array_keys(app(LegalSearch::class)->definitions($nobody)), ...array_keys(app(FindingsInSearch::class)->definitions($nobody))];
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

    private function placeCalled(string $code, string $level, string $name, string $nameAr, ?Jurisdiction $within = null): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => $level, 'country_code' => 'ZZ', 'parent_id' => $within?->id,
            'name' => $name, 'name_ar' => $nameAr, 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
    }

    private function filingOf(LegalEntity $entity, Company $books, LegalAuthority $authority): LegalFiling
    {
        $duty = LegalObligation::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'jurisdiction_id' => $authority->jurisdiction_id, 'obligation_key' => 'fixture.return', 'topic' => 'value_added_tax',
            'recurrence' => 'periodic', 'period_key' => '2026-11', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'origin' => LegalObligation::MANUAL, 'manual_provenance' => 'Written for this test.', 'applicability' => 'yes',
            'compliance_status' => LegalObligation::UNKNOWN, 'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(),
        ]);

        return LegalFiling::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $books->id, 'jurisdiction_id' => $authority->jurisdiction_id, 'authority_id' => $authority->id,
            'legal_obligation_id' => $duty->id, 'form_code' => 'FX-RETURN', 'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
            'status' => LegalFiling::DRAFT, 'version' => 1, 'answers' => [],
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
