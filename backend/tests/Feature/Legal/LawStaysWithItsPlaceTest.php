<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Discovery\ObservedSources;
use App\Domain\Legal\Fetch\SourceFetcher;
use App\Domain\Legal\SourceRegistry;
use App\Jobs\CheckLegalSource;
use App\Models\Jurisdiction;
use App\Models\LegalDiscovery;
use App\Models\LegalObservedSource;
use App\Models\LegalSource;
use App\Models\LegalSourceChange;
use App\Models\LegalSourceCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsLegalDocuments;
use Tests\Support\PublishesInventedLaw;
use Tests\TestCase;

/**
 * A text of the law is what the public body of its own place serves, wherever a site sends its reader, and it is
 * watched for as long as nobody has decided otherwise.
 *
 * The web, the places and every text in them are invented.
 */
final class LawStaysWithItsPlaceTest extends TestCase
{
    use KeepsLegalDocuments;
    use PublishesInventedLaw;
    use RefreshDatabase;

    private const ACT = self::SITE.'/acts/value-added-tax';

    private const OPEN = ['headers' => ['Content-Type' => 'text/plain'], 'body' => "User-agent: *\nAllow: /"];

    #[Test]
    public function where_the_operator_names_the_sites_a_way_on_to_another_is_not_taken(): void
    {
        config(['premier.legal.fetch.allowed_hosts' => [self::SITE]]);
        $this->aSite([
            self::ACT => self::sentOnTo('https://paper.example.test/vat'),
            'paper.example.test/robots.txt' => self::OPEN,
            'paper.example.test/vat' => self::aText('News of tax', '<p>A newspaper writes about the value added tax act at some length here.</p>'),
        ]);
        $walk = $this->walk();

        self::assertSame('refused', $walk->finds()->where('address', 'https://'.self::ACT)->value('state'));
        self::assertSame([], $this->askedOf('paper.example.test'), 'not even for its robots file');
        self::assertSame(0, DB::table('research_pages')->where('address', 'like', '%paper%')->count());
    }

    /** What the law holds against the way on is no word on the page, which other work may still follow. */
    #[Test]
    public function what_only_the_law_refuses_is_still_read_for_others(): void
    {
        $this->aSite([
            self::ACT => self::sentOnTo('https://paper.example.test/vat'),
            'paper.example.test/robots.txt' => self::OPEN,
            'paper.example.test/vat' => self::aText('News of tax', '<p>A newspaper writes about the value added tax act at some length here.</p>'),
        ]);
        self::assertSame('host_moved', $this->walk()->finds()->where('address', 'https://'.self::ACT)->value('why'));

        self::assertSame('https://paper.example.test/vat', $this->readPage('https://'.self::ACT, 3_600)->page?->address);
        self::assertSame('host_moved', $this->walkedAgain()->finds()->where('address', 'https://'.self::ACT)->value('why'), 'nor from the copy the others hold');
    }

    #[Test]
    public function a_paper_of_pictures_on_somebody_elses_site_is_no_source_of_a_public_body(): void
    {
        $this->aSite([
            self::ACT => self::sentOnTo('https://paper.example.test/vat.pdf'),
            'paper.example.test/robots.txt' => self::OPEN,
            'paper.example.test/vat.pdf' => ['headers' => ['Content-Type' => 'application/pdf'], 'body' => $this->scannedPdf()],
        ]);
        $walk = $this->walk();

        self::assertSame(['refused', 'host_moved'], array_values($walk->finds()->where('address', 'https://'.self::ACT)->sole()->only(['state', 'why'])));
        self::assertSame([], $this->askedOf('paper.example.test'));

        // Held already, because others read it, it is still not the public body's.
        $this->readPage('https://'.self::ACT, 0);
        $this->travel(4)->days();
        self::assertSame('host_moved', $this->walk()->finds()->where('address', 'https://'.self::ACT)->value('why'));
    }

    #[Test]
    public function a_watched_text_that_is_sent_on_to_the_body_of_another_place_keeps_its_own_words(): void
    {
        $this->aSite();
        $this->walk();
        $source = $this->found('/acts/value-added-tax');
        $this->aSite($this->sentAbroad());
        $this->travel(4)->days();
        CheckLegalSource::dispatchSync((int) $source->id);

        self::assertSame(0, LegalSourceChange::query()->count());
        $seen = LegalObservedSource::query()->where('legal_source_id', $source->id)->sole();
        self::assertSame(['host_moved', '2026-07-01'], [$seen->last_reason, $seen->effective_on?->toDateString()]);
        self::assertSame('https://other.example.test/vat', LegalSourceCheck::query()->where('legal_source_id', $source->id)->latest('id')->value('final_url'), 'whoever reads the check is told where it led');
        self::assertSame([], $this->askedOf('other.example.test'));
    }

    #[Test]
    public function an_accepted_source_is_followed_to_the_bodies_of_its_own_place_and_of_no_other(): void
    {
        $country = $this->place();
        $city = Jurisdiction::query()->create(['code' => 'ZZ-1', 'country_code' => 'ZZ', 'level' => 'state', 'parent_id' => $country->id, 'name' => 'Inventia City', 'name_ar' => 'مدينة']);
        $this->aSite([
            ...$this->sentAbroad(),
            'city.example.test/robots.txt' => self::OPEN,
            'city.example.test/fees' => self::sentOnTo('https://'.self::SITE.'/acts/labour-law'),
        ]);
        $accepted = fn (string $address, Jurisdiction $of): LegalSource => LegalSource::query()->create([
            'country_code' => 'ZZ', 'jurisdiction_id' => $of->id, 'kind' => 'ministry', 'name' => 'Entered', 'url' => 'https://'.$address, 'fetch_host' => strtok($address, '/'),
            'fetch_allowed' => true, 'original_language' => 'en', 'trust_tier' => 'official', 'review_state' => 'accepted', 'reviewed_by' => $this->reviewer()->id, 'reviewed_at' => now(),
        ]);

        $abroad = app(SourceFetcher::class)->fetch($accepted(self::ACT, $country));
        self::assertSame([false, 'host_moved'], [$abroad->ok, $abroad->reason]);
        self::assertSame([], $this->askedOf('other.example.test'));
        self::assertTrue(app(SourceFetcher::class)->fetch($accepted('city.example.test/fees', $city))->ok, 'the country a city lies in makes law for it');
    }

    #[Test]
    public function a_found_source_goes_on_being_watched_once_it_is_accepted_until_its_reading_is_decided_on(): void
    {
        $this->aSite();
        $this->walk();
        $source = $this->found('/acts/value-added-tax');
        app(ObservedSources::class)->takeUp($source, $this->reviewer(), ['name' => 'VAT act', 'kind' => 'ministry', 'trust_tier' => 'official', 'original_language' => 'en']);
        self::assertSame([], app(SourceRegistry::class)->review($source->fresh(), $this->reviewer(), LegalSource::ACCEPTED)[1]);
        $this->aSite(rate: 'seven');
        $this->travel(4)->days();
        $this->artisan('premier:check-legal-sources')->assertSuccessful();
        self::assertSame(1, LegalSourceChange::query()->where('legal_source_id', $source->id)->count());

        $told = fn (): array => array_intersect_key($this->actingAs($this->reviewer())->getJson("/api/v1/legal/observed-sources/{$source->id}")->assertOk()->json('data'), ['next_look_at' => 1, 'reading' => 1]);
        self::assertNotNull($told()['next_look_at']);
        self::assertNull($told()['reading']['why_not']);

        // Somebody who says no is heard, and no day is promised any more.
        app(SourceRegistry::class)->allowFetch($source->fresh(), $this->reviewer(), false);
        $asked = count($this->askedOf('/acts/value-added-tax'));
        $this->travel(30)->days();
        $this->artisan('premier:check-legal-sources')->assertSuccessful();
        self::assertCount($asked, $this->askedOf('/acts/value-added-tax'));
        self::assertNull($told()['next_look_at']);
        self::assertSame('nobody_allowed_its_reading', $told()['reading']['why_not']['code']);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private static function sentOnTo(string $address): array
    {
        return ['status' => 302, 'headers' => ['Location' => $address]];
    }

    /** @return array<string, array<string, mixed>> the act now leads to the public body of another country */
    private function sentAbroad(): array
    {
        $other = Jurisdiction::query()->create(['code' => 'YY', 'country_code' => 'YY', 'level' => 'country', 'name' => 'Otherland', 'name_ar' => 'أخرى']);
        $this->listed('other.example.test', $other);

        return [
            self::ACT => self::sentOnTo('https://other.example.test/vat'),
            'other.example.test/robots.txt' => self::OPEN,
            'other.example.test/vat' => self::aText('VAT of Otherland', '<p>Article 1. The rate is twenty parts of a hundred on every sale.</p><p>Article 2. This act comes into force on 1 October 2026.</p>'),
        ];
    }

    private function walkedAgain(): LegalDiscovery
    {
        $this->travel(4)->days();

        return $this->walk();
    }

    /** @return list<string> */
    private function askedOf(string $host): array
    {
        return array_values(array_filter($this->asked(), static fn (string $line): bool => str_contains($line, $host)));
    }
}
