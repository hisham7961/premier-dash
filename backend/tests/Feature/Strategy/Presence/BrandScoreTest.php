<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Presence;

use App\Domain\Access\Permissions as P;
use App\Domain\Strategy\Presence\BrandScore;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Models\StrategyMention;
use App\Models\StrategyScore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\PresenceWorld;
use Tests\TestCase;

/** A score anybody can work out again, and none at all where too little is known. */
final class BrandScoreTest extends TestCase
{
    use InventedWeb;
    use PresenceWorld;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy([P::STRATEGY_PREPARE]);
        $this->travelTo('2027-06-14 06:00:00');
    }

    #[Test]
    public function with_too_little_known_there_is_no_score_and_each_part_says_what_is_missing(): void
    {
        $this->web(['rosalie.example.test/' => ['status' => 403]]);
        $this->present($this->ours);
        $this->lookAround();
        $told = $this->say('GET', 'score')->assertOk()->json('data');
        $this->assertNull($told['score']['value']);
        $this->assertNotNull($told['score']['why_none']);
        $this->assertSame([], array_values(array_filter(array_column($told['score']['parts'], 'value'), static fn (?string $one): bool => $one === '0')));
        $this->assertSame(__('strategy_presence.score.unknown.no_peer', locale: 'ar'), $told['basis']['position']['said']['text_ar']);
    }

    #[Test]
    public function the_score_is_the_weighted_middle_of_the_parts_that_are_known(): void
    {
        $this->web([...$this->shop(), 'www.youtube.com/feeds/videos.xml?channel_id=UCinvented0000000000000' => ['body' => $this->films([
            'aa1' => ['How to use soap', '2027-06-10', 40], 'aa2' => ['How to use soap', '2027-05-28', 100], 'aa3' => ['How to store soap', '2027-05-20', null], 'aa4' => ['How to store soap', '2027-05-06', 300],
        ])], 'www.instagram.com/rosalie.invented/' => ['status' => 401]]);
        $this->present($this->ours);
        $this->lookAround();
        $this->unattended($this->ours, function (): void {
            foreach ([['https://reviews.example.test/a', '4.5', 30], ['https://reviews.example.test/b', '3', 10]] as [$address, $rating, $count]) {
                StrategyMention::query()->create(['legal_entity_id' => $this->ours->id, 'address' => $address, 'address_digest' => hash('sha256', $address), 'host' => 'reviews.example.test', 'kind' => 'review', 'nature' => 'fact', 'strength' => 'strong',
                    'signs' => [], 'named' => ['brands.rosalie'], 'concerns' => [], 'rating' => $rating, 'rating_of' => '5', 'rating_count' => $count, 'first_seen_on' => '2027-06-14', 'last_seen_on' => '2027-06-14', 'found_by' => 'person', 'state' => 'open']);
            }
            app(BrandScore::class)->keep(app(CompanyKnowledge::class)->of($this->ours));
        });

        $told = $this->say('GET', 'score')->assertOk()->json('data');
        $parts = array_column($told['score']['parts'], 'value', 'key');
        // By hand: 4 weeks of 6 with a film; (30 × 3.5/4 + 10 × 2/4) / 40.
        $this->assertSame(['66.67', '78.13'], [$parts['rhythm'], $parts['feedback']]);
        $this->assertNull($parts['position']);
        $this->assertSame([4, 6], [$told['basis']['rhythm']['some'], $told['basis']['rhythm']['of']]);
        $weights = array_map(intval(...), BrandScore::WEIGHTS);
        [$sum, $of] = [0.0, 0];

        foreach ($parts as $key => $value) {
            $sum += $value === null ? 0 : (float) $value * $weights[$key];
            $of += $value === null ? 0 : $weights[$key];
        }

        $this->assertSame(90, $of);
        $this->assertEqualsWithDelta($sum / $of, (float) $told['score']['value'], 0.01);
        $this->say('GET', 'evidence?of=score&id='.$told['kept_id'])->assertOk()->assertJsonCount(5, 'data.rows');
        $this->assertSame('strategy_core.score.not_compared.only_one', $told['trend']['why_not_compared']['key']);
        // Of one brand it is worked out for whoever asks and not kept.
        $before = $this->unattended($this->ours, static fn (): int => StrategyScore::query()->count());
        $this->say('GET', 'score?brand=brands.rosalie')->assertOk()->assertJsonPath('data.brand', 'brands.rosalie')->assertJsonPath('data.trend', null);
        $this->assertSame($before, $this->unattended($this->ours, static fn (): int => StrategyScore::query()->count()));
        $this->say('GET', 'score?brand=brands.nobody')->assertNotFound();
    }
}
