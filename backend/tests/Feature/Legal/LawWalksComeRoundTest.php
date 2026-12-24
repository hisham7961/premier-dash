<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Discovery\CompanyLawResearch;
use App\Domain\Legal\Discovery\Discoveries;
use App\Domain\Legal\Discovery\LawAllowances;
use App\Domain\Legal\Discovery\LawLimits;
use App\Domain\Research\Allowance;
use App\Models\AuditLog;
use App\Models\Jurisdiction;
use App\Models\LegalDiscovery;
use App\Models\LegalSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PublishesInventedLaw;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * A walk through the sites of public bodies says how far it came, and the next one goes on from there.
 *
 * The web, the place and every text in it are invented.
 */
final class LawWalksComeRoundTest extends TestCase
{
    use PublishesInventedLaw;
    use RecordsALegalEntity;
    use RefreshDatabase;

    // ── What a walk says of itself ────────────────────────────────────────────────────

    #[Test]
    public function a_walk_that_could_read_no_site_says_so_and_is_made_again_the_next_day(): void
    {
        $this->aSite([self::SITE.'/' => ['status' => 500, 'body' => 'x']]);
        $walk = $this->walk();

        self::assertSame([LegalDiscovery::STOPPED, Discoveries::NO_SITE_READ], [$walk->state, $walk->why]);
        $this->actingAs($this->reviewer())->getJson("/api/v1/legal/jurisdictions/{$this->place()->id}/discoveries")->assertOk()
            ->assertJsonPath('data.0.why.code', 'no_site_read')->assertJsonPath('data.0.sites_known', 1)->assertJsonPath('data.0.sites_not_read', 1);

        self::assertSame([], app(Discoveries::class)->due(), 'not twice in a day');
        $this->travel(25)->hours();
        self::assertCount(1, app(Discoveries::class)->due());
    }

    #[Test]
    public function a_walk_whose_limit_was_used_up_before_it_began_says_so_and_does_not_count_as_one(): void
    {
        $this->aSite();
        LawLimits::set(true, ['pages_a_day' => 1], (int) $this->reviewer()->id);
        app(LawAllowances::class)->ofNobody()->take(Allowance::PAGES, 1);
        $walk = $this->walk();

        self::assertSame([LegalDiscovery::STOPPED, 'limit_reached'], [$walk->state, $walk->why]);
        $this->travel(2)->days();
        self::assertCount(1, app(Discoveries::class)->due());
    }

    /** The front page alone names one of the two. What the site lists itself was never seen. */
    #[Test]
    public function a_limit_that_keeps_the_lists_of_a_site_from_being_read_is_told(): void
    {
        $this->aSite([self::SITE.'/' => self::aText('Office of laws', '<p>What the office publishes, for everybody to read.</p>')]);
        LawLimits::set(true, ['pages_a_day' => 1], (int) $this->reviewer()->id);
        $walk = $this->walk();

        self::assertSame([LegalDiscovery::STOPPED, 'limit_reached', 0], [$walk->state, $walk->why, $walk->finds()->count()]);
    }

    #[Test]
    public function a_finished_walk_says_how_many_of_the_sites_were_not_read(): void
    {
        $this->aSite(['tax.example.test/' => ['status' => 500, 'body' => 'x']]);
        $this->listed('tax.example.test');
        $walk = $this->walk();

        self::assertSame([LegalDiscovery::DONE, null], [$walk->state, $walk->why]);
        $this->actingAs($this->reviewer())->getJson("/api/v1/legal/jurisdictions/{$this->place()->id}/discoveries")->assertOk()
            ->assertJsonPath('data.0.sites_known', 2)->assertJsonPath('data.0.sites_not_read', 1)->assertJsonPath('data.0.observed', 2);
    }

    #[Test]
    public function a_site_map_that_cannot_be_read_while_the_front_page_can_is_told_and_does_not_look_like_everything_was_listed(): void
    {
        $shown = fn (LegalDiscovery $walk): array => $this->actingAs($this->reviewer())->getJson("/api/v1/legal/jurisdictions/{$this->place()->id}/discoveries/{$walk->id}")->assertOk()->json('data');
        $this->aSite([
            self::SITE.'/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nAllow: /\nSitemap: https://".self::SITE.'/sitemap.xml'],
            self::SITE.'/sitemap.xml' => ['status' => 404, 'body' => ''],
        ]);
        $broken = $shown($this->walk());
        self::assertSame([LegalDiscovery::DONE, 0, 1, null, false], [$broken['state']['code'], $broken['sites_not_read'], $broken['lists_not_read'], $broken['sites'][0]['not_read'], $broken['sites'][0]['is_listed_whole']]);

        // Read again, whole this time.
        $this->travel(2)->days();
        $this->aSite();
        $whole = $shown($this->walk());
        self::assertSame([0, true], [$whole['lists_not_read'], $whole['sites'][0]['is_listed_whole']]);

        // A walk from before says nothing of it.
        LegalDiscovery::query()->latest('id')->firstOrFail()->forceFill(['sites' => [['host' => self::SITE, 'known_by' => $whole['sites'][0]['known_by']['code'], 'state' => 'read', 'pages' => 1]]])->save();
        self::assertSame([0, null], [$shown(LegalDiscovery::query()->latest('id')->firstOrFail())['lists_not_read'], $shown(LegalDiscovery::query()->latest('id')->firstOrFail())['sites'][0]['is_listed_whole']]);
    }

    #[Test]
    public function a_site_map_that_names_more_than_is_kept_or_stands_on_another_host_is_told_as_not_read_whole(): void
    {
        config(['premier.research.max_links' => 5]);
        $xml = static fn (array $urls, string $kind = 'url'): array => ['headers' => ['Content-Type' => 'application/xml'], 'body' => '<?xml version="1.0"?><'.$kind.'set xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .implode('', array_map(static fn (string $one): string => "<{$kind}><loc>https://{$one}</loc></{$kind}>", $urls)).'</'.$kind.'set>'];
        $robots = static fn (string $map): array => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nAllow: /\nSitemap: {$map}"];
        $front = self::aText('Office of laws', '<p>What the office publishes, for everybody to read.</p>');
        $news = array_map(static fn (int $n): string => self::SITE."/news/{$n}", range(1, 5));
        $its = 'https://'.self::SITE;
        $told = [];

        foreach ([
            'six where five are kept' => ["{$its}/map.xml", $xml([...$news, self::SITE.'/acts/labour-law'])],
            'five where five are kept, one of them twice' => ["{$its}/map.xml", $xml([...$news, $news[0]])],
            'written without its host' => ['/map.xml', $xml($news)],
            'on the www address' => ['https://www.'.self::SITE.'/map.xml', $xml($news)],
            'leads to the www address' => ["{$its}/map.xml", $xml([$news[0], 'www.'.self::SITE.'/acts/labour-law'])],
            'names a page of somebody else' => ["{$its}/map.xml", $xml([$news[0], 'elsewhere.example.org/a'])],
        ] as $how => [$map, $file]) {
            $this->travel(2)->days();
            $this->aSite([self::SITE.'/' => $front, self::SITE.'/robots.txt' => $robots($map), self::SITE.'/map.xml' => $file]);
            $walk = $this->walk();
            $told[$how] = [$walk->sites[0]['pages'], $walk->sites[0]['is_listed_whole']];
        }

        self::assertSame([
            'six where five are kept' => [5, false], 'five where five are kept, one of them twice' => [5, true], 'written without its host' => [5, true],
            'on the www address' => [0, false], 'leads to the www address' => [1, false], 'names a page of somebody else' => [1, true],
        ], $told);
    }

    #[Test]
    public function a_feed_that_names_more_than_is_kept_is_told_as_not_read_whole(): void
    {
        $feed = static fn (int $most): array => ['headers' => ['Content-Type' => 'application/rss+xml'], 'body' => '<?xml version="1.0"?><rss version="2.0"><channel><title>News</title>'
            .implode('', array_map(static fn (int $n): string => "<item><title>Notice {$n}</title><link>https://".self::SITE."/news/{$n}</link></item>", range(1, $most))).'</channel></rss>'];
        $told = [];

        foreach ([200, 201] as $most) {
            $this->travel(2)->days();
            $this->aSite([
                self::SITE.'/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nAllow: /\nSitemap: https://".self::SITE.'/news.xml'],
                self::SITE.'/news.xml' => $feed($most),
            ]);
            $told[$most] = $this->walk()->sites[0]['is_listed_whole'];
        }

        self::assertSame([200 => true, 201 => false], $told);
    }

    /** The officer goes on to a search that is paid for only where the free way was gone to its end. */
    #[Test]
    public function a_subject_counts_as_walked_once_every_site_was_read_for_it_or_was_tried_three_times(): void
    {
        $this->aSite([self::SITE.'/' => ['status' => 500, 'body' => 'x']]);
        $wanted = [['place' => $this->place(), 'subject' => 'employment']];
        $told = fn (): array => array_map(static fn (array|int $one): int => is_array($one) ? count($one) : $one, app(Discoveries::class)->notWalked($wanted));
        $seen = [$told()];

        foreach (range(1, 3) as $time) {
            app(Discoveries::class)->ask($this->place(), 'employment', $this->reviewer());
            $seen[] = $told();
            $this->travel(2)->days();
            $seen[] = $told();
        }

        $new = ['new' => 1, 'rest' => 0, 'under_way' => 0, 'later' => 0];
        $later = ['new' => 0, 'rest' => 0, 'under_way' => 0, 'later' => 1];
        $rest = ['new' => 0, 'rest' => 1, 'under_way' => 0, 'later' => 0];
        self::assertSame([$new, $later, $new, $later, $new, $rest, $rest], $seen);
    }

    // ── What comes next ───────────────────────────────────────────────────────────────

    #[Test]
    public function pages_that_could_not_be_kept_give_way_to_those_nobody_tried_yet(): void
    {
        $listed = '';
        $dead = [];

        foreach (range(1, 12) as $one) {
            $listed .= '<url><loc>https://'.self::SITE."/acts/value-added-tax-{$one}</loc><lastmod>2026-03-01</lastmod></url>";
            $dead[self::SITE."/acts/value-added-tax-{$one}"] = ['status' => 404, 'body' => ''];
        }

        $listed .= '<url><loc>https://'.self::SITE.'/acts/value-added-tax</loc><lastmod>2026-02-03</lastmod></url>';
        $this->aSite([
            ...$dead,
            self::SITE.'/' => self::aText('Office of laws', '<p>What the office publishes, for everybody to read.</p>'),
            self::SITE.'/sitemap.xml' => ['headers' => ['Content-Type' => 'application/xml'], 'body' => '<?xml version="1.0"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'.$listed.'</urlset>'],
        ]);

        $first = $this->walk();
        self::assertSame([12, 1], [$first->finds()->where('state', 'refused')->count(), $first->left_over]);

        // At once again: the twelve are left alone for some days, and the thirteenth has its turn.
        $second = $this->walk();
        self::assertSame(['https://'.self::SITE.'/acts/value-added-tax'], $second->finds()->pluck('address')->all());
        self::assertSame(12, $second->left_over);

        // And later they are tried once more, for a longer time each.
        $this->travel(4)->days();
        self::assertSame(12, $this->walk()->finds()->where('state', 'refused')->count());
        $this->travel(4)->days();
        self::assertSame(0, $this->walk()->finds()->where('state', 'refused')->count());
    }

    #[Test]
    public function the_sites_of_a_place_take_turns_and_one_a_walk_did_not_come_to_is_named(): void
    {
        $this->aSite();

        foreach (['a', 'b', 'c', 'd', 'e'] as $name) {
            $this->listed($name.'.example.test');
        }

        $first = $this->walk();
        self::assertSame('not_reached', collect($first->sites)->firstWhere('host', self::SITE)['state']);
        $this->actingAs($this->reviewer())->getJson("/api/v1/legal/jurisdictions/{$this->place()->id}/discoveries/{$first->id}")->assertOk()
            ->assertJsonPath('data.sites.5.host', self::SITE)->assertJsonPath('data.sites.5.not_read.code', 'not_reached');

        $second = $this->walk();
        self::assertSame(self::SITE, $second->sites[0]['host'], 'the one that waited comes first');
        self::assertSame(2, LegalSource::query()->count());
    }

    /** One that asks to be left alone for a while keeps nobody from the others. */
    #[Test]
    public function a_site_that_is_left_alone_for_now_does_not_end_the_walk_of_the_others(): void
    {
        $this->aSite([
            'a.example.test/robots.txt' => ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nAllow: /"],
            'a.example.test/' => ['headers' => ['Content-Type' => 'text/html'], 'body' => '<html lang="en"><body><main><h1>Office of tax</h1><p>What this office publishes, for everybody to read.</p><a href="/acts/tax-act-1">Tax act of one year</a> <a href="/acts/tax-act-2">Tax act of another year</a></main></body></html>'],
            'a.example.test/acts/tax-act-1' => ['status' => 429, 'headers' => ['Retry-After' => '86400'], 'body' => ''],
            'a.example.test/acts/tax-act-2' => ['status' => 429, 'headers' => ['Retry-After' => '86400'], 'body' => ''],
        ]);
        $this->listed('a.example.test');
        $walk = $this->walk();

        self::assertSame([LegalDiscovery::STOPPED, 'research_stands_still'], [$walk->state, $walk->why]);
        self::assertSame(2, $walk->finds()->where('host', self::SITE)->where('state', 'observed')->count());
        self::assertSame(1, $walk->left_over);
    }

    // ── For a company ─────────────────────────────────────────────────────────────────

    #[Test]
    public function a_company_that_took_back_its_wish_has_no_walk_made_for_it_and_a_place_that_is_off_none_at_all(): void
    {
        $this->aSite();
        Queue::fake();
        $company = $this->entityOf(null, ['name' => 'Mine']);
        [$walk] = app(Discoveries::class)->ask($this->place(), 'employment', $this->reviewer(), $company);
        app(CompanyLawResearch::class)->change($company, ['is_on' => false], $this->reviewer());
        app(Discoveries::class)->carryOut((int) $walk->id, (int) $company->id);
        self::assertSame([LegalDiscovery::STOPPED, 'the_company_does_not_want_it'], [$walk->refresh()->state, $walk->why]);

        [$walk] = app(Discoveries::class)->ask($this->place(), 'employment', $this->reviewer());
        Jurisdiction::query()->whereKey($this->place()->id)->update(['is_active' => false]);
        app(Discoveries::class)->carryOut((int) $walk->id);
        self::assertSame([LegalDiscovery::STOPPED, 'place_switched_off'], [$walk->refresh()->state, $walk->why]);
        self::assertSame([], $this->asked(), 'nobody was asked for anything');
    }

    #[Test]
    public function who_asked_for_a_company_stands_on_the_trail_of_that_company_alone(): void
    {
        $this->aSite();
        [$mine, $theirs] = [$this->entityOf(null, ['name' => 'Mine']), $this->entityOf(null, ['name' => 'Theirs'])];
        $asker = $this->granted(['legal.view', 'legal.manage_jurisdictions'], $mine);
        $this->actingAs($asker)->postJson("/api/v1/legal/entities/{$mine->id}/law-research/walks", ['jurisdiction_id' => $this->place()->id, 'topic' => 'employment'])->assertAccepted();

        $entries = AuditLog::query()->where('action', 'like', 'legal.law_discovery.%')->get();
        self::assertSame(['legal.law_discovery.asked', 'legal.law_discovery.ended'], $entries->pluck('action')->sort()->values()->all());
        self::assertSame([(int) $mine->id], $entries->pluck('context.legal_entity_id')->unique()->values()->all(), 'both are filed under the company');
        self::assertSame((int) $asker->id, (int) $entries->firstWhere('action', 'legal.law_discovery.asked')->user_id);

        $see = fn ($company): array => $this->actingAs($this->granted(['legal.view', 'admin.view_audit_log', 'admin.view'], $company))
            ->getJson('/api/v1/admin/audit-log?action=legal.law_discovery.asked')->assertOk()->json('data.*.subject.called.en');
        self::assertSame([['Research into the law for a company'], []], [$see($mine), $see($theirs)]);
    }

    #[Test]
    public function a_page_in_a_language_the_company_did_not_name_is_left_out_of_its_walk_and_of_no_other(): void
    {
        $this->aSite([self::SITE.'/acts/labour-law' => self::aText('قانون العمل', '<p>المادة 1. يُدفع أجر كل من يعمل في هذا المكان المخترع في آخر كل شهر.</p>', 'ar')]);
        $company = $this->entityOf(null, ['name' => 'Mine']);
        app(CompanyLawResearch::class)->change($company, ['languages' => ['ar']], $this->reviewer());

        [$walk] = app(Discoveries::class)->ask($this->place(), null, $this->reviewer(), $company);
        self::assertSame(['ar'], LegalSource::query()->pluck('original_language')->all());
        self::assertSame(['another_language'], $walk->finds()->where('state', 'refused')->pluck('why')->all());

        // It is no word on the page: it is not tried again for this company, and read for everybody else.
        [$again] = app(Discoveries::class)->ask($this->place(), null, $this->reviewer(), $company);
        self::assertSame([0, 1], [$again->finds()->where('state', 'refused')->count(), $again->refresh()->left_over]);
        self::assertSame(1, $this->walk()->finds()->where('state', 'observed')->count());
    }
}
