<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Look;

use App\Domain\Strategy\Discovery\Aim;
use App\Domain\Strategy\Discovery\AskedWord;
use App\Domain\Strategy\Discovery\QuerySanitiser;
use App\Domain\Strategy\Discovery\Question;
use App\Domain\Strategy\Discovery\ResearchPlan;
use App\Domain\Strategy\Discovery\ResearchPlanner;
use App\Domain\Strategy\Discovery\ResearchRuns;
use App\Domain\Strategy\Profile\Section;
use App\Models\StrategySearch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LooksAround;
use Tests\TestCase;

/** What may be said to a search service, and what never is. */
final class WordsThatLeaveTest extends TestCase
{
    use LooksAround;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheStrategy();
        $this->web([]);
    }

    #[Test]
    public function a_search_is_made_of_public_words_a_common_word_and_a_place_and_says_where_each_is_from(): void
    {
        $this->profile($this->ours, self::aShop());
        $plan = $this->plan(new Aim('supplier', languages: ['en']));
        $words = array_map(static fn (Question $one): string => $one->words(), $plan->questions);

        $this->assertContains('Cosmetics retail supplier Kuwait', $words);
        $this->assertContains('Lipstick wholesale Kuwait', $words);
        $this->assertStringNotContainsString('Winter serum', implode(' ', $words), 'What is not marked as public stays here.');
        $this->assertSame([AskedWord::PROFILE, AskedWord::VOCABULARY, AskedWord::PLACE], array_map(static fn (AskedWord $one): string => $one->from, $plan->questions[0]->parts));
        $this->assertSame('activity:1', $plan->questions[0]->parts[0]->key);
    }

    #[Test]
    public function an_arabic_search_is_arabic_as_a_whole(): void
    {
        $this->profile($this->ours, self::aShop());

        $this->assertSame('بيع مستحضرات التجميل متجر إلكتروني الكويت', $this->plan(new Aim('competitor', languages: ['ar']))->questions[0]->words());
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function whatDoesNotLeave(): array
    {
        return [
            'an amount' => ['lipstick sales 45,000 KWD', QuerySanitiser::FIGURE],
            'an amount in Arabic digits' => ['مبيعات ٤٥٠٠٠ دينار', QuerySanitiser::FIGURE],
            'an address of somebody' => ['write to buyer@example.test', QuerySanitiser::CONTACT],
            'a customer' => ['shops like Layan Trading House', QuerySanitiser::PRIVATE_NAME],
            'a customer in other letters' => ['LAYAN  trading-house offers', QuerySanitiser::PRIVATE_NAME],
            'a product nobody marked as public' => ['reviews of winter serum', QuerySanitiser::PRIVATE_NAME],
            'a whole paragraph' => [str_repeat('lipstick for every day ', 12), QuerySanitiser::TOO_LONG],
        ];
    }

    #[Test]
    #[DataProvider('whatDoesNotLeave')]
    public function what_is_not_public_stops_the_question_and_says_why(string $typed, string $why): void
    {
        $this->profile($this->ours, self::aShop());
        $this->mirror('ours')->partner('Layan Trading House');
        $this->searchFinds(['' => []]);
        $aim = new Aim('competitor', words: [$typed]);

        $this->assertSame([['text' => $typed, 'why' => $why]], $this->plan($aim)->stopped);
        [$run, $problems] = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->start($this->known($this->ours), $aim, null));
        $this->assertSame([null, [$why]], [$run, $problems]);
        $this->assertCount(0, $this->searched);
        $this->assertSame(0, $this->unattended($this->ours, fn () => StrategySearch::query()->count()), 'What was stopped is not kept as a search.');
    }

    #[Test]
    public function what_was_public_when_it_was_planned_and_is_not_any_more_is_kept_back(): void
    {
        $shop = self::aShop();
        $this->profile($this->ours, $shop);
        $this->searchFinds(['' => []]);
        [$run] = $this->unattended($this->ours, fn () => app(ResearchRuns::class)->start($this->known($this->ours), new Aim('supplier', about: ['offer:1'], languages: ['en']), null));
        $shop[Section::OFFERS][0] = self::said('offer:1', ['name' => 'Lipstick', 'kind' => 'product'], isPublic: false);
        $this->profile($this->ours, $shop);
        $this->unattended($this->ours, fn () => app(ResearchRuns::class)->carryOn($run, $this->known($this->ours), now()->addMinutes(2)));

        $this->assertCount(0, $this->searched);
        $kept = $this->unattended($this->ours, fn () => StrategySearch::query()->firstOrFail());
        $this->assertSame([StrategySearch::WITHHELD, null, []], [$kept->state, $kept->words, $kept->origin]);
    }

    #[Test]
    public function an_address_is_read_only_where_anybody_can_open_it(): void
    {
        $this->profile($this->ours, self::aShop());

        foreach (['http://10.0.0.4/prices', 'https://user:secret@shop.example.test/', 'https://localhost/x', 'our price list'] as $address) {
            $this->assertSame(['address_not_public'], $this->plan(new Aim('competitor', seeds: [$address]))->problems, $address);
        }

        $this->assertSame(['https://shop.example.test/about'], $this->plan(new Aim('competitor', seeds: ['https://shop.example.test/about']))->seeds);
    }

    #[Test]
    public function without_a_public_word_nothing_is_asked(): void
    {
        $this->profile($this->ours, [Section::ACTIVITIES => [self::said('activity:1', ['name' => 'Cosmetics'], isPublic: false)]]);
        $this->assertSame(['nothing_is_public'], $this->plan(new Aim('competitor'))->problems);
        $this->assertSame(['profile_says_too_little'], $this->unattended($this->twoBooks, fn () => app(ResearchPlanner::class)->plan($this->known($this->twoBooks), new Aim('competitor')))->problems);
    }

    #[Test]
    public function a_market_the_profile_leaves_out_is_not_looked_in(): void
    {
        $this->profile($this->ours, [...self::aShop(), Section::EXCLUSIONS => [self::said('exclusion:1', ['kind' => 'market', 'name' => 'Qatar'])]]);
        $places = static fn (ResearchPlan $plan): array => array_values(array_unique(array_map(static fn (Question $one): ?string => $one->country, $plan->questions)));

        $this->assertSame(['KW'], $places($this->plan(new Aim('supplier', countries: ['QA', 'KW']))));
    }

    private function plan(Aim $aim): ResearchPlan
    {
        return $this->unattended($this->ours, fn () => app(ResearchPlanner::class)->plan($this->known($this->ours), $aim));
    }
}
