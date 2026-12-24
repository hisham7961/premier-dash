<?php

declare(strict_types=1);
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Jurisdiction;
/*
 * Law that is looked for: the public bodies that may be read, one that may not, a walk through one of them,
 * and what it found: observed, taken up by a person, set aside. Every page and every rule is an example and
 * the body belongs to nobody. Beside it the research a company pays for, in shadow.
 */

use App\Models\LegalRule;
use App\Models\LegalSource;

require_once __DIR__.'/../StrategicCenter.php';

return static function (LegalDemoWorld $world): void {
    $center = StrategicCenter::in($world);
    $owner = $world->owner;
    $law = static fn (string $title, string $words, string $lang = 'en'): string => '<html lang="'.$lang.'"><head><title>'.$title.'</title><meta property="article:published_time" content="'.$center->day(200).'"></head><body><main><h1>'.$title.'</h1>'.implode('', array_map(static fn (string $one): string => '<p>'.$one.'</p>', explode('|', $words))).'<p>'.str_repeat('This is an example text of a body that does not exist. ', 6).'</p></main></body></html>';
    $center->site([
        'gazette-kw.example/robots.txt' => ['body' => "User-agent: *\nAllow: /\nSitemap: https://gazette-kw.example/sitemap.xml\n", 'headers' => ['Content-Type' => 'text/plain']],
        'gazette-kw.example/sitemap.xml' => ['body' => '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.implode('', array_map(static fn (string $path): string => '<url><loc>https://gazette-kw.example'.$path.'</loc></url>', ['/law/value-added-tax', '/law/value-added-tax-ar', '/law/import-duties', '/law/labels'])).'</urlset>', 'headers' => ['Content-Type' => 'application/xml']],
        'gazette-kw.example/' => ['body' => $law('Gazette (example)', 'Laws in force. <a href="/law/value-added-tax">Value added tax</a> <a href="/law/import-duties">Value added tax on imports</a> <a href="/law/labels">Value added tax in the price on a label</a> <a href="/law/value-added-tax-ar">ضريبة القيمة المضافة</a>'), 'headers' => ['Content-Type' => 'text/html; charset=utf-8']],
        'gazette-kw.example/law/value-added-tax' => ['body' => $law('Value added tax law (example)', 'Article 1. A value added tax of five per cent is owed on what is sold in the country (example).|Article 2. A company registers when it sells for more than one hundred thousand dinars in a year (example).|This law takes effect on 1 January 2027 (example).'), 'headers' => ['Content-Type' => 'text/html; charset=utf-8']],
        'gazette-kw.example/law/value-added-tax-ar' => ['body' => $law('قانون ضريبة القيمة المضافة (مثال)', 'المادة الأولى: تُستحق ضريبة قيمة مضافة بنسبة خمسة بالمئة على ما يُباع في البلاد (مثال).|يُعمل بهذا القانون من 1 يناير 2027 (مثال).', 'ar'), 'headers' => ['Content-Type' => 'text/html; charset=utf-8']],
        'gazette-kw.example/law/import-duties' => ['body' => $law('Value added tax on imports and customs duties (example)', 'Customs duties of five per cent and value added tax are owed on goods that are brought in (example).'), 'headers' => ['Content-Type' => 'text/html; charset=utf-8']],
        'gazette-kw.example/law/labels' => ['body' => $law('Value added tax in the price on a label (example)', 'A label names the maker, the day and the batch, in Arabic (example). Value added tax is part of the price that is shown (example).'), 'headers' => ['Content-Type' => 'text/html; charset=utf-8']],
    ]);

    // Two rules of Oman that two people approved, so that something can be planned there. Of the other places nobody has read the law.
    $center->on(57, static function () use ($world): void {
        (function (): void {
            $oman = $this->place('OM', 'country', 'OM', 'Oman', 'عُمان');
            foreach ([
                ['products.registered', 'Food supplements are registered before they are sold (example)', 'تُسجَّل المكملات الغذائية قبل بيعها (مثال)', RuleOutcome::APPLICABILITY, []],
                ['goods.importer', 'Whoever brings goods in holds an importer\'s card (example)', 'يحمل المستورد بطاقة استيراد (مثال)', RuleOutcome::APPLICABILITY, []],
            ] as $at => [$key, $title, $titleAr, $kind, $outcome]) {
                $made = $this->approvedRule($oman, $kind, $outcome, key: $key, packCode: 'OM.licensing', topic: 'licensing', publish: $at === 1);
                LegalRule::query()->whereKey($made->legal_rule_id)->update(['title' => $title, 'title_ar' => $titleAr]);
            }
        })->call($world);
    });

    $center->on(5, static function () use ($center, $owner): void {
        $kuwait = (int) Jurisdiction::query()->where('country_code', 'KW')->where('level', 'country')->value('id');
        $center->say($owner, 'PUT', '/legal/law-research', ['is_unattended' => true, 'limits' => ['pages_a_day' => 60]]);
        $center->say($owner, 'POST', '/legal/law-research/sites', ['host' => 'gazette-kw.example', 'standing' => 'official', 'jurisdiction_id' => $kuwait, 'with_subdomains' => false, 'start_address' => 'https://gazette-kw.example/', 'note' => 'The gazette (example).']);
        $center->say($owner, 'POST', '/legal/law-research/sites', ['host' => 'law-rumours.example', 'standing' => 'refused', 'note' => 'Retells laws without saying where they stand.']);
        $center->say($owner, 'POST', "/legal/jurisdictions/{$kuwait}/discoveries", ['topic' => 'value_added_tax']);
        $seen = $center->say($owner, 'GET', '/legal/observed-sources?per_page=50');
        isset($seen[2]) && $center->say($owner, 'POST', "/legal/observed-sources/{$seen[1]['id']}/take-up", ['name' => 'Law on what is brought in (example)', 'name_ar' => 'قانون ما يُستورد (مثال)', 'kind' => $seen[1]['kind']['code'] ?? 'law', 'trust_tier' => LegalSource::AUTHORITATIVE_TIERS[0], 'original_language' => 'en']);
        isset($seen[2]) && $center->say($owner, 'POST', "/legal/observed-sources/{$seen[2]['id']}/set-aside", ['why' => 'It is about food and we sell none of it.']);
    });
};
