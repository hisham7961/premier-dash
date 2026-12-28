<?php

declare(strict_types=1);

namespace App\Domain\Connect\Way;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Manifest\Asked;
use App\Domain\Connect\Manifest\FieldTold;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Place;
use App\Domain\Connect\Reading\Exact;
use App\Domain\Connect\Reading\Table;
use JsonException;

/**
 * Whether what came is an answer. A redirect, a sign-in page that says 200, an error inside a success, a body cut
 * off and another shape than the manifest told are each refused with their own word, and none of them is ever data or
 * a sign that the account does well.
 */
final class Judged
{
    private const JSON = '~^(?:application|text)/(?:[a-z0-9.+-]+\+)?json$~D';

    private const XML = '~^(?:application|text)/(?:[a-z0-9.+-]+\+)?xml$~D';

    private const TABLE = ['text/csv', 'application/csv', 'text/plain', 'text/tab-separated-values', 'application/vnd.ms-excel', 'application/octet-stream'];

    public const LONGEST_WAIT = 86_400;

    public static function of(Manifest $manifest, Asked $asked, Raw $raw): Reply
    {
        $status = $raw->status;

        if ($status >= 300 && $status < 400) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'redirect', $status);
        }

        if (in_array($status, $asked->nothing, true)) {
            return new Reply($status, self::headers($manifest, $raw), [], strlen((string) $raw->body), $raw->ms);
        }

        if ($raw->body === null) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'too_large', $status);
        }

        $isGood = $status >= 200 && $status < 300;
        $body = $raw->body;

        // What does not begin as a packed file is none: a sign-in page in its place is told as what it is.
        if ($isGood && $asked->isPacked && str_starts_with($body, "\x1f\x8b")) {
            $opened = @gzdecode($body, $asked->ceiling);

            if ($opened === false) {
                throw new Refused(Refused::NOT_AN_ANSWER, self::isTooLarge($body, $asked->ceiling) ? 'too_large' : 'cut_off', $status);
            }

            $body = $opened;
        }

        if ($isGood && self::isAPage($raw, $body)) {
            throw new Refused(Refused::NOT_AN_ANSWER, self::whichPage($body), $status);
        }

        if ($isGood && trim($body) === '') {
            throw new Refused(Refused::NOT_AN_ANSWER, 'empty', $status);
        }

        // Told longer than it is: what is missing could be a comma or a million.
        if ($isGood && ! isset($raw->headers['content-encoding']) && ctype_digit((string) ($raw->headers['content-length'] ?? '')) && (int) $raw->headers['content-length'] > strlen($raw->body)) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off', $status);
        }

        $told = match (true) {
            $asked->answer === 'xml' => Xml::read($body),
            $asked->answer === 'json' || ! $isGood => self::told($body),
            default => null,
        };
        $error = is_array($told) ? self::errorIn($manifest->errors, $told, $isGood) : null;

        if (! $isGood) {
            $why = $error[0] ?? $manifest->errors['status'][$status] ?? self::byNumber($status);

            throw new Refused($why, $error[1] ?? null, $status, $why === Refused::TOO_FAST || $status === 503 ? self::wait($manifest, $raw) : null);
        }

        if ($error !== null) {
            throw new Refused($error[0], $error[1], $status, $error[0] === Refused::TOO_FAST ? self::wait($manifest, $raw) : null);
        }

        self::content($asked, $raw, $status);

        if (! in_array($asked->answer, ['json', 'xml'], true)) {
            if ($asked->answer === 'csv') {
                $head = Table::head($body, $asked->table);

                if ($head === [] || array_diff($asked->must, $head) !== []) {
                    throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape', $status);
                }
            }

            return new Reply($status, self::headers($manifest, $raw), $body, strlen($body), $raw->ms);
        }

        if (! is_array($told)) {
            throw new Refused(Refused::NOT_AN_ANSWER, $told === false ? 'cut_off' : 'other_shape', $status);
        }

        self::shape($asked, $told, $status);

        return new Reply($status, self::headers($manifest, $raw), $told, strlen($body), $raw->ms);
    }

    /** A small file can be a huge one, and one that was cut off ends anywhere: it is opened piece by piece until one of both shows. */
    private static function isTooLarge(string $packed, int $ceiling): bool
    {
        $opening = inflate_init(ZLIB_ENCODING_GZIP);
        $long = 0;

        foreach (str_split($packed, 8_192) as $piece) {
            $more = @inflate_add($opening, $piece);

            if ($more === false) {
                return false;
            }

            if (($long += strlen($more)) > $ceiling) {
                return true;
            }
        }

        return false;
    }

    /** @param  array<array-key, mixed>  $told */
    private static function shape(Asked $asked, array $told, int $status): void
    {
        foreach ($asked->must as $must) {
            [$is, $value] = Place::read($must)->in($told, [], $told);

            if (! $is || $value === null || $value === '') {
                throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape', $status);
            }
        }

        if ($asked->rows === null) {
            return;
        }

        $place = Place::read($asked->rows);
        [$isThere, $at] = $place->in($told);
        // In XML a list without anything in it is an element without anything in it.
        $isEmpty = $asked->answer === 'xml' && $isThere && $at === null && ! $asked->isOneRow;
        $isThing = $isThere && is_array($at) && ! array_is_list($at);
        // Asked for by its key, some hand out the thing itself and some a list with the one thing in it.
        $isByKey = str_ends_with($asked->of, '.one');
        $is = $isEmpty || ($asked->isOneRow ? ($asked->isAListInOne ? is_array($at) && array_is_list($at) : $isThing) : ($isByKey && $isThing) || $place->rowsIn($told) !== null || ($asked->mayMissRows && ! $isThere));

        if (! $is) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape', $status);
        }
    }

    private static function content(Asked $asked, Raw $raw, int $status): void
    {
        $kind = strtolower(trim(explode(';', (string) $raw->header('content-type'))[0]));
        $is = match (true) {
            in_array($kind, $asked->toldAs, true) => true,
            $asked->answer === 'json' => preg_match(self::JSON, $kind) === 1,
            $asked->answer === 'xml' => preg_match(self::XML, $kind) === 1,
            $asked->answer === 'csv' => in_array($kind, self::TABLE, true) || $asked->isPacked,
            default => true,
        };

        if (! $is) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'other_content', $status);
        }
    }

    /**
     * What was fetched from where a report lies, told by its status and by how it begins. What is said there speaks of the
     * storage and never of the right an account reads with.
     *
     * @param  ?string  $packed  how it is packed, where it is
     */
    public static function fetched(Raw $raw, string $file, ?string $packed): void
    {
        $status = $raw->status;
        $long = (int) filesize($file);

        match (true) {
            $status >= 300 && $status < 400 => throw new Refused(Refused::NOT_AN_ANSWER, 'redirect', $status),
            // The address holds for some minutes only. Asked for again, the provider hands out another.
            $status !== 200 => throw new Refused(Refused::THEIR_FAULT, 'storage_refused', $status),
            $raw->body === null => throw new Refused(Refused::NOT_AN_ANSWER, 'too_large', $status),
            $long === 0 => throw new Refused(Refused::NOT_AN_ANSWER, 'empty', $status),
            ctype_digit((string) $raw->header('content-length')) && (int) $raw->header('content-length') > $long => throw new Refused(Refused::NOT_AN_ANSWER, 'cut_off', $status),
            $packed !== null && str_starts_with($raw->body, ['gzip' => "\x1f\x8b", 'zip' => "PK\x03\x04"][$packed]) => null,
            self::isAPage($raw, $raw->body) => throw new Refused(Refused::NOT_AN_ANSWER, self::whichPage($raw->body), $status),
            $packed !== null => throw new Refused(Refused::NOT_AN_ANSWER, 'other_content', $status),
            default => null,
        };
    }

    private static function whichPage(string $body): string
    {
        return preg_match('/type\s*=\s*["\']?password|log.?in|sign.?in|تسجيل الدخول/iu', substr($body, 0, 100_000)) === 1 ? 'sign_in_page' : 'page';
    }

    private static function isAPage(Raw $raw, string $body): bool
    {
        return str_contains(strtolower((string) $raw->header('content-type')), 'html')
            || preg_match('/^\s*(?:\xEF\xBB\xBF)?\s*(?:<!--.*?-->\s*)*<(?:!doctype\s+html|html|head|body|script|form)\b/is', substr($body, 0, 4_096)) === 1;
    }

    /** @return mixed what it says, or false where it cannot be read to its end */
    private static function told(string $body): mixed
    {
        try {
            return Exact::json($body);
        } catch (JsonException) {
            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $errors
     * @param  array<array-key, mixed>  $told
     * @return array{0: string, 1: ?string}|null
     */
    private static function errorIn(array $errors, array $told, bool $isGood): ?array
    {
        foreach ((array) ($errors['body'] ?? []) as $rule) {
            [$is, $value] = Place::read($rule['when'])->in($told, [], $told);
            $means = isset($rule['in'])
                ? $is && in_array(FieldTold::plain(is_scalar($value) ? $value : ''), array_map(FieldTold::plain(...), (array) $rule['in']), true)
                : $is && ! in_array($value, [null, false, '', 0, '0', []], true);

            if (! $means) {
                continue;
            }

            $said = isset($rule['says']) ? Place::read($rule['says'])->in($told, [], $told)[1] : $value;
            $code = is_scalar($said) ? FieldTold::plain($said) : null;
            $words = array_change_key_case(array_combine(array_map(strval(...), array_keys((array) ($rule['words'] ?? []))), array_values((array) ($rule['words'] ?? []))));

            // A number of an answer says more than a rule for all errors, and less than their own word for this one.
            if (! $isGood && ! isset($words[$code ?? ''])) {
                continue;
            }

            // Their own word goes on only where somebody wrote it into the manifest. Some repeat the right they were asked with.
            return [$words[$code ?? ''] ?? $rule['is'], match (true) {
                $code === null => null, isset($words[$code]) => $code, default => 'other'
            }];
        }

        return null;
    }

    private static function byNumber(int $status): string
    {
        return match (true) {
            $status === 401 => Refused::AUTHORITY_ENDED,
            $status === 403 => Refused::NOT_ALLOWED,
            $status === 404, $status === 410 => Refused::GONE,
            $status === 429 => Refused::TOO_FAST,
            $status === 408, $status >= 500 => Refused::THEIR_FAULT,
            $status >= 400 => Refused::BAD_QUESTION,
            default => Refused::NOT_AN_ANSWER,
        };
    }

    private static function wait(Manifest $manifest, Raw $raw): ?int
    {
        $said = $raw->header((string) ($manifest->limits['again_after'] ?? 'Retry-After'));

        if ($said === null || $said === '') {
            return null;
        }

        $seconds = preg_match('/^\d{1,9}(?:\.\d+)?$/D', $said) === 1 ? (int) explode('.', $said)[0] + (str_contains($said, '.') ? 1 : 0) : (($at = strtotime($said)) === false ? null : $at - now()->getTimestamp());

        return $seconds === null ? null : max(1, min(self::LONGEST_WAIT, $seconds));
    }

    /** @return array<string, string> only what the manifest reads */
    private static function headers(Manifest $manifest, Raw $raw): array
    {
        $read = array_filter(['link', strtolower((string) ($manifest->limits['left']['header'] ?? '')), strtolower((string) ($manifest->limits['left']['resets'] ?? ''))]);

        return array_intersect_key($raw->headers, array_flip($read));
    }
}
