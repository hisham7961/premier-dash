<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Officer;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Answer\Block;
use App\Domain\Ai\Answer\DraftsMade;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What an answer offered to draft is made once, however often and from wherever it is asked for. */
final class OneDraftOfAnOfferTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private const ASKED = ['kind' => 'other', 'language' => 'en', 'question' => 'Shall we sell in Oman?', 'why' => 'Buyers there ask for it.'];

    private User $asker;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->asker = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE, P::STRATEGY_USE_AI, P::AI_USE], [(int) $this->books['ours']->id]);
    }

    /** @return array<string, array{string, array<string, string>, string}> */
    public static function whatIsOffered(): array
    {
        return [
            'a decision' => ['decisions', self::ASKED, '/strategy/decisions'],
            'a plan' => ['plans', ['name' => 'A plan for Oman', 'language' => 'en', 'summary' => 'Buyers there ask for it.'], '/strategy/plans'],
            'an opportunity' => ['opportunities', ['type' => 'market', 'scope' => 'company', 'title' => 'Sell in Oman', 'because' => 'Buyers there ask for it.'], '/strategy/pipeline'],
        ];
    }

    /** @param  array<string, string>  $asked */
    #[Test]
    #[DataProvider('whatIsOffered')]
    public function an_offer_taken_twice_makes_one_draft_and_the_answer_leads_to_it(string $what, array $asked, string $page): void
    {
        $answer = $this->answerTo($this->asker, $what, $asked);
        $before = $this->howMany($what);
        self::assertNull($this->offerShown($answer)['made']);

        $first = $this->take($asked + ['offered_in' => $answer->id], what: $what)->assertCreated()->json('data.id');
        // After a reload, or from another device, the same thing may be written in another order.
        $second = $this->take(['offered_in' => (string) $answer->id] + array_reverse($asked), what: $what)->assertOk();

        self::assertSame(['id' => $first, 'legal_entity_id' => (int) $this->ours->id], $second->json('data'));
        self::assertSame($before + 1, $this->howMany($what));
        self::assertSame("{$page}/{$first}?entity={$this->ours->id}", $this->offerShown($answer)['made']);
    }

    #[Test]
    public function another_answer_another_offer_and_a_request_of_its_own_each_make_a_draft(): void
    {
        $answer = $this->answerTo($this->asker);

        foreach ([['offered_in' => $answer->id], ['offered_in' => $this->answerTo($this->asker)->id], ['offered_in' => $answer->id, 'question' => 'Shall we sell in Qatar?'], [], []] as $asked) {
            $this->take($asked + self::ASKED)->assertCreated();
        }

        self::assertSame(5, $this->decisions());
        self::assertCount(1, $answer->refresh()->drafts_made, 'only what it offered');
    }

    #[Test]
    public function nobody_is_led_to_a_draft_by_the_answer_of_somebody_else(): void
    {
        $answer = $this->answerTo($this->asker);
        $first = $this->take(self::ASKED + ['offered_in' => $answer->id])->assertCreated()->json('data.id');
        $other = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE, P::STRATEGY_USE_AI, P::AI_USE], [(int) $this->books['ours']->id]);

        self::assertNotSame($first, $this->take(self::ASKED + ['offered_in' => $answer->id], $other)->assertCreated()->json('data.id'));
        $this->take(self::ASKED + ['offered_in' => ['id' => $answer->id]])->assertCreated();
    }

    #[Test]
    public function what_was_refused_or_is_gone_can_be_asked_for_again(): void
    {
        $answer = $this->answerTo($this->asker);
        $this->take(['kind' => 'no such kind', 'offered_in' => $answer->id] + self::ASKED)->assertUnprocessable();
        self::assertNull($answer->refresh()->drafts_made);

        $first = $this->take(self::ASKED + ['offered_in' => $answer->id])->assertCreated()->json('data.id');
        $answer->forceFill(['drafts_made' => array_map(static fn (array $made): array => ['id' => $made['id'] + 1000] + $made, $answer->refresh()->drafts_made)])->save();

        self::assertNull($this->offerShown($answer)['made']);
        self::assertNotSame($first, $this->take(self::ASKED + ['offered_in' => $answer->id])->assertCreated()->json('data.id'));
    }

    #[Test]
    public function while_the_first_is_being_written_the_second_makes_nothing(): void
    {
        $answer = $this->answerTo($this->asker);
        $path = "/strategy/companies/{$this->ours->id}/decisions";
        $first = Cache::lock('offer:'.$answer->id.':'.DraftsMade::keyOf($path, self::ASKED), 60);
        self::assertTrue($first->get());
        config(['premier.ai.turn_wait_seconds' => 1]);

        $this->take(self::ASKED + ['offered_in' => $answer->id])->assertConflict()->assertJsonPath('problems', ['draft_under_way']);
        self::assertSame(0, $this->decisions());
    }

    /** @param  array<string, mixed>  $body */
    private function take(array $body, ?User $by = null, string $what = 'decisions'): TestResponse
    {
        return $this->actingAs($by ?? $this->asker)->postJson("/api/v1/strategy/companies/{$this->ours->id}/{$what}", $body);
    }

    private function howMany(string $what): int
    {
        return DB::table('strategy_'.$what)->where('legal_entity_id', $this->ours->id)->count();
    }

    private function decisions(): int
    {
        return DB::table('strategy_decisions')->where('legal_entity_id', $this->ours->id)->where('question', 'like', 'Shall we sell in%')->count();
    }

    /**
     * An answer that offers the draft, as it is kept.
     *
     * @param  array<string, string>  $parameters
     */
    private function answerTo(User $reader, string $what = 'decisions', array $parameters = self::ASKED): AiMessage
    {
        $scope = ['company_ids' => [(int) $this->books['ours']->id], 'connection_ids' => [(int) $this->books['ours']->odoo_connection_id]];
        $conversation = AiConversation::query()->create($scope + ['user_id' => $reader->id, 'locale' => 'en', 'title' => 'Where next?']);

        return $conversation->messages()->create($scope + [
            'role' => AiMessage::ASSISTANT, 'state' => AiMessage::ANSWERED, 'content' => 'Oman.', 'legal_entity_ids' => [(int) $this->ours->id], 'created_at' => now(),
            'required_permissions' => [P::STRATEGY_VIEW],
            'blocks' => [Block::paragraph('Oman.'), Block::offer(['key' => 'strategy_draft', 'path' => "/strategy/companies/{$this->ours->id}/{$what}", 'parameters' => $parameters, 'can_make' => true])],
        ]);
    }

    /** @return array<string, mixed> */
    private function offerShown(AiMessage $answer): array
    {
        return collect($this->actingAs($this->asker)->getJson('/api/v1/ai/conversations/'.$answer->ai_conversation_id)->assertOk()->json('data.messages.0.blocks'))->firstWhere('type', 'offer');
    }
}
