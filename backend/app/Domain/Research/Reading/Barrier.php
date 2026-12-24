<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\PageRead;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Way\Arrival;
use App\Domain\Research\Why;

/**
 * Whether a site shows its door instead of its page: a sign-in, a riddle, a bill or a guard.
 *
 * It is told and never tried: there is nothing here that could answer one. A page that names a captcha
 * on a form for comments is a page, so the marks of a guard count only where there is little else.
 */
final class Barrier
{
    private const SIGN_IN_PATH = '~(?:^|/)(?:log-?in|sign-?in|signin|auth|sso|oauth2?|account/login|accounts/login|session/new|checkpoint)(?:[/?.]|$)~i';

    private const GUARD = '~cf-chl|challenge-platform|cdn-cgi/challenge|px-captcha|_pxhd|datadome|incapsula|imperva|distil_|akam/|perimeterx|just a moment\.\.\.|checking your browser|verify(?:ing)? (?:that )?you are (?:a )?human|unusual traffic~i';

    private const RIDDLE = '~g-recaptcha|h-captcha|cf-turnstile|captcha|are you a robot|not a robot|لست روبوت|رمز التحقق المرئي~iu';

    /** Words shown, under which a page is mostly its door. */
    private const LITTLE = 1_200;

    /** @return array{string, string}|null state and reason of an answer that brings no page */
    public static function byStatus(Arrival $arrival): ?array
    {
        $status = $arrival->status;
        $guards = $arrival->header('cf-mitigated') !== '' || $arrival->header('x-datadome') !== ''
            || preg_match(self::GUARD, substr($arrival->body, 0, 65_536)) === 1;
        $asksARiddle = preg_match(self::RIDDLE, substr($arrival->body, 0, 65_536)) === 1;

        return match (true) {
            $status >= 200 && $status < 300 && ! in_array($status, [202, 204, 205, 206], true) => null,
            in_array($status, [401, 407], true) => [PageRead::BLOCKED, Why::LOGIN],
            $status === 402 => [PageRead::BLOCKED, Why::PAY_WALL],
            $status === 404 => [PageRead::GONE, Why::NOT_FOUND],
            $status === 410 => [PageRead::GONE, Why::TAKEN_DOWN],
            $guards => [PageRead::BLOCKED, Why::GUARDED],
            in_array($status, [403, 429], true) && $asksARiddle => [PageRead::BLOCKED, Why::CAPTCHA],
            $status === 429 => [PageRead::FAILED, Why::TOO_OFTEN],
            in_array($status, [403, 451], true) => [PageRead::BLOCKED, Why::FORBIDDEN],
            $status === 503 && $arrival->wait() !== null => [PageRead::FAILED, Why::TOO_OFTEN],
            $status >= 500 => [PageRead::FAILED, Why::SERVER_ERROR],
            default => [PageRead::FAILED, Why::NOT_UNDERSTOOD],
        };
    }

    /**
     * Whether a site wants to be left alone, or could not answer: then the wait it named holds, and the
     * errors in a row count one more. A riddle on a page that was given out is about that page alone.
     *
     * @param  array{string, string|null}|null  $no  how the reading ended where it brought no page
     */
    public static function isASetback(Arrival $arrival, ?array $no): bool
    {
        // Our own way out says nothing about the site, and what no page came for is told by its reason.
        $brought = $arrival->no ?? self::byStatus($arrival);

        return ($brought !== null && $brought[0] === PageRead::FAILED && $brought[1] !== Why::WAY_OUT)
            || in_array($arrival->status, [429, 503], true)
            || ($brought[1] ?? null) === Why::CAPTCHA
            || ($no[1] ?? null) === Why::GUARDED;
    }

    /** Whether a site sends the reader from a page to its sign-in. */
    public static function isASignIn(Address $next, Address $asked): bool
    {
        return self::leadsToASignIn($next) && ! self::leadsToASignIn($asked);
    }

    /**
     * @param  string  $shown  the words of the page a reader sees
     * @return array{string, string}|null
     */
    public static function onPage(string $html, string $shown, bool $isFree): ?array
    {
        if (! $isFree) {
            return [PageRead::BLOCKED, Why::PAY_WALL];
        }

        if (mb_strlen($shown) > self::LITTLE) {
            return null;
        }

        $isShort = mb_strlen($shown) < self::LITTLE / 3;

        return match (true) {
            preg_match(self::GUARD, $html) === 1 && $isShort => [PageRead::BLOCKED, Why::GUARDED],
            preg_match(self::RIDDLE, $html) === 1 && $isShort => [PageRead::BLOCKED, Why::CAPTCHA],
            preg_match('/<input\b[^>]*\btype\s*=\s*["\']?password/i', $html) === 1 => [PageRead::BLOCKED, Why::LOGIN],
            default => null,
        };
    }

    private static function leadsToASignIn(Address $address): bool
    {
        return preg_match(self::SIGN_IN_PATH, explode('?', $address->path)[0]) === 1 || preg_match('/^(?:login|signin|accounts?|auth|sso)\./', $address->host) === 1;
    }
}
