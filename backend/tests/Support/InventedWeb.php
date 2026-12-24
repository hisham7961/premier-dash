<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Research\BoundedAllowance;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;

/**
 * A small web of invented sites, answered by a real server on this machine.
 *
 * It stands where the operator's way out for research stands: the reader asks it for a tunnel to the
 * address it judged, and inside the tunnel the site of that name answers over TLS. So everything on the
 * way is the real thing, the pinned address, the certificate, the redirect, the packed body, and only the
 * far end is invented. Every name under `example.test` is a site; one without a page answers 404. They all belong to one
 * house, and where a test needs houses that do not depend on each other there are `one.test`, `two.test` and `three.test`.
 *
 *     $this->web(['shop.example.test/p/1' => ['body' => '<h1>Lamp</h1>']]);
 *     $read = $this->readPage('https://shop.example.test/p/1');
 *     $this->asked();   // ['93.184.216.34:443 shop.example.test /robots.txt', '… /p/1']
 *
 * A page is `status`, `headers` and `body`, or `php`: a piece of a program with `$send(string)`, `$asked`
 * (how often the page was asked for before) and `$request` (the lines the reader sent).
 */
trait InventedWeb
{
    use AnswersOverHttp;

    private ?string $webFolder = null;

    /** Long enough for a test that travels, so that a certificate ends only where a test says so. */
    private int $certificateDays = 3_650;

    /** @var list<string> names of invented sites the certificate stands for; a test adds its own before its first site */
    private array $certificateNames = ['example.test', '*.example.test', 'one.test', 'two.test', 'three.test', 'www.youtube.com', 'www.instagram.com'];

    /** @param  array<string, array{status?: int, headers?: array<string, string>, body?: string, php?: string}>  $pages  host and path => what is there; replaces what was there */
    private function web(array $pages): void
    {
        if ($this->webFolder === null) {
            $this->webFolder = sys_get_temp_dir().'/web-'.bin2hex(random_bytes(6));
            mkdir($this->webFolder);
            $this->beforeApplicationDestroyed(function (): void {
                array_map(unlink(...), glob($this->webFolder.'/*') ?: []);
                rmdir($this->webFolder);
            });
            touch($this->webFolder.'/asked');
            $this->certificateIn($this->webFolder);
            config([
                'premier.research.egress_proxy' => 'http://127.0.0.1:'.$this->program(strtr(self::SITES, ['%FOLDER%' => $this->webFolder])),
                'premier.research.egress_authority' => $this->webFolder.'/authority.pem',
                'premier.research.seconds_between' => 0,
            ]);
        }

        $kept = array_map(static fn (array $page): array => [...$page, 'body' => base64_encode($page['body'] ?? '')], $pages);
        file_put_contents($this->webFolder.'/pages.new', json_encode($kept, JSON_THROW_ON_ERROR));
        rename($this->webFolder.'/pages.new', $this->webFolder.'/pages.json');
    }

    /** @return list<string> address of the tunnel, host and path of every request, in their order */
    private function asked(): array
    {
        return file($this->webFolder.'/asked', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
    }

    private function readPage(string $address, int $maxAge = 0, int $pages = 20, int $renders = 0): PageRead
    {
        return app(PageReader::class)->read(new PageRequest($address, 'comparison', $maxAge, $renders > 0), BoundedAllowance::forPages($pages, $renders));
    }

    private function certificateIn(string $folder): void
    {
        file_put_contents($folder.'/openssl.cnf', "[req]\ndistinguished_name=dn\nx509_extensions=v3\n[dn]\n[v3]\nbasicConstraints=critical,CA:TRUE\nsubjectAltName=".implode(',', array_map(static fn (string $one): string => 'DNS:'.$one, $this->certificateNames))."\n");
        $options = ['config' => $folder.'/openssl.cnf', 'digest_alg' => 'sha256', 'private_key_bits' => 2_048, 'private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1', 'x509_extensions' => 'v3'];
        $key = openssl_pkey_new($options);
        $signed = openssl_csr_sign(openssl_csr_new(['commonName' => 'example.test'], $key, $options), null, $key, $this->certificateDays, $options);
        openssl_x509_export($signed, $certificate);
        openssl_pkey_export($key, $secret, null, $options);
        file_put_contents($folder.'/authority.pem', $certificate);
        file_put_contents($folder.'/site.pem', $certificate.$secret);
    }

    private const SITES = <<<'PHP'
        $folder = '%FOLDER%';
        $at = stream_socket_server('tcp://127.0.0.1:%PORT%');
        // Each one that comes is served beside the others: a browser holds lines open that it asks nothing on.
        pcntl_signal(SIGCHLD, SIG_IGN);
        $before = static function (string $what) use ($folder): int {
            $kept = fopen($folder.'/counts', 'c+');
            flock($kept, LOCK_EX);
            $counts = json_decode((string) stream_get_contents($kept), true) ?: [];
            $times = $counts[$what] ?? 0;
            ftruncate($kept, 0);
            rewind($kept);
            fwrite($kept, json_encode([$what => $times + 1] + $counts));
            fclose($kept);
            return $times;
        };
        $head = static function ($one): string {
            for ($all = ''; ! str_contains($all, "\r\n\r\n");) {
                $more = fread($one, 1);
                if ($more === '' || $more === false) { return ''; }
                $all .= $more;
            }
            return $all;
        };

        while (true) {
            $one = @stream_socket_accept($at, 60);
            if ($one === false) { continue; }
            if (pcntl_fork() !== 0) { fclose($one); continue; }
            stream_set_timeout($one, 5);
            if (preg_match('/^CONNECT (\S+) /', $head($one), $to) !== 1) { exit; }
            fwrite($one, "HTTP/1.1 200 Connection established\r\n\r\n");
            stream_context_set_option($one, ['ssl' => ['local_cert' => $folder.'/site.pem', 'verify_peer' => false]]);
            if (@stream_socket_enable_crypto($one, true, STREAM_CRYPTO_METHOD_TLS_SERVER) !== true) { exit; }
            $request = $head($one);
            if (preg_match('/^(\S+) (\S+) .*?\r\nHost: ([^\r\n]+)/s', $request, $said) !== 1) { exit; }
            [, $method, $path, $host] = $said;
            file_put_contents($folder.'/asked', $to[1].' '.$host.' '.($method === 'GET' ? '' : $method.' ').$path."\n", FILE_APPEND);
            $pages = json_decode(file_get_contents($folder.'/pages.json'), true);
            $page = $pages[$host.$path] ?? ['status' => 404, 'body' => ''];
            $asked = $before($host.$path);
            $send = static fn (string $bytes): bool => @fwrite($one, $bytes) === strlen($bytes);

            if (isset($page['php'])) {
                eval($page['php']);
            } else {
                $body = base64_decode($page['body']);
                $lines = ['HTTP/1.1 '.($page['status'] ?? 200).' Said', 'Connection: close', 'Content-Length: '.strlen($body)];
                foreach (($page['headers'] ?? []) + ['Content-Type' => 'text/html; charset=utf-8'] as $name => $value) { $lines[] = $name.': '.$value; }
                $send(implode("\r\n", $lines)."\r\n\r\n".$body);
            }

            @fclose($one);
            exit;
        }
        PHP;
}
