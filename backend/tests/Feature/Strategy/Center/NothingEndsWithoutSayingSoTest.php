<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Center;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Board\BoardTold;
use App\Domain\Strategy\Contracts\PutOff;
use App\Models\StrategyDecision;
use App\Models\StrategyMarket;
use App\Models\StrategyResearchExclusion;
use App\Models\StrategyWatchChange;
use App\Models\StrategyWatchItem;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\StrategyRecords\Look;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** A list that ends says how many there are and where the others are, and a place without a name says that it has none. */
final class NothingEndsWithoutSayingSoTest extends TestCase
{
    use RefreshDatabase;
    use StrategyWorld;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->reader = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['ours']->id]), $this->ours);
    }

    #[Test]
    public function the_history_of_one_thing_says_how_long_it_is_and_is_read_to_its_first_day(): void
    {
        $item = $this->unattended($this->ours, function (): StrategyWatchItem {
            (new Look)->makeFor($this->ours, $this->reader);
            $item = StrategyWatchItem::query()->firstOrFail();
            $one = $item->seenChanges()->firstOrFail()->getAttributes();
            unset($one['id']);
            // The oldest is years back, where no number of days that can be named reaches.
            StrategyWatchChange::query()->insert(array_map(static fn (int $at): array => ['observed_at' => now()->subDays($at * 30)->toDateTimeString()] + $one, range(1, 59)));

            return $item;
        });
        $at = "/strategy/companies/{$this->ours->id}";
        $whole = $this->callAs($this->reader, 'GET', "/api/v1{$at}/watched/{$item->id}")->assertOk()->assertJsonCount(50, 'data.history')->assertJsonPath('data.changes_in_all', 60);
        $rest = $this->callAs($this->reader, 'GET', "/api/v1{$at}/watch-changes?item_id={$item->id}&per_page=50&page=2")->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('meta.total', 60);
        $this->assertSame([], array_intersect($whole->json('data.history.*.id'), $rest->json('data.*.id')));

        // Without one thing being named it is still what is new.
        $this->assertLessThan(5, $this->callAs($this->reader, 'GET', "/api/v1{$at}/watch-changes")->assertOk()->json('meta.total'));
    }

    #[Test]
    public function what_is_left_alone_says_how_many_there_are_and_goes_on_on_the_next_page(): void
    {
        $this->unattended($this->ours, fn () => StrategyResearchExclusion::query()->insert(array_map(fn (int $at): array => [
            'legal_entity_id' => $this->ours->id, 'kind' => 'word', 'name' => 'word '.$at, 'compared' => 'word '.$at, 'because' => 'Of no use', 'added_by' => $this->reader->id,
            'created_at' => now(), 'updated_at' => now(), 'lifted_at' => $at > 505 ? now() : null, 'lifted_by' => $at > 505 ? $this->reader->id : null,
        ], range(1, 510))));
        $at = "/api/v1/strategy/companies/{$this->ours->id}/exclusions";
        $this->callAs($this->reader, 'GET', $at)->assertOk()->assertJsonCount(500, 'data.in_force')->assertJsonCount(0, 'data.lifted')
            ->assertJsonPath('meta.total', 510)->assertJsonPath('meta.in_force', 505)->assertJsonPath('meta.lifted', 5)->assertJsonPath('meta.last_page', 2);
        $this->callAs($this->reader, 'GET', $at.'?page=2')->assertOk()->assertJsonCount(5, 'data.in_force')->assertJsonCount(5, 'data.lifted');
        $this->callAs($this->reader, 'GET', $at.'?page=0')->assertUnprocessable();
    }

    #[Test]
    public function every_decision_that_waits_is_handed_on_and_none_is_left_out_of_the_count(): void
    {
        $this->unattended($this->ours, fn () => array_map(fn (int $at) => StrategyDecision::query()->create([
            'legal_entity_id' => $this->ours->id, 'kind' => 'other', 'question' => 'Question '.$at, 'language' => 'en', 'state' => 'draft', 'asked_by' => $this->reader->id,
        ]), range(1, 104)));

        $told = $this->readingAs($this->reader, fn (): array => app(BoardTold::class)->waiting($this->ours, $this->reader, new PutOff));
        $this->assertCount(104, $told);
        $this->callAs($this->reader, 'GET', "/api/v1/strategy/companies/{$this->ours->id}/inbox?whose=all")->assertOk()->assertJsonPath('meta.total', 104);
    }

    #[Test]
    public function a_market_without_a_name_is_told_by_its_two_letters_and_that_it_has_none(): void
    {
        $nameless = $this->unattended($this->ours, fn (): StrategyMarket => StrategyMarket::query()->create(['legal_entity_id' => $this->ours->id, 'kind' => 'country', 'country' => 'QQ', 'state' => 'followed', 'found_by' => 'person', 'identity' => str_repeat('q', 64)]));
        $at = "/api/v1/strategy/companies/{$this->ours->id}/markets";

        $row = collect($this->callAs($this->reader, 'GET', $at)->assertOk()->json('data'))->firstWhere('id', $nameless->id);
        $this->assertSame(['QQ, no name yet', 'QQ، لا اسم له بعد'], [$row['name'], $row['name_ar']]);
        $choice = collect($this->callAs($this->reader, 'GET', $at.'/choices')->assertOk()->json('data.markets'))->firstWhere('id', $nameless->id);
        $this->assertSame('QQ, no name yet', $choice['name']);
    }
}
