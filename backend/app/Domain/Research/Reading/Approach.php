<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\Allowance;
use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\Extraction\Extractor;
use App\Domain\Research\PageRead;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Rules\Pace;
use App\Domain\Research\Rules\RobotsDesk;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Way\Arrival;
use App\Domain\Research\Way\Door;
use App\Domain\Research\Why;
use App\Models\ResearchHost;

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
    ) {}

    /**
     * Whether an address may be asked for now: its robots file, and a turn at its host.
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
            default => $this->pace->turnAt($host, $robots->secondsBetween, $allowance),
        };
    }

    /** @param  array<string, string>  $marks */
    public function ask(Address $address, ResearchHost $host, array $marks, Allowance $allowance): Arrival
    {
        $tries = 1 + max(0, (int) config('premier.research.retries'));

        while (true) {
            $arrival = $this->door->get($address, max(1, (int) config('premier.research.max_bytes')), fn (Address $next): ?array => $this->mayGoOn($next, $address, $host, $allowance), $marks);
            $why = ($arrival->no ?? Barrier::byStatus($arrival))[1] ?? null;

            if (--$tries < 1 || ! in_array($why, self::PASSES, true) || $arrival->wait() !== null || $this->switch->whyNot() !== null
                || $this->pace->turnAt($host, $this->robots->kept($host)?->secondsBetween, $allowance) !== null) {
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

    /** @return Extracted|array{string, string} */
    public function extracted(Arrival $arrival, ResearchHost $host): Extracted|array
    {
        $file = KindOfFile::of($arrival->body, $arrival->header('content-type'), $arrival->header('content-disposition'), max(1, (int) config('premier.research.max_bytes')));
        $text = $file->kind === null ? null : PlainWords::of($file->body, $arrival->header('content-type'));

        if ($file->kind === null || $text === null || str_contains($text, "\0")) {
            return $file->no ?? [PageRead::FAILED, Why::LETTERS_UNKNOWN];
        }

        $read = $this->extractor->read($file->kind, $text, $arrival->address, $arrival->headers, $host->excerpt_length ?? (int) config('premier.research.excerpt_length'));

        if ($read === null) {
            return [PageRead::FAILED, Why::NOT_UNDERSTOOD];
        }

        return $read->isReserved ? [PageRead::REFUSED, Why::RESERVED]
            : ($file->kind === KindOfFile::HTML ? Barrier::onPage($text, $read->wording, $read->isFree) : null) ?? $read;
    }
}
