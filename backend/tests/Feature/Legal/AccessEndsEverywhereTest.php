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
use App\Domain\Legal\Documents\DocumentCategory;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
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

    private Company $company;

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
        [, $this->company] = $this->seedCompanies();

        // No company behind it, so nothing else could be what lets the adviser in or keeps them out.
        $this->entity = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => self::WORD.' Holding', 'country_code' => 'KW']);
        $this->adviser = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_SENSITIVE_PARTIES, Permissions::LEGAL_MANAGE_DOCUMENTS, Permissions::AI_USE, Permissions::DASHBOARD_VIEW,
        ], [$this->company->id]);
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

    /** @return array<string, array{string, bool}> */
    private function everyWayToReadIt(): array
    {
        $own = "/api/v1/legal/entities/{$this->entity->id}";
        $file = $this->app->make(Attachments::class)->storeForLegalEntity(
            $this->entity->id, $this->adviser, [], UploadedFile::fake()->createWithContent('terms.txt', self::WORD.' terms of business'),
        );
        $document = LegalDocument::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->entity->id, 'classification' => DocumentCategory::COMMERCIAL_LICENCE, 'title' => self::WORD.' licence',
            'title_ar' => 'رخصة', 'reference' => 'REF-1', 'issued_on' => '2026-01-04', 'state' => LegalDocument::ACTIVE, 'ai_attachment_id' => $file->id,
        ]);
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
            // By another word of the title, because the answer repeats what was looked for.
            'the search box' => ['/api/v1/search?q=licence', true],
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
