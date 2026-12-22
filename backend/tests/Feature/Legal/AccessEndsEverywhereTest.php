<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Attachments\Attachments;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Documents\CorrespondenceVocabulary;
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\LegalCorrespondence;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

/**
 * Access to one legal entity ends everywhere at once.
 *
 * Taking a page away and leaving the file, the search box and last week's conversation is what
 * ending access usually means. Here one person is let into one entity by name and reads it every
 * way there is; then the access ends, by its date and by somebody's hand, and each way is tried
 * again.
 */
final class AccessEndsEverywhereTest extends TestCase
{
    use RefreshDatabase;

    private const WORD = 'Falconry';

    /** The one the entity keeps its books in. The adviser holds the other. */
    private Company $books;

    private LegalEntity $entity;

    private User $adviser;

    private UserLegalEntityAccess $grant;

    /** @var array<string, array{string, bool}> how it is read => [address, whether it is still there afterwards and says nothing] */
    private array $ways;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedPermissions();
        [, $company, $this->books] = $this->seedCompanies();

        // It keeps its books in a company the adviser does not hold, and its papers and letters were
        // filed under that company. The access given by name is all that lets them in.
        $this->entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => self::WORD.' Holding', 'country_code' => 'KW']);
        $this->link($this->books, LegalEntityCompany::VERIFIED);
        $this->adviser = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::AI_USE, Permissions::DASHBOARD_VIEW,
        ], [$company->id]);
        $this->grant = UserLegalEntityAccess::query()->create([
            'user_id' => $this->adviser->id, 'legal_entity_id' => $this->entity->id, 'granted_by' => $this->userWith([], [], true)->id,
            'kind' => 'advisor', 'purpose' => 'To review the filings of one year', 'expires_at' => now()->addDay(),
        ]);

        $this->ways = $this->everyWayToReadIt();
    }

    /** @return iterable<string, array{bool}> */
    public static function endings(): iterable
    {
        yield 'its last day has passed' => [true];
        yield 'somebody took it back' => [false];
    }

    #[Test]
    #[DataProvider('endings')]
    public function every_way_in_closes_with_the_access(bool $byItsDate): void
    {
        foreach ($this->ways as $way => [$address]) {
            $answer = $this->actingAs($this->adviser)->get($address, ['Accept' => 'application/json']);
            self::assertSame(200, $answer->baseResponse->getStatusCode(), "{$way}: ".$this->said($answer));
            self::assertStringContainsString(self::WORD, $this->said($answer), "{$way} did not say the word this test looks for");
        }
        self::assertStringContainsString(self::WORD, $this->theAssistantLooksItUp());

        $byItsDate
            ? $this->travel(2)->days()
            : $this->grant->update(['revoked_at' => now(), 'revoked_by' => $this->grant->granted_by, 'revoked_reason' => 'The review is finished']);

        foreach ($this->ways as $way => [$address, $stays]) {
            $answer = $this->actingAs($this->adviser)->get($address, ['Accept' => 'application/json']);

            self::assertStringNotContainsString(self::WORD, $this->said($answer), "{$way} still says it");
            $stays ? $answer->assertOk() : $answer->assertNotFound();
        }
        self::assertStringNotContainsString(self::WORD, $this->theAssistantLooksItUp());
    }

    /**
     * What was filed under a company of the entity itself is part of the file they were given, and
     * what was filed under anybody else's is not. A link nobody has confirmed makes no company its own.
     */
    #[Test]
    public function the_access_opens_what_is_filed_under_the_entitys_own_companies_and_nothing_else(): void
    {
        $another = $this->another('Another Company');
        $claimed = $this->another('Claimed Company');
        $this->link($claimed, LegalEntityCompany::PROPOSED);
        [$paper, $letter] = [$this->paper(), $this->letter()];

        foreach ([[[$this->books], true], [[$this->books, $another], false], [[$another], false], [[$claimed], false]] as [$under, $opens]) {
            $this->filed($paper, $letter, $under);
            $this->assertRead($this->adviser, $paper, $letter, $opens, implode(' and ', array_column($under, 'name')));
        }
    }

    /** They were given one of its companies and not the file: what the other brought in stays shut. */
    #[Test]
    public function somebody_who_comes_through_one_company_does_not_read_what_another_brought_in(): void
    {
        $second = $this->another('Second Books');
        $this->link($second, LegalEntityCompany::VERIFIED);
        $colleague = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS], [$this->books->id]);
        [$paper, $letter] = [$this->paper(), $this->letter()];

        $this->filed($paper, $letter, [$this->books]);
        $this->assertRead($colleague, $paper, $letter, true, 'their own company');
        $this->filed($paper, $letter, [$this->books, $second]);
        $this->assertRead($colleague, $paper, $letter, false, 'the other company');

        // Let in by name as well, they have the whole of it, until that ends.
        $grant = UserLegalEntityAccess::query()->create([
            'user_id' => $colleague->id, 'legal_entity_id' => $this->entity->id, 'granted_by' => $this->grant->granted_by, 'kind' => 'colleague', 'purpose' => 'To prepare the annual file',
        ]);
        $this->assertRead($colleague, $paper, $letter, true, 'the other company, let in by name');
        $grant->update(['revoked_at' => now(), 'revoked_by' => $this->grant->granted_by, 'revoked_reason' => 'The file is done']);
        $this->assertRead($colleague, $paper, $letter, false, 'the other company, afterwards');
    }

    /** A company left out of the dashboards is still a company of the legal person, whose papers they are. */
    #[Test]
    public function an_owner_who_leaves_a_company_out_of_the_dashboards_keeps_its_papers(): void
    {
        [$paper, $letter] = [$this->paper(), $this->letter()];
        $this->filed($paper, $letter, [$this->books]);
        $this->books->update(['is_selected' => false]);

        $this->assertRead(User::query()->where('is_owner', true)->firstOrFail(), $paper, $letter, true, 'a company left out');
    }

    private function assertRead(User $reader, LegalDocument $paper, LegalCorrespondence $letter, bool $opens, string $under): void
    {
        $get = fn (string $address): TestResponse => $this->actingAs($reader->fresh())->get($address, ['Accept' => 'application/json']);

        foreach (['paper' => ['documents', $paper->id], 'letter' => ['correspondence', $letter->id]] as $what => [$register, $id]) {
            $said = "a {$what} under {$under}";
            $list = $get("{$this->own()}/{$register}?per_page=50")->assertOk();
            $row = collect($list->json('data'))->firstWhere('id', $id);

            $one = $get("{$this->own()}/{$register}/{$id}");
            self::assertSame($opens ? 200 : 403, $one->baseResponse->getStatusCode(), "{$said}: ".$one->getContent());
            self::assertSame(! $opens, $row['withheld'] ?? false, "{$said}, in the list");
            self::assertSame($opens ? 0 : 1, $list->json('meta.withheld_count'), "{$said}, as counted");
            self::assertSame($opens ? 1 : 0, collect($get("/api/v1/search?entities={$this->entity->id}&q=Kestrel")->assertOk()->json('data.groups'))
                ->firstWhere('type', $what === 'paper' ? 'legal_document' : 'legal_correspondence')['total'] ?? 0, "{$said}, by the search box");
        }

        self::assertSame($opens ? 200 : 403, $get("{$this->own()}/documents/{$paper->id}/download")->baseResponse->getStatusCode(), "the file of a paper under {$under}");
    }

    /** @param  list<Company>  $under */
    private function filed(LegalDocument $paper, LegalCorrespondence $letter, array $under): void
    {
        $ids = array_map(static fn (Company $company): int => (int) $company->id, $under);
        $paper->attachment()->update(['company_ids' => json_encode($ids)]);
        // A letter names one company: of these, the last.
        $letter->forceFill(['company_id' => end($ids)])->save();
    }

    private function paper(): LegalDocument
    {
        $file = $this->app->make(Attachments::class)->storeForLegalEntity(
            $this->entity->id, $this->adviser, [], UploadedFile::fake()->createWithContent('kestrel.txt', 'Kestrel terms of business'),
        );

        return LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => 'Kestrel licence',
            'title_ar' => 'رخصة', 'reference' => 'REF-2', 'issued_on' => '2026-01-05', 'state' => LegalDocument::ACTIVE, 'ai_attachment_id' => $file->id,
        ]);
    }

    private function letter(string $word = 'Kestrel', ?Company $under = null): LegalCorrespondence
    {
        return LegalCorrespondence::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $under?->id, 'direction' => CorrespondenceVocabulary::INCOMING,
            'classification' => CorrespondenceVocabulary::INFORMATION_REQUEST, 'subject' => $word.' records asked for', 'subject_ar' => 'طلب سجلات',
            'received_on' => '2026-06-01', 'state' => CorrespondenceVocabulary::RECEIVED, 'response_due_state' => CorrespondenceVocabulary::DEADLINE_NOT_READ,
        ]);
    }

    private function another(string $name): Company
    {
        return Company::query()->create([...$this->books->only(['odoo_connection_id', 'currency_code', 'country_code', 'is_active']),
            'odoo_id' => 90 + Company::query()->count(), 'name' => $name, 'sequence' => 9]);
    }

    private function link(Company $company, string $state): void
    {
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'company_id' => $company->id, 'odoo_connection_id' => $company->odoo_connection_id, 'link_state' => $state,
            ...($state === LegalEntityCompany::VERIFIED ? ['verified_by' => $this->userWith([], [], true)->id, 'verified_at' => now()] : []),
        ]);
    }

    private function own(): string
    {
        return "/api/v1/legal/entities/{$this->entity->id}";
    }

    /** @return array<string, array{string, bool}> */
    private function everyWayToReadIt(): array
    {
        $own = $this->own();
        $file = $this->app->make(Attachments::class)->storeForLegalEntity(
            $this->entity->id, $this->adviser, [(int) $this->books->id], UploadedFile::fake()->createWithContent('terms.txt', self::WORD.' terms of business'),
        );
        $document = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => self::WORD.' licence',
            'title_ar' => 'رخصة', 'reference' => 'REF-1', 'issued_on' => '2026-01-04', 'state' => LegalDocument::ACTIVE, 'ai_attachment_id' => $file->id,
        ]);
        $letter = $this->letter(self::WORD, $this->books);
        $this->contextFor($this->adviser);
        $this->app->make(LegalEntityContext::class)->resolve($this->adviser);
        [$approval, $problems] = $this->app->make(ApprovalGate::class)->request(
            ApprovalOperation::FILING_SUBMIT_EXTERNAL, $this->adviser, ['title' => self::WORD.' filing'],
            legalEntityId: $this->entity->id, note: self::WORD.' filing for one year',
        );
        self::assertSame([], $problems);

        $this->assistantSays(self::WORD.' Holding has nothing open.');
        $conversation = $this->actingAs($this->adviser)->postJson('/api/v1/ai/conversations/ask', ['question' => 'What is open?'])
            ->assertCreated()->json('data.conversation.id');

        return [
            'the list of entities' => ['/api/v1/legal/entities', true],
            'the entity itself' => [$own, false],
            'its documents' => ["{$own}/documents", false],
            'one document' => ["{$own}/documents/{$document->id}", false],
            'the file behind it' => ["{$own}/documents/{$document->id}/download", false],
            'its letters' => ["{$own}/correspondence", false],
            'one letter' => ["{$own}/correspondence/{$letter->id}", false],
            // By another word of the title, because the answer repeats what was looked for.
            'the search box, for a paper' => ['/api/v1/search?q=licence', true],
            'the search box, for a letter' => ['/api/v1/search?q=records', true],
            'an approval about it' => ["/api/v1/legal/approvals/{$approval->id}", false],
            'an answer the assistant gave' => ["/api/v1/ai/conversations/{$conversation}", true],
        ];
    }

    private function theAssistantLooksItUp(): string
    {
        $reader = $this->adviser->fresh();
        $companies = $this->contextFor($reader);
        $this->app->make(LegalEntityContext::class)->resolve($reader);

        return (string) json_encode($this->app->make(ToolRegistry::class)
            ->invoke('legal_standing', [], new ToolContext($reader, $companies, 'en'))->payload(), JSON_UNESCAPED_UNICODE);
    }

    private function said(TestResponse $answer): string
    {
        return $answer->baseResponse instanceof StreamedResponse ? $answer->streamedContent() : (string) $answer->getContent();
    }

    private function assistantSays(string $words): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);

        $this->instance(Answers::class, new class($words) implements Answers
        {
            public function __construct(private string $words) {}

            public function answer(User $user, CompanyContext $companies, string $question, array $history = [], string $locale = 'en', string $profileKey = 'chat', array $attachments = [], ?AskedAbout $about = null): Answer
            {
                return new Answer(
                    state: AiMessage::ANSWERED, blocks: [Block::paragraph($this->words)], text: $this->words, sources: [],
                    evidence: [['tool' => 'legal_standing', 'arguments' => [], 'rows' => 1]], notes: [], unverifiedFigures: [], inventedReferences: [],
                    companyIds: $companies->ids(), classification: Classification::CONFIDENTIAL, minimised: true, promptTokens: 1, completionTokens: 1, toolCalls: 1,
                );
            }
        });
    }
}
