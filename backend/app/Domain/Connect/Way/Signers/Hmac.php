<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way\Signers;

use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\SignsARequest;
use App\Domain\Connect\Way\Written;

/**
 * A keyed digest over what is asked. Under `with` the manifest says what is signed (`over`: a text with the places
 * {method} {path} {query} {body} {moment}), with which secret (`key`), how it is written (`as`) and where it goes
 * (`to`, and `moment_to` for the moment). A name that begins with `?` goes into the query.
 */
final class Hmac implements SignsARequest
{
    /** What of the question itself can be signed. */
    public const OVER = ['method', 'path', 'query', 'body', 'moment'];

    public function headers(Call $call, array $secrets, array $settings): array
    {
        $moment = ($settings['moment'] ?? 'unix') === 'ms' ? (string) now()->getTimestampMs() : (string) now()->getTimestamp();
        $over = strtr((string) ($settings['over'] ?? '{body}'), [
            '{method}' => strtoupper($call->method), '{path}' => $call->path, '{query}' => Written::query($call->query),
            '{body}' => Written::body($call->body, $call->bodyAs), '{moment}' => $moment,
        ]);
        $raw = hash_hmac('sha256', $over, $secrets[$settings['key'] ?? 'secret'] ?? '', true);

        return array_filter([
            (string) ($settings['to'] ?? 'X-Signature') => ($settings['as'] ?? 'hex') === 'base64' ? base64_encode($raw) : bin2hex($raw),
            (string) ($settings['moment_to'] ?? '') => isset($settings['moment_to']) ? $moment : null,
        ], static fn (?string $one): bool => $one !== null);
    }
}
