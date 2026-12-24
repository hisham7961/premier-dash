<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Legal\Fetch\SourceFetcher;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Support\HostNames;
use App\Models\LegalSource;
use App\Models\ResearchHost;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KnowsItsSites;
use Tests\TestCase;

/**
 * The one way anything here may read a legal source over the network, held to §8's sentence.
 *
 * §8 asks for "a separately authorized, allowlisted read-only fetch mechanism", and the tests below
 * are that phrase taken apart. Most of them assert a *refusal*, which is the point: a fetcher is a
 * piece of this platform that makes outbound requests on a schedule, from a server that can reach the
 * container network and the cloud metadata endpoint, to a URL somebody typed into a form. Every test
 * here is a way that could go wrong.
 *
 * ## The fake resolver, and why there has to be one
 *
 * `HostNames` is replaced throughout. Two reasons, and neither is convenience:
 *
 * 1. **A test cannot resolve a host it invented.** `tax.example.gov` has no A record, so against the
 *    real resolver every case below would come back `host_does_not_resolve` and the checks after it
 *    would never run. The private-range refusal — the case the whole control exists for — could not
 *    be driven at all.
 * 2. **The private-range refusal has to be driven, not reasoned about.** Pointing a name at
 *    `127.0.0.1` or `169.254.169.254` is how you find out whether the check fires.
 *
 * ## What these tests do NOT prove, stated plainly
 *
 * `Http::fake()` replaces the transport, so no curl option reaches curl and the `CURLOPT_RESOLVE`
 * pin — the DNS-rebind defence — is **not exercised here**. The checks above it are asserted; the pin
 * is reasoned about. Said in the class docblock of {@see SourceFetcher} too, so nobody reading either
 * one comes away thinking it was covered.
 */
final class SourceFetcherTest extends TestCase
{
    use KnowsItsSites;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // The operator's narrowing of where the law is read. Where it names hosts, nothing else is reached.
        config(['premier.legal.fetch.allowed_hosts' => ['tax.example.gov']]);
        $this->hasNoRobotsFile('tax.example.gov', 'cdn.example.gov', 'elsewhere.example.org');

        $this->resolvesTo(['93.184.216.34']);
    }

    // ── The two authorisations ───────────────────────────────────────────────────────

    #[Test]
    public function a_source_nobody_authorised_is_not_fetched_and_nothing_leaves_the_building(): void
    {
        Http::fake();
        $source = $this->source(fetchAllowed: false);

        $outcome = $this->fetcher()->fetch($source);

        self::assertFalse($outcome->ok);
        self::assertSame('not_authorised', $outcome->reason);
        self::assertTrue($outcome->wasRefusedBeforeLeaving());

        // The assertion that matters. A refusal that still made the request would have told the
        // authority's server that this platform is watching, which is the thing `fetch_allowed`
        // exists to prevent.
        Http::assertNothingSent();
    }

    #[Test]
    public function a_host_the_operator_never_allowed_is_refused_however_the_source_was_reviewed(): void
    {
        Http::fake();
        config(['premier.legal.fetch.allowed_hosts' => ['another.example.gov']]);

        $outcome = $this->fetcher()->fetch($this->source());

        // The source is accepted, reviewed and `fetch_allowed`. The reviewer's authorisation is one
        // half; without the operator's the request does not happen.
        self::assertSame('host_not_allowed', $outcome->reason);
        Http::assertNothingSent();
    }

    /** Where he names no host, the rules every reader keeps decide, and nothing more is needed to begin. */
    #[Test]
    public function where_the_operator_names_no_host_nothing_is_narrowed(): void
    {
        config(['premier.legal.fetch.allowed_hosts' => []]);
        Http::fake(['*' => Http::response('Article 1.', 200, ['Content-Type' => 'text/plain'])]);

        self::assertTrue($this->fetcher()->fetch($this->source())->ok);
    }

    /** What the site asks of every reader holds for the law as well. */
    #[Test]
    public function a_site_that_wants_no_reader_there_is_not_read(): void
    {
        Http::fake(['tax.example.gov/robots.txt' => Http::response("User-agent: *\nDisallow: /", 200, ['Content-Type' => 'text/plain']), '*' => Http::response('Article 1.', 200, ['Content-Type' => 'text/plain'])]);
        ResearchHost::query()->update(['robots' => 'unread', 'robots_read_at' => null]);

        self::assertSame('robots_file_forbids_it', $this->fetcher()->fetch($this->source())->reason);
        Http::assertSentCount(1);
    }

    /** It says nothing about the site, so it is no reason of the site's and never a check. */
    #[Test]
    public function while_research_stands_still_nobody_is_asked(): void
    {
        Http::fake();
        app(KillSwitch::class)->pause($this->userWithEverything());

        self::assertTrue($this->fetcher()->fetch($this->source())->wasPutOff());
        Http::assertNothingSent();
    }

    #[Test]
    public function a_url_edited_after_the_fetch_was_authorised_no_longer_matches_it(): void
    {
        Http::fake();
        $source = $this->source();

        // The authorisation recorded `tax.example.gov`. Someone then pointed the URL elsewhere —
        // including, as here, at a host the operator does allow.
        config(['premier.legal.fetch.allowed_hosts' => ['tax.example.gov', 'elsewhere.example.gov']]);
        $source->forceFill(['url' => 'https://elsewhere.example.gov/vat'])->save();

        $outcome = $this->fetcher()->fetch($source->fresh());

        self::assertSame('host_moved', $outcome->reason);
        Http::assertNothingSent();
    }

    #[Test]
    public function a_law_is_not_read_over_a_connection_anybody_can_rewrite(): void
    {
        Http::fake();
        $source = $this->source();
        $source->forceFill(['url' => 'http://tax.example.gov/vat'])->save();

        $outcome = $this->fetcher()->fetch($source->fresh());

        // `PublicUrl` permits http, because a registry records what is written down. A fetch is not
        // a record: a statute read over plain http is a statute somebody on the path can rewrite.
        self::assertSame('not_encrypted', $outcome->reason);
        Http::assertNothingSent();
    }

    #[Test]
    public function another_port_on_an_allowed_host_is_another_service_and_is_not_asked(): void
    {
        Http::fake();
        $source = $this->source();
        $source->forceFill(['url' => 'https://tax.example.gov:8443/vat'])->save();

        self::assertSame('host_not_allowed', $this->fetcher()->fetch($source->fresh())->reason);
        Http::assertNothingSent();
    }

    /** It answers whoever holds its credentials, and nobody has given this platform any. */
    #[Test]
    public function a_government_service_is_not_asked_without_credentials(): void
    {
        Http::fake();
        $source = $this->source();

        $outcome = $this->fetcher()->fetch($source->forceFill(['kind' => LegalSource::GOVERNMENT_API]));

        self::assertSame('needs_credentials', $outcome->reason);
        self::assertTrue($outcome->wasRefusedBeforeLeaving());
        Http::assertNothingSent();

        // And the permission it was asked under cannot be on record at all.
        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('legal_sources_service_needs_credentials');
        $source->save();
    }

    // ── Where the name actually points ───────────────────────────────────────────────

    #[Test]
    public function a_host_that_resolves_to_nothing_is_a_refusal_rather_than_an_error(): void
    {
        Http::fake();
        $this->resolvesTo([]);

        $outcome = $this->fetcher()->fetch($this->source());

        self::assertSame('host_does_not_resolve', $outcome->reason);
        Http::assertNothingSent();
    }

    #[Test]
    public function a_name_pointing_inside_is_refused_and_this_is_the_one_ssrf_is_about(): void
    {
        foreach ([
            '127.0.0.1' => 'loopback',
            '10.1.2.3' => 'the container network',
            '192.168.1.1' => 'a private range',
            '169.254.169.254' => 'the cloud metadata endpoint',
            '::1' => 'loopback over v6',
            'fc00::1' => 'a unique local v6 address',
        ] as $address => $what) {
            Http::fake();
            $this->resolvesTo([$address]);

            $outcome = $this->fetcher()->fetch($this->source());

            self::assertSame('address_is_not_public', $outcome->reason, $what.' was not refused');
            Http::assertNothingSent();
        }
    }

    #[Test]
    public function one_private_address_among_public_ones_refuses_the_whole_host(): void
    {
        Http::fake();

        // Which address the client would have picked is not this platform's decision to leave to
        // chance, so the refusal is on *any* bad address rather than on all of them.
        $this->resolvesTo(['93.184.216.34', '10.0.0.5']);

        self::assertSame('address_is_not_public', $this->fetcher()->fetch($this->source())->reason);
        Http::assertNothingSent();
    }

    // ── Redirects, which are where an allowlist is usually lost ──────────────────────

    #[Test]
    public function a_redirect_off_the_authorised_host_is_refused_at_the_hop_that_leaves(): void
    {
        config(['premier.legal.fetch.allowed_hosts' => ['tax.example.gov', 'cdn.example.gov']]);

        Http::fake([
            'tax.example.gov/*' => Http::response('', 302, ['Location' => 'https://cdn.example.gov/vat.html']),
            '*' => Http::response('<html>the law</html>', 200, ['Content-Type' => 'text/html']),
        ]);

        $outcome = $this->fetcher()->fetch($this->source());

        // An allowlist is worthless if the first hop can hand the fetcher anywhere, so redirects are
        // not delegated to the HTTP client: each hop re-runs every check, and `cdn.example.gov` is
        // not the host the fetch was authorised against even though the operator allows it.
        self::assertSame('host_moved', $outcome->reason);
        self::assertSame(1, $outcome->hops);
        self::assertSame('https://cdn.example.gov/vat.html', $outcome->finalUrl);
    }

    /** An address nobody may follow is refused, and not taken for the name of a page on the same site. */
    #[Test]
    public function a_redirect_to_an_address_that_may_not_be_followed_is_refused_as_it_stands(): void
    {
        foreach ([
            'https://tax.example.gov:8443/vat' => 'host_not_allowed',
            'https://tax.example.gov:secret@elsewhere.example.org/vat' => 'host_not_allowed',
            'http://169.254.169.254/latest/meta-data' => 'host_not_allowed',
            'file:///etc/passwd' => 'host_not_allowed',
            '//elsewhere.example.org/vat' => 'host_moved',
        ] as $address => $reason) {
            Http::swap(new HttpFactory);
            Http::fake(['*' => Http::response('', 302, ['Location' => $address])]);

            $outcome = $this->fetcher()->fetch($this->source());

            self::assertSame($reason, $outcome->reason, $address);
            self::assertSame(1, $outcome->hops, $address);
            self::assertStringNotContainsString('secret', (string) $outcome->finalUrl, 'a check is read by everybody');
            Http::assertSentCount(1);
        }
    }

    #[Test]
    public function a_redirect_within_the_authorised_host_is_followed_and_the_text_comes_back(): void
    {
        Http::fake([
            'tax.example.gov/vat' => Http::response('', 301, ['Location' => '/vat/2026']),
            'tax.example.gov/vat/2026' => Http::response('Article 1.', 200, ['Content-Type' => 'text/plain']),
        ]);

        $outcome = $this->fetcher()->fetch($this->source());

        self::assertTrue($outcome->ok);
        self::assertSame('Article 1.', $outcome->body);
        self::assertSame(1, $outcome->hops);

        // A relative `Location` is resolved against the current URL rather than refused: a site
        // moving `/vat` to `/vat/2026` is ordinary. The resolved URL is then re-checked like any
        // other, which is why a relative hop cannot smuggle in a different host.
        self::assertSame('https://tax.example.gov/vat/2026', $outcome->finalUrl);
    }

    #[Test]
    public function a_chain_that_does_not_settle_is_refused_rather_than_followed_for_ever(): void
    {
        Http::fake([
            '*' => Http::response('', 302, ['Location' => 'https://tax.example.gov/vat']),
        ]);

        $outcome = $this->fetcher()->fetch($this->source());

        self::assertSame('too_many_redirects', $outcome->reason);
        self::assertSame((int) config('premier.research.max_redirects'), $outcome->hops);
        self::assertSame(302, $outcome->status);
    }

    #[Test]
    public function a_redirect_naming_nowhere_is_a_named_refusal(): void
    {
        Http::fake(['*' => Http::response('', 302)]);

        self::assertSame('redirect_without_a_target', $this->fetcher()->fetch($this->source())->reason);
    }

    // ── What the server said ─────────────────────────────────────────────────────────

    #[Test]
    public function the_servers_own_answers_are_recorded_as_what_they_are(): void
    {
        $cases = [404 => 'not_found', 410 => 'not_found', 403 => 'refused_by_the_server', 500 => 'server_error', 503 => 'server_error'];

        // One stub per status, on its own path, registered once.
        //
        // `Http::fake()` MERGES its stubs into the ones already registered and the FIRST match wins,
        // so calling it again inside a loop with the same `'*'` key does not replace the previous
        // stub — it adds a second one that never matches. A loop written that way asserts the first
        // iteration five times and reads as five cases. It is worth the extra lines here to not have
        // that.
        Http::fake(array_combine(
            array_map(static fn (int $status): string => 'tax.example.gov/s'.$status, array_keys($cases)),
            array_map(static fn (int $status) => Http::response('', $status), array_keys($cases)),
        ));

        foreach ($cases as $status => $reason) {
            $source = $this->source();
            $source->forceFill(['url' => 'https://tax.example.gov/s'.$status])->save();

            // A site that failed is left alone for a while by every reader. Here each case is a day of its own.
            ResearchHost::query()->update(['rests_until' => null, 'next_at' => null]);

            $outcome = $this->fetcher()->fetch($source->fresh());

            self::assertSame($reason, $outcome->reason, 'status '.$status);
            self::assertSame($status, $outcome->status, 'status '.$status);

            // Not refused before leaving: the site answered, and the answer is the reason. The
            // distinction decides whether an operator looks at their allowlist or at the authority.
            self::assertFalse($outcome->wasRefusedBeforeLeaving());
        }
    }

    #[Test]
    public function a_request_that_never_completed_reports_so_with_any_credential_stripped(): void
    {
        // A real client message, with the thing that must not survive it: a proxy's credentials.
        Http::fake(fn () => throw new ConnectionException(
            'cURL error 28: Operation timed out for https://tax.example.gov/vat '
            .'(proxy https://operator:hunter2@proxy.internal, Bearer abcdef0123456789)',
        ));

        $outcome = $this->fetcher()->fetch($this->source());

        self::assertSame('did_not_complete', $outcome->reason);
        self::assertNotNull($outcome->detail);

        // What the redaction is actually for: an exception message carries whatever the client put
        // in it, and this string is stored where anybody with `legal.view` reads it.
        self::assertStringNotContainsString('hunter2', (string) $outcome->detail);
        self::assertStringNotContainsString('abcdef0123456789', (string) $outcome->detail);

        // The way out says what happened in its own closed words, and none of the client's reach the row.
        self::assertSame('timed_out', $outcome->detail);
        self::assertStringContainsString('tax.example.gov', (string) $outcome->finalUrl);

        // And the reason stays the closed-vocabulary word, so the column can still be grouped by.
        self::assertContains($outcome->reason, FetchOutcome::REASONS);
    }

    // ── What came back ───────────────────────────────────────────────────────────────

    #[Test]
    public function a_document_too_large_to_be_a_statute_is_refused_on_either_measure(): void
    {
        config(['premier.legal.fetch.max_bytes' => 64]);

        // Two paths and one `Http::fake()`, for the reason given in the status test: a second call
        // would merge rather than replace, and the second assertion would silently re-test the first
        // stub — so the "actual length" branch would read as covered without ever running.
        Http::fake([
            'tax.example.gov/declared' => Http::response('short', 200, [
                'Content-Type' => 'text/html',
                'Content-Length' => '9999',
            ]),
            'tax.example.gov/actual' => Http::response(str_repeat('x', 200), 200, [
                'Content-Type' => 'text/html',
            ]),
        ]);

        // Declared: refused without reading the body.
        $declared = $this->source();
        $declared->forceFill(['url' => 'https://tax.example.gov/declared'])->save();
        self::assertSame('too_large', $this->fetcher()->fetch($declared->fresh())->reason);

        // And actual, because a server is free to understate the length it declared, or omit it —
        // this response declares nothing and is three times the ceiling.
        $actual = $this->source();
        $actual->forceFill(['url' => 'https://tax.example.gov/actual'])->save();
        self::assertSame('too_large', $this->fetcher()->fetch($actual->fresh())->reason);
    }

    #[Test]
    public function a_legal_text_is_not_served_as_a_zip_file(): void
    {
        Http::fake(['*' => Http::response('{"ok":true}', 200, ['Content-Type' => 'application/json'])]);

        self::assertSame('not_a_document', $this->fetcher()->fetch($this->source())->reason);
    }

    #[Test]
    public function the_body_comes_back_exactly_as_it_was_served(): void
    {
        // Deliberately untidy: a BOM, CRLFs, a trailing space. Normalisation is `SourceDigest`'s job
        // and the digest of what was *served* is what a citation is checked against years later, so a
        // fetcher that tidied the text first would be digesting its own edit.
        $served = "\u{FEFF}Article 1.\r\n  Article 2. ";

        Http::fake(['*' => Http::response($served, 200, ['Content-Type' => 'text/html; charset=utf-8'])]);

        $outcome = $this->fetcher()->fetch($this->source());

        self::assertTrue($outcome->ok);
        self::assertSame($served, $outcome->body);
        self::assertSame(strlen($served), $outcome->bytes);
        self::assertSame(200, $outcome->status);
        self::assertSame(0, $outcome->hops);

        // The content type is kept without its parameters, so `text/html; charset=utf-8` and
        // `text/html` are the same thing to a reader counting formats.
        self::assertSame('text/html', $outcome->contentType);
    }

    #[Test]
    public function the_request_is_a_get_and_there_is_no_way_to_make_it_anything_else(): void
    {
        Http::fake(['*' => Http::response('the law', 200, ['Content-Type' => 'text/html'])]);

        $this->fetcher()->fetch($this->source());

        Http::assertSent(function ($request): bool {
            self::assertSame('GET', $request->method());
            self::assertSame('', (string) $request->body());

            return true;
        });

        // And the only public method takes a source. §8 says read-only, and the way that is kept is
        // that there is no parameter to make it anything else.
        $parameters = (new \ReflectionMethod(SourceFetcher::class, 'fetch'))->getParameters();
        self::assertCount(1, $parameters);
        self::assertSame(LegalSource::class, (string) $parameters[0]->getType());
    }

    #[Test]
    public function every_reason_the_fetcher_can_give_is_in_the_closed_list(): void
    {
        // The vocabulary is closed because the reason is stored on every recorded check and read by
        // grouping. A reason invented later would become a category nobody counts, so inventing one
        // throws here and is refused by `legal_source_checks_outcome_known` in the database.
        $this->expectException(\InvalidArgumentException::class);

        FetchOutcome::refused('something_new');
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    /** Bind a resolver that answers with exactly these addresses, for any host. */
    private function resolvesTo(array $addresses): void
    {
        $this->app->instance(HostNames::class, new class($addresses) extends HostNames
        {
            public function __construct(private readonly array $addresses) {}

            public function resolve(string $host): array
            {
                return $this->addresses;
            }
        });
    }

    private function fetcher(): SourceFetcher
    {
        return $this->app->make(SourceFetcher::class);
    }

    /** An accepted source with the reviewer's half of the authorisation already granted. */
    private function source(bool $fetchAllowed = true): LegalSource
    {
        $registry = $this->app->make(SourceRegistry::class);
        $curator = $this->curator();

        [$source] = $registry->register([
            'country_code' => 'AE',
            'kind' => 'tax_authority',
            'name' => 'Federal Tax Authority',
            'url' => 'https://tax.example.gov/vat',
            'original_language' => 'ar',
            'trust_tier' => 'official',
            'text_is_permitted' => true,
        ], $curator);

        self::assertInstanceOf(LegalSource::class, $source);

        [$accepted] = $registry->review($source, $curator, LegalSource::ACCEPTED);
        self::assertInstanceOf(LegalSource::class, $accepted);

        if (! $fetchAllowed) {
            return $accepted;
        }

        [$allowed] = $registry->allowFetch($accepted, $curator, true);
        self::assertInstanceOf(LegalSource::class, $allowed);

        return $allowed;
    }

    private function curator(): User
    {
        return $this->userWithEverything();
    }
}
