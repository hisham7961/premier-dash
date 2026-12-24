<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Support\CappedBody;
use App\Domain\Support\PublicAddress;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AnswersOverHttp;
use Tests\TestCase;

/** What a request does on the wire, asked of the real client and a real server on this machine. */
final class OutgoingConnectionTest extends TestCase
{
    use AnswersOverHttp;

    #[Test]
    public function a_request_goes_to_the_address_it_was_tied_to_and_still_names_the_host(): void
    {
        $port = $this->serverSaying('echo $_SERVER["HTTP_HOST"];');
        $address = "http://no-such-name.example.test:{$port}/";

        $answer = Http::withOptions(PublicAddress::pinnedTo($address, ['127.0.0.1']))->timeout(5)->get($address);

        self::assertSame("no-such-name.example.test:{$port}", $answer->body());
    }

    #[Test]
    public function a_proxy_the_server_names_is_not_asked(): void
    {
        $port = $this->serverSaying('echo "straight";');
        $address = "http://no-such-name.example.test:{$port}/";
        $before = getenv('http_proxy');
        putenv('http_proxy=http://127.0.0.1:9');

        try {
            $answer = Http::withOptions(PublicAddress::pinnedTo($address, ['127.0.0.1']))->timeout(5)->get($address);
        } finally {
            putenv($before === false ? 'http_proxy' : 'http_proxy='.$before);
        }

        self::assertSame('straight', $answer->body());
    }

    /** The operator's own way out is asked for the address that was judged. The name travels inside the tunnel. */
    #[Test]
    public function the_way_out_the_operator_named_is_asked_for_the_judged_address_and_never_for_the_name(): void
    {
        $note = (string) tempnam(sys_get_temp_dir(), 'asked');
        $port = $this->tunnelThatNotes($note);
        config(['services.way_out.proxy' => "http://127.0.0.1:{$port}"]);
        $address = 'http://no-such-name.example.test:8080/vat';

        $answer = Http::withOptions(PublicAddress::pinnedTo($address, ['2606:4700::1111', '93.184.216.34']))->timeout(5)->get($address);

        self::assertSame('through', $answer->body());
        self::assertStringStartsWith('CONNECT 93.184.216.34:8080 ', (string) file_get_contents($note));
        self::assertStringContainsString("GET /vat HTTP/1.1\r\nHost: no-such-name.example.test:8080", (string) file_get_contents($note));
        unlink($note);

        // An Odoo that was opened inside the operator's network is not the proxy's to reach.
        $inside = PublicAddress::pinnedTo('https://odoo.example.test/', ['10.20.30.15']);
        self::assertSame(['', [CURLOPT_RESOLVE => ['odoo.example.test:443:10.20.30.15']]], [$inside['proxy'], $inside['curl']]);

        // What cannot be read is refused, and does not go straight out instead.
        config(['services.way_out.proxy' => 'the proxy next door']);
        $this->expectExceptionMessage('OUTGOING_PROXY');
        PublicAddress::pinnedTo($address, ['93.184.216.34']);
    }

    #[Test]
    public function an_endless_page_is_cut_off_at_the_ceiling_while_it_arrives(): void
    {
        // 100 MB in pieces, with a note of how much went out. No length is declared.
        $note = tempnam(sys_get_temp_dir(), 'sent');
        $port = $this->serverSaying('for ($i = 1; $i <= 1600; $i++) { echo str_repeat("a", 65536); flush();
            file_put_contents('.var_export($note, true).', (string) ($i * 65536)); }');

        $this->assertCutOff($port);

        usleep(200_000);
        $sent = (int) file_get_contents($note);
        unlink($note);
        self::assertLessThan(20_000_000, $sent, 'the server went on sending after the ceiling');
    }

    #[Test]
    public function a_page_that_unpacks_into_a_large_one_is_cut_off_at_the_same_ceiling(): void
    {
        $this->assertCutOff($this->serverSaying('header("Content-Encoding: gzip"); echo gzencode(str_repeat("a", 5000000));'));
    }

    #[Test]
    public function a_page_of_exactly_the_ceiling_is_kept_whole(): void
    {
        $port = $this->serverSaying('echo str_repeat("b", 100000);');
        $page = new CappedBody(100_000);
        $answer = Http::withOptions($page->options())->timeout(5)->get("http://127.0.0.1:{$port}/");

        self::assertFalse($page->overflowed());
        self::assertSame(str_repeat('b', 100_000), $page->of($answer));
    }

    /** A proxy for one request, which writes down what it was asked and answers for whoever is behind it. */
    private function tunnelThatNotes(string $note): int
    {
        return $this->program('$at = stream_socket_server("tcp://127.0.0.1:'.'%PORT%'.'"); while (($one = stream_socket_accept($at, 20)) !== false) {'
            .'$read = static function () use ($one) { $all = ""; while (! str_contains($all, "\r\n\r\n")) { $more = fread($one, 8192); if ($more === "" || $more === false) { break; } $all .= $more; } return $all; };'
            .'if (($asked = $read()) === "") { fclose($one); continue; } fwrite($one, "HTTP/1.1 200 Connection established\r\n\r\n");'
            .'file_put_contents('.var_export($note, true).', $asked.$read()); fwrite($one, "HTTP/1.1 200 OK\r\nContent-Length: 7\r\nConnection: close\r\n\r\nthrough"); fclose($one); }');
    }

    private function assertCutOff(int $port): void
    {
        $page = new CappedBody(100_000);

        try {
            Http::withOptions($page->options())->timeout(20)->get("http://127.0.0.1:{$port}/");
            self::fail('the whole page was taken in');
        } catch (ConnectionException|RequestException) {
            self::assertTrue($page->overflowed());
        }
    }
}
