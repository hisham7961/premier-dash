<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\Allowance;
use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\Extraction\Extractor;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\RendersPages;
use App\Domain\Research\Rules\HostRules;
use App\Domain\Research\Rules\KillSwitch;
use App\Domain\Research\Rules\Pace;
use App\Domain\Research\Rules\RobotsDesk;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Way\Arrival;
use App\Domain\Research\Way\Door;
use App\Domain\Research\Why;
use App\Models\ResearchHost;
use App\Models\ResearchPage;
use App\Models\ResearchVisit;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Reads one public page in one order: the switch, the rules for the host, a kept copy, the robots file,
 * the pace, the allowance, and only then the web.
 *
 * A kept copy is looked at before pace and allowance, because it costs neither. Everything that keeps a
 * page from being read is told as what it is.
 */
final class WebPageReader implements PageReader
{
    /** How long an answer that brought no page is taken for the answer, in seconds. */
    private const NOT_ASKED_AGAIN_FOR = 3_600;

    /** What another try a moment later may bring. */
    private const PASSES = [Why::NO_CONNECTION, Why::BROKEN_OFF, Why::SERVER_ERROR];

    public function __construct(
        private readonly KillSwitch $switch,
        private readonly HostRules $rules,
        private readonly RobotsDesk $robots,
        private readonly Pace $pace,
        private readonly Door $door,
        private readonly Extractor $extractor,
        private readonly PageKeeper $keeper,
        private readonly ?RendersPages $browser = null,
    ) {}

    public function read(PageRequest $request, Allowance $allowance): PageRead
    {
        $address = Address::of($request->address);
        $off = $this->switch->whyNot();

        if ($off !== null || $address === null) {
            return $this->without(null, $off !== null ? PageRead::PAUSED : PageRead::REFUSED, $off ?? Why::NOT_AN_ADDRESS);
        }

        $no = $address->hasNoEnd() ? [PageRead::REFUSED, Why::ENDLESS] : $this->rules->whyNot($address);
        $host = $this->rules->of($address->host);

        if ($no !== null) {
            $this->keeper->note($host, null, ResearchVisit::PAGE, $no);

            return $this->without(null, ...$no);
        }

        $page = $this->keeper->page($address, $host);
        $kept = $this->kept($page, $host, $address, $request->maxAge);

        if ($kept !== null) {
            return $kept;
        }

        // Two who ask for one page at the same moment are answered by one request.
        $turn = Cache::lock('research-page:'.$page->address_digest, 300);

        if (! $turn->get()) {
            return $this->without($page, PageRead::PAUSED, Why::BEING_READ);
        }

        try {
            return $this->fetched($request, $address, $host, $page, $allowance);
        } finally {
            $turn->release();
        }
    }

    private function kept(ResearchPage $page, ResearchHost $host, Address $address, int $maxAge): ?PageRead
    {
        if ($this->robots->kept($host)?->allows($address->path) === false) {
            return null;
        }

        $at = $page->state === ResearchPage::MOVED ? $page->movedTo : $page;

        if ($at !== null && $at->id !== $page->id) {
            $there = Address::of($at->address);

            // The site it was sent on to may have been closed since.
            if ($there === null || $this->rules->whyNot($there) !== null) {
                return null;
            }
        }

        if (in_array($at?->state, [PageRead::READ, PageRead::UNCHANGED], true)) {
            $version = $at->read_at?->isAfter(now()->subSeconds($maxAge)) === true ? $at->newestVersion() : null;

            return $version === null ? null
                : new PageRead(PageRead::UNCHANGED, Why::KEPT_COPY, $at, $version, $this->keeper->before($version), CarbonImmutable::instance($at->read_at));
        }

        return $at?->state !== null && $at->visited_at?->isAfter(now()->subSeconds(min($maxAge, self::NOT_ASKED_AGAIN_FOR))) === true
            ? $this->without($at, $at->state, $at->reason) : null;
    }

    private function fetched(PageRequest $request, Address $address, ResearchHost $host, ResearchPage $page, Allowance $allowance): PageRead
    {
        $no = $this->mayAsk($address, $host, $allowance);

        if ($no === null && ! $allowance->take(Allowance::PAGES, 1)) {
            $no = [PageRead::OVER_BUDGET, (string) $allowance->why()];
        }

        if ($no !== null) {
            return $this->left($page, $host, $no);
        }

        $last = $page->newestVersion();
        $marks = $last?->extraction === Extractor::VERSION ? array_filter(['If-None-Match' => (string) $page->etag, 'If-Modified-Since' => (string) $page->last_modified]) : [];
        $arrival = $this->ask($address, $host, $marks, $allowance);

        // What the request took is known only now, and may end the allowance.
        $allowance->take(Allowance::BYTES, $arrival->bytes);
        $allowance->take(Allowance::SECONDS, (int) ceil($arrival->milliseconds / 1_000));

        if ($arrival->address->url !== $address->url) {
            $there = $this->rules->of($arrival->address->host);
            $from = $page;
            $page = $this->keeper->page($arrival->address, $there);

            if ($arrival->no === null) {
                $this->keeper->sentOn($from, $page);
            } else {
                $this->keeper->tell($from, $arrival->no[0] === PageRead::PAUSED || $arrival->no[0] === PageRead::OVER_BUDGET ? PageRead::FAILED : $arrival->no[0], $arrival->no[1]);
            }

            $host = $there;
        }

        if ($arrival->status === 304 && $last !== null && $page->id === $last->research_page_id) {
            $this->pace->wentWell($host);
            $this->keeper->seenAgain($page);
            $this->keeper->note($host, $page, ResearchVisit::PAGE, [PageRead::UNCHANGED, null], $arrival);

            return new PageRead(PageRead::UNCHANGED, null, $page, $last, $this->keeper->before($last), CarbonImmutable::now());
        }

        $no = $arrival->no ?? Barrier::byStatus($arrival);

        if ($no !== null) {
            if ($no[0] === PageRead::FAILED && $no[1] !== Why::WAY_OUT) {
                $this->pace->wentWrong($host, $no[1], $arrival->wait());
            } elseif ($arrival->status > 0) {
                $this->pace->wentWell($host);
            }

            return $this->left($page, $host, $no, $arrival);
        }

        $this->pace->wentWell($host);
        $read = $this->extracted($arrival, $host);
        $access = 'plain';

        if ($read instanceof Extracted && $read->needsAScript) {
            [$read, $arrival, $access] = $this->rendered($request, $page, $host, $arrival, $allowance);
        }

        if (is_array($read)) {
            return $this->left($page, $host, $read, $arrival);
        }

        [$version, $previous, $isNew] = $this->keeper->keep($page, $host, $read, $arrival, $access);
        $state = $isNew ? PageRead::READ : PageRead::UNCHANGED;
        $this->keeper->note($host, $page, ResearchVisit::PAGE, [$state, null], $arrival);

        return new PageRead($state, null, $page, $version, $previous, CarbonImmutable::now());
    }

    /**
     * Whether an address may be asked for now: its robots file, and a turn at its host.
     *
     * @return array{string, string}|null
     */
    private function mayAsk(Address $address, ResearchHost $host, Allowance $allowance): ?array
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
    private function ask(Address $address, ResearchHost $host, array $marks, Allowance $allowance): Arrival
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
    private function mayGoOn(Address $next, Address $asked, ResearchHost $host, Allowance $allowance): ?array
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
    private function extracted(Arrival $arrival, ResearchHost $host): Extracted|array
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

    /** @return array{Extracted|array{string, string}, Arrival, string} */
    private function rendered(PageRequest $request, ResearchPage $page, ResearchHost $host, Arrival $arrival, Allowance $allowance): array
    {
        $needs = [PageRead::NEEDS_A_BROWSER, Why::A_SCRIPT];

        if ($this->browser === null || ! $request->mayRender || ! $host->may_render) {
            return [$needs, $arrival, 'plain'];
        }

        if (! $allowance->take(Allowance::RENDERS, 1)) {
            return [[PageRead::OVER_BUDGET, (string) $allowance->why()], $arrival, 'plain'];
        }

        $shown = $this->browser->render($arrival->address);
        $allowance->take(Allowance::BYTES, $shown->bytes);
        $allowance->take(Allowance::SECONDS, (int) ceil($shown->milliseconds / 1_000));
        $read = $shown->no ?? $this->extracted($shown, $host);
        $told = is_array($read) ? $read : ($read->needsAScript ? $needs : [PageRead::READ, null]);
        $this->keeper->note($host, $page, ResearchVisit::RENDER, $told, $shown);

        return [is_array($read) || $read->needsAScript ? $told : $read, $shown, 'rendered'];
    }

    /**
     * No page this time. What depends on us, a pause or an allowance, says nothing about the page and is
     * not written on it.
     *
     * @param  array{string, string|null}  $no
     */
    private function left(ResearchPage $page, ResearchHost $host, array $no, ?Arrival $arrival = null): PageRead
    {
        $this->keeper->note($host, $page, ResearchVisit::PAGE, $no, $arrival);

        if (! in_array($no[0], [PageRead::PAUSED, PageRead::OVER_BUDGET], true) && $no[1] !== Why::WAY_OUT) {
            $this->keeper->tell($page, ...$no);
        }

        return $this->without($page, ...$no);
    }

    private function without(?ResearchPage $page, string $state, ?string $reason): PageRead
    {
        return new PageRead($state, $reason, $page, null, $page?->newestVersion(), CarbonImmutable::now());
    }
}
