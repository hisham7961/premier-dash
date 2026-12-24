<?php

declare(strict_types=1);

namespace Tests\Feature\Strategy\Know;

use App\Domain\Access\Permissions as P;
use App\Models\StrategyOffer;
use App\Models\StrategyProfileFact;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SaysWhoWeAre;
use Tests\TestCase;

/** A row of a table is looked at beside the rows above it, and what is shown is what is taken in. */
final class RowsOfOneTableTest extends TestCase
{
    use RefreshDatabase;
    use SaysWhoWeAre;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        CarbonImmutable::setTestNow('2027-06-15 09:00:00');
        $this->openTheStrategy([P::STRATEGY_MANAGE_PROFILE, P::STRATEGY_MANAGE_ASSETS, P::STRATEGY_VIEW_FINANCE]);
    }

    /** @return list<array{0: string, 1: list<string>}> */
    private static function becomes(TestResponse $told): array
    {
        return array_map(static fn (array $row): array => [$row['state'], $row['problems']], $told->assertCreated()->json('data.rows'));
    }

    #[Test]
    public function two_offers_of_one_barcode_or_one_offer_of_two_prices_are_for_a_person(): void
    {
        $told = $this->bring('offers', implode("\n", [
            'Product,SKU,Barcode,Brand,Price,Currency,Country',
            'Night cream,NC-1,4006381333931,,12.500,KWD,',
            'Hand soap,HS-1,4006381333931,,1.250,KWD,',
            'Night cream,NC-1,4006381333931,,12.5,KWD,',
            'Night cream,NC-1,4006381333931,,13,KWD,',
            'Night cream,NC-1,4006381333931,,150,SAR,SA',
            'Balm,,,Dune Rose,2,KWD,',
            'Balm,,,Oud House,3,KWD,',
        ])."\n");
        $otherwise = ['differs', ['row_above_says_otherwise']];
        self::assertSame([['new', []], $otherwise, ['known', []], $otherwise, ['known', []], ['new', []], ['new', []]], self::becomes($told));

        $this->take($told->json('data.id'))->assertJsonPath('data.counts', ['new' => 3, 'left' => 2, 'known' => 2]);
        self::assertSame([3, ['12.5', '150', '2', '3']], $this->unattended($this->ours, static fn (): array => [
            StrategyOffer::query()->count(), StrategyProfileFact::query()->where('section', 'offers')->where('state', 'proposed')->orderBy('id')->get()->map(static fn ($one): string => $one->value['price'])->all(),
        ]));

        // By its name alone it is the one that is there, and is shown so before it is taken in.
        self::assertSame([['known', []]], self::becomes($this->bring('offers', "Product\nNight cream\n")));
    }

    #[Test]
    public function two_statements_of_one_place_are_for_a_person_and_a_country_is_taken_only_where_it_is_said_of_one(): void
    {
        $told = $this->bring('statements', implode("\n", [
            'Section,Key,Kind,Text,Country',
            'identity,country,,KW,', 'identity,country,,SA,', 'identity,country,,KW,',
            'positioning,,statement,Cheapest in town,KW', 'positioning,,statement,Cheapest in town,',
            'markets,,present,,AE', 'markets,,planned,,AE',
        ])."\n");
        $otherwise = ['differs', ['row_above_says_otherwise']];
        self::assertSame([['new', []], $otherwise, ['known', []], ['problem', ['said_of_no_country']], ['new', []], ['new', []], $otherwise], self::becomes($told));

        $this->take($told->json('data.id'))->assertJsonPath('data.counts', ['new' => 3, 'left' => 3, 'known' => 1]);
        self::assertSame([['country', 'KW', 'proposed'], ['position:statement', 'Cheapest in town', 'proposed'], ['market:AE', 'present', 'proposed']], $this->unattended($this->ours, static fn (): array => StrategyProfileFact::query()->orderBy('id')->get()
            ->map(static fn ($one): array => [$one->key, is_array($one->value) ? $one->value['text'] ?? $one->value['state'] : $one->value, $one->state])->all()));
    }

    #[Test]
    public function an_address_or_a_word_that_stands_twice_is_taken_once(): void
    {
        $told = $this->bring('assets', implode("\n", [
            'Kind,Address,Name,Country',
            'website,https://rosalie.example.test,,KW', 'website,rosalie.example.test/,,KW', 'website,https://rosalie.example.test,,SA', 'alias,,Rosalie,', 'alias,,Rosalie,',
        ])."\n");
        self::assertSame([['new', []], ['known', []], ['differs', ['row_above_says_otherwise']], ['new', []], ['known', []]], self::becomes($told));
        $this->take($told->json('data.id'))->assertJsonPath('data.counts', ['new' => 2, 'left' => 1, 'known' => 2]);
        self::assertSame([['known', []]], self::becomes($this->bring('assets', "Kind,Name\nalias,Rosalie\n")));
    }
}
