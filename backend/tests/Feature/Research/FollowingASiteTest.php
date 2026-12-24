<?php

declare(strict_types=1);

namespace Tests\Feature\Research;

use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\LinkRule;
use App\Domain\Research\PageRead;
use App\Domain\Research\SiteReader;
use App\Domain\Research\Why;
use Illuminate\Foundation\Testing\RefreshDatabase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\InventedWeb;
use Tests\TestCase;

/** Reading on inside a site: what its own lists name first, only where it was told to, and with an end. */
final class FollowingASiteTest extends TestCase
{
    use InventedWeb;
    use RefreshDatabase;

    #[Test]
    public function the_site_map_comes_first_with_its_newest_page_and_nothing_else_is_opened(): void
    {
        $this->web([
            'shop.example.test/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nDisallow: /item/3\nSitemap: https://shop.example.test/map.xml\n"],
            'shop.example.test/map.xml' => ['headers' => ['Content-Type' => 'application/xml'], 'body' => self::map(['/item/1' => '2026-01-01', '/item/2' => '2026-09-01', '/item/3' => '2026-09-02', '/about' => '2026-10-01'])],
            'shop.example.test/' => ['body' => self::page('Home', ['/item/4', '/cart', 'https://elsewhere.example.test/item/9', '/item/2?utm_source=home'])],
            'shop.example.test/item/1' => ['body' => self::page('One')],
            'shop.example.test/item/2' => ['body' => self::page('Two')],
            'shop.example.test/item/4' => ['body' => self::page('Four')],
        ]);

        $read = $this->follow('https://shop.example.test/', ['^/item/']);

        self::assertSame([['/item/3', PageRead::REFUSED], ['/item/2', PageRead::READ], ['/item/1', PageRead::READ], ['/item/4', PageRead::READ]],
            array_map(static fn (PageRead $one): array => [(string) parse_url((string) $one->page?->address, PHP_URL_PATH), $one->state], $read));
        self::assertSame(Why::ROBOTS, $read[0]->reason);
        self::assertSame([], array_filter($this->asked(), static fn (string $one): bool => preg_match('~/item/3|/cart|/about|elsewhere~', $one) === 1));
    }

    #[Test]
    public function a_site_that_makes_new_links_for_ever_comes_to_an_end(): void
    {
        $pages = ['trap.example.test/' => ['body' => self::page('Start', ['/d/1'])]];

        for ($day = 1; $day <= 30; $day++) {
            $pages['trap.example.test/d/'.$day] = ['body' => self::page('Day '.$day, ['/d/'.($day + 1), '/d/'.max(1, $day - 1), '/'])];
        }

        $this->web($pages);

        self::assertCount(4, $this->follow('https://trap.example.test/', ['^/d/'], depth: 4));
        self::assertCount(6, $this->follow('https://trap.example.test/', ['^/d/'], depth: 50, most: 6));

        // The allowance ends it as well, and says that it did.
        $read = $this->follow('https://trap.example.test/', ['^/d/'], depth: 50, most: 50, pages: 3);
        self::assertSame(PageRead::OVER_BUDGET, end($read)->state);
        self::assertCount(4, $read);
    }

    #[Test]
    public function a_page_with_two_addresses_is_read_once_and_a_list_leads_to_its_lists(): void
    {
        $this->web([
            'shop.example.test/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nDisallow:\nSitemap: https://shop.example.test/all.xml\n"],
            'shop.example.test/all.xml' => ['headers' => ['Content-Type' => 'application/xml'], 'body' => '<?xml version="1.0"?><sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://shop.example.test/all.xml</loc></sitemap><sitemap><loc>https://shop.example.test/items.xml</loc></sitemap></sitemapindex>'],
            'shop.example.test/items.xml' => ['headers' => ['Content-Type' => 'application/xml'], 'body' => self::map(['/lamp?colour=red' => '2026-09-01', '/lamp' => '2026-08-01'])],
            'shop.example.test/' => ['body' => self::page('Home')],
            'shop.example.test/lamp?colour=red' => ['body' => self::page('Lamp', [], '<link rel="canonical" href="/lamp">')],
            'shop.example.test/lamp' => ['body' => self::page('Lamp')],
        ]);

        self::assertCount(1, $this->follow('https://shop.example.test/', ['^/lamp']));
        self::assertCount(1, array_filter($this->asked(), static fn (string $one): bool => str_ends_with($one, '/all.xml')));
    }

    #[Test]
    public function a_site_that_sends_the_reader_away_is_left_alone_at_once(): void
    {
        $this->web([
            'shop.example.test/' => ['body' => self::page('Home', ['/item/1', '/item/2', '/item/3'])],
            'shop.example.test/item/1' => ['status' => 429, 'headers' => ['Retry-After' => '600'], 'body' => 'Slow down'],
        ]);

        self::assertSame([[PageRead::FAILED, Why::TOO_OFTEN]], array_map(static fn (PageRead $one): array => [$one->state, $one->reason], $this->follow('https://shop.example.test/', ['^/item/'])));
    }

    #[Test]
    public function a_rule_without_a_pattern_follows_nothing_and_a_broken_one_is_refused(): void
    {
        $this->web(['shop.example.test/' => ['body' => self::page('Home', ['/item/1'])]]);
        self::assertSame([], $this->follow('https://shop.example.test/', []));

        $this->expectException(InvalidArgumentException::class);
        $this->follow('https://shop.example.test/', ['(']);
    }

    /**
     * @param  list<string>  $patterns
     * @return list<PageRead>
     */
    private function follow(string $home, array $patterns, int $depth = 1, int $most = 20, int $pages = 40): array
    {
        $from = $this->readPage($home)->version;
        self::assertNotNull($from);

        return app(SiteReader::class)->follow($from, new LinkRule($patterns, 'comparison', $depth, $most, 0), BoundedAllowance::forPages($pages));
    }

    /** @param  list<string>  $links */
    private static function page(string $title, array $links = [], string $head = ''): string
    {
        return '<html><head><title>'.$title.'</title>'.$head.'</head><body><p>'.$title.' is a page with a few words on it, so that there is something to read.</p>'
            .implode('', array_map(static fn (string $to): string => '<a href="'.$to.'">On to '.$to.'</a>', $links)).'</body></html>';
    }

    /** @param  array<string, string>  $pages  path => day */
    private static function map(array $pages): string
    {
        return '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.implode('', array_map(
            static fn (string $path, string $day): string => '<url><loc>https://shop.example.test'.$path.'</loc><lastmod>'.$day.'</lastmod></url>', array_keys($pages), $pages,
        )).'</urlset>';
    }
}
