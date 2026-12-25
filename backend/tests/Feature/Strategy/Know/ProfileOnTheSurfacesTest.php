<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Know;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Profile\Books\LooksInTheBooks;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Facts\FactBook;
use App\Domain\Strategy\Profile\Facts\FactDraft;
use App\Domain\Strategy\Profile\Facts\Origin;
use App\Domain\Strategy\Profile\Registers\LooksAtTheAssets;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Profile\Surfaces\ProfileOnTheSurfaces;
use App\Domain\Strategy\Standing;
use App\Models\StrategyAsset;
use App\Models\StrategyProfileVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\Support\StrategyWorld;
use Tests\TestCase;

/** What the first page, the list of what waits, a brief, the portfolio, the search and the unattended work say of a profile. */
final class ProfileOnTheSurfacesTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;
    use StrategyWorld;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_MANAGE_ASSETS, P::STRATEGY_VIEW_FINANCE]);
        $this->reader = $this->userWith([P::STRATEGY_VIEW], [$this->books['ours']->id]);
    }

    private function surfaces(): ProfileOnTheSurfaces
    {
        return app(ProfileOnTheSurfaces::class);
    }

    private function card(): TowerCard
    {
        return $this->unattended($this->ours, fn (): TowerCard => $this->surfaces()->cards(new TowerAsk(app(CompanyKnowledge::class)->of($this->ours), $this->insider, DateRange::of('2027-06-01', '2027-06-15')))[0]);
    }

    private function version(string $on, string ...$countries): void
    {
        CarbonImmutable::setTestNow($on);
        $this->unattended($this->ours, fn () => StrategyProfileVersion::make($this->ours, [
            'markets' => array_map(static fn (string $one): Statement => new Statement('market:'.$one, ['country' => $one, 'state' => 'present', 'name' => $one], Standing::OWNER_STATED, on: '2027-06-01'), $countries),
            'limits' => [new Statement('limit:budget', ['kind' => 'budget', 'amount' => (string) count($countries), 'currency' => 'KWD'], Standing::OWNER_STATED, on: '2027-06-01', needs: [P::STRATEGY_VIEW_FINANCE])],
        ], $this->insider));
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
    }

    #[Test]
    public function the_card_says_that_nothing_is_written_and_then_how_much_is(): void
    {
        self::assertSame([TowerCard::UNKNOWN, '0'], [$this->card()->state, $this->card()->coverage]);
        $this->version('2027-06-10 09:00:00', 'KW');
        $card = $this->card();
        self::assertSame([TowerCard::WATCH, '2027-06-10'], [$card->state, $card->asOf]);
        self::assertStringNotContainsString('strategy_know', $card->said->in('ar').$card->title->in('en'));
    }

    #[Test]
    public function what_waits_is_one_line_for_each_sort_and_says_who_can_decide(): void
    {
        $this->unattended($this->ours, function (): void {
            foreach (['KW', 'OM', 'AE'] as $country) {
                app(FactBook::class)->propose($this->ours, new FactDraft('markets', 'market:'.$country, ['country' => $country, 'state' => 'present'], Origin::BOOKS, 'orders', '2027-06-14'));
            }
        });

        foreach ([[$this->insider, true], [$this->reader, false]] as [$person, $isTheirs]) {
            $rows = $this->unattended($this->ours, fn (): array => $this->surfaces()->waiting($this->ours, $person, new PutOff));
            self::assertCount(1, $rows);
            self::assertSame(['know.facts', $isTheirs, '2027-06-15'], [$rows[0]->kind, $rows[0]->isTheirs, $rows[0]->since]);
            self::assertStringContainsString('3', $rows[0]->title->in('en'));
        }
    }

    #[Test]
    public function a_brief_tells_which_parts_a_new_version_changed_to_whoever_may_read_them(): void
    {
        $part = fn (?User $reader, string $from) => $this->unattended($this->ours, fn () => $this->surfaces()->part(new BriefAsk(app(CompanyKnowledge::class)->of($this->ours), DateRange::of($from, '2027-06-15'), $reader)));
        self::assertNull($part(null, '2027-06-01'));
        $this->version('2027-05-10 09:00:00', 'KW');
        $this->version('2027-06-10 09:00:00', 'KW', 'OM');

        self::assertCount(2, $part(null, '2027-06-01')->facts);
        self::assertSame([[], [P::STRATEGY_VIEW_FINANCE]], array_map(static fn ($one): array => $one->needs, $part(null, '2027-06-01')->facts));
        self::assertCount(1, $part($this->reader, '2027-06-01')->facts);
        self::assertStringContainsString('الأسواق', $part($this->reader, '2027-06-01')->facts[0]->said->in('ar'));
        self::assertTrue($part($this->insider, '2027-06-12')->nothingChanged);
    }

    #[Test]
    public function the_portfolio_and_the_search_know_the_company(): void
    {
        $row = $this->unattended($this->ours, fn () => $this->surfaces()->row($this->ours, $this->reader));
        self::assertNull($row->facts[0]->value);
        self::assertNotNull($row->facts[0]->whyNone);
        $this->version('2027-06-10 09:00:00', 'KW');
        self::assertTrue($this->unattended($this->ours, fn () => $this->surfaces()->row($this->ours, $this->reader))->withheld);

        $at = "/api/v1/strategy/companies/{$this->ours->id}";
        $brand = $this->callAs($this->insider, 'POST', $at.'/brands', ['name' => 'Dune Rose', 'name_ar' => 'وردة الكثيب'])->json('data.id');
        $this->callAs($this->reader, 'GET', $at.'/search?q=dune')->assertOk()->assertJsonPath('data.groups.0.type', 'strategy_brand')->assertJsonPath('data.groups.0.label', 'Brands')->assertJsonPath('data.groups.0.results.0.to', "/strategy/brands/{$brand}");
        $other = "/api/v1/strategy/companies/{$this->twoBooks->id}";
        self::assertStringNotContainsString('Dune Rose', (string) $this->callAs($this->insider, 'GET', $other.'/search?q=dune')->assertOk()->getContent());
    }

    #[Test]
    public function the_books_are_asked_once_a_week_and_an_address_as_often_as_somebody_said(): void
    {
        [$books, $assets] = [app(LooksInTheBooks::class), app(LooksAtTheAssets::class)];
        self::assertSame('2027-06-14', $books->dueSlot($this->ours, CarbonImmutable::now()));
        $told = $this->unattended($this->ours, fn () => $books->take(new Turn($this->ours, '2027-06-14', now()->addMinutes(5)->toDateTimeImmutable())));
        self::assertContains($told->state, ['done', 'partly']);

        $at = "/api/v1/strategy/companies/{$this->ours->id}/assets";
        $id = $this->callAs($this->insider, 'POST', $at, ['address' => 'https://rosalie.example.test/', 'kind' => 'website'])->json('data.id');
        $due = fn (): ?string => $this->unattended($this->ours, fn (): ?string => $assets->dueSlot($this->ours, CarbonImmutable::now()));
        self::assertNull($due());
        $this->callAs($this->insider, 'PATCH', "{$at}/{$id}", ['looked_every' => 'week'])->assertOk();
        self::assertSame('2027-06-15T08', $due());

        $this->web(['rosalie.example.test/' => ['body' => '<title>Rosalie</title><p>Everything for dry and tired skin, made with care in small batches.</p>']]);
        $told = $this->unattended($this->ours, fn () => $assets->take(new Turn($this->ours, '2027-06-15T08', now()->addMinutes(5)->toDateTimeImmutable())));
        self::assertSame(['done', 1], [$told->state, $told->counts['looked_at']]);
        self::assertNull($due());
        self::assertSame('read', $this->unattended($this->ours, static fn (): ?string => StrategyAsset::query()->findOrFail($id)->look_state));
        CarbonImmutable::setTestNow('2027-06-22 09:00:00');
        self::assertNotNull($due());
    }
}
