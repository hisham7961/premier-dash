<?php

declare(strict_types=1);

namespace App\Domain\Connect\Reading;

use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Manifest\Place;

/**
 * Turns pages the way a manifest names. Where the next one begins is a small value that can be kept and gone on with.
 * A page that comes twice, a mark that stands still and an end that does not fit what was told are no end.
 */
final readonly class Pages
{
    /** @param  array<string, mixed>  $told */
    public function __construct(private array $told, private int $size) {}

    /** Where the first page begins. */
    public function first(): ?int
    {
        return match ($this->told['kind']) {
            'number' => (int) ($this->told['from'] ?? 1),
            'offset' => 0,
            default => null,
        };
    }

    /**
     * What the place it stands at puts into the question.
     *
     * @param  scalar|array<string, scalar>|null  $at
     * @return array{words: array<string, scalar|null>, turned: array<string, scalar>|null, more: array<string, scalar|null>}
     */
    public function put(mixed $at): array
    {
        $param = $this->told['param'] ?? null;
        $more = is_string($param) && ! is_array($at) ? [$param => $at] : [];

        if (is_string($this->told['size'] ?? null)) {
            $more[$this->told['size']] = $this->size;
        }

        return match ($this->told['kind']) {
            'number' => ['words' => ['page' => $at], 'turned' => null, 'more' => $more],
            'offset' => ['words' => ['offset' => $at], 'turned' => null, 'more' => $more],
            'cursor' => ['words' => ['cursor' => $at], 'turned' => null, 'more' => $more],
            'link', 'address' => ['words' => [], 'turned' => is_array($at) ? $at : null, 'more' => []],
            default => ['words' => [], 'turned' => null, 'more' => []],
        };
    }

    /**
     * Where the next page begins, or null where this was the last.
     *
     * @param  scalar|array<string, scalar>|null  $at
     * @param  int  $rows  how many this page had
     * @param  int  $soFar  how many came with this one
     * @return scalar|array<string, scalar>|null
     */
    public function next(Call $asked, Reply $reply, mixed $at, int $rows, int $soFar): mixed
    {
        // Named and not told, the size of the whole is not known, and a part of it would pass for all of it.
        if (isset($this->told['of']) && $reply->body !== [] && $this->toldNumber($reply) === null) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
        }

        $next = match ($this->told['kind']) {
            'number' => $this->goesOn($reply, $rows, $soFar, (int) $at - (int) ($this->told['from'] ?? 1) + 1) ? (int) $at + 1 : null,
            'offset' => $this->goesOn($reply, $rows, $soFar, intdiv((int) $at, max(1, $this->size)) + 1) ? (int) $at + $rows : null,
            'cursor' => $this->cursor($reply),
            'link' => $this->address($asked, self::linked((string) ($reply->headers['link'] ?? ''))),
            'address' => $this->address($asked, $this->told($reply, 'next')),
            default => null,
        };

        if ($next !== null && $next === $at) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'cursor_stands_still');
        }

        return $next;
    }

    /** How many rows the provider says there are in all, where it says so. */
    public function toldRows(Reply $reply): ?int
    {
        $of = $this->toldNumber($reply);

        return $of !== null && ($this->told['of_is'] ?? 'rows') === 'rows' ? $of : null;
    }

    /** Of the pages or of the rows, whichever is told. */
    public function toldNumber(Reply $reply): ?int
    {
        $of = isset($this->told['of']) ? $this->told($reply, 'of') : null;

        return is_int($of) || (is_string($of) && ctype_digit($of)) ? (int) $of : null;
    }

    private function goesOn(Reply $reply, int $rows, int $soFar, int $pages): bool
    {
        $of = $this->toldNumber($reply);
        $isOfPages = ($this->told['of_is'] ?? 'rows') === 'pages';

        // An empty page is the end of a list that does not say how long it is. One that has more pages has not ended.
        if ($rows === 0 && $isOfPages && $of !== null && $pages < $of) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'total_does_not_fit');
        }

        return match (true) {
            $rows === 0 => false,
            $of === null => $rows >= $this->size,
            $isOfPages => $pages < $of,
            default => $soFar < $of,
        };
    }

    private function cursor(Reply $reply): string|int|null
    {
        $next = $this->told($reply, 'next');
        $next = $next === '' ? null : $next;

        if (isset($this->told['more']) && $reply->body !== []) {
            $isMore = match ($this->told($reply, 'more')) {
                true, 1, '1', 'true' => true, false, 0, '0', 'false' => false, default => null
            };

            // Whether there is more is told, and where there is, also from where.
            if ($isMore === null || ($isMore && $next === null)) {
                throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
            }

            if (! $isMore) {
                return null;
            }
        }

        return $next === null || is_string($next) || is_int($next) ? $next : throw new Refused(Refused::NOT_AN_ANSWER, 'other_shape');
    }

    /**
     * The only thing ever taken out of an answer to ask on with: the words of the query of the next page, and only where
     * the address is the one that was asked.
     *
     * @return array<string, string>|null
     */
    private function address(Call $asked, mixed $next): ?array
    {
        if ($next === null || $next === '') {
            return null;
        }

        $parts = is_string($next) ? parse_url($next) : false;

        // Some give the path alone, or write it in other letters. It is compared and never taken: we ask at our own.
        if (! is_array($parts) || (isset($parts['host']) && (strtolower($parts['host']) !== $asked->host || ($parts['scheme'] ?? '') !== 'https'))
            || isset($parts['port']) || isset($parts['user']) || isset($parts['pass']) || strcasecmp(rawurldecode($parts['path'] ?? ''), rawurldecode($asked->path)) !== 0 || ! isset($parts['query'])) {
            throw new Refused(Refused::NOT_AN_ANSWER, 'next_elsewhere');
        }

        $words = [];

        foreach (explode('&', $parts['query']) as $pair) {
            [$name, $value] = array_map(urldecode(...), [...explode('=', $pair, 2), '']);

            if ($name !== '') {
                $words[$name] = $value;
            }
        }

        return $words;
    }

    private static function linked(string $header): ?string
    {
        foreach (preg_split('/,\s*(?=<)/', $header) ?: [] as $one) {
            if (preg_match('/^\s*<([^>]*)>\s*;.*\brel\s*=\s*"?(?:[^";]*\s)?next(?:\s[^"]*)?"?/i', $one, $met) === 1) {
                // One provider always names a next page and says beside it whether anything stands there.
                return preg_match('/;\s*results\s*=\s*"?false\b/i', $one) === 1 ? null : $met[1];
            }
        }

        return null;
    }

    private function told(Reply $reply, string $what): mixed
    {
        return is_array($reply->body) ? Place::read($this->told[$what])->in($reply->body, [], $reply->body)[1] : null;
    }
}
