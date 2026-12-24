<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Presence;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\StrategyMention;
use App\Models\StrategyPresenceAdvice;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\TestCase;

/** What the pages of the presence need beside a record: what its brands and articles are called, when pages came, and who could do the work. */
final class PresenceNamesTest extends TestCase
{
    use InventedWeb;
    use PresenceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_PREPARE]);
        $this->travelTo('2027-06-14 06:00:00');
        $this->web([]);
    }

    #[Test]
    public function a_brand_is_called_by_its_name_and_one_the_reader_may_not_see_is_left_out(): void
    {
        $this->present($this->ours, [Section::BRANDS => [
            $this->states('brand:1', ['id' => 1, 'name' => 'Rosalie', 'name_ar' => 'روزالي', 'role' => 'own_label'], isPublic: true),
            new Statement('brand:2', ['id' => 2, 'name' => 'Not told yet', 'role' => 'own_label'], Standing::OWNER_STATED, needs: [P::STRATEGY_VIEW_FINANCE]),
        ]]);
        $this->mentionOn('2027-06-14', ['brand:1', 'brand:2']);
        $told = $this->say('GET', 'mentions')->assertOk();
        $this->assertSame(['brand:1' => ['name' => 'Rosalie', 'name_ar' => 'روزالي']], $told->json('meta.called'));
        $this->assertStringNotContainsString('Not told yet', $told->content());
        $this->say('GET', 'mentions/'.$told->json('data.0.id'))->assertOk()->assertJsonPath('meta.called.brand:1.name', 'Rosalie')->assertJsonMissingPath('meta.called.brand:2');
    }

    #[Test]
    public function pages_are_counted_in_the_month_they_were_first_seen_and_a_month_without_any_is_there(): void
    {
        $this->present($this->ours);
        $this->mentionOn('2027-06-14', ['brand:1']);
        $this->mentionOn('2027-06-01', ['brand:1'], ['nature' => 'possible_issue', 'issue' => 'concern']);
        $this->mentionOn('2027-04-30', ['brand:1']);
        $this->mentionOn('2027-04-30', ['brand:1'], ['state' => 'set_aside', 'because' => 'Another Rosalie', 'decided_by' => $this->owner->id, 'decided_at' => now()]);
        $this->mentionOn('2026-12-31', ['brand:1']);
        $this->assertSame([['2027-01', 0, 0], ['2027-02', 0, 0], ['2027-03', 0, 0], ['2027-04', 1, 0], ['2027-05', 0, 0], ['2027-06', 2, 1]],
            array_map(array_values(...), $this->say('GET', 'mentions')->assertOk()->json('meta.months')));
    }

    #[Test]
    public function work_is_offered_to_those_who_reach_the_company_and_only_by_somebody_who_prepares(): void
    {
        $this->web($this->shop(['rosalie.example.test/products/lily' => ['status' => 404]]));
        $this->present($this->ours);
        $this->lookAround();
        $advice = $this->unattended($this->ours, static fn (): int => (int) StrategyPresenceAdvice::query()->value('id'));
        $stranger = $this->userWith([P::STRATEGY_VIEW, P::STRATEGY_PREPARE], [$this->books['theirs']->id]);
        $listed = $this->say('GET', "advice/{$advice}/people")->assertOk()->json('data.*.id');
        $this->assertContains($this->insider->id, $listed);
        $this->assertNotContains($stranger->id, $listed);
        $this->say('GET', "advice/{$advice}/people", company: $this->twoBooks)->assertNotFound();
        $this->insider = $this->letInto($this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]));
        $this->say('GET', "advice/{$advice}/people")->assertForbidden();
    }

    /**
     * @param  list<string>  $names
     * @param  array<string, mixed>  $with
     */
    private function mentionOn(string $day, array $names, array $with = []): void
    {
        $address = 'https://paper.example.test/'.uniqid();
        $this->unattended($this->ours, fn () => StrategyMention::query()->create(['legal_entity_id' => $this->ours->id, 'address' => $address, 'address_digest' => hash('sha256', $address), 'host' => 'paper.example.test', 'kind' => 'article', 'nature' => 'fact', 'strength' => 'strong',
            'signs' => [], 'named' => $names, 'concerns' => [], 'first_seen_on' => $day, 'last_seen_on' => $day, 'found_by' => 'person', 'state' => 'open', ...$with]));
    }
}
