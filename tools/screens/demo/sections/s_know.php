<?php

declare(strict_types=1);

/*
 * What the center is told about the company on its first day, and what came in since: statements a person
 * wrote, some that nobody knows, brands with the right they are sold under, offers that were typed and that
 * came in a table, addresses with one that no longer answers, and four versions of the profile.
 *
 * A second company was turned on yesterday, and only its name is known. The holding has the center off.
 * All of it is invented.
 */

use Illuminate\Http\UploadedFile;

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $table = static fn (string $name, string $rows): UploadedFile => UploadedFile::fake()->createWithContent($name, $rows);
    $fact = static fn (string $section, mixed $value, array $with = []): array => $center->say($owner, 'POST', 'facts', ['section' => $section, 'value' => $value, ...$with]);
    $version = static function (string $note) use ($center, $owner): void {
        $center->say($owner, 'POST', 'profile/versions', ['seal' => $center->say($owner, 'GET', 'profile/draft')['seal'], 'note' => $note]);
    };

    $center->on(75, static function () use ($center, $owner, $fact, $version): void {
        $center->say($owner, 'PUT', '/strategy/center/switch', ['on' => true, 'reason' => 'The strategic center begins with the trading company.']);
        $center->say($owner, 'PUT', '/strategy/center/companies/'.$center->ours->id.'/switch', ['on' => true]);

        $fact('identity', ['name' => 'Cedarline', 'name_ar' => 'خط الأرز'], ['key' => 'name', 'is_public' => true]);
        $fact('identity', ['codes' => ['sells_goods', 'commission'], 'text' => 'Buys health and beauty goods from the brands it stands for and sells them to pharmacies, clinics and people at home.'], ['key' => 'model']);
        $fact('activities', ['name' => 'Wholesale of health and beauty goods', 'name_ar' => 'تجارة الجملة في منتجات الصحة والجمال'], ['is_public' => true]);
        $fact('activities', ['name' => 'Online shop for personal care', 'name_ar' => 'متجر إلكتروني للعناية الشخصية'], ['is_public' => true]);
        $fact('markets', ['country' => 'KW', 'state' => 'present'], ['is_public' => true]);
        $fact('markets', ['country' => 'BH', 'state' => 'present'], ['is_public' => true]);
        $fact('markets', ['country' => 'OM', 'state' => 'planned']);
        $fact('segments', ['name' => 'Independent pharmacies', 'name_ar' => 'الصيدليات المستقلة', 'kind' => 'business']);
        $fact('segments', ['name' => 'Families who buy for a month at a time', 'name_ar' => 'أسر تشتري حاجة الشهر دفعة واحدة', 'kind' => 'consumer']);
        $fact('channels', ['name' => 'Our own shop', 'name_ar' => 'متجرنا', 'kind' => 'own_site']);
        $fact('channels', ['name' => 'Sales visits to pharmacies', 'name_ar' => 'زيارات المندوبين للصيدليات', 'kind' => 'wholesale']);
        $fact('positioning', ['kind' => 'statement', 'text' => 'The goods a pharmacy asks for, on the shelf the next morning.'], ['language' => 'en', 'is_public' => true]);
        $fact('positioning', ['kind' => 'value_proposition', 'text' => 'ما تحتاجه الصيدلية اليوم يصلها صباح الغد، بفاتورة واحدة ومندوب واحد.'], ['language' => 'ar']);
        $center->kept['fact.level'] = (int) $fact('positioning', ['kind' => 'price_level', 'level' => 'middle'])['id'];
        $fact('goals', ['name' => 'Sell in Oman before the summer', 'name_ar' => 'البيع في عُمان قبل الصيف', 'by' => $center->day(-150), 'priority' => 1, 'measure' => 'First order from a pharmacy there']);
        $fact('goals', ['name' => 'Half of the sales of our own label come from the online shop', 'name_ar' => 'نصف مبيعات علامتنا من المتجر الإلكتروني', 'priority' => 2]);
        $fact('limits', ['kind' => 'budget', 'amount' => '60000', 'currency' => 'KWD', 'text' => 'For everything new in one year']);
        $fact('limits', ['kind' => 'risk', 'level' => 'medium', 'text' => 'No new market takes more than a quarter of the cash at hand.']);
        $fact('exclusions', ['kind' => 'activity', 'name' => 'Prescription medicine', 'name_ar' => 'الأدوية الموصوفة']);
        $fact('operations', ['kind' => 'lead_time', 'text' => 'Thirty five to fifty days from order to shelf.']);
        $center->say($owner, 'POST', 'facts', ['section' => 'operations', 'key' => 'operation:capacity', 'is_unknown' => true]);

        foreach ([
            'sahbara' => ['Sahbara', 'صحبارا', 'own_label', null], 'lumenara' => ['Lumenara Skin', 'لومينارا', 'exclusive_distributor', 'KW'],
            'orvanta' => ['Orvanta', null, 'distributor', 'KW'], 'nadimar' => [null, 'نديمار للعناية بالشعر', 'agent', 'BH'],
            'long' => ['Mirzalune Professional Hair and Scalp Laboratories of the Gulf Coast, Salon and Home Collection', 'ميرزالون', 'reseller', 'KW'],
        ] as $key => [$name, $arabic, $role, $country]) {
            $brand = (int) $center->say($owner, 'POST', 'brands', ['name' => $name ?? $arabic, 'name_ar' => $arabic, 'is_public' => $key !== 'long'])['id'];
            $center->say($owner, 'POST', "brands/{$brand}/roles", array_filter(['role' => $role, 'country' => $country, 'valid_from' => '2024-01-01', 'valid_to' => $key === 'orvanta' ? $center->day(12) : null]));
            $center->kept['brand.'.$key] = $brand;
        }

        foreach ([
            'serum' => ['Sahbara Vitamin C Serum 30 ml', 'سيروم فيتامين سي من صحبارا 30 مل', 'sahbara', 'Skin care', 'SHB-030', '6291041500213', '30 ml', '7.900'],
            'cream' => ['Sahbara Night Cream 50 ml', 'كريم الليل من صحبارا 50 مل', 'sahbara', 'Skin care', 'SHB-050', '4006381333931', '50 ml', '6.500'],
            'shampoo' => ['Nadimar Argan Shampoo 400 ml', 'شامبو الأرغان من نديمار 400 مل', 'nadimar', 'Hair care', 'NDM-400', null, '400 ml', '3.250'],
            'sunscreen' => ['Lumenara Sun Fluid SPF 50 50 ml', 'واقي الشمس لومينارا 50 مل', 'lumenara', 'Sun care', 'LUM-050', null, '50 ml', '9.750'],
            'collagen' => ['Orvanta Marine Collagen 30 sachets', 'كولاجين بحري من أورفانتا 30 كيسًا', 'orvanta', 'Food supplements', 'ORV-030', null, '30 sachets', '14.500'],
        ] as $key => [$name, $arabic, $brand, $category, $sku, $gtin, $pack, $price]) {
            $offer = (int) $center->say($owner, 'POST', 'offers', array_filter([
                'kind' => 'product', 'name' => $name, 'name_ar' => $arabic, 'strategy_brand_id' => $center->kept['brand.'.$brand], 'category' => $category, 'sku' => $sku, 'gtin' => $gtin,
                'unit' => 'piece', 'pack' => $pack, 'features' => $key === 'serum' ? ['Fifteen per cent vitamin C', 'No added scent'] : null, 'limits' => $key === 'serum' ? ['To be used within six months of opening'] : null, 'is_public' => true,
            ]))['id'];
            $center->say($owner, 'POST', "offers/{$offer}/prices", ['price' => $price, 'currency' => 'KWD', 'country' => 'KW']);
            $center->kept['offer.'.$key] = $offer;
        }

        $plan = (int) $center->say($owner, 'POST', 'offers', ['kind' => 'plan', 'name' => 'A box for the month', 'name_ar' => 'صندوق الشهر', 'period_every' => 1, 'period_unit' => 'month', 'category' => 'Subscriptions'])['id'];
        $center->say($owner, 'POST', "offers/{$plan}/prices", ['price' => '12.000', 'currency' => 'KWD', 'country' => 'KW', 'per' => 'month']);

        foreach ([
            ['kind' => 'store', 'address' => 'https://cedarline.example/', 'name' => 'Our shop', 'name_ar' => 'متجرنا', 'country' => 'KW', 'language' => 'ar', 'audience' => 'consumer', 'looked_every' => 'day', 'is_public' => true],
            ['kind' => 'website', 'address' => 'https://trade.cedarline.example/', 'name' => 'For pharmacies', 'name_ar' => 'موقع الصيدليات', 'language' => 'en', 'audience' => 'business', 'looked_every' => 'week', 'is_public' => true],
            ['kind' => 'youtube', 'address' => 'https://www.youtube.com/channel/UCinventedCedarline000000', 'name' => 'How to use it', 'name_ar' => 'طريقة الاستعمال', 'strategy_brand_id' => $center->kept['brand.sahbara'], 'looked_every' => 'day', 'is_public' => true],
            ['kind' => 'instagram', 'address' => 'https://www.instagram.com/cedarline.invented/', 'name' => 'Cedarline', 'name_ar' => 'خط الأرز', 'looked_every' => 'week', 'is_public' => true],
            ['kind' => 'marketplace', 'address' => 'https://souq-example.example/sellers/cedarline', 'name' => 'Our page at a marketplace', 'role' => 'reseller', 'country' => 'KW', 'looked_every' => 'month'],
            ['kind' => 'website', 'address' => 'https://old.cedarline.example/', 'name' => 'The site before this one', 'looked_every' => 'week'],
            ['kind' => 'alias', 'name' => 'Cedar Line', 'name_ar' => 'سيدار لاين', 'is_public' => true],
            ['kind' => 'keyword', 'name' => 'vitamin C serum', 'name_ar' => 'سيروم فيتامين سي', 'is_public' => true],
        ] as $asset) {
            $center->say($owner, 'POST', 'assets', $asset);
        }

        $version('The first one, written in one morning.');
    });

    $center->on(44, static function () use ($center, $owner, $table, $fact, $version): void {
        $rows = "Name,Arabic name,Brand,Category,SKU,Pack,Price,Currency,Country\n";
        foreach ([
            'Sahbara Hand Balm 75 ml|مرطب اليدين من صحبارا|Sahbara|Skin care|2.400', 'Sahbara Lip Balm 10 ml|مرطب الشفاه من صحبارا|Sahbara|Skin care|1.250', 'Sahbara Body Oil 200 ml|زيت الجسم من صحبارا|Sahbara|Skin care|5.750',
            'Sahbara Clay Mask 100 ml|قناع الطين من صحبارا|Sahbara|Skin care|4.900', 'Sahbara Eye Gel 15 ml|جل العينين من صحبارا|Sahbara|Skin care|6.250', 'Nadimar Hair Mask 250 ml|قناع الشعر من نديمار|نديمار للعناية بالشعر|Hair care|4.100',
            'Nadimar Scalp Tonic 100 ml|منشّط الفروة من نديمار|نديمار للعناية بالشعر|Hair care|5.300', 'Lumenara Cleansing Milk 200 ml|حليب منظّف من لومينارا|Lumenara Skin|Skin care|6.900', 'Lumenara Kids Sun Milk 100 ml|حليب الشمس للأطفال من لومينارا|Lumenara Skin|Sun care|8.250',
            'Orvanta Magnesium 60 tablets|مغنيسيوم من أورفانتا 60 قرصًا|Orvanta|Food supplements|6.000', 'Orvanta Zinc Drops 30 ml|قطرات الزنك من أورفانتا|Orvanta|Food supplements|4.750', 'Orvanta Daily Vitamins 90 tablets|فيتامينات يومية من أورفانتا|Orvanta|Food supplements|8.900',
        ] as $at => $row) {
            [$name, $arabic, $brand, $category, $price] = explode('|', $row);
            $rows .= implode(',', [$name, $arabic, $brand, $category, 'TBL-'.(100 + $at), 'piece', $price, 'KWD', 'KW'])."\n";
        }
        $taken = (int) $center->say($owner, 'POST', 'evidence-imports', ['kind' => 'offers', 'file' => $table('price-list.csv', $rows)])['id'];
        $center->say($owner, 'POST', "evidence-imports/{$taken}/take");
        $fact('goals', ['name' => 'No order waits longer than two days', 'name_ar' => 'لا ينتظر طلب أكثر من يومين', 'priority' => 3]);
        $version('With the price list of the season.');
    });

    $center->on(8, static function () use ($center, $owner, $table, $fact): void {
        // One table waits for its columns to be named, and one was put aside.
        $center->say($owner, 'POST', 'evidence-imports', ['kind' => 'assets', 'file' => $table('accounts.csv', "Seite,Art\nhttps://www.instagram.com/sahbara.invented/,instagram\nhttps://www.tiktok.com/@sahbara.invented,tiktok\n")]);
        $dropped = (int) $center->say($owner, 'POST', 'evidence-imports', ['kind' => 'statements', 'file' => $table('statements.csv', "Section,Kind,Name\nsegments,business,Beauty salons\n")])['id'];
        $center->say($owner, 'POST', "evidence-imports/{$dropped}/drop");
        // It takes the place of what was said before, and what was said before is kept.
        $fact('positioning', ['kind' => 'price_level', 'level' => 'high'], ['instead_of' => $center->kept['fact.level']]);
        // Somebody else writes what still waits for a yes.
        $center->say($center->preparer, 'POST', 'facts', ['section' => 'segments', 'value' => ['name' => 'Beauty salons with more than one chair', 'name_ar' => 'صالونات التجميل', 'kind' => 'business']]);
    });

    $center->on(1, static function () use ($center, $owner): void {
        $center->say($owner, 'PUT', '/strategy/center/companies/'.$center->new->id.'/switch', ['on' => true, 'reason' => 'The company in Dubai begins as well.']);
        $center->say($owner, 'POST', 'facts', ['section' => 'identity', 'key' => 'name', 'value' => ['name' => 'Cedarline Trading', 'name_ar' => 'خط الأرز للتجارة']], $center->new);
    });
};
