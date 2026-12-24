<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Domain\Research\Extraction\Prices;
use App\Domain\Research\Observation;
use App\Domain\Research\Observations;
use App\Domain\Research\PageRead;
use App\Models\ResearchPageVersion;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\TestCase;

/** What is read out of a page, what is left where it is not sure, and how a fact keeps where it is from. */
final class ReadingFactsTest extends TestCase
{
    use InventedWeb, RefreshDatabase;

    /** @return array<string, array{mixed, mixed, ?string}> price, currency, what is read */
    public static function writtenPrices(): array
    {
        return [
            'as a program writes it' => ['1299.90', 'AED', '1299.90 AED'],
            'as a number' => [12.5, 'KWD', '12.5 KWD'],
            'three decimals where the money has three' => ['12.500', 'KWD', '12.5 KWD'],
            'a point that could be either' => ['1.299', 'EUR', null],
            'thousands and decimals' => ['1,299.00', 'USD', '1299 USD'],
            'the other way round' => ['1.299,00', 'EUR', '1299 EUR'],
            'in Arabic digits' => ['١٢٫٥٠٠', 'KWD', '12.5 KWD'],
            'with thousands in Arabic digits' => ['١٬٢٥٠٫٧٥', 'SAR', '1250.75 SAR'],
            'a currency by its sign' => ['12.5', 'د.ك', '12.5 KWD'],
            'a sign of several currencies' => ['12.5', '$', null],
            'no currency' => ['12.5', null, null],
            'no such currency' => ['12.5', 'ZZQ', null],
            'nought of a product' => ['0.00', 'KWD', null],
            'less than nothing' => ['-5', 'KWD', null],
            'less than nothing, as a number' => [-5, 'KWD', null],
            'more than there is' => [1e25, 'KWD', null],
            'as much as a number can say' => [INF, 'KWD', null],
            'words' => ['on request', 'KWD', null],
            'a span' => ['10 - 20', 'KWD', null],
        ];
    }

    #[Test]
    #[DataProvider('writtenPrices')]
    public function a_price_is_read_where_it_reads_in_one_way_only(mixed $price, mixed $currency, ?string $expected): void
    {
        $read = Prices::of($price, $currency);

        self::assertSame($expected, $read === null ? null : $read['number'].' '.$read['currency']);
    }

    #[Test]
    public function a_product_is_read_with_its_offer_its_rating_and_the_words_each_was_read_from(): void
    {
        $facts = $this->on('<html lang="ar-KW"><script type="application/ld+json">{"@context":"https://schema.org","@graph":[
            {"@type":"Brand","@id":"#b","name":"Nour"},
            {"@type":["Product"],"name":"مصباح <b>مكتب</b>","brand":{"@id":"#b"},"sku":"L-1","gtin13":"4006381333931","gtin8":"12345678","description":"The best lamp in the world",
             "aggregateRating":{"@type":"AggregateRating","ratingValue":"4.6","reviewCount":"1,204","bestRating":5},
             "review":{"@type":"Review","author":{"@type":"Person","name":"Somebody Private"},"reviewBody":"Nice"},
             "offers":{"@type":"Offer","price":"12.500","priceCurrency":"KWD","availability":"https://schema.org/OutOfStock","priceValidUntil":"2027-01-31","areaServed":"KW",
                "priceSpecification":[{"@type":"UnitPriceSpecification","priceType":"https://schema.org/ListPrice","price":"15","priceCurrency":"KWD"},{"@type":"UnitPriceSpecification","price":"9","priceCurrency":"KWD","validForMemberTier":{"@type":"MemberProgramTier"}}]}},
            {"@type":"BreadcrumbList","itemListElement":[{"@type":"ListItem","position":2,"name":"Lamps"},{"@type":"ListItem","position":1,"name":"Home"}]}
            ]}</script><main><h1>مصباح مكتب</h1><p>12.500 د.ك</p></main></html>');

        $of = static fn (string $attribute): array => array_values(array_filter($facts, static fn (Observation $one): bool => $one->kind === $attribute));
        $price = $of('price');

        self::assertCount(1, $price, 'the price of a member is not the price');
        self::assertSame(['مصباح مكتب', '12.5', 'KWD', 'KW', '2027-01-31', 'ar-KW', 'json_ld', []], [$price[0]->about, $price[0]->value, $price[0]->currency, $price[0]->place, $price[0]->validUntil, $price[0]->language, $price[0]->method, $price[0]->doubts]);
        self::assertSame('مصباح مكتب: 12.500 KWD', $price[0]->excerpt);
        self::assertNotNull($price[0]->id);
        self::assertSame(['15', 'out_of_stock', 'Nour', 'L-1', 'Home / Lamps'], [$of('list_price')[0]->value, $of('availability')[0]->said, $of('brand')[0]->said, $of('sku')[0]->said, $of('path')[0]->said]);
        self::assertSame(['4006381333931'], array_column($of('gtin'), 'said'), 'the last digit of the other does not fit');
        self::assertSame(['4.6', 'of 5', 'opinion'], [$of('rating')[0]->value, $of('rating')[0]->unit, $of('rating')[0]->nature]);
        self::assertSame(['1204', 'measurement'], [$of('reviews')[0]->value, $of('reviews')[0]->nature]);
        self::assertSame(1, count(array_unique(array_column(array_filter($facts, static fn (Observation $one): bool => $one->thing === 'product'), 'item'))));
        self::assertStringNotContainsString('Somebody Private', json_encode($facts, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'nobody is kept by name');
    }

    #[Test]
    public function a_missing_price_is_missing_and_a_free_application_costs_nought(): void
    {
        $facts = $this->on('<script type="application/ld+json">[{"@type":"Product","name":"Lamp","offers":{"@type":"Offer","price":"","priceCurrency":"KWD"}},{"@type":"Product","name":"Desk","offers":{"@type":"Offer","price":"40"}},
            {"@type":"MobileApplication","name":"Light","operatingSystem":"ANDROID","offers":{"@type":"Offer","price":"0","priceCurrency":"USD"},"aggregateRating":{"@type":"AggregateRating","ratingValue":"0","ratingCount":"0"}}]</script><main>Lamps and desks for every room of the house, and a light for the telephone as well.</main>');

        $numbers = array_filter($facts, static fn (Observation $one): bool => $one->currency !== null || $one->kind === 'rating');
        self::assertSame([['app', 'Light', 'price', '0', 'USD']], array_values(array_map(static fn (Observation $one): array => [$one->thing, $one->about, $one->kind, $one->value, $one->currency], $numbers)));
    }

    #[Test]
    public function microdata_and_open_graph_are_read_like_the_rest(): void
    {
        $facts = $this->on('<meta property="og:type" content="product"><meta property="og:title" content="Desk"><meta property="product:price:amount" content="1,250.00"><meta property="product:price:currency" content="SAR">
            <main><div itemscope itemtype="https://schema.org/Product"><h1 itemprop="name">Desk</h1><div itemprop="offers" itemscope itemtype="https://schema.org/Offer"><meta itemprop="priceCurrency" content="SAR"><span itemprop="price" content="1250">1,250 SAR</span>
            <link itemprop="availability" href="https://schema.org/InStock"><span itemprop="seller" itemscope itemtype="https://schema.org/Organization"><b itemprop="name">Workshop</b></span></div></div></main>');

        $price = array_values(array_filter($facts, static fn (Observation $one): bool => $one->kind === 'price'));
        self::assertSame([['microdata', '1250', 'SAR', []], ['open_graph', '1250', 'SAR', []]], array_map(static fn (Observation $one): array => [$one->method, $one->value, $one->currency, $one->doubts], $price));
        self::assertSame(['in_stock', 'Workshop'], [$this->said($facts, 'availability'), $this->said($facts, 'seller')]);
    }

    #[Test]
    public function a_table_gives_its_amounts_with_the_words_of_row_and_column(): void
    {
        $facts = $this->on('<main><table><tr><th>الباقة</th><th>السعر الشهري (د.ك)</th><th>المستخدمون</th></tr><tr><td>الأساسية</td><td>٤٫٥٠٠</td><td>3</td></tr><tr><td>الأعمال</td><td>19.750</td><td>25</td></tr><tr><td>الكبرى</td><td>اتصل بنا</td><td>200</td></tr></table>
            <table><tr><td>Delivery</td><td>AED 1,500</td></tr></table></main>');

        self::assertSame([['الأساسية', 'price', '4.5', 'KWD', 'الأساسية | السعر الشهري (د.ك): ٤٫٥٠٠'], ['الأعمال', 'price', '19.75', 'KWD', 'الأعمال | السعر الشهري (د.ك): 19.750'], ['Delivery', 'amount', '1500', 'AED', 'Delivery | AED 1,500']],
            array_map(static fn (Observation $one): array => [$one->about, $one->kind, $one->value, $one->currency, $one->excerpt], array_values(array_filter($facts, static fn (Observation $one): bool => $one->method === 'table'))));
    }

    #[Test]
    public function days_languages_and_the_page_in_other_countries_are_read_as_the_page_gives_them(): void
    {
        $this->web(['news.example.test/a' => ['body' => '<html lang="en-ae"><title>News</title><link rel="alternate" hreflang="ar-KW" href="/kw/a"><link rel="alternate" hreflang="x-default" href="/a"><link rel="canonical" href="/a">
            <script type="application/ld+json">{"@type":"NewsArticle","headline":"A lamp is shown","datePublished":"2026-11-03T23:30:00+04:00","dateModified":"03/04/2026","publisher":{"@type":"Organization","name":"News"},"author":{"@type":"Person","name":"Somebody Private"}}</script>
            <main>'.str_repeat('A new lamp was shown. ', 10).'</main></html>']]);

        $read = $this->readPage('https://news.example.test/a');
        $also = array_values(array_filter(app(Observations::class)->of($read->version), static fn (Observation $one): bool => $one->kind === 'also_in'));

        self::assertSame(['2026-11-03', null], [$read->version?->published_on?->toDateString(), $read->version?->modified_on], 'a day that is two days is none');
        self::assertSame(['en-AE', 'AE', 'https://news.example.test/a'], [$read->page?->language, $read->page?->market, $read->page?->canonical_address]);
        self::assertSame([['ar-KW', 'KW', 'https://news.example.test/kw/a']], array_map(static fn (Observation $one): array => [$one->language, $one->place, $one->said], $also));
        self::assertTrue($read->version->observed_at->isToday(), 'the day it was seen is another than the day it was published');
    }

    #[Test]
    public function a_feed_and_a_site_map_give_what_is_new_and_where_it_is(): void
    {
        $this->web([
            'shop.example.test/feed' => ['headers' => ['Content-Type' => 'text/html'], 'body' => '<?xml version="1.0" encoding="UTF-8"?><rss version="2.0"><channel><title>Shop</title><language>ar-kw</language><item><title>مصباح جديد</title><link>https://shop.example.test/lamp</link><pubDate>Tue, 03 Nov 2026 08:00:00 +0300</pubDate></item></channel></rss>'],
            'films.example.test/feed' => ['headers' => ['Content-Type' => 'application/atom+xml'], 'body' => '<feed xmlns="http://www.w3.org/2005/Atom" xmlns:yt="http://films.example.test/yt" xmlns:media="http://films.example.test/media"><title>Films</title><entry><yt:videoId>x1</yt:videoId><title>A lamp</title><link rel="alternate" href="/watch?v=x1"/><published>2026-10-01T00:00:00+00:00</published><updated>2026-10-05T00:00:00+00:00</updated><media:group><media:community><media:statistics views="1204"/></media:community></media:group></entry></feed>'],
            'shop.example.test/sitemap.xml' => ['headers' => ['Content-Type' => 'application/xml'], 'body' => (string) gzencode('<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://shop.example.test/lamp</loc><lastmod>2026-11-01</lastmod></url><url><loc>https://other.example.test/x</loc></url></urlset>')],
        ]);

        $feed = $this->readPage('https://shop.example.test/feed');
        self::assertSame(['feed', 'ar-KW', [['to' => 'https://shop.example.test/lamp', 'text' => 'مصباح جديد', 'rel' => 'entry', 'on' => '2026-11-03']]], [$feed->version?->kind, $feed->version->language, $feed->version->links]);

        $films = app(Observations::class)->of($this->readPage('https://films.example.test/feed')->version);
        self::assertSame([['video', 'title', 'A lamp', '2026-10-01'], ['video', 'published', '2026-10-01', '2026-10-01'], ['video', 'address', 'https://films.example.test/watch?v=x1', '2026-10-01'], ['video', 'views', '1204', '2026-10-01']],
            array_map(static fn (Observation $one): array => [$one->thing, $one->kind, $one->value, $one->publishedOn], $films));

        $map = $this->readPage('https://shop.example.test/sitemap.xml');
        self::assertSame(['site_map', [['to' => 'https://shop.example.test/lamp', 'text' => null, 'rel' => 'page', 'on' => '2026-11-01']]], [$map->version?->kind, $map->version->links], 'a site map speaks for its own site');
    }

    #[Test]
    public function a_page_in_an_older_way_of_writing_arabic_is_read_in_its_letters(): void
    {
        $page = '<html><head><meta charset="windows-1256"><title>مصباح</title></head><body><p>'.str_repeat('مصباح للمكتب من النحاس. ', 5).'</p></body></html>';
        $this->web(['shop.example.test/lamp' => ['headers' => ['Content-Type' => 'text/html'], 'body' => (string) iconv('UTF-8', 'windows-1256', $page)]]);

        $read = $this->readPage('https://shop.example.test/lamp');

        self::assertSame([PageRead::READ, 'مصباح'], [$read->state, $read->version?->title]);
        self::assertStringContainsString('من النحاس', (string) $read->version->wording);
    }

    #[Test]
    public function a_price_that_only_machines_are_told_makes_a_new_version_and_a_great_leap_is_doubted(): void
    {
        $page = static fn (string $price): array => ['shop.example.test/lamp' => ['body' => '<script type="application/ld+json">{"@type":"Product","name":"Lamp","offers":{"@type":"Offer","price":"'.$price.'","priceCurrency":"KWD"}}</script><main>'.str_repeat('A lamp for the desk. ', 10).'</main>']];
        $doubts = [];

        foreach (['12.5', '14', '140'] as $price) {
            $this->web($page($price));
            $read = $this->readPage('https://shop.example.test/lamp');
            self::assertSame(PageRead::READ, $read->state);
            $doubts[] = array_values(array_filter(app(Observations::class)->of($read->version), static fn (Observation $one): bool => $one->kind === 'price'))[0]->doubts;
        }

        self::assertSame([[], [], [Observation::FAR_FROM_BEFORE]], $doubts);
        self::assertSame(3, ResearchPageVersion::query()->count());
    }

    /** @return iterable<string, array{string, list<string>}> an offer, and the prices of one that stand in it */
    public static function offersAndTheirPrices(): iterable
    {
        $price = static fn (string $more): string => '{"@type":"Offer","priceSpecification":{"@type":"UnitPriceSpecification","price":"10.00","priceCurrency":"AED"'.$more.'}}';
        yield 'a part paid each month' => [$price(',"priceComponentType":"https://schema.org/Installment","billingDuration":24,"billingIncrement":1,"unitCode":"MON"'), []];
        yield 'what is paid first' => [$price(',"priceComponentType":"https://schema.org/Downpayment"'), []];
        yield 'by the month' => [$price(',"billingDuration":"P1M"'), []];
        yield 'by the kilo' => [$price(',"unitCode":"KGM"'), []];
        yield 'by the metre, in words' => [$price(',"unitText":"metre"'), []];
        yield 'for each hundred grams' => [$price(',"referenceQuantity":{"@type":"QuantitativeValue","value":1,"unitCode":"HGM"}'), []];
        yield 'from ten on' => [$price(',"eligibleQuantity":{"@type":"QuantitativeValue","minValue":10}'), []];
        yield 'to borrow it' => ['{"@type":"Offer","businessFunction":"http://purl.org/goodrelations/v1#LeaseOut","price":"10.00","priceCurrency":"AED"}', []];
        yield 'for members' => ['{"@type":"Offer","validForMemberTier":{"@type":"MemberProgramTier"},"price":"10.00","priceCurrency":"AED"}', []];
        yield 'for one' => [$price(''), ['10.00']];
        yield 'for one piece' => [$price(',"unitCode":"C62"'), ['10.00']];
        yield 'from one on' => [$price(',"eligibleQuantity":{"@type":"QuantitativeValue","minValue":1}'), ['10.00']];
        yield 'to buy it' => ['{"@type":"Offer","businessFunction":"http://purl.org/goodrelations/v1#Sell","price":"10.00","priceCurrency":"AED"}', ['10.00']];
    }

    /** @param  list<string>  $prices */
    #[Test]
    #[DataProvider('offersAndTheirPrices')]
    public function only_what_one_whole_thing_costs_is_its_price(string $offer, array $prices): void
    {
        $this->web(['shop.example.test/phone' => ['body' => '<script type="application/ld+json">{"@type":"Product","name":"Phone","offers":'.$offer.'}</script><main>'.str_repeat('A telephone for the desk. ', 10).'</main>']]);

        self::assertSame($prices, $this->readPage('https://shop.example.test/phone')->version?->observations()->whereIn('attribute', ['price', 'list_price', 'low_price'])->pluck('number')
            ->map(static fn (mixed $one): string => number_format((float) $one, 2, '.', ''))->all());
    }

    #[Test]
    public function the_day_an_entry_was_edited_is_not_the_day_it_was_published(): void
    {
        $this->web(['shop.example.test/feed' => ['headers' => ['Content-Type' => 'application/atom+xml'], 'body' => '<feed xmlns="http://www.w3.org/2005/Atom"><title>Notices</title><entry><title>Rule on lamps</title><updated>2026-12-20T08:00:00Z</updated><link href="https://shop.example.test/a"/></entry></feed>']]);

        $version = $this->readPage('https://shop.example.test/feed')->version;
        self::assertNotNull($version);

        self::assertSame([['title', 'Rule on lamps', null], ['modified', '2026-12-20', null], ['address', 'https://shop.example.test/a', null]],
            array_map(static fn (Observation $one): array => [$one->kind, $one->value, $one->publishedOn], app(Observations::class)->of($version)));
        self::assertSame([null, '2026-12-20', '2026-12-20'], [$version->published_on, $version->modified_on?->toDateString(), $version->links[0]['on']], 'it still says which entry is the newest');
    }

    /** @return list<Observation> */
    private function on(string $html): array
    {
        $this->web(['shop.example.test/page' => ['body' => $html]]);
        $version = $this->readPage('https://shop.example.test/page')->version;
        self::assertNotNull($version);
        self::assertSame([], $version->signs);

        return app(Observations::class)->of($version);
    }

    /** @param  list<Observation>  $facts */
    private function said(array $facts, string $attribute): ?string
    {
        return array_values(array_filter($facts, static fn (Observation $one): bool => $one->kind === $attribute))[0]->said ?? null;
    }
}
