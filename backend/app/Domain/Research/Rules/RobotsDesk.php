<?php

declare(strict_types=1);

namespace App\Domain\Research\Rules;

use App\Domain\Research\PageRead;
use App\Domain\Research\Reading\Barrier;
use App\Domain\Research\Reading\PageKeeper;
use App\Domain\Research\Reading\PlainWords;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Way\Arrival;
use App\Domain\Research\Way\Door;
use App\Domain\Research\Why;
use App\Models\ResearchHost;
use App\Models\ResearchVisit;

/**
 * The robots file of a site, asked for before anything else of it and kept for a day.
 *
 * A site that says it has none lets everybody in. A file that could not be read is not a missing one:
 * nothing is read there until it can be, and it is asked for again within the hour.
 */
final class RobotsDesk
{
    /** What the standard asks a reader to take in at least. A longer file is not read in part. */
    private const CEILING = 524_288;

    private const ASKED_AGAIN_AFTER_MINUTES = 60;

    public function __construct(
        private readonly Door $door,
        private readonly HostRules $rules,
        private readonly KillSwitch $switch,
        private readonly Pace $pace,
        private readonly PageKeeper $keeper,
    ) {}

    /** @return Robots|array{string, string} what the site says, or state and reason where that is not known */
    public function of(ResearchHost $host): Robots|array
    {
        $no = $this->isFresh($host) ? null : $this->read($host);

        return $no ?? $this->kept($host) ?? [PageRead::REFUSED, Why::ROBOTS_UNREADABLE];
    }

    /** What is known without asking: null where nothing is, and where the file could not be read. */
    public function kept(ResearchHost $host): ?Robots
    {
        return match ($host->robots) {
            ResearchHost::ROBOTS_READ => Robots::of((string) $host->robots_text, Door::reader()),
            ResearchHost::ROBOTS_NONE => Robots::none(),
            default => null,
        };
    }

    private function isFresh(ResearchHost $host): bool
    {
        $minutes = $host->robots === ResearchHost::ROBOTS_UNREADABLE ? self::ASKED_AGAIN_AFTER_MINUTES : 60 * max(1, (int) config('premier.research.robots_hours'));

        return $host->robots_read_at?->isAfter(now()->subMinutes($minutes)) === true;
    }

    /** @return array{string, string}|null why the site was not reached at all, which has nothing to do with its file */
    private function read(ResearchHost $host): ?array
    {
        $address = Address::of('https://'.$host->host.'/robots.txt');

        if ($address === null) {
            return [PageRead::REFUSED, Why::NOT_AN_ADDRESS];
        }

        $arrival = $this->door->get($address, self::CEILING, fn (Address $next): ?array => ($why = $this->switch->whyNot()) !== null
            ? [PageRead::PAUSED, $why] : $this->rules->whyNot($next));
        $no = $arrival->no ?? Barrier::byStatus($arrival);

        // Our own switch and our own way out say nothing about the site.
        if ($no !== null && ($no[0] === PageRead::PAUSED || $no[1] === Why::WAY_OUT)) {
            return $no;
        }

        [$robots, $text] = match (true) {
            $no === null => $this->said($arrival),
            in_array($no[1], [Why::NOT_FOUND, Why::TAKEN_DOWN], true) => [ResearchHost::ROBOTS_NONE, null],
            default => [ResearchHost::ROBOTS_UNREADABLE, null],
        };

        $host->update(['robots' => $robots, 'robots_text' => $text, 'robots_read_at' => now()]);
        $this->keeper->note($host, null, ResearchVisit::ROBOTS, $robots === ResearchHost::ROBOTS_UNREADABLE ? [$no[0] ?? PageRead::FAILED, $no[1] ?? Why::NOT_UNDERSTOOD] : [PageRead::READ, null], $arrival);

        if ($robots === ResearchHost::ROBOTS_UNREADABLE && $no !== null && Barrier::isASetback($arrival, $no)) {
            $this->pace->wentWrong($host, (string) $no[1], $arrival->wait());
        }

        return $arrival->no !== null && $arrival->status === 0 ? $no : null;
    }

    /** @return array{string, ?string} */
    private function said(Arrival $arrival): array
    {
        $text = PlainWords::of($arrival->body, $arrival->header('content-type'));

        if ($text === null || str_contains($text, "\0")) {
            return [ResearchHost::ROBOTS_UNREADABLE, null];
        }

        // Many sites answer every unknown address with their front page. That is no file, unless it is a
        // guard who answers.
        if (str_starts_with(ltrim($text), '<')) {
            return [Barrier::onPage($text, '', true) === null ? ResearchHost::ROBOTS_NONE : ResearchHost::ROBOTS_UNREADABLE, null];
        }

        return [ResearchHost::ROBOTS_READ, $text];
    }
}
