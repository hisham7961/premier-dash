<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\Allowance;
use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\Extraction\Extractor;
use App\Domain\Research\PageRead;
use App\Domain\Research\ReadsDocuments;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Rules\Pace;
use App\Domain\Research\Rules\RobotsDesk;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Way\Arrival;
use App\Domain\Research\Way\Door;
use App\Domain\Research\Why;
use App\Models\ResearchHost;
use Closure;

/**
 * What stands between a public address and its words, whoever asks: the rules at every hop, the turn at
 * the host, the request, and reading what arrived. Whether anything is kept is for the one who asked.
 */
final class Approach
{
    /** What another try a moment later may bring. */
    private const PASSES = [Why::NO_CONNECTION, Why::BROKEN_OFF, Why::SERVER_ERROR];

    public function __construct(
        private readonly KillSwitch $switch,
        private readonly HostRules $rules,
        private readonly RobotsDesk $robots,
        private readonly Pace $pace,
        private readonly Door $door,
        private readonly Extractor $extractor,
        private readonly ReadsDocuments $papers,
    ) {}

    /**
     * Whether an address may be asked for now: its robots file, a turn at its host, and once the wait for
     * that is over the switch and the rules again. Whoever stopped something meanwhile has stopped it.
     *
     * @return array{string, string}|null
     */
    public function mayAsk(Address $address, ResearchHost $host, Allowance $allowance): ?array
    {
        if ($host->rests_until?->isFuture() === true) {
            return [PageRead::PAUSED, Why::HOST_RESTS];
        }

        $robots = $this->robots->of($host);

        return match (true) {
            is_array($robots) => $robots,
            ! $robots->allows($address->path) => [PageRead::REFUSED, Why::ROBOTS],
            default => $this->turnAt($address, $host, $allowance),
        };
    }

    /**
     * The last thing before a request, also one of the browser.
     *
     * @return array{string, string}|null
     */
    public function turnAt(Address $address, ResearchHost $host, Allowance $allowance): ?array
    {
        $no = $this->pace->turnAt($host, $this->robots->kept($host)?->secondsBetween, $allowance);
        $off = $no === null ? $this->switch->whyNot() : null;

        return match (true) {
            $no !== null => $no,
            $off !== null => [PageRead::PAUSED, $off],
            default => $this->rules->whyNot($address),
        };
    }

    /** What the answer of a site means for asking it again. An answer that is neither a page nor an error changes nothing. */
    public function tellPace(Arrival $arrival, Extracted|array $read): void
    {
        $no = is_array($read) ? $read : null;
        $host = $this->rules->of($arrival->address->host);
        $brought = $arrival->no ?? Barrier::byStatus($arrival);

        if (Barrier::isASetback($arrival, $no)) {
            $this->pace->wentWrong($host, (string) ($no[1] ?? Why::TOO_OFTEN), $arrival->wait());
        } elseif ($brought === null ? ! in_array($no[1] ?? null, [Why::CAPTCHA, Why::LOGIN, Why::PAY_WALL], true) : $brought[0] === PageRead::GONE) {
            $this->pace->wentWell($host);
        }
    }

    /**
     * @param  array<string, string>  $marks
     * @param  int|null  $ceiling  the most bytes, where a paper may be larger than a page
     * @param  (Closure(Address): ?array{string, string})|null  $also  what whoever asks holds against an address it is sent on to
     */
    public function ask(Address $address, ResearchHost $host, array $marks, Allowance $allowance, ?int $ceiling = null, ?Closure $also = null): Arrival
    {
        $tries = 1 + max(0, (int) config('premier.research.retries'));

        while (true) {
            $arrival = $this->door->get($address, max(1, $ceiling ?? (int) config('premier.research.max_bytes')), fn (Address $next): ?array => ($also === null ? null : $also($next)) ?? $this->mayGoOn($next, $address, $host, $allowance), $marks);
            $why = ($arrival->no ?? Barrier::byStatus($arrival))[1] ?? null;

            if (--$tries < 1 || ! in_array($why, self::PASSES, true) || $arrival->wait() !== null || $this->turnAt($address, $host, $allowance) !== null) {
                return $arrival;
            }
        }
    }

    /** @return array{string, string}|null */
    public function mayGoOn(Address $next, Address $asked, ResearchHost $host, Allowance $allowance): ?array
    {
        $off = $this->switch->whyNot();

        if ($off !== null) {
            return [PageRead::PAUSED, $off];
        }

        if (Barrier::isASignIn($next, $asked)) {
            return [PageRead::BLOCKED, Why::LOGIN];
        }

        $no = $next->hasNoEnd() ? [PageRead::REFUSED, Why::ENDLESS] : $this->rules->whyNot($next);

        if ($no !== null) {
            return $no;
        }

        // Within one host the way on belongs to the same turn.
        return $next->host === $host->host
            ? ($this->robots->kept($host)?->allows($next->path) === true ? null : [PageRead::REFUSED, Why::ROBOTS])
            : $this->mayAsk($next, $this->rules->of($next->host), $allowance);
    }

    /**
     * What stands on it. The time this takes is taken from the allowance like the time of the request.
     *
     * @return Extracted|array{string, string}
     */
    public function extracted(Arrival $arrival, ResearchHost $host, Allowance $allowance, bool $readsPapers = false): Extracted|array
    {
        $began = hrtime(true);

        try {
            return $this->read($arrival, $host, $readsPapers);
        } finally {
            $seconds = intdiv(hrtime(true) - $began, 1_000_000_000);
            $seconds > 0 && $allowance->take(Allowance::SECONDS, $seconds);
        }
    }

    /** @return Extracted|array{string, string} */
    private function read(Arrival $arrival, ResearchHost $host, bool $readsPapers): Extracted|array
    {
        $file = KindOfFile::of($arrival->body, $arrival->header('content-type'), $arrival->header('content-disposition'), max(1, (int) config('premier.research.max_bytes')), $readsPapers);

        if ($file->kind === KindOfFile::PDF) {
            return $this->paper($file->body, $arrival, $host);
        }

        $text = $file->kind === null ? null : PlainWords::of($file->body, $arrival->header('content-type'));

        if ($file->kind === null || $text === null || str_contains($text, "\0")) {
            return $file->no ?? [PageRead::FAILED, Why::LETTERS_UNKNOWN];
        }

        $read = $this->extractor->read($file->kind, $text, $arrival->address, $arrival->headers, $host->excerpt_length ?? (int) config('premier.research.excerpt_length'));

        if ($read === null) {
            return [PageRead::FAILED, Why::NOT_UNDERSTOOD];
        }

        $read = $arrival->isWhole ? $read : $read->with(Extracted::STILL_LOADING);

        return $read->isReserved ? [PageRead::REFUSED, Why::RESERVED]
            : ($file->kind === KindOfFile::HTML ? Barrier::onPage($text, $read->wording, $read->isFree) : null) ?? $read;
    }

    /** @return Extracted|array{string, string} */
    private function paper(string $bytes, Arrival $arrival, ResearchHost $host): Extracted|array
    {
        $paper = $this->papers->read($bytes);

        if ($paper->words === null) {
            return [PageRead::REFUSED, $paper->why ?? Why::NOT_UNDERSTOOD];
        }

        $read = $this->extractor->read(KindOfFile::PDF, $paper->words, $arrival->address, $arrival->headers, $host->excerpt_length ?? (int) config('premier.research.excerpt_length'));

        return match (true) {
            $read === null => [PageRead::FAILED, Why::NOT_UNDERSTOOD],
            $read->isReserved => [PageRead::REFUSED, Why::RESERVED],
            default => $paper->isCut ? $read->with(Extracted::CUT_SHORT) : $read,
        };
    }
}
