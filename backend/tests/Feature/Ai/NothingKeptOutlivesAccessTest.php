<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\ComparedWithOdoo;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Chat\ReadScope;
use App\Domain\Ai\Tools\Definitions\LegalContractDraftTool;
use App\Domain\Ai\Tools\Definitions\LegalWorkpaperPackTool;
use App\Domain\Ai\Tools\Definitions\MetricCatalogueTool;
use App\Domain\Ai\Tools\Definitions\ReportCatalogueTool;
use App\Domain\Ai\Tools\OpensMore;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Workspace\Memory\CorporateMemory;
use App\Http\Controllers\Api\V1\AiChatController;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Controllers\Api\V1\Legal\LegalExecutiveReviewController;
use App\Http\Controllers\Api\V1\Legal\LegalWorkspaceController;
use App\Http\Controllers\Api\V1\Outside\GuestRoomController;
use App\Http\Controllers\Api\V1\SearchController;
use App\Models\AiAttachment;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\LegalAuthority;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\LegalExecutiveRun;
use App\Models\LegalExecutiveStep;
use App\Models\LegalFiling;
use App\Models\Permission;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserCompanyPermission;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\EngagesAnAdviser;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * What was kept about a legal entity, asked for again after the access to it has ended.
 *
 * A conversation, a review, a finished file, a link and a search index each keep what they were given.
 * None of them may be the one that still answers.
 */
final class NothingKeptOutlivesAccessTest extends TestCase
{
    use AsksTheAssistant;
    use EngagesAnAdviser;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const WORD = 'Falconry';

    /**
     * Whoever gives back something that was kept. Every address of theirs is gone through below, so one
     * more of them fails this test until somebody has said how it closes.
     */
    private const GIVE_BACK = [
        AiChatController::class, LegalExecutiveReviewController::class, LegalWorkspaceController::class,
        ExportController::class, GuestRoomController::class, SearchController::class,
    ];

    /** Every table that keeps the word of a link, and which of them open something about a legal entity. */
    private const LINKS = [
        'legal_data_room_links' => true, 'report_exports' => true,
        // These open an account or are a session, and what the account may see is asked as ever.
        'account_recoveries' => false, 'advisor_invitations' => false, 'device_tokens' => false, 'password_reset_tokens' => false,
        'personal_access_tokens' => false, 'users' => false,
    ];

    /**
     * Lookups that read by who is asking and tell nobody more of the records for it: the names of figures and
     * of reports, and whether a pack or a draft is offered, which is asked for again where it is made.
     */
    private const OPENS_NOTHING = [MetricCatalogueTool::class, ReportCatalogueTool::class, LegalWorkpaperPackTool::class, LegalContractDraftTool::class];

    private Company $company;

    /** The one the entity keeps its books in. */
    private Company $books;

    private LegalEntity $entity;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->seedPermissions();
        [, $this->company, $this->books] = $this->seedCompanies();
        $this->entity = $this->entityOf($this->books, self::WORD.' Holding');
        $this->switchTheAssistantOn();
    }

    #[Test]
    public function every_way_to_what_was_kept_closes_with_the_access_and_says_so(): void
    {
        $reader = $this->userWithEverything([$this->company->id]);
        $grant = $this->letIn($reader);
        $conversation = $this->answered($reader, $this->company);
        $file = $conversation->attachments()->sole();
        $paper = $this->paper($this->entity, null, ['title' => self::WORD.' licence', 'ai_attachment_id' => $this->original()->id]);
        $review = $this->reviewed($this->entity);
        $export = $this->finishedFile($reader);
        [, $kept, $link, $secret] = $this->roomBehindALink(LegalDocument::query()->withoutLegalEntityScope()->with('attachment')->findOrFail($paper->id));

        config(['premier.exports.chromium_binary' => '/nonexistent']);

        $own = "/api/v1/legal/entities/{$this->entity->id}";
        $says = static fn (string $path, mixed $is) => static fn (TestResponse $answer) => $answer->assertOk()->assertJsonPath($path, $is);
        $missing = static fn (TestResponse $answer) => $answer->assertNotFound()->assertJsonPath('error', 'not_found');
        $finds = static fn (int $many) => static fn (TestResponse $answer) => self::assertSame($many, (int) array_sum(array_column($answer->assertOk()->json('data.groups'), 'total')));

        // Each address as it is registered => where it is asked, what it says while the access stands, and what it says afterwards.
        $ways = [
            'ai/conversations' => ['/api/v1/ai/conversations', $says('data.0.title_withheld', false), $says('data.0.title_withheld', true)],
            'ai/conversations/{conversation}' => ["/api/v1/ai/conversations/{$conversation->id}", $says('meta.withheld', 0), $says('meta.withheld', 2)],
            'ai/conversations/attachments/{attachment}/download' => [
                "/api/v1/ai/conversations/attachments/{$file->id}/download", static fn (TestResponse $answer) => $answer->assertOk(), static fn (TestResponse $answer) => $answer->assertForbidden(),
            ],
            'legal/entities/{entity}/executive-reviews' => ["{$own}/executive-reviews", $says('data.0.id', $review), $missing],
            'legal/entities/{entity}/executive-reviews/{review}' => ["{$own}/executive-reviews/{$review}", $says('data.id', $review), $missing],
            'legal/entities/{entity}/memory' => ["{$own}/memory", $says('meta.withheld', 0), $missing],
            'exports' => ['/api/v1/exports', $says('data.recent.0.revoked', null), $says('data.recent.0.revoked', 'entity_revoked')],
            'exports/{export}' => ["/api/v1/exports/{$export->id}", $says('data.revoked', null), $says('data.download_url', null)],
            'exports/download/{token}' => [
                "/api/v1/exports/download/{$export->download_token}", static fn (TestResponse $answer) => $answer->assertOk(),
                static fn (TestResponse $answer) => $answer->assertForbidden()->assertJsonPath('error', 'entity_revoked'),
            ],
            'search' => ['/api/v1/search?q=licence', $finds(1), $finds(0)],
            'legal/search' => ['/api/v1/legal/search?q=licence', $finds(1), $finds(0)],
            'outside/room' => ['/api/v1/outside/room', $says('data.documents.0.id', $kept->id), $missing],
            // Let in, and then without a browser to print the stamp with. That is asked after the door.
            'outside/room/documents/{document}' => ["/api/v1/outside/room/documents/{$kept->id}", static fn (TestResponse $answer) => $answer->assertStatus(503), $missing],
        ];

        self::assertEqualsCanonicalizing($this->everyAddressThatGivesBack(), array_keys($ways), 'say here how each of these closes');
        self::assertEqualsCanonicalizing(array_keys(self::LINKS), $this->everyTableWithALink(), 'say here what this link opens, and how it closes');

        $ask = fn (string $address): TestResponse => $this->actingAs($reader->fresh())->getJson($address, ['X-Room-Key' => $secret]);

        foreach ($ways as [$address, $open]) {
            $open($ask($address));
        }

        // The reader's own access, and the link of whoever has no account.
        $grant->update(['revoked_at' => now(), 'revoked_by' => $grant->granted_by, 'revoked_reason' => 'The review is finished']);
        DB::table('legal_data_room_links')->where('id', $link->id)->update(['revoked_at' => now(), 'revoked_by' => $grant->granted_by]);

        foreach ($ways as $way => [$address, , $closed]) {
            $closed($answer = $ask($address));
            self::assertStringNotContainsString(self::WORD, (string) $answer->getContent(), $way.' still says it');
        }
    }

    /** @return iterable<string, array{string}> */
    public static function whatCanBeLost(): iterable
    {
        yield 'a company' => ['company'];
        yield 'the Odoo account behind a company' => ['account'];
        yield 'the legal entity' => ['entity'];
        yield 'an engagement that has run out' => ['engagement'];
        yield 'a permission' => ['permission'];
    }

    #[Test]
    #[DataProvider('whatCanBeLost')]
    public function an_answer_goes_with_whatever_it_rested_on_and_is_told_to_no_model_again(string $what): void
    {
        $reader = $this->userWithEverything(match ($what) {
            // With another beside it, which has nothing to do with the entity, or there would be nobody left to ask.
            'company' => [$this->company->id, $this->anotherCompany()],
            'entity' => [$this->books->id],
            default => [$this->company->id],
        });
        $grant = $what === 'entity' ? null : $this->letIn($reader);
        $conversation = $this->answered($reader, $what === 'entity' ? $this->books : $this->company);
        $read = fn (string $locale): TestResponse => $this->actingAs($reader->fresh())->getJson('/api/v1/ai/conversations/'.$conversation->id, ['X-Locale' => $locale])->assertOk();
        self::assertStringContainsString(self::WORD, (string) $read('en')->assertJsonPath('meta.withheld', 0)->getContent());

        match ($what) {
            'company' => $reader->companies()->detach($this->company->id),
            'account' => $this->company->update(['odoo_connection_id' => $this->anotherAccount()]),
            'entity' => LegalEntityCompany::query()->withoutLegalEntityScope()->update(['link_state' => LegalEntityCompany::PROPOSED, 'verified_by' => null, 'verified_at' => null]),
            'engagement' => $grant?->update(['expires_at' => now()->subMinute()]),
            'permission' => $reader->permissionOverrides()->detach(Permission::query()->where('key', Permissions::LEGAL_VIEW)->pluck('id')->all()),
        };

        foreach (['en', 'ar'] as $locale) {
            $after = $read($locale);
            $answer = $after->json('data.messages.1');
            $warnings = array_filter($answer['blocks'], static fn (array $block): bool => ($block['tone'] ?? null) === 'warning');

            self::assertSame([AiMessage::WITHHELD, [], null, []], [$answer['state'], $answer['sources'], $answer['legal'], $answer['attachments']]);
            self::assertSame([Conversations::WITHHELD[$locale]], array_values(array_column($warnings, 'text')));
            self::assertStringNotContainsString(self::WORD, (string) $after->getContent());
            // A permission is what the answer took. The question is the reader's own words, and the file
            // with it their own file, and both close with whom it was put to.
            self::assertSame($what === 'permission' ? [1, false] : [2, true], [$after->json('meta.withheld'), $after->json('data.attachments.0.name_withheld')]);
        }

        $this->instance(Answers::class, $this->answererWith([$this->modelSays('Nothing further.')], app(ToolRegistry::class)));
        $this->actingAs($reader->fresh())
            ->postJson('/api/v1/ai/conversations/ask', ['conversation_id' => $conversation->id, 'question' => 'And what comes after that?'], ['X-Locale' => 'en'])
            ->assertCreated();

        self::assertStringContainsString('Anything else can be asked', $this->wordsSentToTheModel(), 'nothing was replayed, so nothing was shown to be missing from it');
        self::assertStringNotContainsString(self::WORD, $this->wordsSentToTheModel());
        self::assertStringNotContainsString('five letters', $this->wordsSentToTheModel());
    }

    /** @return iterable<string, array{string, array<string, mixed>, string}> what was looked up, with what, and a permission that opened more of it */
    public static function whatOpenedMore(): iterable
    {
        yield 'what a penalty could come to' => ['legal_risks', [], Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE];
        yield 'which tax a lapsed registration is for' => ['legal_remediation_proposals', [], Permissions::TAX_VIEW_REGISTRATIONS];
        yield 'the words of a paper' => ['legal_documents', ['document_id' => 0], Permissions::LEGAL_VIEW_SENSITIVE_PARTIES];
        yield 'what a part of the center asks to have on file' => ['legal_missing_documents', [], Permissions::LEGAL_VIEW_SENSITIVE_PARTIES];
        yield 'what it costs to be in a place' => ['legal_expansion', ['places' => ['XX']], Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE];
    }

    /** The lookup's own permission is one. Each that opened something more of its answer closes it as well. */
    #[Test]
    #[DataProvider('whatOpenedMore')]
    public function an_answer_goes_with_each_permission_that_opened_something_of_it(string $lookup, array $with, string $permission): void
    {
        $reader = $this->userWithEverything([$this->books->id]);

        if (isset($with['document_id'])) {
            $with['document_id'] = (int) $this->paper($this->entity, null)->id;
        }

        $this->instance(Answers::class, $this->answererWith([$this->modelCalls($lookup, $with), $this->modelSays('That is what is on record.')], app(ToolRegistry::class)));
        $kept = $this->actingAs($reader)->postJson('/api/v1/ai/conversations/ask', ['question' => 'What is our current legal standing?'])->assertCreated()->json('data.conversation.id');
        self::assertSame([$lookup], array_column(AiMessage::query()->where('role', AiMessage::ASSISTANT)->sole()->evidence['calls'], 'tool'));

        $lose = static fn (string $one) => $reader->permissionOverrides()->detach(Permission::query()->where('key', $one)->pluck('id')->all());
        $read = fn (): TestResponse => $this->actingAs($reader->fresh())->getJson('/api/v1/ai/conversations/'.$kept)->assertOk();

        // One that has nothing to do with it takes nothing away.
        $lose(Permissions::PURCHASES_VIEW);
        $read()->assertJsonPath('meta.withheld', 0);

        $lose($permission);
        $read()->assertJsonPath('meta.withheld', 1)->assertJsonPath('data.messages.1.state', AiMessage::WITHHELD);
    }

    /** Figures of the business close the same way: with what they are of, and with whom they were told apart by. */
    #[Test]
    public function a_figure_goes_with_what_it_is_of_and_with_what_it_was_cut_by(): void
    {
        $registry = app(ToolRegistry::class);
        $reader = $this->userWithEverything([$this->books->id]);

        foreach ([
            'query_metrics' => [['metrics' => ['gross_profit'], 'dimensions' => ['customer']], [Permissions::FINANCE_VIEW_PROFIT, Permissions::SALES_VIEW_CUSTOMERS]],
            'concentration_analysis' => [[], [Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS]],
            'run_report' => [['report' => 'sales_by_customer'], [Permissions::SALES_VIEW, Permissions::SALES_VIEW_CUSTOMERS]],
            'subscription_intelligence' => [['view' => 'cohorts'], [Permissions::SALES_VIEW_CUSTOMERS]],
            'business_insights' => [[], [Permissions::FINANCE_VIEW_PROFIT, Permissions::SALES_VIEW_CUSTOMERS]],
            'data_quality' => [[], [Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE, Permissions::FINANCE_VIEW_RECONCILIATIONS, Permissions::FINANCE_VIEW_RECEIVABLES]],
            // What Odoo says of a figure, and the accounts behind the cost of what was sold.
            'run_report ' => [['report' => 'odoo_reconciliation'], ComparedWithOdoo::everyPermission()],
            'run_report  ' => [['report' => 'profit_and_loss'], [Permissions::FINANCE_VIEW_COST_OF_SALES]],
        ] as $lookup => [$with, $needs]) {
            $lookup = trim($lookup);
            self::assertSame([], array_values(array_diff($needs, $registry->restedOn($lookup, $with, $reader))), $lookup);
        }
    }

    /**
     * A right that is given company by company opens the part of the companies it is held for. The answer
     * keeps which, closes when it is taken back for that one, and does not mind what the other never had.
     */
    #[Test]
    public function a_right_held_for_one_of_the_companies_in_view_closes_the_answer_when_that_one_is_taken_back(): void
    {
        $other = $this->anotherCompany();
        $cost = Permissions::FINANCE_VIEW_COST_OF_SALES;
        $reader = $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), Permissions::overJournals())), [$this->books->id, $other]);
        $grant = UserCompanyPermission::query()->create([
            'user_id' => $reader->id, 'company_id' => $this->books->id, 'permission_id' => Permission::query()->where('key', $cost)->value('id'),
            'purpose' => 'To keep the books of one company', 'starts_at' => now()->subDay(),
        ]);
        $reader = $reader->fresh();
        $this->actingAs($reader);
        app(CompanyContext::class)->resolve($reader, [$this->books->id, $other]);

        $kept = app(ToolRegistry::class)->restedOn('run_report', ['report' => 'profit_and_loss'], $reader);
        self::assertContains($cost.'@'.$this->books->id, $kept);
        self::assertSame([], preg_grep('/^'.preg_quote($cost, '/').'(@'.$other.')?$/', $kept), 'nothing of the other company was opened by it');

        $refuses = fn (): ?string => ReadScope::heldBy($reader->fresh(), app(CompanyContext::class))->refuses([$this->books->id, $other], [], [], $kept);
        self::assertNull($refuses(), 'whoever got it may read it again');

        $grant->forceFill(['revoked_at' => now(), 'revoked_reason' => 'The books moved to somebody else'])->save();
        self::assertSame(ReadScope::PERMISSION, $refuses());
    }

    /** An amount of tax takes two permissions. Whoever holds one of them was shown none, and is not shut out of the rest. */
    #[Test]
    public function an_answer_stays_open_to_whoever_got_it_with_half_of_what_an_amount_of_tax_takes(): void
    {
        $registry = app(ToolRegistry::class);

        foreach ([Permissions::FINANCE_VIEW_TAX, Permissions::TAX_VIEW_EXPOSURE] as $lacks) {
            $reader = $this->userWith(array_values(array_diff(array_keys(Permissions::catalogue()), [$lacks])), [$this->books->id]);
            $this->actingAs($reader);
            $scope = ReadScope::heldBy($reader, app(CompanyContext::class));

            foreach (['cash_flow_plan', 'financial_audit', 'data_quality', 'legal_tax_due'] as $lookup) {
                self::assertNotSame([], $kept = $registry->restedOn($lookup, [], $reader), $lookup);
                self::assertNull($scope->refuses([], [], [], $kept), $lookup.' without '.$lacks);
            }
        }
    }

    /** One written tomorrow is found here before anybody keeps an answer of it. */
    #[Test]
    public function a_lookup_that_reads_by_who_is_asking_names_what_that_opens(): void
    {
        $silent = [];

        foreach (glob(app_path('Domain/Ai/Tools/Definitions/*.php')) ?: [] as $file) {
            $class = 'App\\Domain\\Ai\\Tools\\Definitions\\'.basename($file, '.php');

            if (str_contains((string) file_get_contents($file), '$context->user') && ! is_a($class, OpensMore::class, true)) {
                $silent[] = $class;
            }
        }

        self::assertEqualsCanonicalizing(self::OPENS_NOTHING, $silent, 'name the permission that opens more of its answer, or say here that none does');
    }

    #[Test]
    public function the_history_of_one_entity_is_in_order_and_holds_nothing_of_another(): void
    {
        $reader = $this->userWithEverything([$this->company->id, $this->books->id]);
        $other = $this->entityOf($this->company, 'Saltmarsh Holding');

        foreach ([[$this->entity, $this->books, self::WORD], [$other, $this->company, 'Saltmarsh']] as [$entity, $books, $word]) {
            $this->answered($reader, $books, $entity, 'What is open at '.$word.'?');
            $this->paper($entity, null, ['title' => $word.' licence']);
            $this->letter($entity, ['subject' => $word.' records asked for', 'subject_ar' => $word]);
            $this->reviewed($entity);
            $this->requestedApproval($entity, $reader);
            $this->preparedReturn($entity, $books);
        }

        foreach ([[$this->entity, 'Saltmarsh'], [$other, self::WORD]] as [$entity, $others]) {
            $history = $this->actingAs($reader)->getJson("/api/v1/legal/entities/{$entity->id}/memory?companies=all")->assertOk()->assertJsonPath('meta.withheld', 0);
            $entries = $history->json('data');

            // One of each kind there is. A kind that is new belongs in this list before anybody reads it.
            self::assertEqualsCanonicalizing(app(CorporateMemory::class)->kinds(), array_column($entries, 'kind'));
            $days = array_column($entries, 'on');
            rsort($days);
            self::assertSame($days, array_column($entries, 'on'));
            self::assertStringNotContainsString($others, (string) $history->getContent());
        }
    }

    /** @return list<string> as they are registered, without what every address begins with */
    private function everyAddressThatGivesBack(): array
    {
        return array_values(array_map(
            static fn (RouteItem $route): string => Str::after($route->uri(), 'api/v1/'),
            array_filter(
                Route::getRoutes()->getRoutes(),
                static fn (RouteItem $route): bool => in_array('GET', $route->methods(), true) && in_array($route->getControllerClass(), self::GIVE_BACK, true),
            ),
        ));
    }

    /** @return list<string> */
    private function everyTableWithALink(): array
    {
        return DB::table('information_schema.columns')
            ->where('table_schema', 'public')->whereRaw("column_name ~ '(^|_)(token(_hash)?|link_hash)$'")
            ->distinct()->pluck('table_name')->all();
    }

    private function letIn(User $reader): UserLegalEntityAccess
    {
        return UserLegalEntityAccess::query()->create([
            'user_id' => $reader->id, 'legal_entity_id' => $this->entity->id, 'granted_by' => $this->userWith([], [], true)->id,
            'kind' => 'advisor', 'purpose' => 'To review the filings of one year', 'expires_at' => now()->addMonth(),
        ]);
    }

    /** A question with a file, its answer with a table and a citation, and a turn about nobody. As they are kept. */
    private function answered(User $reader, Company $books, ?LegalEntity $entity = null, string $question = 'What is open there?'): AiConversation
    {
        $entity ??= $this->entity;
        $scope = ['company_ids' => [(int) $books->id], 'connection_ids' => [(int) $books->odoo_connection_id]];
        $turn = $scope + ['state' => AiMessage::ANSWERED, 'legal_entity_ids' => [(int) $entity->id], 'created_at' => now()];
        $conversation = AiConversation::query()->create($scope + [
            'user_id' => $reader->id, 'locale' => 'en', 'title' => $question, 'title_company_ids' => $scope['company_ids'], 'title_entity_ids' => [(int) $entity->id],
            'legal_entity_ids' => [(int) $entity->id],
        ]);
        $file = AiAttachment::query()->create([
            'ai_conversation_id' => $conversation->id, 'user_id' => $reader->id, 'company_ids' => $scope['company_ids'], 'original_name' => 'lease.txt', 'mime' => 'text/plain',
            'extension' => 'txt', 'bytes' => 5, 'sha256' => hash('sha256', 'lease'), 'path' => 'ai-attachments/lease.txt', 'kind' => 'text', 'state' => AiAttachment::EMPTY, 'created_at' => now(),
        ]);
        Storage::disk($file->disk())->put((string) $file->path, 'lease');

        $conversation->messages()->create($turn + ['role' => AiMessage::USER, 'content' => $question])->attachments()->sync([$file->id]);
        $said = $entity->name.' owes an answer to five letters.';
        $conversation->messages()->create($turn + [
            'role' => AiMessage::ASSISTANT, 'content' => $said, 'required_permissions' => [Permissions::LEGAL_VIEW], 'legal_basis' => ['standing' => 'grounded', 'readings' => []],
            'blocks' => [Block::paragraph($said), Block::table([['key' => 'entity', 'label' => 'Entity']], [['entity' => $entity->name]])],
        ])->sources()->create(['kind' => 'legal_entity', 'record_id' => (string) $entity->id, 'label' => $entity->name, 'legal_entity_id' => $entity->id]);
        $conversation->messages()->create([
            'role' => AiMessage::ASSISTANT, 'content' => 'Anything else can be asked at any time.', 'state' => AiMessage::ANSWERED,
            'company_ids' => [], 'connection_ids' => [], 'legal_entity_ids' => [], 'required_permissions' => [], 'created_at' => now(),
        ]);

        return $conversation;
    }

    /** The file behind the paper, held under the entity's own company. */
    private function original(): AiAttachment
    {
        $file = AiAttachment::query()->create([
            'legal_entity_id' => $this->entity->id, 'user_id' => $this->userWith([])->id, 'company_ids' => [$this->books->id], 'original_name' => 'terms.txt', 'mime' => 'text/plain',
            'extension' => 'txt', 'bytes' => 5, 'sha256' => hash('sha256', 'terms'), 'path' => 'legal-documents/terms.txt', 'kind' => 'text', 'state' => AiAttachment::EXTRACTED, 'created_at' => now(),
        ]);
        Storage::disk($file->disk())->put((string) $file->path, 'terms');

        return $file;
    }

    /** A review of the executives with the step that looked at the records. */
    private function reviewed(LegalEntity $entity): int
    {
        $run = LegalExecutiveRun::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'slot' => 'month:2026-06', 'cause' => LegalExecutiveRun::BY_SCHEDULE, 'period_from' => '2026-01-01', 'period_to' => '2026-06-15',
            'days_ahead' => 90, 'locale' => 'en', 'state' => LegalExecutiveRun::FINISHED, 'conclusion' => LegalExecutiveRun::NOTHING_FOUND,
            'because' => [], 'open' => [], 'started_at' => now(), 'seen_at' => now(), 'finished_at' => now(),
        ]);
        LegalExecutiveStep::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'legal_executive_run_id' => $run->id, 'position' => 1, 'step' => 'evidence', 'role' => ExecutiveRoles::INTERNAL_AUDITOR, 'agent_key' => 'fixture',
            'state' => LegalExecutiveStep::DONE, 'engine' => 'quality_center', 'engine_version' => 'fixture', 'basis' => LegalExecutiveStep::MEASURED,
            'permissions' => [Permissions::LEGAL_VIEW], 'started_at' => now(), 'finished_at' => now(),
        ]);

        return (int) $run->id;
    }

    private function finishedFile(User $reader): ReportExport
    {
        Storage::disk('local')->put($path = 'exports/'.Str::random(8).'.csv', "a,b\n1,2\n");

        return ReportExport::query()->create([
            'user_id' => $reader->id, 'report_key' => 'products', 'format' => 'csv', 'status' => ReportExport::COMPLETED, 'file_path' => $path,
            'download_token' => Str::random(40), 'expires_at' => now()->addDays(2), 'filters' => ['companies' => [$this->company->id], 'legal_entity_id' => $this->entity->id],
        ]);
    }

    private function requestedApproval(LegalEntity $entity, User $by): void
    {
        DB::table('approvals')->insert([
            'legal_entity_id' => $entity->id, 'operation' => ApprovalOperation::FILING_SUBMIT_EXTERNAL, 'scope_kind' => 'legal_entity', 'payload' => '{}',
            'payload_digest' => str_repeat('a', 64), 'requested_by' => $by->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function preparedReturn(LegalEntity $entity, Company $books): void
    {
        $duty = $this->dutyOf($entity);
        $authority = LegalAuthority::query()->firstOrCreate(
            ['jurisdiction_id' => $duty->jurisdiction_id, 'code' => 'FIX'],
            ['kind' => 'tax', 'name' => 'Synthetic authority', 'name_ar' => 'جهة تجريبية'],
        );
        LegalFiling::query()->withoutGlobalScopes()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $books->id, 'jurisdiction_id' => $duty->jurisdiction_id, 'authority_id' => $authority->id, 'legal_obligation_id' => $duty->id,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30', 'status' => LegalFiling::DRAFT, 'version' => 1, 'answers' => [],
        ]);
    }

    private function anotherCompany(): int
    {
        return (int) Company::query()->create([
            ...$this->company->only(['odoo_connection_id', 'currency_code', 'country_code', 'is_active']), 'odoo_id' => 90, 'name' => 'Another Company', 'sequence' => 9,
        ])->id;
    }

    /** Another installation of Odoo, as the first is. */
    private function anotherAccount(): int
    {
        $account = $this->company->connection->replicate();
        $account->name = 'Another';
        $account->save();

        return (int) $account->id;
    }
}
