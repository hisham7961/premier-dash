<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Exceptions;

/**
 * A request that never got an answer, and what stopped it.
 *
 * Everything below the HTTP conversation arrived here as `OdooTimeoutException` — a name that does
 * not resolve, a connection refused, a certificate that does not verify and a request that
 * genuinely ran out of time. All four are raised by Guzzle as one `ConnectionException`, so one
 * exception class was a reasonable reading of the transport and a poor reading of the problem.
 *
 * They send an owner to four different places. A name that does not resolve is a typo in the
 * address or a tenant that no longer exists, and no amount of waiting fixes either. A certificate
 * that does not verify is a proxy in front of Odoo, and continuing anyway would be continuing over
 * a connection somebody can read. A refused connection is a server that is down. Only the last of
 * the four is a timeout, and only the last two are worth retrying — which matters, because a
 * synchronisation reads thirty datasets and a permanent fault retried thirty times is thirty
 * identical failures with the cause buried in the first.
 *
 * `errorCode` is therefore one of `dns_failure`, `tls_failure`, `connection_refused`,
 * `network_failure` or `timeout`, and `Sync\SyncFailure` says what each means and whether it
 * recurs — named in prose and not imported, because the dependency runs the other way: the sync
 * module reads this one, and `ARCHITECTURE.md` §2 does not give this one the sync module. This class replaces `OdooTimeoutException` outright rather than sitting beside
 * it: two classes for one transport, one of them raised and one of them not, is how a reader comes
 * to believe a timeout is still a thing this code tells apart from a refusal.
 */
final class OdooTransportException extends OdooException
{
    /**
     * What cURL calls each failure, by number, mapped to what this platform calls it.
     *
     * The numbers rather than the words: cURL's messages are localised and have been reworded
     * between releases, and the numbers have been stable for twenty years. Guzzle puts them in the
     * message as "cURL error N:", which is the only place the cause survives — `ConnectionException`
     * itself carries no code.
     *
     *   6  CURLE_COULDNT_RESOLVE_HOST
     *   7  CURLE_COULDNT_CONNECT
     *   28 CURLE_OPERATION_TIMEDOUT
     *   35 CURLE_SSL_CONNECT_ERROR
     *   51 CURLE_PEER_FAILED_VERIFICATION
     *   58 CURLE_SSL_CERTPROBLEM
     *   60 CURLE_SSL_CACERT
     *   77 CURLE_SSL_CACERT_BADFILE
     *
     * @var array<int, string>
     */
    private const BY_CURL_CODE = [
        6 => 'dns_failure',
        7 => 'connection_refused',
        28 => 'timeout',
        35 => 'tls_failure',
        51 => 'tls_failure',
        58 => 'tls_failure',
        60 => 'tls_failure',
        77 => 'tls_failure',
    ];

    /**
     * Phrases to fall back on where cURL is not the transport.
     *
     * PHP's stream wrapper, and any Guzzle handler that is not cURL, phrase the same failures in
     * words. Matched after the numbers and never instead of them.
     *
     * @var array<string, string>
     */
    private const BY_PHRASE = [
        'could not resolve' => 'dns_failure',
        'name or service not known' => 'dns_failure',
        'nodename nor servname' => 'dns_failure',
        'connection refused' => 'connection_refused',
        'certificate' => 'tls_failure',
        'ssl' => 'tls_failure',
        'timed out' => 'timeout',
        'timeout' => 'timeout',
    ];

    public function __construct(string $message, string $errorCode, array $context = [], ?\Throwable $previous = null)
    {
        parent::__construct(
            $message,
            $errorCode,
            $context,
            // A name that does not resolve and a certificate that does not verify are settings, not
            // weather. Retrying them spends requests to learn the same thing again, and — on a
            // synchronisation — buries the cause under twenty-nine repetitions of itself.
            retryable: ! in_array($errorCode, ['dns_failure', 'tls_failure'], true),
            previous: $previous,
        );
    }

    /**
     * Read the cause out of a transport failure's own words.
     *
     * Given the **redacted** message, which is what the caller holds: cURL's "error N:" marker is
     * not a credential and survives redaction, so there is never a reason to keep the raw text.
     *
     * Answers `network_failure` when it cannot tell, which is honest and retryable: a transport
     * failure nobody has classified is more likely to be weather than a setting, and treating it as
     * permanent would stop a schedule for a reason nobody has written down.
     */
    public static function classify(string $message): string
    {
        if (preg_match('/cURL error (\d+)/i', $message, $matches) === 1) {
            $code = (int) $matches[1];

            if (isset(self::BY_CURL_CODE[$code])) {
                return self::BY_CURL_CODE[$code];
            }
        }

        $lower = mb_strtolower($message);

        foreach (self::BY_PHRASE as $phrase => $category) {
            if (str_contains($lower, $phrase)) {
                return $category;
            }
        }

        return 'network_failure';
    }
}
