<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\FederatedToken;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Way\Line;
use App\Domain\Legal\Fetch\SourceFetcher;
use App\Domain\Notifications\Push\GoogleServiceAccount;
use App\Domain\Odoo\Exceptions\UnsafeOdooHostException;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Odoo\Support\HostGuard;
use App\Domain\Platform\IntegrationProvider;
use App\Domain\Platform\IntegrationVault;
use App\Domain\Platform\SentryVerifier;
use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Support\AddressRefused;
use App\Domain\Support\HostNames;
use App\Domain\Support\PublicRequest;
use App\Models\OdooConnection;
use App\Models\PlatformIntegration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use ReflectionMethod;
use Symfony\Component\Finder\Finder;
use Tests\Support\OpensAPrivateOdoo;
use Tests\Support\WatchesALegalSource;
use Tests\TestCase;

/**
 * A way inside is open for one Odoo account, and everything else that goes out of this server is pointed
 * at the very same name and address. None of it gets there.
 */
final class OnlyOdooReachesInsideTest extends TestCase
{
    use OpensAPrivateOdoo;
    use RefreshDatabase;
    use WatchesALegalSource;

    private OdooConnection $account;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->theServerAllowsIt();
        $this->account = $this->account();
        $this->opened($this->account, $this->userWith([], isOwner: true));
        Http::fake(['*' => Http::response([])]);
    }

    #[Test]
    public function the_client_of_that_account_does(): void
    {
        app(ProviderFactory::class)->for($this->account)->searchRead('res.partner', [], ['id'], limit: 1);
        Http::assertSentCount(1);
    }

    #[Test]
    public function the_reader_of_official_sources_does_not(): void
    {
        $source = $this->watchedSource(['url' => 'https://'.self::INSIDE.'/law/vat']);
        config(['premier.legal.fetch.allowed_hosts' => [self::INSIDE]]);
        $this->app->instance(HostNames::class, new class extends HostNames
        {
            public function resolve(string $host): array
            {
                return ['10.20.30.5'];
            }
        });

        self::assertSame('address_is_not_public', app(SourceFetcher::class)->fetch($source)->reason);
        Http::assertNothingSent();
    }

    #[Test]
    public function the_reader_of_public_pages_does_not(): void
    {
        $this->names['also-the-odoo.example.test'] = [self::AT];
        $reader = app(PageReader::class);

        foreach (['https://'.self::INSIDE.'/', 'https://'.self::AT.'/', 'https://also-the-odoo.example.test/'] as $address) {
            self::assertSame(PageRead::REFUSED, $reader->read(new PageRequest($address, 'comparison', 0), BoundedAllowance::forPages(5))->state, $address);
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function the_way_to_the_connected_sources_does_not(): void
    {
        $this->names['also-the-odoo.example.test'] = [self::AT];

        foreach (['https://'.self::INSIDE.'/', 'https://'.self::AT.'/', 'https://also-the-odoo.example.test/'] as $address) {
            foreach (['GET', 'POST'] as $method) {
                try {
                    app(Line::class)->ask($method, $address, [], null, 1_000);
                    self::fail("{$address} was let through");
                } catch (Refused $e) {
                    self::assertSame([Refused::NOT_ASKED, AddressRefused::NOT_PUBLIC], [$e->why, $e->detail], $address);
                }
            }
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function nothing_that_asks_for_the_open_internet_does(): void
    {
        foreach ([self::INSIDE, self::AT, '[::ffff:'.self::AT.']'] as $host) {
            try {
                app(PublicRequest::class)->optionsFor("https://{$host}/");
                self::fail("{$host} was let through");
            } catch (AddressRefused $e) {
                self::assertSame(AddressRefused::NOT_PUBLIC, $e->reason);
            }
        }
    }

    #[Test]
    public function the_monitoring_of_errors_does_not(): void
    {
        $owner = $this->userWith([], isOwner: true);
        $vault = app(IntegrationVault::class);
        self::assertSame([], $vault->save(IntegrationProvider::SENTRY, ['dsn' => 'https://abc123@'.self::INSIDE.'/42', 'environment' => 'test'], null, $owner)[1]);
        $vault->enable(IntegrationProvider::SENTRY, $owner);
        PlatformIntegration::forgetCachedSentry();

        self::assertSame('dsn_refused', app(SentryVerifier::class)->verify($owner)['code']);

        $this->names[self::INSIDE] = [];
        self::assertSame('connect_failed', app(SentryVerifier::class)->verify($owner)['code']);
        Http::assertNothingSent();

        $this->names[self::INSIDE] = ['93.184.216.34'];
        app(SentryVerifier::class)->verify($owner);
        Http::assertSentCount(1);
    }

    #[Test]
    public function push_and_sign_in_do_not_where_a_name_of_theirs_is_made_to_lead_there(): void
    {
        $this->names += ['oauth2.googleapis.com' => [self::AT], 'www.googleapis.com' => [self::AT], 'appleid.apple.com' => [self::AT], 'fcm.googleapis.com' => [self::AT]];
        $key = openssl_pkey_new(['private_key_bits' => 2048]);
        self::assertNotFalse($key);
        openssl_pkey_export($key, $pem);
        $file = (string) tempnam(sys_get_temp_dir(), 'fcm');
        file_put_contents($file, json_encode(['project_id' => 'invented', 'client_email' => 'push@invented.example', 'private_key' => $pem]));

        try {
            (new GoogleServiceAccount($file))->accessToken();
            self::fail('push went inside');
        } catch (AddressRefused $e) {
            self::assertSame(AddressRefused::NOT_PUBLIC, $e->reason);
        } finally {
            unlink($file);
        }

        Cache::flush();
        $keys = new ReflectionMethod(FederatedToken::class, 'keySet');

        foreach ((new \ReflectionClassConstant(FederatedToken::class, 'KEYS'))->getValue() as $provider => $address) {
            self::assertSame([], $keys->invoke(app(FederatedToken::class), $provider));
        }

        Http::assertNothingSent();
    }

    #[Test]
    public function the_gateway_of_the_models_does_not_though_it_stands_on_a_private_network(): void
    {
        self::assertTrue(AiGateway::mayCallFrom('http://10.20.30.6:4000', 'http://10.20.30.6:4000/v1/models')['ok']);
        $this->names['also-the-odoo.internal'] = [self::AT];

        foreach (['https://'.self::AT, 'http://'.self::AT.':4100', 'https://also-the-odoo.internal'] as $base) {
            self::assertSame(['ok' => false, 'why' => 'that address was opened for something else'], AiGateway::mayCallFrom($base, $base.'/v1/models'), $base);
        }
    }

    #[Test]
    public function a_guard_that_was_made_for_no_account_does_not_and_only_the_client_asks_for_one_that_was(): void
    {
        try {
            HostGuard::fromConfig()->assertSafe('https://'.self::INSIDE.'/');
            self::fail('a guard without an account let it through');
        } catch (UnsafeOdooHostException) {
            Http::assertNothingSent();
        }

        $asks = [];

        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            if (str_contains($file->getContents(), '->forAccount(') && str_contains($file->getContents(), 'HostGuard')) {
                $asks[] = $file->getRelativePathname();
            }
        }

        self::assertSame(['Domain/Odoo/OdooClient.php'], $asks);
    }

    #[Test]
    public function every_place_that_opens_a_connection_is_one_whose_addresses_are_judged(): void
    {
        $open = [];

        foreach (Finder::create()->files()->in(app_path())->name('*.php') as $file) {
            // What sends, and not what is written about it.
            $code = implode('', array_map(static fn (array|string $token): string => is_string($token) ? $token : (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]), token_get_all($file->getContents())));

            if (preg_match('/\bHttp::(?!fake)|HttpFactory|new Client\(|curl_init|fsockopen|stream_socket_client/', $code) === 1) {
                $open[$file->getRelativePathname()] = preg_match('/PublicRequest::class|PublicRequest \$(\w+)\).*\$this->\1->optionsFor\(|PublicAddress::pinnedTo|HostGuard|AiGateway|PrivateHost|WayForResearch::to\(/s', $code) === 1;
            }
        }

        self::assertNotEmpty($open);
        // The way research goes out is judged by the same class as every other public address.
        self::assertStringContainsString('app(PublicRequest::class)->optionsFor($url', (string) file_get_contents(app_path('Domain/Research/Way/WayForResearch.php')));
        self::assertSame([], array_keys(array_filter($open, static fn (bool $judged): bool => ! $judged)), 'these open a connection and ask nobody where it leads');
    }
}
