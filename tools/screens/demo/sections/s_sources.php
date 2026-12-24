<?php

declare(strict_types=1);

/*
 * The public pages the center reads and the rules it reads them by: our own shop with a fault or two in it,
 * the shops of others, one site that is paused, one nobody may open, one that answers with an error, a list
 * that is subscribed to and one that was turned off. Every site is invented and answered on this machine.
 */

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $page = static function (string $title, string $words, array $links = [], string $head = '', string $language = 'en'): array {
        $all = implode('', array_map(static fn (string $to, string $said): string => '<a href="'.$to.'">'.$said.'</a> ', array_keys($links), $links));

        return ['body' => '<!doctype html><html lang="'.$language.'"><head><title>'.$title.'</title><meta property="og:site_name" content="'.$title.'"><meta name="viewport" content="width=device-width">'.$head.'</head><body><main><h1>'.$title.'</h1><p>'.$words.'</p>'.$all.'</main></body></html>'];
    };
    $goods = static fn (string $name, string $price, array $more = []): string => '<script type="application/ld+json">'.json_encode([
        '@context' => 'https://schema.org', '@type' => 'Product', 'name' => $name, 'offers' => ['@type' => 'Offer', 'price' => $price, 'priceCurrency' => 'KWD', 'availability' => 'https://schema.org/InStock'], ...$more,
    ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES).'</script>';
    $film = static fn (string $id, string $title, string $day, int $seen): string => "<entry><id>yt:video:{$id}</id><yt:videoId>{$id}</yt:videoId><title>{$title}</title><link rel=\"alternate\" href=\"https://www.youtube.com/watch?v={$id}\"/><published>{$day}T09:00:00+00:00</published><updated>{$day}T09:00:00+00:00</updated><media:group><media:community><media:statistics views=\"{$seen}\"/></media:community></media:group></entry>";
    $films = static fn (string ...$all): array => ['headers' => ['Content-Type' => 'text/xml; charset=utf-8'], 'body' => '<?xml version="1.0" encoding="UTF-8"?><feed xmlns:yt="http://www.youtube.com/xml/schemas/2015" xmlns:media="http://search.yahoo.com/mrss/" xmlns="http://www.w3.org/2005/Atom"><title>How to use it</title>'.implode('', $all).'</feed>'];
    $rules = ['/policies/returns' => 'Returns', '/policies/shipping' => 'Shipping', '/policies/privacy' => 'Privacy policy', '/contact' => 'Contact us'];

    // Our own: no terms of sale, one article dearer than on record, one page that is gone.
    $ours = [
        'cedarline.example/' => $page('Cedarline', 'Skin care, hair care and food supplements, delivered the next morning in Kuwait.', [
            '/products/serum' => 'Vitamin C serum', '/products/night-cream' => 'Night cream', '/products/shampoo' => 'Argan shampoo', '/products/summer-set' => 'The summer set', '/cart' => 'Cart', '/checkout' => 'Checkout', ...$rules,
        ]),
        'cedarline.example/products/serum' => $page('Sahbara Vitamin C Serum 30 ml', 'A serum for the morning. No added scent. <button>Add to cart</button>', ['/' => 'Home', '/cart' => 'Cart'], $goods('Sahbara Vitamin C Serum 30 ml', '7.900', ['gtin13' => '6291041500213', 'aggregateRating' => ['@type' => 'AggregateRating', 'ratingValue' => '4.4', 'reviewCount' => 61]])),
        'cedarline.example/products/night-cream' => $page('Sahbara Night Cream 50 ml', 'A cream for the night. <button>Add to cart</button>', ['/' => 'Home', '/cart' => 'Cart'], $goods('Sahbara Night Cream 50 ml', '7.250', ['gtin13' => '4006381333931'])),
        'cedarline.example/products/shampoo' => $page('Nadimar Argan Shampoo 400 ml', 'A shampoo with argan oil. <button>Add to cart</button>', ['/' => 'Home', '/cart' => 'Cart'], $goods('Nadimar Argan Shampoo 400 ml', '3.250')),
        'trade.cedarline.example/' => $page('Cedarline for pharmacies', 'One invoice, one delivery, one person to call.', ['/contact' => 'Contact us']),
        'trade.cedarline.example/contact' => $page('Contact us', 'Write to us and a person answers.'),
        'old.cedarline.example/' => ['status' => 500, 'body' => ''],
        'www.youtube.com/feeds/videos.xml?channel_id=UCinventedCedarline000000' => $films($film('invented001', 'How to use a serum', $center->day(80), 1_240)),
        'souq-example.example/sellers/cedarline' => $page('Cedarline at the Example Souq', 'A seller with forty articles.'),
    ];

    foreach ($rules as $path => $title) {
        $ours['cedarline.example'.$path] = $page($title, 'Within fourteen days, in the wrapping it came in.', ['/' => 'Home']);
    }

    $center->site([
        ...$ours,
        'tirazel.example/' => $page('Tirazel Care', 'Skin care and hair care in Kuwait and Bahrain. Serum, night cream, shampoo.', ['/serum' => 'Serum', '/cream' => 'Cream']),
        'tirazel.example/serum' => $page('Tirazel Bright Serum 30 ml', 'A serum with vitamin C for every morning. In stock.', [], $goods('Tirazel Bright Serum 30 ml', '6.900', ['brand' => ['@type' => 'Brand', 'name' => 'Tirazel']])),
        'tirazel.example/cream' => $page('Tirazel Night Cream 50 ml', 'A night cream for dry skin.', [], $goods('Tirazel Night Cream 50 ml', '5.900')),
        'halvenda.example/' => $page('Halvenda Stores', 'Beauty and personal care, eleven shops in Kuwait. Skin care, hair care, food supplements.', ['/shops' => 'Our shops'], $goods('Sahbara Vitamin C Serum 30 ml', '8.400')),
        'qandeela.example/' => $page('قنديلة للعناية', 'مستحضرات العناية بالبشرة والشعر في الكويت. سيروم وكريم وشامبو.', [], $goods('سيروم قنديلة المضيء 30 مل', '5.500'), 'ar'),
        'ovantra.example/' => $page('Ovantra Health', 'Wholesale of food supplements and skin care for pharmacies in the Gulf.', []),
        'supplies-nazimora.example/' => $page('Nazimora Packaging', 'Bottles, jars and boxes for cosmetics. Supplier to brands in Kuwait and Oman.', []),
        'news-example.example/oman-pharmacies' => $page('Pharmacies in Oman ask for more skin care (example)', 'Pharmacies in Oman ordered more skin care this year than last, an invented survey says.', [], '<meta property="article:published_time" content="'.$center->day(20).'">'),
        'closed-example.example/' => ['status' => 403, 'body' => ''],
        'feeds-example.example/news.xml' => ['headers' => ['Content-Type' => 'application/rss+xml; charset=utf-8'], 'body' => '<?xml version="1.0"?><rss version="2.0"><channel><title>Trade news (example)</title><item><title>Pharmacies in Oman ask for more skin care</title><link>https://news-example.example/oman-pharmacies</link><pubDate>'.date('r', strtotime($center->day(20))).'</pubDate></item></channel></rss>'],
    ]);
    $center->searchFinds('مورد', ['https://supplies-nazimora.example/']);
    $center->searchFinds('supplier', ['https://supplies-nazimora.example/', 'https://ovantra.example/']);
    $center->searchFinds('Oman', ['https://news-example.example/oman-pharmacies', 'https://ovantra.example/']);
    $center->searchFinds('عُمان', ['https://news-example.example/oman-pharmacies']);
    $center->searchFinds('', ['https://halvenda.example/', 'https://tirazel.example/', 'https://qandeela.example/', 'https://closed-example.example/', 'https://ovantra.example/']);

    $center->on(75, static function () use ($center, $owner): void {
        $id = [];

        foreach ([
            ['host' => 'halvenda.example', 'kind' => 'company_site', 'publisher' => 'Halvenda Stores'],
            ['host' => 'news-example.example', 'kind' => 'news', 'publisher' => 'Example Trade News', 'licence' => 'Quoted in short, with the source named', 'excerpt_length' => 200, 'keep_days' => 180, 'seconds_between' => 5],
            ['host' => 'statistics-example.example', 'kind' => 'official_statistics', 'publisher' => 'Example Bureau of Numbers', 'with_subdomains' => true],
            ['host' => 'rumours-example.example', 'kind' => 'reviews', 'publisher' => 'صحيفة الأمثلة'],
        ] as $site) {
            $id[$site['host']] = $center->say($owner, 'POST', '/strategy/center/sources/sites', $site + ['standing' => 'open'])['id'];
        }
        $center->say($owner, 'PUT', "/strategy/center/sources/sites/{$id['statistics-example.example']}/standing", ['standing' => 'paused', 'because' => 'being_looked_at']);
        $center->say($owner, 'PUT', "/strategy/center/sources/sites/{$id['rumours-example.example']}/standing", ['standing' => 'excluded', 'because' => 'not_trustworthy']);
        $center->say($owner, 'POST', '/strategy/center/sources/lists', ['kind' => 'feed', 'name' => 'Trade news (example)', 'address' => 'https://feeds-example.example/news.xml', 'language' => 'en', 'country' => 'KW', 'finds' => 'news']);
        $off = (int) $center->say($owner, 'POST', '/strategy/center/sources/lists', ['kind' => 'feed', 'name' => 'أخبار الأسواق (مثال)', 'address' => 'https://feeds-example.example/markets.xml', 'language' => 'ar', 'finds' => 'news'])['id'];
        $center->say($owner, 'PUT', "/strategy/center/sources/lists/{$off}", ['is_on' => false]);
    });

    // The prices of others move, a page of theirs goes, and our films are watched.
    $center->on(30, static function () use ($center, $page, $goods, $film, $films): void {
        $center->site([
            'tirazel.example/serum' => $page('Tirazel Bright Serum 30 ml', 'A serum with vitamin C for every morning. In stock. Free delivery this month.', [], $goods('Tirazel Bright Serum 30 ml', '5.750', ['brand' => ['@type' => 'Brand', 'name' => 'Tirazel']])),
            'www.youtube.com/feeds/videos.xml?channel_id=UCinventedCedarline000000' => $films($film('invented001', 'How to use a serum', $center->day(80), 3_950), $film('invented002', 'العناية بالشعر في الصيف', $center->day(33), 820)),
        ]);
    });
    $center->on(3, static function () use ($center, $page, $goods, $film, $films): void {
        $center->site([
            'tirazel.example/serum' => $page('Tirazel Bright Serum 30 ml', 'A serum with vitamin C for every morning. Out of stock.', [], $goods('Tirazel Bright Serum 30 ml', '4.900', ['offers' => ['@type' => 'Offer', 'price' => '4.900', 'priceCurrency' => 'KWD', 'availability' => 'https://schema.org/OutOfStock']])),
            'cedarline.example/products/night-cream' => ['status' => 404, 'body' => ''],
            'www.youtube.com/feeds/videos.xml?channel_id=UCinventedCedarline000000' => $films($film('invented001', 'How to use a serum', $center->day(80), 5_310), $film('invented002', 'العناية بالشعر في الصيف', $center->day(33), 2_460), $film('invented003', 'Three habits for dry skin', $center->day(4), 390)),
        ]);
    });

    // What is looked for and followed: a budget that holds, one that waits and one that was refused; runs that
    // ended, one that was stopped; finds with a decision of each kind; three lists, one of them at rest.
    $center->on(73, static function () use ($center, $owner, $world): void {
        $wish = ['module' => null, 'currency' => 'USD', 'month_money' => '40', 'paid_sources' => ['search_service', 'capture'], 'limits' => [], 'when_used_up' => 'free', 'because' => 'To look at the market beside us.'];
        $center->say($owner, 'POST', 'budgets/now', $wish);
        $refused = $center->say($center->preparer, 'POST', 'budgets', [...$wish, 'module' => 'markets', 'month_money' => '900', 'because' => 'Reports about every country.']);
        $center->say($world->second(), 'POST', "budgets/{$refused['id']}/refuse", ['digest' => $refused['approval']['digest'], 'note' => 'One country is enough.']);

        $research = static fn (string $kind, array $with = []): array => $center->say($owner, 'POST', 'research/runs', ['kind' => $kind, 'languages' => ['en'], ...$with]);
        $research('competitor');
        $research('supplier');
        $research('market', ['words' => ['skin care pharmacies Oman']]);
        $list = static fn (string $name, array $with = []): int => (int) $center->say($owner, 'POST', 'watchlists', ['name' => $name, 'about' => 'company', 'priority' => 'normal', 'tells_from' => 'notable', 'threshold' => '5', 'countries' => ['KW'], 'languages' => ['ar', 'en'], 'left_out' => [], 'follows_suggestions' => false, ...$with])['id'];
        $follow = static fn (int $list, array $what): int => (int) $center->say($owner, 'POST', "watchlists/{$list}/items", $what)['id'];
        $shops = $list('Shops beside us', ['priority' => 'high', 'tells_from' => 'minor', 'pages_a_month' => 400]);
        $words = $list('ما يُقال عن العناية بالبشرة في عُمان', ['countries' => ['OM'], 'languages' => ['ar']]);
        $rests = $list('The maker of the bottles', ['priority' => 'low', 'tells_from' => 'major']);
        $follow($shops, ['kind' => 'price', 'name' => 'The serum of Tirazel', 'address' => 'https://tirazel.example/serum', 'priority' => 'high', 'asked_hours' => 24]);
        $follow($shops, ['kind' => 'site', 'name' => 'Halvenda Stores, everything new on the first page and in the list of their shops', 'address' => 'https://halvenda.example/']);
        $follow($shops, ['kind' => 'site', 'name' => 'A page that is closed to us', 'address' => 'https://closed-example.example/']);
        $follow($words, ['kind' => 'word', 'name' => 'واقي الشمس في عُمان', 'words' => 'واقي الشمس عُمان', 'country' => 'OM', 'language' => 'ar']);
        $asleep = $follow($words, ['kind' => 'word', 'name' => 'Skin care fairs', 'words' => 'skin care fair Oman', 'country' => 'OM', 'language' => 'en']);
        $follow($rests, ['kind' => 'supplier', 'name' => 'Nazimora Packaging', 'address' => 'https://supplies-nazimora.example/']);
        $center->kept['watched.asleep'] = $asleep;
        $center->kept['list.rests'] = $rests;
        $center->say($owner, 'POST', 'exclusions', ['kind' => 'domain', 'name' => 'rumours-example.example', 'because' => 'It names no source.']);
        $center->say($owner, 'POST', 'exclusions', ['kind' => 'word', 'name' => 'whitening', 'because' => 'We sell nothing of the kind.']);
        $center->say($owner, 'POST', '/strategy/center/research/ceilings', ['name' => 'Everything that is paid for', 'reaches_all' => true, 'companies' => [], 'month_usd' => '60.00', 'is_on' => true]);
    });

    $center->on(44, static function () use ($center, $owner): void {
        $finds = $center->say($owner, 'GET', 'finds?decision=suggested');
        foreach ([['confirm', []], ['exclude', ['because' => 'They sell ours, and we know them well.']], ['reject', ['because' => 'A newspaper and no shop.']]] as $at => [$act, $body]) {
            isset($finds[$at]) && $center->say($owner, 'POST', "finds/{$finds[$at]['id']}/{$act}", $body);
        }
        $center->say($owner, 'POST', "watched/{$center->kept['watched.asleep']}/state", ['state' => 'snoozed', 'until' => $center->day(-30)]);
        $center->say($owner, 'POST', "watchlists/{$center->kept['list.rests']}/state", ['state' => 'paused', 'because' => 'Nothing moves there in winter.']);
    });

    $center->on(5, static function () use ($center, $owner): void {
        $center->say($owner, 'POST', 'research/runs', ['kind' => 'partner', 'languages' => ['ar', 'en']]);
        $center->say($center->preparer, 'POST', 'budgets', ['module' => 'presence', 'currency' => 'USD', 'month_money' => '15', 'paid_sources' => ['search_service'], 'limits' => [], 'when_used_up' => 'ask', 'because' => 'To see where our name stands.']);
    });
};
