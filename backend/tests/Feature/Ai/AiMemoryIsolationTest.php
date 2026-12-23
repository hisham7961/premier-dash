<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Chat\ReadScope;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * V3 §42 — AI isolation and memory security.
 *
 * *"Every conversation and stored message must retain: workspace scope; user identity;
 * authorized connection scope; company scope; relevant entity scope; data classification; tool
 * evidence scope. Revalidate current permissions when retrieving historical content."*
 *
 * `AiConversationTest` already covers the company half of that: a turn covering a company the
 * reader has lost comes back withheld. These tests cover the three things that company check
 * cannot see.
 *
 * The first is a **permission**. A reader who keeps every company and loses
 * `finance.view_profit` passed the company check on every turn, so a conversation about
 * margins stayed readable after the dashboard stopped showing them. §27: *"Hiding a menu is not
 * authorization"* — nor is a conversation an exemption from one.
 *
 * The second is a **connection**. V3 runs independent Odoo connections, and §42 names the
 * connection scope among the things a turn must retain. A company id only implies its
 * connection while that company row exists.
 *
 * The third is **visibility**. *"When a user changes company: make the context change
 * visible; prevent accidental reuse of the previous company's financial figures."* Enforcing
 * the change silently is half the requirement; the reader has to be able to see where it
 * happened.
 */
final class AiMemoryIsolationTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    private Company $beta;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [, $this->alpha, $this->beta] = $this->seedCompanies();

        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);
    }

    /**
     * An engine that answers instantly, spends nothing, and reports having called the tools
     * named — which is what the permissions on the stored turn are read from.
     *
     * @param  list<string>  $tools
     */
    private function stub(array $tools = ['query_metrics'], string $classification = Classification::INTERNAL): Answers
    {
        return $this->instance(Answers::class, new class($tools, $classification) implements Answers
        {
            /** @var list<array<string, mixed>> what of the conversation was handed over with the last question */
            public array $history = [];

            /** @param list<string> $tools */
            public function __construct(public array $tools, private string $classification) {}

            public function answer(
                User $user,
                CompanyContext $companies,
                string $question,
                array $history = [],
                string $locale = 'en',
                string $profileKey = 'chat',
                array $attachments = [],
                ?AskedAbout $about = null,
            ): Answer {
                $this->history = $history;
                $text = 'Revenue for the period is 1,200.000 KWD.';

                return new Answer(
                    state: AiMessage::ANSWERED,
                    blocks: [Block::paragraph($text)],
                    text: $text,
                    sources: [],
                    evidence: array_map(
                        static fn (string $tool): array => ['tool' => $tool, 'arguments' => [], 'rows' => 1],
                        $this->tools,
                    ),
                    notes: [],
                    unverifiedFigures: [],
                    inventedReferences: [],
                    companyIds: $companies->ids(),
                    classification: $this->classification,
                    minimised: true,
                    promptTokens: 120,
                    completionTokens: 40,
                    toolCalls: count($this->tools),
                );
            }
        });
    }

    /** @param list<string> $extra */
    private function reader(array $companyIds, array $extra = []): User
    {
        return $this->userWith([
            Permissions::AI_USE,
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
            ...$extra,
        ], $companyIds);
    }

    /**
     * Take permissions away from a reader and hand back a fresh instance of them.
     *
     * Fresh because `permissionKeys()` memoises per object, and a test that revalidates
     * permissions has to ask the question the next request would ask, not the one this object
     * answered before the grant changed.
     *
     * @param  list<string>  $permissions
     */
    private function withdraw(User $user, array $permissions): User
    {
        DB::table('permission_user')
            ->where('user_id', $user->id)
            ->whereIn('permission_id', DB::table('permissions')->whereIn('key', $permissions)->pluck('id'))
            ->delete();

        return User::query()->findOrFail($user->id);
    }

    private function ask(User $user, string $question = 'What was revenue last month?', ?int $conversationId = null): int
    {
        $payload = ['question' => $question];

        if ($conversationId !== null) {
            $payload['conversation_id'] = $conversationId;
        }

        $response = $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', $payload);
        $response->assertCreated();

        return (int) $response->json('data.conversation.id');
    }

    // ── What a stored turn retains ──────────────────────────────────────────────────────

    #[Test]
    public function every_stored_turn_retains_all_seven_scopes_the_brief_names(): void
    {
        $this->stub(['query_metrics', 'business_insights']);
        $user = $this->reader([$this->alpha->id]);

        $this->ask($user);

        $question = AiMessage::query()->where('role', AiMessage::USER)->sole();
        $answer = AiMessage::query()->where('role', AiMessage::ASSISTANT)->sole();

        // 1. user identity — on the conversation, which is per user and never shared.
        self::assertSame($user->id, AiConversation::query()->sole()->user_id);

        // 2. company scope — on the conversation and repeated on every turn.
        self::assertSame([$this->alpha->id], $question->companyIds());
        self::assertSame([$this->alpha->id], $answer->companyIds());

        // 3. connection scope.
        self::assertSame([$this->alpha->odoo_connection_id], $answer->connectionIds());
        self::assertSame([$this->alpha->odoo_connection_id], $question->connectionIds());
        self::assertSame(
            [$this->alpha->odoo_connection_id],
            array_map(intval(...), AiConversation::query()->sole()->connection_ids),
        );

        // 4. data classification.
        self::assertSame(Classification::INTERNAL, $answer->classification);

        // 5. tool evidence scope.
        self::assertSame(
            ['business_insights', 'query_metrics'],
            collect($answer->evidence['calls'])->pluck('tool')->sort()->values()->all(),
        );

        // 6. the permissions that evidence required, so a later read can revalidate them.
        //    Both of those tools read the dashboard, so the list is one entry rather than two:
        //    what is recorded is the set of permissions, not one row per call. The checks behind the
        //    second say more to whoever may see sales, as this reader may, so that is in it too.
        self::assertSame([Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], $answer->requiredPermissions());

        // 7. relevant entity scope — null here because nothing was asked from a record's
        //    screen, which `AskedAboutTest` covers; the column exists and is written there.
        self::assertNull($question->asked_about);
    }

    #[Test]
    public function a_refusal_records_an_empty_connection_scope_rather_than_a_guess(): void
    {
        $this->stub([]);
        $user = $this->reader([$this->alpha->id]);

        $this->ask($user);

        $answer = AiMessage::query()->where('role', AiMessage::ASSISTANT)->sole();

        // It covered a company, so it has a connection. What it has no permissions for is the
        // tools it did not call: an empty list, which is a fact, not an absence.
        self::assertSame([], $answer->requiredPermissions());
        self::assertSame([$this->alpha->odoo_connection_id], $answer->connectionIds());
    }

    // ── Revalidating permissions, not only companies ────────────────────────────────────

    #[Test]
    public function a_turn_whose_permission_the_reader_has_lost_is_withheld(): void
    {
        // `cash_flow_plan` requires `finance.view`, which this reader holds and the other
        // tools do not need: withdrawing it later leaves every company in place and takes the
        // answer away, which is the case the company check could never see.
        $this->stub(['cash_flow_plan']);
        $user = $this->reader([$this->alpha->id], [Permissions::FINANCE_VIEW]);

        $id = $this->ask($user, 'What does the cash plan look like?');

        // While the permission is held, the answer reads back in full.
        $this->actingAs($user)->getJson("/api/v1/ai/conversations/{$id}")
            ->assertOk()
            ->assertJsonPath('meta.withheld', 0);

        // Now the margin permission goes away and the companies do not. The old check would
        // have passed this turn through: every company on it is still in scope.
        $user = $this->withdraw($user, [Permissions::FINANCE_VIEW]);

        $response = $this->actingAs($user)->getJson("/api/v1/ai/conversations/{$id}")->assertOk();

        // The answer is withheld; the reader's own question is not — they wrote it, and the
        // permission check is about what the application told them, not what they typed.
        $states = collect($response->json('data.messages'))->pluck('state')->all();
        self::assertSame([AiMessage::ANSWERED, AiMessage::WITHHELD], $states);
        self::assertSame(1, $response->json('meta.withheld'));

        $withheld = collect($response->json('data.messages'))->firstWhere('state', AiMessage::WITHHELD);
        self::assertSame([], $withheld['sources']);
        self::assertNull($withheld['content']);
    }

    #[Test]
    public function a_withheld_turn_does_not_say_which_permission_would_unlock_it(): void
    {
        $this->stub(['cash_flow_plan'], Classification::CONFIDENTIAL);
        $user = $this->reader([$this->alpha->id], [Permissions::FINANCE_VIEW]);

        $id = $this->ask($user, 'What does the cash plan look like?');

        $user = $this->withdraw($user, [Permissions::FINANCE_VIEW]);

        $body = $this->actingAs($user)->getJson("/api/v1/ai/conversations/{$id}")->assertOk()->json();
        $encoded = json_encode($body, JSON_THROW_ON_ERROR);

        // Neither the classification nor the permission list travels with a withheld turn: a
        // reader who may not see the answer has no business learning that it was confidential,
        // nor which grant would open it.
        self::assertSame(1, $body['meta']['withheld']);
        self::assertStringNotContainsString(Classification::CONFIDENTIAL, $encoded);
        self::assertStringNotContainsString(Permissions::FINANCE_VIEW, $encoded);
    }

    #[Test]
    public function a_turn_the_permission_check_withholds_is_not_replayed_to_the_model_either(): void
    {
        $this->stub(['query_metrics']);
        $user = $this->reader([$this->alpha->id]);

        $conversation = AiConversation::query()->create([
            'user_id' => $user->id,
            'locale' => 'en',
            'company_ids' => [$this->alpha->id],
            'connection_ids' => [$this->alpha->odoo_connection_id],
        ]);

        // A turn answered when the reader still held a permission they have since lost.
        $earlier = AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'role' => AiMessage::ASSISTANT,
            'content' => 'Gross margin was 38.4 per cent.',
            'state' => AiMessage::ANSWERED,
            'company_ids' => [$this->alpha->id],
            'connection_ids' => [$this->alpha->odoo_connection_id],
            'required_permissions' => [Permissions::FINANCE_VIEW_PROFIT],
            'created_at' => now()->subHour(),
        ]);

        $scope = ReadScope::for($user, $this->contextFor($user, [$this->alpha->id]));

        self::assertFalse($scope->permits($earlier));
        self::assertSame(ReadScope::PERMISSION, $scope->refusedFor($earlier));

        // And the read path replaces it rather than handing the sentence back.
        $read = app(Conversations::class)->readable($conversation, $scope);
        self::assertSame(AiMessage::WITHHELD, $read[0]->state);
        self::assertNull($read[0]->content);
    }

    #[Test]
    public function the_next_question_takes_along_no_answer_the_reader_has_lost_and_is_answered_in_the_same_shape(): void
    {
        $engine = $this->stub(['cash_flow_plan']);
        $user = $this->reader([$this->alpha->id], [Permissions::FINANCE_VIEW]);
        $id = $this->ask($user, 'What does the cash plan look like?');

        // What follows is read under a permission they keep.
        $engine->tools = ['query_metrics'];
        $next = fn (User $by): array => $this->actingAs($by)
            ->postJson('/api/v1/ai/conversations/ask', ['question' => 'And last month?', 'conversation_id' => $id])
            ->assertCreated()->json('data.message');
        $said = static fn (): array => array_map(static fn (array $turn): array => [$turn['role'], $turn['content']], $engine->history);

        $held = $next($user);
        self::assertSame([['user', 'What does the cash plan look like?'], ['assistant', 'Revenue for the period is 1,200.000 KWD.']], $said());

        // Gone by the very next question: the first answer, and nothing else.
        $lost = $next($this->withdraw($user, [Permissions::FINANCE_VIEW]));
        self::assertSame(
            [['user', 'What does the cash plan look like?'], ['user', 'And last month?'], ['assistant', 'Revenue for the period is 1,200.000 KWD.']],
            $said(),
        );

        // Nothing in the answer says that something was left out.
        self::assertSame(array_keys($held), array_keys($lost));
        self::assertSame([$held['state'], $held['blocks']], [$lost['state'], $lost['blocks']]);
    }

    // ── The connection scope ────────────────────────────────────────────────────────────

    #[Test]
    public function a_turn_from_a_connection_the_reader_no_longer_reads_is_withheld(): void
    {
        $user = $this->reader([$this->alpha->id]);

        $conversation = AiConversation::query()->create([
            'user_id' => $user->id,
            'locale' => 'en',
            'company_ids' => [$this->alpha->id],
            'connection_ids' => [$this->alpha->odoo_connection_id],
        ]);

        // The companies are unchanged; the connection behind the stored turn is not one this
        // request resolves. That can happen when a connection is disabled, or when a company
        // row is rebuilt against a different mirror.
        $turn = AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'role' => AiMessage::ASSISTANT,
            'content' => 'Revenue was 1,200.000 KWD.',
            'state' => AiMessage::ANSWERED,
            'company_ids' => [$this->alpha->id],
            'connection_ids' => [$this->alpha->odoo_connection_id + 99],
            'required_permissions' => [],
            'created_at' => now()->subHour(),
        ]);

        $scope = ReadScope::for($user, $this->contextFor($user, [$this->alpha->id]));

        self::assertSame(ReadScope::CONNECTION, $scope->refusedFor($turn));
    }

    #[Test]
    public function a_turn_written_before_the_connection_column_existed_is_judged_on_its_companies(): void
    {
        $user = $this->reader([$this->alpha->id]);

        $conversation = AiConversation::query()->create([
            'user_id' => $user->id,
            'locale' => 'en',
            'company_ids' => [$this->alpha->id],
        ]);

        $old = AiMessage::query()->create([
            'ai_conversation_id' => $conversation->id,
            'role' => AiMessage::ASSISTANT,
            'content' => 'Revenue was 1,200.000 KWD.',
            'state' => AiMessage::ANSWERED,
            'company_ids' => [$this->alpha->id],
            'created_at' => now()->subYear(),
        ]);

        // Null is *not recorded*, not *no connection*. The companies are the evidence, and
        // they pass, so the turn reads: refusing every pre-existing conversation would be a
        // migration that deleted history by another name.
        self::assertNull($old->connectionIds());
        self::assertTrue(
            ReadScope::for($user, $this->contextFor($user, [$this->alpha->id]))->permits($old),
        );
    }

    // ── The legal entities ──────────────────────────────────────────────────────────────

    #[Test]
    public function a_turn_about_legal_records_is_judged_on_the_entities_it_could_have_spoken_of(): void
    {
        $user = $this->reader([$this->alpha->id], [Permissions::LEGAL_VIEW]);
        $scope = ReadScope::for($user, $this->contextFor($user, [$this->alpha->id]));
        $turn = fn (?array $entities, string $needed): AiMessage => new AiMessage([
            'role' => AiMessage::ASSISTANT, 'content' => 'Two filings are open.', 'state' => AiMessage::ANSWERED, 'company_ids' => [$this->alpha->id],
            'connection_ids' => [$this->alpha->odoo_connection_id], 'legal_entity_ids' => $entities, 'required_permissions' => [$needed],
        ]);

        self::assertSame(ReadScope::LEGAL_ENTITY, $scope->refusedFor($turn([999], Permissions::LEGAL_VIEW)));
        // Written before anybody noted whose records it read, so nobody can say it is still this reader's.
        self::assertSame(ReadScope::LEGAL_ENTITY, $scope->refusedFor($turn(null, Permissions::LEGAL_VIEW)));

        self::assertTrue($scope->permits($turn([], Permissions::LEGAL_VIEW)));
        self::assertTrue($scope->permits($turn(null, Permissions::SALES_VIEW)), 'a turn about sales was held to a legal rule');
    }

    // ── Making a change of company visible ──────────────────────────────────────────────

    #[Test]
    public function a_change_of_company_between_turns_is_marked_in_the_read_back(): void
    {
        $this->stub(['query_metrics']);
        $user = $this->reader([$this->alpha->id, $this->beta->id]);

        // Asked under one company, then the same conversation carried on under both.
        $id = $this->ask($user);

        $this->actingAs($user)
            ->postJson('/api/v1/ai/conversations/ask', [
                'conversation_id' => $id,
                'question' => 'And in the other company?',
                'companies' => [$this->beta->id],
            ])->assertCreated();

        $messages = $this->actingAs($user)
            ->getJson("/api/v1/ai/conversations/{$id}")
            ->assertOk()
            ->json('data.messages');

        // Four turns: two under alpha, two under beta. The break is at the third.
        self::assertCount(4, $messages);
        self::assertSame(
            [false, false, true, false],
            array_map(static fn (array $m): bool => $m['scope_changed'], $messages),
        );

        // And every turn says which companies it was answered under, so a client can label the
        // break rather than only draw a line.
        self::assertSame([$this->alpha->id], $messages[0]['companies']);
        self::assertSame([$this->beta->id], $messages[2]['companies']);
    }

    #[Test]
    public function the_previous_company_s_figures_are_not_replayed_after_a_switch(): void
    {
        $this->stub(['query_metrics']);
        $user = $this->reader([$this->alpha->id, $this->beta->id]);

        $id = $this->ask($user);

        // Everything the first turn said belongs to alpha. Asking again with only beta in
        // scope must not hand those sentences to the model as context — §42: *"prevent
        // accidental reuse of the previous company's financial figures."*
        $conversation = AiConversation::query()->findOrFail($id);
        $betaOnly = ReadScope::for($user, $this->contextFor($user, [$this->beta->id]));

        foreach ($conversation->messages as $message) {
            self::assertFalse(
                $betaOnly->permits($message),
                'A turn answered under alpha was readable with only beta in scope.',
            );
        }
    }

    #[Test]
    public function a_combined_scope_still_reads_a_single_company_turn(): void
    {
        $this->stub(['query_metrics']);
        $user = $this->reader([$this->alpha->id, $this->beta->id]);

        $id = $this->ask($user);

        // The reverse of the rule above, and the reason it is a subset test rather than an
        // equality test: a turn answered about one company is readable by somebody holding
        // that company and more. Narrowing is what withholds, not widening.
        $both = ReadScope::for($user, $this->contextFor($user, [$this->alpha->id, $this->beta->id]));

        foreach (AiConversation::query()->findOrFail($id)->messages as $message) {
            self::assertTrue($both->permits($message));
        }
    }

    // ── The selected scope, not the whole grant ─────────────────────────────────────────

    #[Test]
    public function a_question_that_names_no_company_is_answered_for_one_company(): void
    {
        $this->stub(['query_metrics']);
        $user = $this->reader([$this->alpha->id, $this->beta->id]);

        $this->ask($user);

        // §7 closed this for every other surface in V3 and the assistant stayed the exception:
        // `AiChatController::scope()` re-resolved the context with no ids, which discards the
        // request's selection and widens to every company the reader may see. The owner would
        // have had two businesses' revenue added together in an answer, with the answer saying
        // so in a field nobody reads.
        $answer = AiMessage::query()->where('role', AiMessage::ASSISTANT)->sole();

        self::assertCount(1, $answer->companyIds(), 'The assistant combined companies by default.');
        self::assertSame([$this->alpha->id], $answer->companyIds());
    }

    #[Test]
    public function a_question_is_answered_for_the_company_the_request_named(): void
    {
        $this->stub(['query_metrics']);
        $user = $this->reader([$this->alpha->id, $this->beta->id]);

        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'What was revenue last month?',
            'companies' => [$this->beta->id],
        ])->assertCreated()
            ->assertJsonPath('data.conversation.id', fn ($id): bool => $id !== null);

        $answer = AiMessage::query()->where('role', AiMessage::ASSISTANT)->sole();

        self::assertSame([$this->beta->id], $answer->companyIds());
        self::assertSame([$this->beta->odoo_connection_id], $answer->connectionIds());
    }

    #[Test]
    public function combining_companies_in_a_question_needs_the_permission_for_it(): void
    {
        $this->stub(['query_metrics']);
        $user = $this->reader([$this->alpha->id, $this->beta->id]);

        // §8: combining is a permission, and the refusal is about what was asked for rather
        // than about what survived the intersection — so it is a 403, not a narrower answer.
        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'What was revenue last month?',
            'companies' => [$this->alpha->id, $this->beta->id],
        ])->assertForbidden();

        self::assertSame(0, AiMessage::query()->count());
    }

    // ── What the platform deliberately does not store ───────────────────────────────────

    #[Test]
    public function there_is_no_long_term_memory_store_to_leak_from(): void
    {
        // §42: *"Long-term user preferences may be reused only when safe. Do not carry
        // sensitive business facts across company scopes automatically."* The safest way to
        // hold that rule is to have nowhere for a business fact to be carried in: this
        // platform stores conversations and nothing else — no embeddings, no vector index, no
        // rolling summary, no cached answers. Preferences are UI preferences, on `user_preferences`,
        // and hold no figures.
        //
        // This test fails the day somebody adds one, which is the point: a memory store is a
        // reasonable thing to want and an unreasonable thing to add without re-reading §42.
        $tables = collect(DB::select(
            match (DB::connection()->getDriverName()) {
                'pgsql' => 'select tablename as name from pg_tables where schemaname = current_schema()',
                default => "select name from sqlite_master where type = 'table'",
            },
        ))->pluck('name')->map(strval(...));

        foreach (['embedding', 'vector', 'memor', 'ai_summar', 'ai_cache'] as $forbidden) {
            self::assertCount(
                0,
                $tables->filter(static fn (string $t): bool => str_contains($t, $forbidden)),
                "A table matching '{$forbidden}' exists. Re-read V3 §42 before storing AI recall.",
            );
        }
    }
}
