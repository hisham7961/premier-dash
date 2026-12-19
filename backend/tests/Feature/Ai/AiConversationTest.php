<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiMessageSource;
use App\Models\AiRoutingProfile;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The conversation surface over HTTP, and what a stored conversation may hand back.
 *
 * The engine itself is tested in `AnswererTest`; here it is replaced with a stub, because what
 * these tests are about is the part around it — whose conversation it is, what a later read is
 * allowed to show, and what happens to the turns when access changes underneath them.
 *
 * The case that matters most is the one the brief spells out:
 *
 *     *"If company access is revoked, prevent the user from recovering restricted data
 *     through old conversations, summaries, attachments, embeddings, cached responses, or
 *     reports."*
 *
 * A conversation is the easiest of those to get wrong, because the figures are already written
 * down and the obvious implementation just reads the rows back.
 */
final class AiConversationTest extends TestCase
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
     * Replace the engine with something that answers instantly and spends nothing.
     *
     * @param  list<int>|null  $companyIds  what the answer should claim to cover
     */
    private function stubAnswer(string $text = 'Revenue for the period is 1,200.000 KWD.', ?array $companyIds = null): void
    {
        $this->instance(Answers::class, new class($text, $companyIds) implements Answers
        {
            public function __construct(private string $text, private ?array $companyIds) {}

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
                return new Answer(
                    state: AiMessage::ANSWERED,
                    blocks: [Block::paragraph($this->text)],
                    text: $this->text,
                    sources: [[
                        'kind' => 'customer',
                        'record_id' => '501',
                        'label' => 'Gulf Trading Co',
                        'href' => null,
                        'company_id' => $companies->ids()[0] ?? null,
                    ]],
                    evidence: [['tool' => 'query_metrics', 'arguments' => ['metrics' => ['revenue']], 'rows' => 1]],
                    notes: [],
                    unverifiedFigures: [],
                    inventedReferences: [],
                    companyIds: $this->companyIds ?? $companies->ids(),
                    classification: Classification::INTERNAL,
                    minimised: true,
                    promptTokens: 120,
                    completionTokens: 40,
                    toolCalls: 1,
                );
            }
        });
    }

    private function reader(array $companyIds): User
    {
        return $this->userWith([
            Permissions::AI_USE,
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
        ], $companyIds);
    }

    /**
     * A reader who may ask about several companies at once.
     *
     * Needed because §7 answers a question that names no company for ONE company, so a turn
     * written under a combined scope only exists if the question asked for one — and §8 makes
     * asking for one a permission. The tests below are about what happens to such a turn when
     * access is withdrawn, so they have to be able to create one.
     */
    private function combinedReader(array $companyIds): User
    {
        return $this->userWith([
            Permissions::AI_USE,
            Permissions::DASHBOARD_VIEW,
            Permissions::SALES_VIEW,
            Permissions::REPORTS_VIEW_COMBINED,
        ], $companyIds);
    }

    // ─── Asking ───────────────────────────────────────────────────────────────────────────

    #[Test]
    public function asking_without_a_conversation_starts_one_and_stores_both_turns(): void
    {
        $this->stubAnswer();
        $user = $this->reader([$this->alpha->id]);

        $response = $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'What was revenue last month?',
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.message.role', AiMessage::ASSISTANT)
            ->assertJsonPath('data.message.state', AiMessage::ANSWERED)
            ->assertJsonPath('data.conversation.message_count', 2);

        // The title comes from the question, so the list is readable without opening anything.
        $this->assertSame(
            'What was revenue last month?',
            AiConversation::query()->sole()->title,
        );

        $turns = AiMessage::query()->orderBy('id')->get();
        $this->assertSame([AiMessage::USER, AiMessage::ASSISTANT], $turns->pluck('role')->all());
        $this->assertSame('What was revenue last month?', $turns[0]->content);
    }

    #[Test]
    public function a_profile_this_installation_does_not_route_is_refused_before_the_gateway(): void
    {
        $this->stubAnswer();
        $user = $this->reader([$this->alpha->id]);

        // The client picks which routing profile answers. Until V2.1 that field was any string
        // of up to 64 characters, so a client could name a profile nobody configured and have
        // the request travel all the way to the router before anything noticed.
        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'What was revenue last month?',
            'profile' => 'cheapest-model-available',
        ])->assertUnprocessable()->assertJsonValidationErrors('profile');

        $this->assertSame(0, AiConversation::query()->count());
    }

    #[Test]
    public function the_five_purposes_and_a_configured_profile_are_both_accepted(): void
    {
        $this->stubAnswer();
        $user = $this->reader([$this->alpha->id]);

        foreach (AiRoutingProfile::PURPOSES as $purpose) {
            $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'What was revenue last month?',
                'profile' => $purpose,
            ])->assertCreated();
        }

        // And a key the owner named themselves, which is what the admin screen writes.
        AiRoutingProfile::query()->create([
            'key' => 'board-pack',
            'purpose' => 'report',
            'name' => 'Board pack',
            'name_ar' => 'ملف المجلس',
            'is_enabled' => true,
        ]);

        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'What was revenue last month?',
            'profile' => 'board-pack',
        ])->assertCreated();
    }

    #[Test]
    public function an_answer_comes_back_as_blocks_and_never_as_markup(): void
    {
        $this->stubAnswer();
        $user = $this->reader([$this->alpha->id]);

        $response = $this->actingAs($user)
            ->postJson('/api/v1/ai/conversations/ask', ['question' => 'What was revenue?']);

        $blocks = $response->json('data.message.blocks');

        $this->assertNotSame([], $blocks);

        foreach ($blocks as $block) {
            $this->assertContains($block['type'], Block::TYPES);
        }

        // The raw model text is not handed to a client at all for an assistant turn.
        $this->assertNull($response->json('data.message.content'));
    }

    #[Test]
    public function the_sources_on_a_stored_answer_are_the_records_the_application_cited(): void
    {
        $this->stubAnswer();
        $user = $this->reader([$this->alpha->id]);

        $response = $this->actingAs($user)
            ->postJson('/api/v1/ai/conversations/ask', ['question' => 'Who is my largest customer?']);

        $response->assertJsonPath('data.message.sources.0.kind', 'customer')
            ->assertJsonPath('data.message.sources.0.record_id', '501');
    }

    #[Test]
    public function a_reader_without_the_permission_cannot_ask(): void
    {
        $this->stubAnswer();
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->alpha->id]);

        $this->actingAs($user)
            ->postJson('/api/v1/ai/conversations/ask', ['question' => 'What was revenue?'])
            ->assertForbidden();

        $this->assertSame(0, AiConversation::query()->count());
    }

    #[Test]
    public function a_reader_with_no_company_is_told_so_rather_than_given_an_empty_answer(): void
    {
        $this->stubAnswer();
        $user = $this->reader([]);

        $this->actingAs($user)
            ->postJson('/api/v1/ai/conversations/ask', ['question' => 'What was revenue?'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('question');
    }

    #[Test]
    public function a_question_longer_than_the_limit_is_refused_before_a_model_is_called(): void
    {
        $this->stubAnswer();
        $user = $this->reader([$this->alpha->id]);

        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => str_repeat('a', 4001),
        ])->assertStatus(422)->assertJsonValidationErrors('question');

        $this->assertSame(0, AiMessage::query()->count());
    }

    // ─── Whose conversation it is ─────────────────────────────────────────────────────────

    #[Test]
    public function another_readers_conversation_does_not_exist_as_far_as_this_reader_knows(): void
    {
        $this->stubAnswer();

        $owner = $this->reader([$this->alpha->id]);
        $this->actingAs($owner)->postJson('/api/v1/ai/conversations/ask', ['question' => 'Mine']);
        $conversation = AiConversation::query()->sole();

        $other = $this->reader([$this->alpha->id]);

        // 404, not 403: that it exists is not this reader's to learn either.
        $this->actingAs($other)->getJson('/api/v1/ai/conversations/'.$conversation->id)->assertNotFound();
        $this->actingAs($other)->putJson('/api/v1/ai/conversations/'.$conversation->id, ['title' => 'Mine now'])->assertNotFound();
        $this->actingAs($other)->deleteJson('/api/v1/ai/conversations/'.$conversation->id)->assertNotFound();

        $this->actingAs($other)->getJson('/api/v1/ai/conversations')->assertOk()->assertJsonPath('meta.total', 0);
        $this->assertSame('Mine', $conversation->fresh()->title);
    }

    #[Test]
    public function asking_into_another_readers_conversation_is_refused(): void
    {
        $this->stubAnswer();

        $owner = $this->reader([$this->alpha->id]);
        $this->actingAs($owner)->postJson('/api/v1/ai/conversations/ask', ['question' => 'Mine']);
        $conversation = AiConversation::query()->sole();

        $other = $this->reader([$this->alpha->id]);

        $this->actingAs($other)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'Continue that for me',
            'conversation_id' => $conversation->id,
        ])->assertNotFound();

        $this->assertSame(2, $conversation->fresh()->message_count);
    }

    // ─── What a later read may show ───────────────────────────────────────────────────────

    #[Test]
    public function a_turn_covering_a_company_the_reader_has_lost_is_withheld_not_replayed(): void
    {
        // The answer was written when both companies were in scope.
        $this->stubAnswer('Combined revenue is 9,400.000 KWD.', [$this->alpha->id, $this->beta->id]);

        $user = $this->combinedReader([$this->alpha->id, $this->beta->id]);
        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'Both companies?',
            // Named, because a silent question is answered for one company since §7.
            'companies' => [$this->alpha->id, $this->beta->id],
        ])->assertCreated();

        $conversation = AiConversation::query()->sole();

        // Access to the second company is withdrawn.
        $user->companies()->sync([$this->alpha->id]);

        $response = $this->actingAs(User::query()->findOrFail($user->id))
            ->getJson('/api/v1/ai/conversations/'.$conversation->id)
            ->assertOk();

        $assistant = collect($response->json('data.messages'))
            ->firstWhere('role', AiMessage::ASSISTANT);

        $this->assertSame(AiMessage::WITHHELD, $assistant['state']);
        $this->assertNull($assistant['content']);
        $this->assertSame([], $assistant['sources']);
        // Both turns, not just the answer. The question was framed in a scope this reader no
        // longer holds — it can name the company, quote a figure from an earlier answer, or be
        // about nothing else — so it is withheld on the same rule rather than on a guess about
        // what the reader typed.
        $this->assertSame(2, $response->json('meta.withheld'));

        // And the figure is nowhere in the response, by any route.
        $this->assertStringNotContainsString('9,400', $response->getContent());
        $this->assertStringNotContainsString('9400', $response->getContent());

        // The stored row is untouched: the reader may regain access tomorrow.
        $this->assertStringContainsString(
            '9,400.000',
            (string) AiMessage::query()->where('role', AiMessage::ASSISTANT)->sole()->content,
        );
    }

    #[Test]
    public function the_title_goes_with_the_turns_it_names(): void
    {
        $this->stubAnswer('Combined revenue is 9,400.000 KWD.', [$this->alpha->id, $this->beta->id]);

        $user = $this->combinedReader([$this->alpha->id, $this->beta->id]);

        // The title is the question, cut to eighty characters. This one names a customer.
        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'Why did Gulf Trading Co stop ordering from the second company?',
            'companies' => [$this->alpha->id, $this->beta->id],
        ])->assertCreated();

        $conversation = AiConversation::query()->sole();
        $this->assertSame(
            [$this->alpha->id, $this->beta->id],
            array_map(intval(...), $conversation->title_company_ids),
            'the title was not stamped with the scope its question was asked under',
        );

        $user->companies()->sync([$this->alpha->id]);
        $fresh = User::query()->findOrFail($user->id);

        // In the conversation itself, beside the turns it has just refused to show.
        $shown = $this->actingAs($fresh)
            ->getJson('/api/v1/ai/conversations/'.$conversation->id)
            ->assertOk();

        $this->assertNull($shown->json('data.title'));
        $this->assertTrue($shown->json('data.title_withheld'));
        $this->assertSame(2, $shown->json('meta.withheld'));
        $this->assertStringNotContainsString('Gulf Trading Co', $shown->getContent());

        // And in the list, which is where it is most visible and was never checked at all.
        $listed = $this->actingAs($fresh)->getJson('/api/v1/ai/conversations')->assertOk();

        $this->assertSame($conversation->id, $listed->json('data.0.id'));
        $this->assertNull($listed->json('data.0.title'));
        $this->assertTrue($listed->json('data.0.title_withheld'));
        $this->assertStringNotContainsString('Gulf Trading Co', $listed->getContent());

        // The stored row keeps it: access may come back tomorrow.
        $this->assertStringContainsString('Gulf Trading Co', (string) $conversation->fresh()->title);
    }

    #[Test]
    public function a_title_whose_companies_the_reader_still_holds_is_shown(): void
    {
        $this->stubAnswer('Revenue is 1,200.000 KWD.', [$this->alpha->id]);

        $user = $this->reader([$this->alpha->id, $this->beta->id]);

        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'How is the first company doing?',
        ])->assertCreated();

        $conversation = AiConversation::query()->sole();

        // The control. Losing a company the title was never about must not withhold it, or
        // the gate would be refusing everything and the test above would pass for the wrong
        // reason. The question was asked with both in scope, so both are stamped — and this
        // reader still holds both.
        $listed = $this->actingAs($user)->getJson('/api/v1/ai/conversations')->assertOk();

        $this->assertSame('How is the first company doing?', $listed->json('data.0.title'));
        $this->assertFalse($listed->json('data.0.title_withheld'));
    }

    #[Test]
    public function a_rename_is_judged_on_the_access_held_when_it_was_typed(): void
    {
        $this->stubAnswer('Revenue is 1,200.000 KWD.', [$this->alpha->id]);

        $user = $this->combinedReader([$this->alpha->id, $this->beta->id]);
        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', [
            'question' => 'Anything?',
            'companies' => [$this->alpha->id, $this->beta->id],
        ])->assertCreated();

        $conversation = AiConversation::query()->sole();

        // The rename is stamped with the scope it was typed under, so it names both companies.
        $this->actingAs($user)->putJson('/api/v1/ai/conversations/'.$conversation->id, [
            'title' => 'Desert Supplies and the second company',
            'companies' => [$this->alpha->id, $this->beta->id],
        ])->assertOk();

        $user->companies()->sync([$this->alpha->id]);

        $listed = $this->actingAs(User::query()->findOrFail($user->id))
            ->getJson('/api/v1/ai/conversations')
            ->assertOk();

        $this->assertNull($listed->json('data.0.title'));
        $this->assertTrue($listed->json('data.0.title_withheld'));
        $this->assertStringNotContainsString('Desert Supplies', $listed->getContent());
    }

    #[Test]
    public function a_withheld_turn_is_not_replayed_to_the_model_as_context_either(): void
    {
        $user = $this->reader([$this->alpha->id, $this->beta->id]);

        // The earlier turns are written straight to the store rather than asked for over HTTP.
        // A feature test's Route object caches the controller it built for the first request,
        // so a container rebind afterwards is never seen: the only way to have *this* stub
        // answer the only request is to make it the first one.
        $conversation = AiConversation::query()->create([
            'user_id' => $user->id,
            'title' => 'Both companies?',
            'locale' => 'en',
            'company_ids' => [$this->alpha->id, $this->beta->id],
            'message_count' => 2,
            'last_message_at' => now(),
        ]);

        foreach ([
            [AiMessage::USER, 'Both companies?'],
            [AiMessage::ASSISTANT, 'Combined revenue is 9,400.000 KWD.'],
        ] as [$role, $content]) {
            $conversation->messages()->create([
                'role' => $role,
                'content' => $content,
                'state' => AiMessage::ANSWERED,
                'company_ids' => [$this->alpha->id, $this->beta->id],
                'created_at' => now(),
            ]);
        }

        // Access to the second company is withdrawn.
        $user->companies()->sync([$this->alpha->id]);

        $seen = new \stdClass;
        $seen->history = null;

        $this->instance(Answers::class, new class($seen) implements Answers
        {
            public function __construct(private \stdClass $seen) {}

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
                $this->seen->history = $history;

                return new Answer(
                    state: AiMessage::ANSWERED,
                    blocks: [Block::paragraph('Noted.')],
                    text: 'Noted.',
                    sources: [],
                    evidence: [],
                    notes: [],
                    unverifiedFigures: [],
                    inventedReferences: [],
                    companyIds: $companies->ids(),
                );
            }
        });

        $this->actingAs(User::query()->findOrFail($user->id))
            ->postJson('/api/v1/ai/conversations/ask', [
                'question' => 'And now?',
                'conversation_id' => $conversation->id,
            ])->assertCreated();

        $this->assertNotNull($seen->history, 'the engine was never asked');
        $this->assertStringNotContainsString('9,400', json_encode($seen->history));
        // Not a turn of it reached the model: the whole exchange was in the wider scope.
        $this->assertSame([], $seen->history);
    }

    // ─── §48: display deleted conversation memory ─────────────────────────────────────────

    #[Test]
    public function a_deleted_conversation_is_gone_and_not_merely_hidden(): void
    {
        $this->stubAnswer();
        $user = $this->reader([$this->alpha->id]);

        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', ['question' => 'What was revenue?']);
        $conversation = AiConversation::query()->sole();

        $this->actingAs($user)->deleteJson('/api/v1/ai/conversations/'.$conversation->id)
            ->assertOk()->assertJsonPath('data.deleted', true);

        // Not soft-deleted, not archived: the rows and their sources are gone with it.
        $this->assertSame(0, AiConversation::query()->count());
        $this->assertSame(0, AiMessage::query()->count());
        $this->assertSame(0, AiMessageSource::query()->count());

        $this->actingAs($user)->getJson('/api/v1/ai/conversations/'.$conversation->id)->assertNotFound();
    }

    #[Test]
    public function archiving_hides_a_conversation_from_the_default_list_and_keeps_it_readable(): void
    {
        $this->stubAnswer();
        $user = $this->reader([$this->alpha->id]);

        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', ['question' => 'What was revenue?']);
        $conversation = AiConversation::query()->sole();

        $this->actingAs($user)->putJson('/api/v1/ai/conversations/'.$conversation->id, ['is_archived' => true])
            ->assertOk()->assertJsonPath('data.is_archived', true);

        $this->actingAs($user)->getJson('/api/v1/ai/conversations')->assertJsonPath('meta.total', 0);
        $this->actingAs($user)->getJson('/api/v1/ai/conversations?archived=1')->assertJsonPath('meta.total', 1);
        $this->actingAs($user)->getJson('/api/v1/ai/conversations/'.$conversation->id)->assertOk();
    }

    #[Test]
    public function the_conversation_list_is_only_this_readers_own(): void
    {
        $this->stubAnswer();

        $mine = $this->reader([$this->alpha->id]);
        $theirs = $this->reader([$this->alpha->id]);

        $this->actingAs($mine)->postJson('/api/v1/ai/conversations/ask', ['question' => 'Mine one']);
        $this->actingAs($mine)->postJson('/api/v1/ai/conversations/ask', ['question' => 'Mine two']);
        $this->actingAs($theirs)->postJson('/api/v1/ai/conversations/ask', ['question' => 'Theirs']);

        $this->actingAs($mine)->getJson('/api/v1/ai/conversations')
            ->assertOk()
            ->assertJsonPath('meta.total', 2)
            ->assertJsonMissing(['title' => 'Theirs']);
    }

    #[Test]
    public function the_arabic_locale_produces_arabic_notes_on_a_withheld_turn(): void
    {
        $this->stubAnswer('Combined revenue is 9,400.000 KWD.', [$this->alpha->id, $this->beta->id]);

        $user = $this->reader([$this->alpha->id, $this->beta->id]);
        $this->actingAs($user)->postJson('/api/v1/ai/conversations/ask', ['question' => 'Both?']);

        $conversation = AiConversation::query()->sole();
        $user->companies()->sync([$this->alpha->id]);

        $response = $this->actingAs(User::query()->findOrFail($user->id))
            ->withHeader('X-Locale', 'ar')
            ->getJson('/api/v1/ai/conversations/'.$conversation->id)
            ->assertOk();

        $assistant = collect($response->json('data.messages'))->firstWhere('role', AiMessage::ASSISTANT);

        $this->assertMatchesRegularExpression('/\p{Arabic}/u', $assistant['blocks'][0]['text']);
    }
}
