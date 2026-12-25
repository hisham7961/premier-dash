<?php

declare(strict_types=1);

namespace App\Domain\Support;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * An answer that takes seconds, kept for whoever asks the same thing again while nothing it rests on changed.
 *
 * What it rests on is the caller's to say, as one text that is another one as soon as any of it is: who asks
 * with which rights and what in view, the day, and the version of every record behind the answer. It has to be
 * read before the answer is worked out, so that what changes meanwhile makes the next reader ask again.
 * Whether somebody may have the answer is asked before anybody comes here.
 */
final class KeptAnswer
{
    /** No answer is told for longer, whatever says that nothing changed. */
    public const SECONDS = 600;

    /** Another one as soon as answers are kept in another shape. */
    private const SHAPE = 1;

    /**
     * Only plain data comes out of the cache as it went in. An answer with anything else in it is told and not kept.
     *
     * @template T of array|string
     *
     * @param  Closure(): T  $workOut
     * @return array{0: T, 1: string} the answer, and when it was worked out
     */
    public static function of(string $what, string $rests, Closure $workOut): array
    {
        $key = implode(':', ['kept-answer', self::SHAPE, $what, hash('sha256', $rests), ...array_filter([ReadOnce::mark()])]);
        $held = Cache::get($key);

        if (is_array($held) && isset($held['at'], $held['answer']) && is_string($held['at'])) {
            return [$held['answer'], $held['at']];
        }

        $at = CarbonImmutable::now()->toIso8601String();
        $answer = $workOut();

        if (self::isPlain($answer)) {
            Cache::put($key, ['at' => $at, 'answer' => $answer], self::SECONDS);
        }

        return [$answer, $at];
    }

    private static function isPlain(mixed $value): bool
    {
        return is_array($value) ? array_all($value, self::isPlain(...)) : $value === null || is_scalar($value);
    }
}
