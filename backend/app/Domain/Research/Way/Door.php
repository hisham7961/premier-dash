<?php

declare(strict_types=1);

namespace App\Domain\Research\Way;

use App\Domain\Research\PageRead;
use App\Domain\Research\Why;
use App\Domain\Support\AddressRefused;
use App\Domain\Support\CappedBody;
use Closure;
use DateTimeImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Throwable;

/**
 * The one place where research goes out to the public web.
 *
 * It asks for a page and for nothing else: there is no other method, no body, no cookie and no sign-in. It
 * says who it is. Each redirect is a request of its own, which whoever called agrees to and whose
 * address is looked up, judged and pinned anew. What arrives ends at the ceiling.
 */
final class Door
{
    /** The name a robots file can speak to. */
    public static function reader(): string
    {
        return (string) config('premier.research.reader');
    }

    public static function signature(): string
    {
        $contact = trim((string) config('premier.research.contact'));

        return self::reader().'/1.0'.($contact === '' ? '' : ' (+'.$contact.')');
    }

    /**
     * @param  Closure(Address): ?array{string, string}  $mayGo  asked before each hop; an answer ends the way
     * @param  array<string, string>  $headers
     */
    public function get(Address $address, int $ceiling, Closure $mayGo, array $headers = []): Arrival
    {
        $began = hrtime(true);
        $hops = 0;

        while (true) {
            $arrival = $this->ask($address, $ceiling, $hops === 0 ? $headers : [], $hops, $began);
            $isRedirect = $arrival->no === null && in_array($arrival->status, [301, 302, 303, 307, 308], true);

            if (! $isRedirect) {
                return $arrival;
            }

            $next = $address->to($arrival->header('location'));
            $no = match (true) {
                $arrival->header('location') === '' => [PageRead::FAILED, Why::REDIRECT_NOWHERE],
                $next === null => [PageRead::REFUSED, Why::NOT_AN_ADDRESS],
                $hops >= (int) config('premier.research.max_redirects') => [PageRead::FAILED, Why::TOO_MANY_REDIRECTS],
                default => $mayGo($next),
            };

            if ($no !== null || $next === null) {
                return new Arrival($address, $no, $arrival->status, hops: $hops, milliseconds: $arrival->milliseconds);
            }

            $address = $next;
            $hops++;
        }
    }

    /** @param  array<string, string>  $headers */
    private function ask(Address $address, int $ceiling, array $headers, int $hops, int $began): Arrival
    {
        $page = new CappedBody($ceiling);
        $no = static fn (string $state, string $why, int $bytes = 0): Arrival => new Arrival(
            $address, [$state, $why], hops: $hops, bytes: $bytes, milliseconds: self::since($began),
        );
        $left = (int) config('premier.research.timeout_seconds') - intdiv(self::since($began), 1_000);

        if ($left < 1) {
            return $no(PageRead::FAILED, Why::TIMED_OUT);
        }

        try {
            $way = WayForResearch::to($address->url);
            $response = Http::withOptions([
                ...$way,
                'curl' => ($way['curl'] ?? []) + [CURLOPT_CERTINFO => true],
                ...$page->options(),
                'decode_content' => 'gzip, deflate',
            ])
                ->withHeaders(['Accept' => 'text/html, application/xhtml+xml, application/xml;q=0.9, */*;q=0.5', ...$headers])
                ->withUserAgent(self::signature())
                ->connectTimeout(min($left, 10))
                ->timeout($left)
                ->get($address->url);
        } catch (AddressRefused $e) {
            return match ($e->reason) {
                AddressRefused::DOES_NOT_RESOLVE => $no(PageRead::FAILED, Why::NAME_UNKNOWN),
                AddressRefused::NOT_ENCRYPTED => $no(PageRead::REFUSED, Why::NOT_ENCRYPTED),
                default => $no(PageRead::REFUSED, Why::LEADS_INSIDE),
            };
        } catch (InvalidArgumentException) {
            return $no(PageRead::FAILED, Why::WAY_OUT);
        } catch (Throwable $e) {
            return $page->overflowed() ? $no(PageRead::REFUSED, Why::TOO_LARGE, $ceiling) : $no(PageRead::FAILED, self::whatBroke($e));
        }

        return $this->taken($response, $page, $address, $hops, $began);
    }

    private function taken(Response $response, CappedBody $page, Address $address, int $hops, int $began): Arrival
    {
        $body = $page->of($response);
        $headers = array_map(static fn (array $said): string => trim(implode(', ', $said)), $response->headers());

        return new Arrival(
            $address,
            $body === null ? [PageRead::REFUSED, Why::TOO_LARGE] : null,
            $response->status(),
            (string) $body,
            array_change_key_case($headers),
            $hops,
            $body === null ? $page->ceiling : strlen($body),
            self::since($began),
            certificateUntil: self::certificateOf($response),
        );
    }

    private static function certificateOf(Response $response): ?DateTimeImmutable
    {
        // Such a proxy opens what passes and shows a certificate of its own.
        if (config('premier.research.egress_by_name')) {
            return null;
        }

        $said = $response->handlerStats()['certinfo'][0]['Expire date'] ?? null;
        $at = is_string($said) ? strtotime($said) : false;

        return $at === false ? null : new DateTimeImmutable('@'.$at);
    }

    /** In a word of ours. What a client says can hold a name inside the network or a sign-in to a proxy. */
    private static function whatBroke(Throwable $e): string
    {
        // @redaction-exempt: one number is read from it, and none of its words are kept.
        $code = preg_match('/cURL error (\d+)/', $e->getMessage(), $said) === 1 ? (int) $said[1] : 0;

        return match ($code) {
            CURLE_OPERATION_TIMEOUTED => Why::TIMED_OUT,
            CURLE_COULDNT_CONNECT, CURLE_COULDNT_RESOLVE_PROXY => Why::NO_CONNECTION,
            CURLE_SSL_CACERT, CURLE_SSL_PEER_CERTIFICATE, CURLE_SSL_CONNECT_ERROR => Why::CERTIFICATE,
            default => Why::BROKEN_OFF,
        };
    }

    private static function since(int $began): int
    {
        return intdiv(hrtime(true) - $began, 1_000_000);
    }
}
