<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions as P;
use App\Domain\Money\Money;
use App\Domain\Strategy\Parties\JoinedParties;
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Parties\PartyBook;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Rivals\ItemDraft;
use App\Domain\Strategy\Rivals\PriceDraft;
use App\Domain\Strategy\Rivals\RivalBook;
use App\Domain\Strategy\Rivals\RivalNews;
use App\Domain\Strategy\Rivals\RivalReading;
use App\Jobs\Strategy\FollowJoinedParty;
use App\Jobs\Strategy\LookAtRivals;
use App\Models\LegalEntity;
use App\Models\StrategyMention;
use App\Models\StrategyOpportunity;
use App\Models\StrategyParty;
use App\Models\StrategyPresencePlace;
use App\Models\StrategyRivalPage;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;

/** For a test of two competitors that turn out to be one: what each of them has, how they are joined, and what is counted before and after. Beside {@see RivalsWorld}. */
trait TwoThatBecomeOne
{
    private const ROSE = ['name' => 'Rose shampoo 250 ml', 'identifiers' => ['gtin' => '6291041500213']];

    private function openTwoShops(): void
    {
        $this->travelTo('2027-06-20 08:00:00');
        // Their engines work again when they are told to, and not between two lines of a test.
        Queue::fake([FollowJoinedParty::class, LookAtRivals::class]);
        $this->openTheStrategy([P::STRATEGY_MANAGE_WATCHLISTS, P::STRATEGY_EVALUATE_SOURCES, P::STRATEGY_PREPARE]);
        $this->weSell($this->ours, ['offer.shampoo' => ['name' => 'Rose shampoo 250 ml', 'category' => 'Shampoo', 'gtin' => '6291041500213'], 'offer.soap' => ['name' => 'Olive soap 100 g', 'category' => 'Soap']]);
    }

    /** @return array{int, int, int, int} two shops that sell one article, written down by hand, with prices of June 2027 */
    private function twoShops(?LegalEntity $company = null): array
    {
        [$quay, $twin] = [$this->named('Quay Goods', company: $company), $this->named('Quay Goods Online', company: $company)];
        [$ofQuay, $ofTwin] = [$this->shows($quay, '2027-06-01', self::ROSE, $company), $this->shows($twin, '2027-06-03', self::ROSE, $company)];

        foreach ([[$quay, $ofQuay, '2027-06-01', '2.000'], [$quay, $ofQuay, '2027-06-05', '1.800'], [$twin, $ofTwin, '2027-06-03', '2.100'], [$twin, $ofTwin, '2027-06-05', '1.800'], [$twin, $ofTwin, '2027-06-07', '1.900']] as $price) {
            $this->asks(...[...$price, [], $company]);
        }

        return [$quay, $twin, $ofQuay, $ofTwin];
    }

    /** What the other pieces keep of a party. @return array{int, int, int} a place, a mention, an opportunity */
    private function more(int $party): array
    {
        return $this->unattended($this->ours, function () use ($party): array {
            $its = ['legal_entity_id' => $this->ours->id];
            $at = static fn (string $address): array => ['address' => $address, 'address_digest' => hash('sha256', $address), 'host' => (string) parse_url($address, PHP_URL_HOST)];

            return [
                (int) StrategyPresencePlace::query()->create($its + $at('https://quay-online.example.test/') + ['strategy_party_id' => $party, 'kind' => 'site', 'name' => 'Quay Goods Online'])->id,
                (int) StrategyMention::query()->create($its + $at('https://press.example.test/roses') + ['strategy_party_id' => $party, 'kind' => 'article', 'nature' => 'fact', 'strength' => 'weak', 'first_seen_on' => '2027-06-10', 'last_seen_on' => '2027-06-10', 'found_by' => 'search'])->id,
                (int) StrategyOpportunity::query()->create($its + [
                    'key' => hash('sha256', 'an idea'), 'type' => 'supplier', 'scope' => 'supplier', 'titled' => ['en' => 'Buy from them', 'ar' => 'الشراء منهم'], 'party_id' => $party,
                    'found_on' => '2027-06-10', 'last_seen_on' => '2027-06-10', 'confidence' => ['level' => 'unknown', 'because' => []],
                ])->id,
            ];
        });
    }

    /** One page read on one day, as the reader takes it down. @return array{int, int} the article and the page */
    private function reads(int $party, string $day, string $address, string $price): array
    {
        return $this->unattended($this->ours, function () use ($party, $day, $address, $price): array {
            $who = app(CompanyKnowledge::class)->of($this->ours);
            $its = StrategyParty::query()->findOrFail($party);
            $page = app(RivalBook::class)->follow($who, $its, $address, 'catalogue', StrategyRivalPage::SITE);
            $page->update(['tried_at' => $day.' 06:00:00', 'read_at' => $day.' 06:00:00', 'state' => 'read']);
            $recorder = app(RivalReading::class)->recorder($who, $its, $day, true, $page);
            $item = $recorder->item(new ItemDraft('product', 'Rose shampoo 250 ml', identifiers: ['gtin' => '6291041500213']));
            $recorder->price($item, new PriceDraft('list', Money::of($price, 'KWD')));
            $recorder->finish();

            return [(int) $item->id, (int) $page->id];
        });
    }

    private function decides(string $offer, int $item, string $verdict): void
    {
        $this->say('PUT', 'rival-matches', ['offer' => $offer, 'item' => $item, 'verdict' => $verdict, 'because' => 'Another formula'])->assertOk();
    }

    private function merge(int $goes, int $stays): void
    {
        $this->unattended($this->ours, fn () => app(PartyBook::class)->merge(StrategyParty::query()->findOrFail($stays), StrategyParty::query()->findOrFail($goes), $this->owner, 'One firm'));
        Queue::assertPushed(FollowJoinedParty::class, static fn (FollowJoinedParty $job): bool => $job->went === $goes);
    }

    private function follow(int $went): int
    {
        return $this->unattended($this->ours, fn (): int => app(JoinedParties::class)->follow(app(CompanyKnowledge::class)->of($this->ours), $went));
    }

    private function join(int $goes, int $stays): void
    {
        $this->merge($goes, $stays);
        app()->call([new FollowJoinedParty((int) $this->ours->id, $goes), 'handle']);
    }

    /**
     * @return array<string, mixed> of every table of the center, how many rows it has or all that stands in them
     */
    private function everything(bool $withContent = false): array
    {
        $tables = array_filter(Schema::getTableListing(schemaQualified: false), static fn (string $one): bool => str_starts_with($one, 'strategy_') || $one === 'notifications' || $one === 'inbox_notifications');
        sort($tables);

        return array_combine($tables, array_map(static fn (string $one): mixed => $withContent ? DB::table($one)->orderByRaw("({$one}::text)")->get()->toJson() : DB::table($one)->count(), $tables));
    }

    /** @param  array<string, int>  $before */
    private function nothingWasLostOrTold(array $before): void
    {
        $after = $this->everything();
        // What a price both had rested on stands behind the one there is as well.
        $this->assertGreaterThanOrEqual($before['strategy_evidence_links'], $after['strategy_evidence_links']);
        unset($before['strategy_evidence_links'], $after['strategy_evidence_links']);
        $this->assertSame($before, $after);
        // What was not told before is told as what it is, under the one there is, and no new thing is among it.
        $this->unattended($this->ours, fn (): int => app(RivalNews::class)->tell(app(CompanyKnowledge::class)->of($this->ours)));
        $this->assertSame($before['strategy_rival_changes'], DB::table('strategy_rival_changes')->count());
    }

    /** @return list<mixed> the columns under which something of the center still stands on a party, those left out that went into another row */
    private function standingOn(int $party, bool $asRows = false): array
    {
        $left = [];

        foreach (app()->tagged(KeepsRowsOfAParty::class) as $part) {
            foreach ($part::answersFor() as $column) {
                [$table, $name] = explode('.', $column);
                $rows = DB::table($table)->where($name, $party)->when(Schema::hasColumn($table, 'joined_into_id'), static fn ($some) => $some->whereNull('joined_into_id'))->orderBy('id')->get();
                $rows->isEmpty() || $left[] = $asRows ? $rows->toJson() : $column;
            }
        }

        return $left;
    }
}
