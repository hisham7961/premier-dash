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
