<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Agents\TaskClass;
use App\Domain\Ai\Agents\TaskClassifier;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Conversations;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Tools\ToolContext;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §30: *"Maintain an execution history showing which AI role contributed which step."*
 *
 * The routing decision was computed on every turn and kept by nothing. `Answer::$task` carried
 * it as far as the response envelope and no further, so *which specialist answered this* could
 * be asked only while the answer was still on screen — and it is asked days later, about a turn
 * nobody is looking at.
 *
 * The temptation is to answer it by re-running the classifier over the stored question. That
 * answers a different question: what the classifier would decide TODAY, after the vocabulary has
 * been changed — which is the very change an owner asking "why did the Tax specialist answer
 * this?" is trying to understand. So these tests assert the verdict is written down at the time,
 * and that a turn with no verdict reads back as having none.
 */
final class ExecutionHistoryTest extends TestCase
{
    use RefreshDatabase;

    private Company $alpha;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();

        [, $this->alpha] = $this->seedCompanies();
    }

    /** The real classifier's verdict, written on the turn and read back from the database. */
    #[Test]
    public function the_specialist_that_answered_is_recorded_on_the_turn(): void
    {
        $reader = $this->reader();
        $question = 'Which obligations are overdue and which are coming up?';

        $class = (new TaskClassifier)->classify(
            $question,
            new ToolContext($reader, app(CompanyContext::class)->resolve($reader, null), 'en'),
            null,
            [],
            [],
        );

        // The precondition, stated rather than assumed: this test is about storage, and it would
        // pass vacuously if the question stopped routing to the legal specialist.
        self::assertSame(AgentRegistry::LEGAL, $class->agent->key);

        $this->stubAnswer($class);

        $conversation = AiConversation::create([
            'user_id' => $reader->id,
            'title' => 'Obligations',
            'company_ids' => [$this->alpha->id],
        ]);

        app(Conversations::class)->ask(
            $reader,
            app(CompanyContext::class)->resolve($reader, null),
            $conversation,
            $question,
        );

        $reply = AiMessage::query()
            ->where('ai_conversation_id', $conversation->id)
            ->where('role', AiMessage::ASSISTANT)
            ->sole();

        self::assertSame(AgentRegistry::LEGAL, $reply->agent_key);
        self::assertSame('legal_obligations', $reply->task);
        self::assertSame($class->why, $reply->routed_why);

        // A sentence, not a code. `TaskClass` keeps prose on purpose and storing a code here
        // would have thrown away the half a person can read.
        self::assertStringContainsString(' ', (string) $reply->routed_why);
    }

    /**
     * The question carries no routing, and that is not an oversight.
     *
     * A question is recorded before any specialist has seen it. Writing the answer's verdict
     * onto it would date the decision earlier than it was taken.
     */
    #[Test]
    public function the_question_carries_no_routing(): void
    {
        $reader = $this->reader();
        $this->stubAnswer($this->someClass($reader));

        $conversation = AiConversation::create([
            'user_id' => $reader->id,
            'title' => 'Obligations',
            'company_ids' => [$this->alpha->id],
        ]);

        app(Conversations::class)->ask(
            $reader,
            app(CompanyContext::class)->resolve($reader, null),
            $conversation,
            'Which obligations are overdue?',
        );

        $asked = AiMessage::query()
            ->where('ai_conversation_id', $conversation->id)
            ->where('role', AiMessage::USER)
            ->sole();

        self::assertNull($asked->agent_key);
        self::assertNull($asked->task);
        self::assertNull($asked->routed_why);
    }

    /**
     * An answer no specialist produced records no specialist.
     *
     * The failure this guards against is a default: `?? 'chat'` on a nullable column reads back
     * as *the generalist answered this*, which is a claim about a turn where nothing ran. Null
     * has to survive to the row so a reader can tell "not routed" from "routed to the
     * generalist".
     */
    #[Test]
    public function an_unrouted_answer_records_no_specialist_rather_than_a_default(): void
    {
        $reader = $this->reader();
        $this->stubAnswer(null);

        $conversation = AiConversation::create([
            'user_id' => $reader->id,
            'title' => 'Obligations',
            'company_ids' => [$this->alpha->id],
        ]);

        app(Conversations::class)->ask(
            $reader,
            app(CompanyContext::class)->resolve($reader, null),
            $conversation,
            'Which obligations are overdue?',
        );

        $reply = AiMessage::query()
            ->where('ai_conversation_id', $conversation->id)
            ->where('role', AiMessage::ASSISTANT)
            ->sole();

        self::assertNull($reply->agent_key);
        self::assertNull($reply->task);
        self::assertNull($reply->routed_why);
    }

    /**
     * The history is per turn, so a conversation that moves from one specialist to another
     * records both rather than the last one.
     */
    #[Test]
    public function two_turns_answered_by_different_specialists_each_keep_their_own(): void
    {
        $reader = $this->reader();
        $companies = app(CompanyContext::class)->resolve($reader, null);
        $context = new ToolContext($reader, $companies, 'en');
        $classifier = new TaskClassifier;

        $conversation = AiConversation::create([
            'user_id' => $reader->id,
            'title' => 'Mixed',
            'company_ids' => [$this->alpha->id],
        ]);

        foreach ([
            'What is our current legal standing?',
            'How much tax did we collect last quarter?',
        ] as $question) {
            $this->stubAnswer($classifier->classify($question, $context, null, [], []));

            app(Conversations::class)->ask($reader, $companies, $conversation, $question);
        }

        $keys = AiMessage::query()
            ->where('ai_conversation_id', $conversation->id)
            ->where('role', AiMessage::ASSISTANT)
            ->orderBy('id')
            ->pluck('agent_key')
            ->all();

        self::assertSame([AgentRegistry::LEGAL, AgentRegistry::TAX], $keys);
    }

    /** The reader of a conversation is told who answered; the question itself was answered by nobody. */
    #[Test]
    public function a_conversation_read_back_names_the_specialist_in_both_languages(): void
    {
        $reader = $this->reader();
        $this->stubAnswer($this->someClass($reader));

        $conversation = AiConversation::create([
            'user_id' => $reader->id,
            'title' => 'Obligations',
            'company_ids' => [$this->alpha->id],
        ]);

        app(Conversations::class)->ask(
            $reader,
            app(CompanyContext::class)->resolve($reader, null),
            $conversation,
            'Which obligations are overdue?',
        );

        [$asked, $answered] = $this->actingAs($reader)
            ->getJson('/api/v1/ai/conversations/'.$conversation->id)
            ->assertOk()
            ->json('data.messages');

        self::assertNull($asked['answered_by']);
        self::assertSame(AgentRegistry::LEGAL, $answered['answered_by']['agent']);
        self::assertSame(AgentRegistry::get(AgentRegistry::LEGAL)->labelAr, $answered['answered_by']['label_ar']);
        self::assertSame('legal_obligations', $answered['answered_by']['task']);
        self::assertSame('the question names the task', $answered['answered_by']['why']);
        self::assertSame('السؤال يسمّي المهمة', $answered['answered_by']['why_ar']);

        // The company goes, and who answered goes with it: a specialist's name says what was asked.
        $reader->companies()->detach();
        $withheld = $this->actingAs($reader->fresh() ?? $reader)
            ->getJson('/api/v1/ai/conversations/'.$conversation->id)
            ->assertOk()
            ->json('data.messages.1');

        self::assertSame(AiMessage::WITHHELD, $withheld['state']);
        self::assertNull($withheld['answered_by']);
    }

    /** Read from the classifier's source, so a twelfth reason cannot reach an Arabic reader in English. */
    #[Test]
    public function every_reason_the_classifier_can_give_has_its_arabic(): void
    {
        $source = (string) file_get_contents((string) (new \ReflectionClass(TaskClassifier::class))->getFileName());
        $body = substr($source, (int) strpos($source, '$why = match (true)'));
        $body = substr($body, 0, (int) strpos($body, 'return new TaskClass('));

        preg_match_all("/(?:=>|=) '((?:[^'\\\\]|\\\\.)+)'[,;]/", $body, $found);
        $given = array_values(array_unique(array_filter(
            array_map(stripslashes(...), $found[1]),
            static fn (string $reason): bool => str_contains($reason, ' '),
        )));

        self::assertCount(11, $given);
        self::assertEqualsCanonicalizing(array_keys(TaskClass::REASONS_AR), $given);
    }

    private function someClass(User $reader): TaskClass
    {
        return (new TaskClassifier)->classify(
            'Which obligations are overdue?',
            new ToolContext($reader, app(CompanyContext::class)->resolve($reader, null), 'en'),
            null,
            [],
            [],
        );
    }

    /** Replace the engine with one that answers instantly, carrying the verdict given. */
    private function stubAnswer(?TaskClass $class): void
    {
        $this->instance(Answers::class, new class($class) implements Answers
        {
            public function __construct(private ?TaskClass $class) {}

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
                    blocks: [Block::paragraph('Two items are on record.')],
                    text: 'Two items are on record.',
                    sources: [],
                    evidence: [],
                    notes: [],
                    unverifiedFigures: [],
                    inventedReferences: [],
                    companyIds: $companies->ids(),
                    classification: Classification::INTERNAL,
                    minimised: true,
                    task: $this->class,
                );
            }
        });
    }

    private function reader(): User
    {
        return $this->userWith([
            Permissions::AI_USE,
            Permissions::DASHBOARD_VIEW,
            Permissions::LEGAL_VIEW,
            // `finance.view` is here for the two-specialist test alone: it is what the tax
            // profile requires. Without it that profile's permission check fails and the turn
            // falls back to the generalist, which would have made the test assert the fallback
            // rather than a second specialist — and pass while proving nothing.
            Permissions::FINANCE_VIEW,
        ], [(int) $this->alpha->id]);
    }
}
