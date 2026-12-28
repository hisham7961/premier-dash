<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Tools\ToolContext;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Legal\Expansion\StudyRates;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Http\Guardrails\PastOperations;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiProvider;
use App\Models\ExpansionStudy;
use App\Models\LegalEntity;
use App\Models\LegalGuardrailDecision;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\GuardrailWorld;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/**
 * Asking about a legal entity that is not on Odoo, and whose books answer what is asked from an entity's page.
 *
 * Somebody can be let into nothing but a company abroad. What is on record about it is theirs to ask
 * about, and no figure of another company stands in for the books it does not have.
 */
final class AskingAboutAnEntityWithoutACompanyTest extends TestCase
{
    use AsksTheAssistant;
    use GuardrailWorld;
    use RefreshDatabase;
    use WritesDatedLegalRecords;

    private const CONVERSATIONS = '/api/v1/ai/conversations';

    private const ASK = self::CONVERSATIONS.'/ask';

    private const FILES = self::CONVERSATIONS.'/attachments';

    private const SALES = 'What were our sales last month?';

    private LegalEntity $abroad;

    protected function setUp(): void
    {
        parent::setUp();
        $this->buildGuardrailWorld();
        $this->abroad = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Harborview Holdings', 'name_ar' => 'هاربرفيو القابضة', 'country_code' => 'XA', 'jurisdiction_id' => $this->country->id, 'status' => 'active',
        ]);
        $this->switchTheAssistantOn();
    }

    // ------------------------------------------------------------------ nothing but the company abroad

    #[Test]
    public function somebody_let_into_nothing_but_a_company_abroad_is_answered_from_its_records(): void
    {
        $duty = $this->duty($this->abroad, $this->country, null, null);
        $this->duty($this->entity, $this->country, null, null);
        $this->theModel([$this->modelCalls('legal_obligations', []), $this->modelSays('One duty is on record.')]);

        $told = $this->actingAs($this->letIn())->postJson(self::ASK, ['question' => self::SALES])->assertCreated()->json('data');

        self::assertSame(AgentRegistry::LEGAL, $told['message']['answered_by']['agent']);
        self::assertContains(['legal_obligation', (string) $duty->id], array_map(static fn (array $source): array => [$source['kind'], $source['record_id']], $told['message']['sources']));
        self::assertSame([(int) $this->abroad->id], array_values(array_unique(array_column($told['message']['sources'], 'legal_entity_id'))));

        // It has no books, so none are offered, none are named on the turn, and the model is told so.
        self::assertSame([[], []], [$told['question']['companies'], $told['message']['companies']]);
        self::assertSame([], array_filter($this->offeredIn(0), static fn (string $lookup): bool => ! str_starts_with($lookup, 'legal_')));
        self::assertStringContainsString('they cannot be read here', $this->toldFirst(0));
    }

    #[Test]
    public function no_lookup_over_the_books_is_offered_or_runs_where_there_are_none(): void
    {
        // Holding every permission there is, so that none of them is why something stays shut.
        $reader = $this->letIn();
        $here = new ToolContext($reader, $this->contextFor($reader), 'en');
        app(LegalEntityContext::class)->resolve($reader);
        $registry = app(ToolRegistry::class);
        $offered = array_column(array_column($registry->definitions($here), 'function'), 'name');

        self::assertContains('legal_standing', $offered);
        self::assertNotContains('query_metrics', $offered);

        foreach ($registry->keys() as $key) {
            $why = null;

            try {
                // Each takes of these what it declares.
                $registry->restrictedTo([$key])->invoke($key, ['from' => '2026-01-01', 'to' => '2026-06-30'], $here);
            } catch (ToolRefused $refusal) {
                $why = $refusal->reason;
            }

            // By its name, which is how the trial of a policy tells them apart afterwards.
            // What the strategic center holds is of a legal person too, whether or not Odoo has books of it.
            $ofARecord = str_starts_with($key, 'legal_') || str_starts_with($key, 'strategy_');
            self::assertSame($ofARecord, in_array($key, $offered, true), $key);

            if (str_starts_with($key, 'enterprise_')) {
                // A company without books may be in the connectivity center, so it says that it is off and not that books are missing.
                self::assertSame(ToolRefused::CENTER_OFF, $why, $key);

                continue;
            }

            self::assertSame($ofARecord, $why !== ToolRefused::NO_COMPANIES, $key);
        }
    }

    #[Test]
    public function whoever_reaches_neither_is_told_so_and_no_conversation_is_begun(): void
    {
        Storage::fake('local');
        $may = [Permissions::AI_USE, Permissions::AI_USE_ATTACHMENTS, Permissions::SALES_VIEW];

        // One reaches nobody. The other reaches the company abroad and may not read what is on record.
        foreach ([$this->userWith([...$may, Permissions::LEGAL_VIEW]), $this->letIn([], $may)] as $reader) {
            $this->actingAs($reader)->postJson(self::ASK, ['question' => self::SALES])
                ->assertUnprocessable()->assertJsonValidationErrors('question');
            $this->actingAs($reader)->postJson(self::FILES, ['file' => $this->letterFile()])
                ->assertUnprocessable()->assertJsonValidationErrors('file');
        }

        self::assertSame(0, AiConversation::query()->count());
    }

    // ------------------------------------------------------------------ whose books, on whose page

    #[Test]
    public function from_the_page_of_an_entity_its_own_books_are_read_and_nobody_elses(): void
    {
        [$first, $second] = [(int) $this->company->id, (int) $this->otherCompany->id];
        $this->theModel(array_fill(0, 3, $this->modelSays('Nothing was looked up.')));
        $this->actingAs($this->letIn([$first, $second]));

        // The entity is named beside its page, as it has to be where its company is not the one chosen.
        foreach ([
            'the company abroad, the first one chosen' => [$this->abroad, [$first], []],
            'the first one, both chosen' => [$this->entity, 'all', [$first]],
            'the first one, only the second chosen' => [$this->entity, [$second], []],
        ] as $case => [$page, $chosen, $books]) {
            $told = $this->postJson(self::ASK, [
                'question' => self::SALES, 'companies' => $chosen, 'entities' => [$page->id], 'context' => $this->pageOf($page),
            ])->assertCreated()->json('data');

            self::assertSame([$books, $books], [$told['question']['companies'], $told['message']['companies']], $case);
            self::assertSame($books, $told['question']['asked_about']['company_ids'], $case);
            self::assertSame($books !== [], in_array('query_metrics', $this->offeredIn(count($this->sentToTheModel()) - 1), true), $case);
        }

        self::assertSame([true, false, true], array_map(fn (int $request): bool => str_contains($this->toldFirst($request), 'they cannot be read here'), [0, 1, 2]));
    }

    #[Test]
    public function a_fee_abroad_is_turned_into_the_readers_currency_as_on_its_own_page(): void
    {
        $second = (int) $this->otherCompany->id;
        $companies = $this->contextFor($this->letIn([$second]));
        $rates = app(StudyRates::class);
        $study = new ExpansionStudy(['reporting_currency' => 'KWD']);

        self::assertSame($second, $rates->companyFor($study));
        self::assertSame([[], $second], $companies->runWithout([$second], static fn (): array => [$companies->ids(), $rates->companyFor($study)]));
    }

    // ------------------------------------------------------------------ what a policy on it holds

    #[Test]
    public function a_policy_on_it_is_asked_although_it_has_no_company(): void
    {
        $this->duty($this->abroad, $this->country, null, null);
        // Whoever approves a policy on it has to reach it as well.
        UserLegalEntityAccess::query()->create(['user_id' => $this->officer()->id, 'legal_entity_id' => $this->abroad->id]);
        $turn = [$this->modelCalls('legal_obligations', []), $this->modelSays('That is all there is.')];
        $this->theModel([...$turn, ...$turn]);
        $reader = $this->letIn();

        $this->actingAs($reader)->postJson(self::ASK, ['question' => self::SALES])->assertCreated();

        // What a policy written now would be tried against.
        $past = app(PastOperations::class)->since(CarbonImmutable::now()->subHour(), [], [(int) $this->abroad->id], [GuardedOperation::TOOL_CALL]);
        self::assertSame([[[], [(int) $this->abroad->id], 'tool:legal_obligations']], array_map(
            static fn ($one): array => [$one->companyIds, $one->legalEntityIds, $one->subjectKey], $past,
        ));

        $this->policyInForce($this->about(GuardedOperation::TOOL_CALL, ['legal_entity_id' => $this->abroad->id]), self::says('approval', ['trigger' => 'every_time']));
        $told = $this->actingAs($reader)->postJson(self::ASK, ['question' => self::SALES])->assertCreated()->json('data.message');

        self::assertSame([], $told['sources']);
        $held = LegalGuardrailDecision::query()->withoutGlobalScopes()->sole();
        self::assertSame([LegalGuardrailDecision::HELD, (int) $this->abroad->id, null], [$held->effect, $held->legal_entity_id, $held->company_id]);
    }

    // ------------------------------------------------------------------ what closes with what

    #[Test]
    public function a_question_nobody_answered_closes_with_the_access_as_well(): void
    {
        AiSettings::put(AiSettings::ENABLED, false);
        $reader = $this->letIn([(int) $this->company->id]);
        $question = 'Is Harborview in order?';

        $told = $this->actingAs($reader)->postJson(self::ASK, ['question' => $question, 'context' => $this->pageOf($this->abroad)])->assertCreated()->json('data');
        self::assertSame(AiMessage::REFUSED, $told['message']['state']);
        $kept = self::CONVERSATIONS.'/'.$told['conversation']['id'];
        $this->getJson($kept)->assertOk()->assertJsonPath('meta.withheld', 0)->assertJsonPath('data.title', $question);

        UserLegalEntityAccess::query()->where('user_id', $reader->id)->update(['revoked_at' => now(), 'revoked_by' => $this->owner->id, 'revoked_reason' => 'The review is finished']);

        $closed = $this->getJson($kept)->assertOk()->assertJsonPath('meta.withheld', 2)->assertJsonPath('data.title', null);
        self::assertStringNotContainsString('Harborview', (string) $closed->getContent());
    }

    #[Test]
    public function what_is_said_about_a_file_closes_with_every_company_the_file_came_in_under(): void
    {
        Storage::fake('local');
        // What stands in a file is read by a model on this machine alone.
        AiProvider::query()->update(['is_local' => true]);
        $both = [(int) $this->company->id, (int) $this->otherCompany->id];
        $this->theModel([$this->modelSays('It asks for the trade licence.'), $this->modelSays('By the end of the month.')]);
        $reader = $this->letIn($both);

        $brought = $this->actingAs($reader)->postJson(self::FILES, ['file' => $this->letterFile(), 'companies' => 'all'])->assertCreated()->json('data');
        $here = ['conversation_id' => $brought['conversation']['id'], 'companies' => 'all', 'context' => $this->pageOf($this->entity)];
        $told = $this->postJson(self::ASK, $here + ['question' => 'What does it ask for?', 'attachment_ids' => [$brought['attachment']['id']]])->assertCreated()->json('data');

        self::assertSame(AiMessage::ANSWERED, $told['message']['state']);
        self::assertEqualsCanonicalizing($both, $told['question']['companies']);
        self::assertEqualsCanonicalizing($both, $told['message']['companies']);

        // The next question is about the one company, and still knows what was said before it.
        $next = $this->postJson(self::ASK, $here + ['question' => 'And by when?'])->assertCreated()->json('data');
        self::assertSame([(int) $this->company->id], $next['message']['companies']);
        self::assertStringContainsString('It asks for the trade licence.', json_encode($this->sentToTheModel()[1]['messages'], JSON_THROW_ON_ERROR));

        $reader->companies()->detach($this->otherCompany->id);
        $kept = $this->actingAs($reader->fresh() ?? $reader)->getJson(self::CONVERSATIONS.'/'.$brought['conversation']['id'])->assertOk()->json('data.messages');
        self::assertSame([AiMessage::WITHHELD, AiMessage::WITHHELD, AiMessage::ANSWERED, AiMessage::ANSWERED], array_column($kept, 'state'));
    }

    // ------------------------------------------------------------------ helpers

    /**
     * Somebody let into the company abroad by name.
     *
     * @param  list<int>  $companies  the companies from Odoo they hold besides
     * @param  list<string>|null  $permissions  every one there is, where none are named
     */
    private function letIn(array $companies = [], ?array $permissions = null): User
    {
        $reader = $permissions === null ? $this->userWithEverything($companies) : $this->userWith($permissions, $companies);
        UserLegalEntityAccess::query()->create(['user_id' => $reader->id, 'legal_entity_id' => $this->abroad->id]);

        return $reader;
    }

    /** @param  list<array<string, mixed>>  $replies  what it says, in order, over every question of the test */
    private function theModel(array $replies): void
    {
        $this->instance(Answers::class, $this->answererWith($replies, app(ToolRegistry::class)));
    }

    /** @return list<string> the lookups offered with one request to the model */
    private function offeredIn(int $request): array
    {
        return array_column(array_column($this->sentToTheModel()[$request]['tools'] ?? [], 'function'), 'name');
    }

    /** What the model is told before anything else in one request. */
    private function toldFirst(int $request): string
    {
        return (string) $this->sentToTheModel()[$request]['messages'][0]['content'];
    }

    /** @return array{kind: string, id: string} */
    private function pageOf(LegalEntity $entity): array
    {
        return ['kind' => 'legal_entity', 'id' => (string) $entity->id];
    }

    private function letterFile(): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('letter.txt', 'Please send the trade licence.');
    }
}
