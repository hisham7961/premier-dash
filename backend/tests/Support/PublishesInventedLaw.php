<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Legal\Discovery\Discoveries;
use App\Models\Jurisdiction;
use App\Models\LegalDiscovery;
use App\Models\LegalHostRule;
use App\Models\LegalSource;
use App\Models\User;

/** The site of a public body of an invented place, with two texts of its law and what else such a site shows. */
trait PublishesInventedLaw
{
    use InventedWeb;

    private const SITE = 'law.example.test';

    private ?User $reviewer = null;

    private ?Jurisdiction $place = null;

    /** @param  array<string, array<string, mixed>>  $also */
    private function aSite(array $also = [], string $rate = 'five'): void
    {
        $page = static fn (string $title, string $words): array => ['headers' => ['Content-Type' => 'text/html; charset=utf-8'], 'body' => '<html lang="en"><head><title>'.$title.'</title><meta property="article:published_time" content="2026-02-03"></head><body><main><h1>'.$title.'</h1>'.$words.'</main></body></html>'];
        $this->web([
            self::SITE.'/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nAllow: /\nSitemap: https://".self::SITE.'/sitemap.xml'],
            self::SITE.'/' => ['headers' => ['Content-Type' => 'text/html'], 'body' => '<html lang="en"><body><main><h1>Office of laws</h1><p>What the office publishes, for everybody to read.</p><a href="/acts/labour-law">Labour law</a> <a href="/canteen">Our canteen</a> <a href="https://shop.example.test/vat-books">Books on value added tax</a></main></body></html>'],
            self::SITE.'/sitemap.xml' => ['headers' => ['Content-Type' => 'application/xml'], 'body' => '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><url><loc>https://'.self::SITE.'/acts/value-added-tax</loc><lastmod>2026-02-03</lastmod></url></urlset>'],
            self::SITE.'/acts/value-added-tax' => $page('Value added tax act', "<p>Article 1. The rate is {$rate} parts of a hundred on every sale made in this invented place.</p><p>Article 2. This act comes into force on 1 July 2026.</p>"),
            self::SITE.'/acts/labour-law' => $page('Labour law', '<p>Article 1. Whoever works in this invented place is paid every month for the work of that month.</p>'),
            ...$also,
        ]);

        LegalHostRule::query()->firstOrCreate(['host' => self::SITE], ['standing' => LegalHostRule::OFFICIAL, 'jurisdiction_id' => $this->place()->id, 'set_by' => $this->reviewer()->id]);
    }

    /** Another site a person says is a public body's. */
    private function listed(string $host, ?Jurisdiction $of = null): void
    {
        LegalHostRule::query()->create(['host' => $host, 'standing' => LegalHostRule::OFFICIAL, 'jurisdiction_id' => ($of ?? $this->place())->id, 'set_by' => $this->reviewer()->id]);
    }

    /** @return array<string, mixed> */
    private static function aText(string $title, string $words, string $language = 'en'): array
    {
        return ['headers' => ['Content-Type' => 'text/html; charset=utf-8'], 'body' => "<html lang=\"{$language}\"><head><title>{$title}</title></head><body><main><h1>{$title}</h1>{$words}</main></body></html>"];
    }

    private function walk(): LegalDiscovery
    {
        [$walk, $problems] = app(Discoveries::class)->ask($this->place(), null, $this->reviewer());
        self::assertSame([], $problems);

        return $walk->refresh();
    }

    private function found(string $path): LegalSource
    {
        return LegalSource::query()->where('url', 'https://'.self::SITE.$path)->sole();
    }

    private function place(): Jurisdiction
    {
        return $this->place ??= Jurisdiction::query()->create(['code' => 'ZZ', 'country_code' => 'ZZ', 'level' => 'country', 'name' => 'Inventia', 'name_ar' => 'إنفنتيا']);
    }

    private function reviewer(): User
    {
        return $this->reviewer ??= $this->userWithEverything();
    }
}
