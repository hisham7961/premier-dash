<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Ai\Attachments\Scanning\ClamAvScanner;
use App\Domain\Support\PrivateHost;
use App\Providers\AppServiceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

/**
 * Nothing of this platform travels in the clear, and no setting can make it.
 *
 * The first two settings below are the ones an operator forgets. A server that follows the
 * instructions gets both right; the point is the server that did not.
 */
final class EncryptedInTransitTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every place that opens a connection to another machine, and what holds it to https.
     *
     * @var array<string, string>
     */
    private const OPENS_A_CONNECTION = [
        'Domain/Access/FederatedToken.php' => 'two addresses written in the class',
        'Domain/Ai/Attachments/Scanning/ClamAvScanner.php' => 'its language has no encryption, so a private network alone: a_file_is_not_sent_to_a_scanner_outside_a_private_network, below',
        'Domain/Ai/Control/GatewayProbe.php' => 'the assistant\'s own gateway, which AiGateway allows on a private network alone',
        'Domain/Ai/Gateway/AiChat.php' => 'the same gateway, asked of AiGateway before every call',
        'Domain/Ai/Gateway/AiTranscribe.php' => 'the same gateway, asked of AiGateway before every call',
        'Domain/Connect/Way/Line.php' => 'its address is written with https in Written, from a host and a path, and a link to a further page without it is refused: TheReaderTest::the_next_page_is_taken_only_at_the_same_place',
        'Domain/Notifications/Push/FcmPushTransport.php' => 'one address written in the class',
        'Domain/Notifications/Push/GoogleServiceAccount.php' => 'one address written in the class',
        'Domain/Odoo/OdooClient.php' => 'HostGuard refuses by name: AuthorizedHostTest::an_authorised_host_is_still_refused_over_http',
        'Domain/Odoo/ProviderFactory.php' => 'hands the connection to OdooClient and opens none',
        'Domain/Platform/SentryForwarder.php' => 'refuses by name: SentryForwarderTest::a_dsn_that_is_not_https_is_refused',
        'Domain/Platform/SentryVerifier.php' => 'the address SentryForwarder has already judged',
        'Domain/Research/Search/SearchService.php' => 'two addresses written in the class',
        'Domain/Research/Way/BrowserService.php' => 'the browser beside the platform, inside alone: RenderedPageTest::the_browser_is_asked_inside_and_never_where_an_account_was_let_in',
        'Domain/Research/Way/Door.php' => 'an address of research begins with https or is none: ReadingAPageTest::an_address_that_is_not_a_public_page_is_refused_before_anything_is_asked',
        'Domain/Workforce/Academy/Judging/AskedForReal.php' => 'opens none: it gives AiChat its own client back while a case is judged, and AiGateway is asked before every call',
        'Domain/Workforce/Academy/Judging/Doing.php' => 'opens none: it reads what a client was asked',
        'Domain/Workforce/Academy/Judging/PreparedModel.php' => 'opens none: it answers with prepared words, and refuses every other address',
        'Domain/Workforce/Academy/Place/TakenBack.php' => 'opens none: while a trial lasts it puts one in the place of the client that refuses every address',
    ];

    /**
     * The names of the XML vocabularies a file is written in.
     *
     * They are spelt like addresses, `http` included, because the standards that gave them out did
     * so. They are written into a file and compared as text, and are never opened: whoever uses one
     * may not be on the list above.
     *
     * @var list<string>
     */
    private const NAMES_OF_A_VOCABULARY = [
        'http://schema.org/False',
        'http://www.w3.org/1999/xhtml', 'http://www.w3.org/1999/xlink',
        'http://www.w3.org/2001/XMLSchema', 'http://www.w3.org/2001/XMLSchema-instance',
        'http://www.xbrl.org/2003/arcrole/summation-item', 'http://www.xbrl.org/2003/instance',
        'http://www.xbrl.org/2003/iso4217', 'http://www.xbrl.org/2003/linkbase',
        'http://www.xbrl.org/2013/inlineXBRL',
        'http://xbrl.org/2005/xbrldt', 'http://xbrl.org/2006/xbrldi', 'http://xbrl.org/int/dim/arcrole/',
    ];

    /** @return array<string, array{string, string|null, bool|null}> */
    public static function environments(): array
    {
        return [
            'production, told to' => ['production', 'true', true],
            'production, told not to' => ['production', 'false', true],
            'production, told nothing' => ['production', null, true],
            'a developer\'s machine' => ['local', 'false', false],
        ];
    }

    #[Test]
    #[DataProvider('environments')]
    public function the_session_cookie_of_a_server_in_production_is_never_sent_in_the_clear(string $environment, ?string $setting, ?bool $secure): void
    {
        self::assertSame($secure, $this->withEnvironment(
            ['APP_ENV' => $environment, 'SESSION_SECURE_COOKIE' => $setting],
            static fn (): mixed => (require config_path('session.php'))['secure'],
        ));
    }

    #[Test]
    public function an_address_written_in_production_is_an_encrypted_one(): void
    {
        config(['app.url' => 'http://dashboard.example.test']);
        self::assertStringStartsWith('http://', url('/exports'));

        $this->app->detectEnvironment(static fn (): string => 'production');
        (new AppServiceProvider($this->app))->boot();

        self::assertStringStartsWith('https://', url('/exports'));
        self::assertStringStartsWith('https://', route('api.v1.exports.index'));
    }

    #[Test]
    public function a_browser_that_came_in_encrypted_is_told_to_stay_that_way(): void
    {
        foreach (['https://localhost/', 'https://localhost/api/v1/companies'] as $address) {
            $this->get($address)->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }
    }

    #[Test]
    public function every_place_that_opens_a_connection_is_listed_with_what_holds_it_to_https(): void
    {
        $found = [];
        $clear = [];
        $names = [];

        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(app_path(), \FilesystemIterator::SKIP_DOTS)) as $file) {
            $name = str_replace(app_path().'/', '', (string) $file);
            // Without comments, which may name an address or a call that is not made.
            $code = implode('', array_map(
                static fn (array|string $token): string => is_array($token) ? (in_array($token[0], [T_COMMENT, T_DOC_COMMENT], true) ? '' : $token[1]) : $token,
                token_get_all((string) file_get_contents((string) $file)),
            ));

            if (preg_match('/\bHttp::(?!fake|assert)\w+\(|\bcurl_exec\(|\bfsockopen\(|\bstream_socket_client\(|\bHttp\\\\Client\\\\(?:Factory|PendingRequest)\b/', $code) === 1 && ! str_starts_with($name, 'Providers/')) {
                $found[] = $name;
            }

            preg_match_all('~([\'"])(http://(?!localhost|127\.0\.0\.1).*?)\1~', $code, $written);

            if (array_diff($written[2], self::NAMES_OF_A_VOCABULARY) !== []) {
                $clear[] = $name;
            } elseif ($written[2] !== []) {
                $names[] = $name;
            }
        }

        sort($found);
        self::assertSame(array_keys(self::OPENS_A_CONNECTION), $found, 'Say what holds a new connection to https.');
        self::assertSame([], $clear, 'an address that is not encrypted is written in the code');
        self::assertSame([], array_intersect($names, $found), 'a class that names an XML vocabulary opens connections too, so the name may be opened');
    }

    /** The gateway of the assistant and the malware scanner are spoken to without encryption, so nobody outside may stand between. */
    #[Test]
    #[TestWith(['litellm', true])]
    #[TestWith(['LOCALHOST', true])]
    #[TestWith(['127.0.0.1', true])]
    #[TestWith(['[::1]', true])]
    #[TestWith(['10.1.2.3', true])]
    #[TestWith(['172.16.0.4', true])]
    #[TestWith(['192.168.1.9', true])]
    #[TestWith(['[fd00::1]', true])]
    #[TestWith(['clamav.internal', true])]
    #[TestWith(['scanner.example.com', false])]
    #[TestWith(['203.0.113.7', false])]
    #[TestWith(['169.254.169.254', false])]
    #[TestWith(['2001:4860:4860::8888', false])]
    #[TestWith(['', false])]
    public function a_host_is_private_where_only_a_private_network_can_reach_it(string $host, bool $private): void
    {
        self::assertSame($private, PrivateHost::is($host));
    }

    #[Test]
    #[TestWith(['203.0.113.7:3310'])]
    #[TestWith(['scanner.example.com'])]
    public function a_file_is_not_sent_to_a_scanner_outside_a_private_network(string $address): void
    {
        Log::spy();

        self::assertTrue((new ClamAvScanner($address, 1))->scan(__FILE__)->isWaiting());
        Log::shouldHaveReceived('warning')->with('The malware scanner is not on a private network, so no file is sent to it and every file is held.')->once();
    }

    /**
     * @param  array<string, string|null>  $values
     * @param  callable(): mixed  $read
     */
    private function withEnvironment(array $values, callable $read): mixed
    {
        $before = [];

        foreach ($values as $key => $value) {
            $before[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key)];
            unset($_SERVER[$key], $_ENV[$key]);
            putenv($key);

            if ($value !== null) {
                $_SERVER[$key] = $_ENV[$key] = $value;
                putenv("{$key}={$value}");
            }
        }

        try {
            return $read();
        } finally {
            foreach ($before as $key => [$server, $env, $process]) {
                unset($_SERVER[$key], $_ENV[$key]);
                $process === false ? putenv($key) : putenv("{$key}={$process}");

                if ($server !== null) {
                    $_SERVER[$key] = $server;
                }

                if ($env !== null) {
                    $_ENV[$key] = $env;
                }
            }
        }
    }
}
