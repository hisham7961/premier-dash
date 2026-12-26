<?php

declare(strict_types=1);

namespace App\Domain\Connect\Hooks;

use App\Domain\Connect\Manifest\Messages;
use App\Models\ConnectHookRefusal as Refusal;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Holds the signature of a message against the bytes that came, before anything of them is read. Every comparison takes
 * the same time whatever is wrong, and the moment counts only once the signature is good.
 */
final class Signature
{
    /** Several may stand in one header while the provider changes its secret; nobody needs more. */
    private const MOST_MARKS = 5;

    /**
     * @param  array<string, string>  $headers  by name in small letters
     * @param  list<string>  $secrets  the one that holds, and the one before while messages signed with it are on their way
     */
    public static function judge(Messages $told, array $headers, string $body, #[\SensitiveParameter] array $secrets, CarbonImmutable $now): Judged
    {
        [$marks, $moment] = self::marks($told, $headers);
        $over = $told->isTheMomentSigned ? ($moment ?? '').'.'.$body : $body;
        $isGood = false;

        // Asked for every secret and every mark, whatever the first of them said.
        foreach ($secrets as $secret) {
            $expected = $told->kind === 'token' ? $secret : hash_hmac(substr($told->kind, 5), $over, $secret, $told->as === 'base64');
            $expected = $told->kind !== 'token' && $told->as === 'base64' ? base64_encode($expected) : $expected;

            foreach ($marks as $mark) {
                $isGood = hash_equals(hash('sha256', $expected), hash('sha256', $told->kind !== 'token' && $told->as === 'hex' ? strtolower($mark) : $mark)) || $isGood;
            }
        }

        if (! $isGood) {
            return new Judged($marks === [] ? Refusal::NOT_SIGNED : Refusal::SIGNED_WRONGLY);
        }

        if (! $told->tellsAMoment()) {
            return new Judged(null);
        }

        $at = self::moment($moment);

        if ($at === null) {
            return new Judged(Refusal::MOMENT_MISSING);
        }

        $off = (int) round($now->diffInSeconds($at));

        return abs($off) > $told->within ? new Judged(Refusal::MOMENT_OFF, $at, max(-2_000_000_000, min(2_000_000_000, $off))) : new Judged(null, $at);
    }

    /** The work of judging one, done for nobody: a door that is not there takes as long as one that is. */
    public static function judgeNothing(string $body): void
    {
        hash_equals(hash('sha256', hash_hmac('sha256', $body, 'nobody')), hash('sha256', ''));
    }

    /**
     * @param  array<string, string>  $headers
     * @return array{0: list<string>, 1: ?string}
     */
    private static function marks(Messages $told, array $headers): array
    {
        $given = trim($headers[strtolower($told->header)] ?? '');
        $moment = $told->moment === null ? null : trim($headers[strtolower($told->moment)] ?? '');
        $marks = [];

        if ($told->parts === null) {
            $marks = [$given];
        } else {
            foreach (array_slice(explode(',', $given), 0, 20) as $part) {
                [$name, $value] = [...explode('=', trim($part), 2), ''];

                if ($name === $told->parts['mark']) {
                    $marks[] = $value;
                } elseif ($told->parts['moment'] !== null && $name === $told->parts['moment']) {
                    $moment ??= $value;
                }
            }
        }

        $marks = array_map(static fn (string $mark): string => $told->before !== '' && str_starts_with($mark, $told->before) ? substr($mark, strlen($told->before)) : ($told->before === '' ? $mark : ''), $marks);

        return [array_slice(array_values(array_filter($marks, static fn (string $mark): bool => $mark !== '')), 0, self::MOST_MARKS), $moment === '' ? null : $moment];
    }

    private static function moment(?string $given): ?CarbonImmutable
    {
        if ($given === null) {
            return null;
        }

        if (preg_match('/^\d{9,11}(\.\d{1,9})?$/D', $given) === 1) {
            return CarbonImmutable::createFromTimestampUTC((int) $given);
        }

        if (preg_match('/^\d{12,14}$/D', $given) === 1) {
            return CarbonImmutable::createFromTimestampMsUTC((int) $given);
        }

        if (preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d(:\d\d(\.\d{1,9})?)?(Z|[+-]\d\d:?\d\d)$/D', $given) !== 1) {
            return null;
        }

        try {
            return CarbonImmutable::parse($given)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
