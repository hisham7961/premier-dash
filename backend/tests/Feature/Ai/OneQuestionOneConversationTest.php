<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Answer\Answers;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\AskedTurn;
use App\Domain\Ai\Chat\ReadScope;
use App\Domain\Ai\Chat\Threads;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Whoever leaves before the first answer and asks again goes on in the same conversation, and nothing is asked twice.
 *
 * Two requests at once cannot be made in one process. What the second one meets is: it is sent here from inside the
 * answer of the first, or finds the conversation as the first one leaves it.
 */
final class OneQuestionOneConversationTest extends TestCase
{
    use RefreshDatabase;

    private const ASK = '/api/v1/ai/conversations/ask';

    private Company $alpha;

    private Company $beta;

    private User $reader;

    /** @var \ArrayObject<int, string> what the model was asked, in order */
    private \ArrayObject $asked;

    private \stdClass $script;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        [, $this->alpha, $this->beta] = $this->seedCompanies();
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-premier-test-key-1234', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);
        config(['premier.ai.turn_wait_seconds' => 1]);
        $this->reader = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->alpha->id, $this->beta->id]);
        $this->asked = new \ArrayObject;
        $this->script = new \stdClass;
        $this->answers();
        $this->instance(Answers::class, new class($this->asked, $this->script) implements Answers
        {
            /** @param \ArrayObject<int, string> $asked */
            public function __construct(private \ArrayObject $asked, private \stdClass $script) {}

            public function answer(User $user, CompanyContext $companies, string $question, array $history = [], string $locale = 'en', string $profileKey = 'chat', array $attachments = [], ?AskedAbout $about = null): Answer
            {
                $this->asked->append($question);
                [$then, $this->script->meanwhile] = [$this->script->meanwhile, null];
                $then === null ?: $then();

                if ($this->script->breaks) {
                    throw new \RuntimeException('The worker stopped.');
                }

                return new Answer(
                    state: AiMessage::ANSWERED, blocks: [Block::paragraph('Answer to '.$question)], text: 'Answer to '.$question, sources: [], evidence: [], notes: [], unverifiedFigures: [],
                    inventedReferences: [], companyIds: $companies->ids(), classification: Classification::INTERNAL, minimised: true, promptTokens: 1, completionTokens: 1, toolCalls: 0,
                );
            }
        });
    }

    /** @param (\Closure(): void)|null $meanwhile what happens while the first question is being answered */
    private function answers(?\Closure $meanwhile = null, bool $breaks = false): void
    {
        [$this->script->meanwhile, $this->script->breaks] = [$meanwhile, $breaks];
    }

    /** @param array<string, mixed> $more */
    private function ask(string $question, array $more = []): TestResponse
    {
        return $this->actingAs($this->reader)->postJson(self::ASK, ['question' => $question, ...$more]);
    }

    #[Test]
    public function what_is_asked_before_the_first_answer_waits_and_begins_nothing_of_its_own(): void
    {
        $second = null;
        $this->answers(function () use (&$second): void {
            $second = $this->ask('And in May?');
        });
        $first = $this->ask('What was revenue in June?')->assertCreated()->assertJsonPath('data.joined', false);

        // The first one is not there yet when it has waited as long as it may. It is told so, and nothing was asked.
        $second->assertStatus(409)->assertJsonPath('problems', ['still_answering']);
        self::assertSame(['What was revenue in June?'], $this->asked->getArrayCopy());
        self::assertSame(1, AiConversation::query()->count());

        $this->ask('And in May?', ['conversation_id' => $first->json('data.conversation.id')])->assertCreated()->assertJsonPath('data.conversation.message_count', 4);
    }

    #[Test]
    public function a_question_left_without_an_answer_is_gone_on_with_and_not_begun_a_second_time(): void
    {
        $this->answers(breaks: true);
        $this->ask('What was revenue in June?')->assertStatus(500);
        $this->answers();

        $this->ask('And in May?')->assertCreated()->assertJsonPath('data.joined', true)->assertJsonPath('data.conversation.message_count', 3);
        self::assertSame(1, AiConversation::query()->count());

        // With an answer in it the conversation is known to whoever asked, and the next one without a number is new.
        $this->ask('And in April?')->assertCreated()->assertJsonPath('data.joined', false);
        self::assertSame(2, AiConversation::query()->count());
    }

    #[Test]
    public function the_same_question_put_again_gets_the_answer_of_the_first_and_is_not_paid_twice(): void
    {
        // The second request comes while the first is answered, and has its turn when the answer is there.
        $found = null;
        $this->answers(static function () use (&$found): void {
            $found = AiConversation::query()->sole();
        });
        $first = $this->ask('What was revenue in June?')->assertCreated();
        $turn = fn (string $question): AskedTurn => app(Threads::class)->inTurn(
            $found, app(CompanyContext::class), $question, null, [], ReadScope::for($this->reader, app(CompanyContext::class)), static fn () => throw new \LogicException('Asked again.'),
        );

        self::assertSame($first->json('data.message.id'), $turn('What was revenue in June?')->reply->id);
        self::assertCount(1, $this->asked);
        $this->assertThrows(static fn () => $turn('What was revenue in May?'), \LogicException::class, 'Asked again.');

        $kept = AiConversation::query()->sole();
        $this->ask('What was revenue in July?', ['conversation_id' => $kept->id])->assertJsonPath('data.conversation.message_count', 4);
        // Asked again on purpose, after its answer was read, it is asked.
        $this->ask('What was revenue in July?', ['conversation_id' => $kept->id])->assertJsonPath('data.conversation.message_count', 6);
        self::assertCount(3, $this->asked);
    }

    #[Test]
    public function a_question_that_was_told_to_wait_and_is_put_again_after_the_answer_takes_that_answer(): void
    {
        $second = null;
        $this->answers(function () use (&$second): void {
            $second = $this->ask('What was revenue in June?');
        });
        $first = $this->ask('What was revenue in June?')->assertCreated();
        $id = $first->json('data.conversation.id');
        $second->assertStatus(409)->assertJsonPath('conversation_id', $id);

        $this->ask('What was revenue in June?', ['conversation_id' => $id, 'waited' => true])->assertCreated()
            ->assertJsonPath('data.joined', true)->assertJsonPath('data.message.id', $first->json('data.message.id'));
        self::assertSame([1, ['What was revenue in June?']], [AiConversation::query()->count(), $this->asked->getArrayCopy()]);

        // Another question that had to wait is asked there, after it.
        $this->ask('And in May?', ['conversation_id' => $id, 'waited' => true])->assertCreated()->assertJsonPath('data.conversation.message_count', 4);
        // Whose conversation it is, is asked as ever.
        $this->reader = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->alpha->id]);
        $this->ask('And in May?', ['conversation_id' => $id, 'waited' => true])->assertNotFound();
    }

    #[Test]
    public function another_company_another_reader_and_a_wish_for_a_new_one_begin_their_own(): void
    {
        $this->answers(breaks: true);
        $of = fn (Company $company): array => ['companies' => [$company->id]];
        $this->ask('What was revenue?', $of($this->alpha))->assertStatus(500);
        $this->ask('What was revenue?', $of($this->beta))->assertStatus(500);
        self::assertSame(2, AiConversation::query()->count());

        $this->answers();
        $this->ask('What was revenue?', [...$of($this->alpha), 'apart' => true])->assertCreated()->assertJsonPath('data.joined', false);
        self::assertSame(3, AiConversation::query()->count());

        $this->reader = $this->userWith([Permissions::AI_USE, Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW], [$this->beta->id]);
        $this->ask('What was revenue?', $of($this->beta))->assertCreated()->assertJsonPath('data.joined', false);
        self::assertSame(4, AiConversation::query()->count());
    }

    #[Test]
    public function one_that_waited_too_long_takes_in_nothing_more(): void
    {
        $this->answers(breaks: true);
        $this->ask('What was revenue in June?')->assertStatus(500);
        $this->answers();
        $this->travel(11)->minutes();

        $this->ask('What was revenue in June?')->assertCreated()->assertJsonPath('data.joined', false);
        self::assertSame(2, AiConversation::query()->count());
    }

    #[Test]
    public function a_conversation_is_free_again_after_every_question_and_after_one_that_failed(): void
    {
        $this->answers(breaks: true);
        $this->ask('What was revenue in June?')->assertStatus(500);
        $id = AiConversation::query()->sole()->id;

        self::assertTrue(Cache::lock('ai-conversation:'.$id, 1)->get());
    }
}
