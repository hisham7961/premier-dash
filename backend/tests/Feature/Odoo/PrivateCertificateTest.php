<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\PrivateNetwork\TrustedCertificate;
use App\Domain\Support\PublicAddress;
use App\Models\OdooPrivateDestination;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use OpenSSLAsymmetricKey;
use OpenSSLCertificate;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Which certificate an Odoo inside is let through on, asked of the real client and a real server.
 *
 * The case that matters is another machine at the same address: a network of containers can be numbered
 * like the company's own, and then something answers that nobody meant.
 */
final class PrivateCertificateTest extends TestCase
{
    private const HOST = 'erp.company.example';

    /** @var list<resource> */
    private array $processes = [];

    private string $folder = '';

    #[Test]
    public function the_certificate_of_an_own_authority_is_trusted_for_that_address(): void
    {
        [$authority, $authorityKey] = $this->authority('Company authority');
        [$pem, $kind, $wrong] = TrustedCertificate::read($this->pem($authority), self::HOST);
        self::assertSame([OdooPrivateDestination::AUTHORITY, null], [$kind, $wrong]);

        $port = $this->serving(...$this->certificate(self::HOST, $authority, $authorityKey));
        self::assertSame('odoo', $this->ask($port, $pem));

        // Another authority of the same name, and no authority of ours at all.
        [$stranger] = $this->authority('Company authority');
        $this->assertNotTrusted($port, $this->pem($stranger));
        $this->assertNotTrusted($port, null);
    }

    #[Test]
    public function a_certificate_of_the_same_authority_for_another_name_is_refused(): void
    {
        [$authority, $authorityKey] = $this->authority('Company authority');

        $this->assertNotTrusted($this->serving(...$this->certificate('printer.company.example', $authority, $authorityKey)), $this->pem($authority));
    }

    #[Test]
    public function the_certificate_of_the_server_itself_is_a_pin(): void
    {
        [$authority, $authorityKey] = $this->authority('Company authority');
        $first = $this->certificate(self::HOST, $authority, $authorityKey);
        [$pem, $kind, $wrong] = TrustedCertificate::read($this->pem($first[0]), self::HOST);
        self::assertSame([OdooPrivateDestination::SERVER, null], [$kind, $wrong]);

        self::assertSame('odoo', $this->ask($this->serving(...$first), $pem));
        // The same authority signs another one for the same name, and it is not the pinned one.
        $this->assertNotTrusted($this->serving(...$this->certificate(self::HOST, $authority, $authorityKey)), $pem);
    }

    #[Test]
    public function what_is_pasted_is_read_before_it_is_kept(): void
    {
        [$authority, $authorityKey] = $this->authority('Company authority');
        [$server, $key] = $this->certificate(self::HOST, $authority, $authorityKey);
        openssl_pkey_export($key, $private);

        $said = static fn (string $pasted): ?string => TrustedCertificate::read($pasted, self::HOST)[2];
        self::assertSame('certificate_is_a_private_key', $said($this->pem($server).$private));
        self::assertSame('certificate_is_a_chain', $said($this->pem($server).$this->pem($authority)));
        self::assertSame('certificate_names_another_host', $said($this->pem($this->certificate('printer.company.example', $authority, $authorityKey)[0])));
        self::assertSame('certificate_is_unreadable', $said("-----BEGIN CERTIFICATE-----\nAAAA\n-----END CERTIFICATE-----"));
        self::assertNull($said($this->pem($this->certificate('*.company.example', $authority, $authorityKey)[0])));
        self::assertStringNotContainsString('PRIVATE', (string) TrustedCertificate::read($this->pem($server), self::HOST)[0]);
    }

    #[Test]
    public function the_certificate_the_server_showed_is_known_afterwards(): void
    {
        [$authority, $authorityKey] = $this->authority('Company authority');
        [$server, $key] = $this->certificate(self::HOST, $authority, $authorityKey);
        $address = 'https://'.self::HOST.':'.$this->serving($server, $key);
        $options = PublicAddress::pinnedTo($address, ['127.0.0.1']) + ['verify' => $this->fileOf($this->pem($authority))];
        $options['curl'] += [CURLOPT_CERTINFO => true];

        $shown = TrustedCertificate::shownIn(Http::withOptions($options)->timeout(5)->get($address)->handlerStats());

        self::assertSame(openssl_x509_fingerprint($server, 'sha256'), $shown['sha256']);
        self::assertTrue($shown['until']?->isFuture());
        self::assertSame(['sha256' => null, 'until' => null], TrustedCertificate::shownIn([]));
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    private function fileOf(?string $pem): string|true
    {
        return TrustedCertificate::checkedAgainst(new OdooPrivateDestination(['certificate' => $pem]));
    }

    private function ask(int $port, ?string $pem): string
    {
        $address = 'https://'.self::HOST.":{$port}/";

        return Http::withOptions(PublicAddress::pinnedTo($address, ['127.0.0.1']) + ['verify' => $this->fileOf($pem)])->timeout(5)->get($address)->body();
    }

    private function assertNotTrusted(int $port, ?string $pem): void
    {
        try {
            $this->ask($port, $pem);
            self::fail('a certificate nobody trusts was accepted');
        } catch (ConnectionException $e) {
            self::assertStringContainsString('SSL', $e->getMessage());
        }
    }

    private function pem(OpenSSLCertificate $certificate): string
    {
        openssl_x509_export($certificate, $pem);

        return (string) $pem;
    }

    /** @return array{OpenSSLCertificate, OpenSSLAsymmetricKey} */
    private function authority(string $name): array
    {
        return $this->made($name, 'basicConstraints=critical,CA:TRUE'."\n".'keyUsage=critical,keyCertSign', null, null);
    }

    /** @return array{OpenSSLCertificate, OpenSSLAsymmetricKey} */
    private function certificate(string $host, OpenSSLCertificate $by, OpenSSLAsymmetricKey $with): array
    {
        return $this->made($host, 'basicConstraints=CA:FALSE'."\n".'subjectAltName=DNS:'.$host, $by, $with);
    }

    /** @return array{OpenSSLCertificate, OpenSSLAsymmetricKey} */
    private function made(string $name, string $extensions, ?OpenSSLCertificate $by, ?OpenSSLAsymmetricKey $with): array
    {
        $settings = $this->folder().'/'.bin2hex(random_bytes(4)).'.cnf';
        file_put_contents($settings, "[req]\ndistinguished_name=dn\n[dn]\n[v3]\n{$extensions}\n");
        $options = ['config' => $settings, 'digest_alg' => 'sha256', 'private_key_bits' => 2048, 'x509_extensions' => 'v3'];

        $key = openssl_pkey_new($options);
        self::assertInstanceOf(OpenSSLAsymmetricKey::class, $key);
        $request = openssl_csr_new(['commonName' => $name], $key, $options);
        self::assertNotFalse($request);
        $certificate = openssl_csr_sign($request, $by, $with ?? $key, 30, $options, random_int(1, PHP_INT_MAX));
        self::assertInstanceOf(OpenSSLCertificate::class, $certificate);

        return [$certificate, $key];
    }

    /** A server that shows this certificate and answers "odoo". */
    private function serving(OpenSSLCertificate $certificate, OpenSSLAsymmetricKey $key): int
    {
        openssl_pkey_export($key, $private);
        $name = $this->folder().'/'.bin2hex(random_bytes(4));
        file_put_contents($name.'.pem', $this->pem($certificate).$private);
        file_put_contents($name.'.php', '<?php
            $context = stream_context_create(["ssl" => ["local_cert" => $argv[1]]]);
            $server = stream_socket_server("tcp://127.0.0.1:0", $code, $why, STREAM_SERVER_BIND | STREAM_SERVER_LISTEN, $context);
            echo substr(strrchr(stream_socket_get_name($server, false), ":"), 1), "\n";
            while (true) {
                $one = @stream_socket_accept($server, 60);
                if ($one === false) { exit; }
                if (@stream_socket_enable_crypto($one, true, STREAM_CRYPTO_METHOD_TLS_SERVER) === true) {
                    fread($one, 8192);
                    fwrite($one, "HTTP/1.1 200 OK\r\nContent-Length: 4\r\nConnection: close\r\n\r\nodoo");
                }
                fclose($one);
            }');

        $process = proc_open([PHP_BINARY, $name.'.php', $name.'.pem'], [1 => ['pipe', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes);
        self::assertIsResource($process);
        $this->processes[] = $process;

        return (int) fgets($pipes[1]);
    }

    private function folder(): string
    {
        if ($this->folder === '') {
            $this->folder = sys_get_temp_dir().'/certificates-'.bin2hex(random_bytes(6));
            mkdir($this->folder);
            $this->app->useStoragePath($this->folder);
        }

        return $this->folder;
    }

    #[After]
    protected function takeItAway(): void
    {
        foreach ($this->processes as $process) {
            proc_terminate($process, 9);
            proc_close($process);
        }

        if ($this->folder !== '') {
            (new Filesystem)->deleteDirectory($this->folder);
        }
    }
}
