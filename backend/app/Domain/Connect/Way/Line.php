<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Support\AddressRefused;
use App\Domain\Support\CappedBody;
use App\Domain\Support\PublicRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use SensitiveParameter;
use Throwable;

/**
 * The only place of the center that opens a connection. It looks a name up once, judges every address of it, ties the
 * request to them, follows no redirect and stops at a ceiling. It knows no address inside and no exception for one.
 *
 * It judges no answer and may be used by nobody but the gate and by what gets a right for it.
 */
final class Line
{
    /** Who asks, told to every provider alike and with nothing of the owner in it. */
    public const READER = 'PremierDash/1.0';

    public const SECONDS = 30;

    public const SECONDS_TO_CONNECT = 10;

    /** For a file somebody made, which is longer than an answer. */
    public const SECONDS_TO_FETCH = 120;

    public function __construct(private readonly PublicRequest $request) {}

    /**
     * @param  array<string, string>  $headers
     *
     * @throws Refused without a word of the address, the header or the body: a client's own message has all of them
     */
    public function ask(string $method, string $address, array $headers, ?string $body, int $ceiling): Raw
    {
        $page = new CappedBody($ceiling);
        $began = hrtime(true);
        $response = $this->send($method, $address, $headers, $body, $page, ['decode_content' => 'gzip, deflate'], self::SECONDS);

        return self::raw($response, $page->of($response), $began);
    }

    /**
     * A file, written down as it came. Nothing goes along but the address itself, and what came is not in the answer: only
     * its beginning, by which one sees what it is.
     *
     * @throws Refused
     */
    public function fetch(#[SensitiveParameter] string $address, string $into, int $ceiling): Raw
    {
        $page = new CappedBody($ceiling);
        $began = hrtime(true);
        $response = $this->send('GET', $address, [], null, $page, ['decode_content' => false], self::SECONDS_TO_FETCH);
        $came = $response->toPsrResponse()->getBody();
        $came->isSeekable() && $came->rewind();
        $file = fopen($into, 'wb');
        $long = 0;
        $begins = '';

        while (! $page->overflowed() && ! $came->eof() && $long <= $ceiling) {
            $piece = $came->read(65_536);
            $long += strlen($piece);
            $begins = strlen($begins) < 4_096 ? $begins.substr($piece, 0, 4_096) : $begins;
            fwrite($file, $piece);
        }

        fclose($file);

        return self::raw($response, $page->overflowed() || $long > $ceiling ? null : $begins, $began);
    }

    /**
     * @param  array<string, string>  $headers
     * @param  array<string, mixed>  $more
     */
    private function send(string $method, #[SensitiveParameter] string $address, array $headers, ?string $body, CappedBody $page, array $more, int $seconds): Response
    {

        try {
            $way = $this->request->optionsFor($address);
        } catch (AddressRefused $e) {
            throw $e->reason === AddressRefused::DOES_NOT_RESOLVE ? new Refused(Refused::THEIR_FAULT, 'name_unknown') : new Refused(Refused::NOT_ASKED, $e->reason);
        } catch (Throwable) {
            throw new Refused(Refused::NOT_ASKED, 'way_out');
        }

        try {
            $pending = Http::withOptions([...$way, ...$page->options(), ...$more])
                ->withHeaders($headers)
                ->withUserAgent(self::READER)
                ->connectTimeout(self::SECONDS_TO_CONNECT)
                ->timeout($seconds);

            return $method === 'POST'
                ? $pending->withBody((string) $body, $headers['Content-Type'] ?? 'application/json')->post($address)
                : $pending->get($address);
        } catch (Throwable $e) {
            throw $page->overflowed() ? new Refused(Refused::NOT_AN_ANSWER, 'too_large') : new Refused(Refused::THEIR_FAULT, self::whatBroke($e));
        }
    }

    private static function raw(Response $response, ?string $body, int $began): Raw
    {
        return new Raw(
            $response->status(),
            array_change_key_case(array_map(static fn (array $said): string => trim(implode(', ', $said)), $response->headers())),
            $body,
            intdiv(hrtime(true) - $began, 1_000_000),
        );
    }

    private static function whatBroke(Throwable $e): string
    {
        // @redaction-exempt: one number is read from it, and none of its words are kept.
        $code = preg_match('/cURL error (\d+)/', $e->getMessage(), $said) === 1 ? (int) $said[1] : 0;

        return match ($code) {
            CURLE_OPERATION_TIMEOUTED => 'timed_out',
            CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_PROXY => 'no_connection',
            CURLE_SSL_CACERT, CURLE_SSL_PEER_CERTIFICATE, CURLE_SSL_CONNECT_ERROR => 'certificate',
            CURLE_PARTIAL_FILE => 'cut_off',
            default => 'broken_off',
        };
    }
}
