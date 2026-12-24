<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Presence\PresenceAtWork;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Standing;
use App\Models\LegalEntity;
use App\Models\StrategyPresencePlace;
use App\Models\StrategyProfileVersion;
use Illuminate\Testing\TestResponse;

/** A company with a shop, a video channel and an account behind a login, all of them invented. */
trait PresenceWorld
{
    use StandsBehindAProfile;
    use StrategyWorld;

    private const SHOP = 'https://rosalie.example.test/';

    private const FILMS = 'https://www.youtube.com/channel/UCinvented0000000000000';

    /**
     * @param  array<string, list<Statement>>  $with  sections in place of the ones that stand here
     */
    private function present(LegalEntity $company, array $with = []): Knowledge
    {
        return $this->unattended($company, function () use ($company, $with): Knowledge {
            StrategyProfileVersion::make($company, $this->standBehind($company, [
                Section::ACTIVITIES => [$this->states('activities.care', 'Personal care')],
                Section::BRANDS => [$this->states('brand:1', ['id' => 1, 'name' => 'Rosalie', 'name_ar' => 'روزالي', 'role' => 'own_label'], isPublic: true)],
                Section::OFFERS => [
                    $this->states('offer:1', ['name' => 'Rose shampoo 250 ml', 'name_ar' => 'شامبو الورد 250 مل', 'kind' => 'product', 'brand_id' => 1, 'gtin' => '6291041500213', 'features' => ['no added colour'],
                        'published' => [['price' => '2.500', 'currency' => 'KWD', 'country' => 'KW', 'on' => '2027-05-01']]]),
                    $this->states('offer:2', ['name' => 'Lily soap 100 g', 'name_ar' => 'صابون الزنبق 100 غ', 'kind' => 'product', 'brand_id' => 1, 'gtin' => '4006381333931',
                        'published' => [['price' => '1.250', 'currency' => 'KWD', 'country' => 'KW', 'on' => '2027-05-01']]]),
                ],
                Section::MARKETS => [$this->states('markets.kw', ['country' => 'KW', 'state' => 'current'], market: 'KW')],
                Section::ASSETS => [
                    $this->states('assets.shop', ['id' => 1, 'kind' => 'website', 'address' => self::SHOP, 'name' => 'Our shop', 'name_ar' => 'متجرنا', 'brand_id' => 1, 'country' => 'KW', 'language' => 'en']),
                    $this->states('assets.films', ['id' => 2, 'kind' => 'youtube', 'address' => self::FILMS, 'name' => 'Our films', 'brand_id' => 1]),
                    $this->states('assets.pictures', ['id' => 3, 'kind' => 'instagram', 'address' => 'https://www.instagram.com/rosalie.invented/', 'name' => 'Our pictures', 'brand_id' => 1]),
                ],
                ...$with,
            ], $this->owner), $this->owner);

            return app(CompanyKnowledge::class)->of($company);
        });
    }

    private function states(string $key, mixed $value, ?string $market = null, bool $isPublic = false): Statement
    {
        return new Statement($key, $value, Standing::OWNER_STATED, market: $market, isPublic: $isPublic);
    }

    /** One round over everything of a company, as the night does it. @return array<string, mixed> */
    private function lookAround(?LegalEntity $company = null): array
    {
        return $this->unattended($company ??= $this->ours, function () use ($company): array {
            $who = app(CompanyKnowledge::class)->of($company);
            $told = app(PresenceAtWork::class)->read($who, now()->addMinutes(5)->toDateTimeImmutable());
            app(PresenceAtWork::class)->think($who);

            return $told;
        });
    }

    private function placeOf(string $kind, ?LegalEntity $company = null): StrategyPresencePlace
    {
        return $this->unattended($company ?? $this->ours, static fn (): StrategyPresencePlace => StrategyPresencePlace::query()->where('kind', $kind)->whereNull('strategy_party_id')->sole());
    }

    /** @param  array<string, mixed>  $with */
    private function say(string $how, string $where = '', array $with = [], ?LegalEntity $company = null): TestResponse
    {
        return $this->actingAs($this->insider)->json($how, '/api/v1/strategy/companies/'.($company ?? $this->ours)->id.'/presence'.($where === '' ? '' : '/'.$where), $with);
    }

    /** @param  array<string, string>  $links  address => words */
    private function page(string $title, array $links = [], string $words = 'Rosalie makes soap and shampoo for every day of the week.', string $head = ''): string
    {
        $all = implode('', array_map(static fn (string $to, string $said): string => '<a href="'.$to.'">'.$said.'</a>', array_keys($links), $links));

        return '<!doctype html><html lang="en"><head><title>'.$title.'</title><meta name="description" content="What Rosalie makes"><meta name="viewport" content="width=device-width">'.$head.'</head><body><main><h1>'.$title.'</h1><p>'.$words.'</p>'.$all.'</main></body></html>';
    }

    /** @param  array<string, mixed>  $data  of the article, as a search engine reads it */
    private function article(string $name, string $gtin, string $price, array $data = [], string $words = 'A soap for every day. No added colour. <button>Add to cart</button>', string $currency = 'KWD'): string
    {
        $data = ['@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'gtin13' => $gtin, 'offers' => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => $currency, 'availability' => 'https://schema.org/InStock'], ...$data];

        return $this->page($name, ['/' => 'Home', '/cart' => 'Cart', '/checkout' => 'Checkout'], $words, '<script type="application/ld+json">'.json_encode($data).'</script>');
    }

    /** @return array<string, array{body: string}> a shop in which nothing is wrong but what a test puts there */
    private function shop(array $with = []): array
    {
        $rules = ['/policies/returns' => 'Returns', '/policies/shipping' => 'Shipping', '/policies/privacy' => 'Privacy policy', '/policies/terms' => 'Terms of sale', '/contact' => 'Contact us'];
        $host = 'rosalie.example.test';

        return [
            $host.'/' => ['body' => $this->page('Rosalie', ['/products/rose' => 'Rose shampoo', '/products/lily' => 'Lily soap', '/cart' => 'Cart', '/checkout' => 'Checkout', '/account/login' => 'Sign in', ...$rules], head: '<link rel="alternate" hreflang="ar" href="https://rosalie.example.test/ar">')],
            $host.'/products/rose' => ['body' => $this->article('Rose shampoo 250 ml', '6291041500213', '2.500')],
            $host.'/products/lily' => ['body' => $this->article('Lily soap 100 g', '4006381333931', '1.250')],
            ...array_combine(array_map(static fn (string $one): string => $host.$one, array_keys($rules)), array_map(fn (string $one): array => ['body' => $this->page($one, ['/' => 'Home'])], array_values($rules))),
            ...$with,
        ];
    }

    /** @param  array<string, array{0: string, 1: string, 2: int|null}>  $films  by their number: title, day, how often seen */
    private function films(array $films): string
    {
        $all = '';

        foreach ($films as $id => [$title, $day, $views]) {
            $seen = $views === null ? '' : '<media:community><media:statistics views="'.$views.'"/></media:community>';
            $all .= "<entry><id>yt:video:{$id}</id><yt:videoId>{$id}</yt:videoId><title>{$title}</title><link rel=\"alternate\" href=\"https://www.youtube.com/watch?v={$id}\"/><published>{$day}T09:00:00+00:00</published><updated>{$day}T09:00:00+00:00</updated><media:group><media:title>{$title}</media:title>{$seen}</media:group></entry>";
        }

        return '<?xml version="1.0" encoding="UTF-8"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom"><title>Our films</title>'.$all.'</feed>';
    }
}
