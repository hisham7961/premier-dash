<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Fetch\SourceFetcher;
use App\Domain\Support\HostNames;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response as PsrResponse;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WatchesALegalSource;
use Tests\TestCase;

/** Which address the reader of official sources connects to, and how much it takes in. */
final class SourceAddressTest extends TestCase
{
    use RefreshDatabase;
    use WatchesALegalSource;

    private int $lookUps = 0;

    /** @param list<string> ...$answers what the name leads to, look-up by look-up */
    private function leadsTo(array ...$answers): void
    {
        $this->allowTheNetwork();
        $this->app->instance(HostNames::class, new class($answers, $this->lookUps) extends HostNames
        {
            /** @param list<list<string>> $answers */
            public function __construct(private array $answers, private int &$lookUps) {}

            public function resolve(string $host): array
            {
                $this->lookUps++;

                return count($this->answers) > 1 ? array_shift($this->answers) : $this->answers[0];
            }
        });
    }

    #[Test]
    public function the_request_goes_to_the_address_that_was_judged_and_the_name_is_looked_up_once(): void
    {
        $source = $this->watchedSource();
        $this->leadsTo(['93.184.216.34'], ['127.0.0.1']);
        $sent = [];
        Http::fake(function (Request $request, array $options) use (&$sent) {
            $sent[] = $options;

            return Http::response('<p>Article 1</p>', 200, ['Content-Type' => 'text/html']);
        });

        self::assertNull(app(SourceFetcher::class)->fetch($source)->reason);

        self::assertSame(1, $this->lookUps);
        // Beside it only that the site shows until when it can prove who it is.
        self::assertSame([CURLOPT_RESOLVE => ['tax.example.gov:443:93.184.216.34'], CURLOPT_CERTINFO => true], $sent[0]['curl']);
        self::assertSame('', $sent[0]['proxy']);
        self::assertFalse($sent[0]['allow_redirects']);
    }

    #[Test]
    public function each_hop_is_looked_up_and_judged_for_itself(): void
    {
        $source = $this->watchedSource();
        $this->leadsTo(['93.184.216.34'], ['::ffff:10.0.0.5']);
        Http::fake(['*' => Http::response('', 302, ['Location' => '/law/new'])]);

        self::assertSame('address_is_not_public', app(SourceFetcher::class)->fetch($source)->reason);
        self::assertSame(2, $this->lookUps);
        Http::assertSentCount(1);
    }

    /** @return iterable<string, array{list<string>}> */
    public static function leadingInside(): iterable
    {
        yield 'metadata, mapped' => [['::ffff:169.254.169.254']];
        yield 'loopback, mapped' => [['::ffff:127.0.0.1']];
        yield 'private, mapped' => [['::ffff:10.0.0.5']];
        yield 'metadata through NAT64' => [['64:ff9b::a9fe:a9fe']];
        yield 'shared by a carrier' => [['100.100.100.200']];
        yield 'benchmarking' => [['198.18.0.1']];
        yield 'one of two' => [['93.184.216.34', '2002:7f00:1::1']];
    }

    /** @param list<string> $addresses */
    #[Test]
    #[DataProvider('leadingInside')]
    public function a_name_that_leads_inside_is_refused_however_the_address_is_written(array $addresses): void
    {
        $source = $this->watchedSource();
        $this->leadsTo($addresses);
        Http::fake();

        self::assertSame('address_is_not_public', app(SourceFetcher::class)->fetch($source)->reason);
        Http::assertNothingSent();
    }

    #[Test]
    public function a_page_that_declares_no_length_is_not_read_past_the_ceiling(): void
    {
        config(['premier.legal.fetch.max_bytes' => 1000]);
        $source = $this->watchedSource();
        $this->leadsTo(['93.184.216.34']);
        Http::fake(fn () => Create::promiseFor(new PsrResponse(200, ['Content-Type' => 'text/html'], str_repeat('a', 1001))));

        self::assertSame('too_large', app(SourceFetcher::class)->fetch($source)->reason);
    }
}
