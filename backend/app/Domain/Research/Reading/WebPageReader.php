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
use App\Domain\Research\Why;
use App\Models\ResearchHost;
use App\Models\ResearchPage;
use App\Models\ResearchVisit;
use Carbon\CarbonImmutable;
use Closure;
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

    public function __construct(
        private readonly KillSwitch $switch,
        private readonly HostRules $rules,
        private readonly RobotsDesk $robots,
        private readonly Pace $pace,
        private readonly Approach $approach,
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
        $kept = $this->kept($page, $host, $address, $request);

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

    private function kept(ResearchPage $page, ResearchHost $host, Address $address, PageRequest $request): ?PageRead
    {
        $maxAge = $request->maxAge;

        if ($this->robots->kept($host)?->allows($address->path) === false) {
            return null;
        }

        $at = $page->state === ResearchPage::MOVED ? $page->movedTo : $page;

        if ($at !== null && $at->id !== $page->id) {
            $there = Address::of($at->address);

            // The site it was sent on to may have been closed since, or be closed to whoever asks now.
            if ($there === null || $this->rules->whyNot($there) !== null || ($request->against !== null && ($request->against)($there) !== null)) {
                return null;
            }
        }

        if (in_array($at?->state, [PageRead::READ, PageRead::UNCHANGED], true)) {
            $version = $at->read_at?->isAfter(now()->subSeconds($maxAge)) === true ? $at->newestVersion() : null;

            return $version === null ? null
                : new PageRead(PageRead::UNCHANGED, Why::KEPT_COPY, $at, $version, $this->keeper->before($version), CarbonImmutable::instance($at->read_at));
        }

        // Whoever looked before took no papers.
        if ($request->mayReadDocuments && $at?->reason === Why::KIND_NOT_READ) {
            return null;
        }

        return $at?->state !== null && $at->visited_at?->isAfter(now()->subSeconds(min($maxAge, self::NOT_ASKED_AGAIN_FOR))) === true
            ? $this->without($at, $at->state, $at->reason) : null;
    }

    private function fetched(PageRequest $request, Address $address, ResearchHost $host, ResearchPage $page, Allowance $allowance): PageRead
    {
        $no = $this->approach->mayAsk($address, $host, $allowance);

        if ($no === null && ! $allowance->take(Allowance::PAGES, 1)) {
            $no = [PageRead::OVER_BUDGET, (string) $allowance->why()];
        }

        if ($no !== null) {
            return $this->left($page, $host, $no);
        }

        $last = $page->newestVersion();
        // The marks of a page that was read in the browser are those of its empty shell. And one whose words were
        // let go of is asked for whole: that nothing changed would bring none of them back.
        $marks = $last?->extraction === Extractor::VERSION && ! $last->wasLetGoOf() && $page->build !== null && $page->access === 'plain' ? array_filter(['If-None-Match' => (string) $page->etag, 'If-Modified-Since' => (string) $page->last_modified]) : [];
        // What only whoever asks holds against the way on is no word on the page, which others may still read.
        $isTheirs = false;
        $against = $request->against === null ? null : static function (Address $next) use ($request, &$isTheirs): ?array {
            $no = ($request->against)($next);
            $isTheirs = $no !== null;

            return $no;
        };
        $arrival = $this->approach->ask($address, $host, $marks, $allowance, $request->mayReadDocuments ? (int) config('premier.research.max_document_bytes') : null, $against);

        // What the request took is known only now, and may end the allowance.
        $allowance->take(Allowance::BYTES, $arrival->bytes);
        $allowance->take(Allowance::SECONDS, (int) ceil($arrival->milliseconds / 1_000));

        if ($arrival->address->url !== $address->url) {
            $there = $this->rules->of($arrival->address->host);
            $from = $page;
            $page = $this->keeper->page($arrival->address, $there);

            if ($arrival->no === null) {
                $this->keeper->sentOn($from, $page);
            } elseif (! $isTheirs) {
                $this->keeper->tell($from, $arrival->no[0] === PageRead::PAUSED || $arrival->no[0] === PageRead::OVER_BUDGET ? PageRead::FAILED : $arrival->no[0], $arrival->no[1]);
            }

            $host = $there;
        }

        $this->keeper->certificate($host, $arrival);

        if ($arrival->status === 304 && $marks !== [] && $last !== null && $page->id === $last->research_page_id) {
            $this->pace->wentWell($host);
            $this->keeper->seenAgain($page);
            $this->keeper->note($host, $page, ResearchVisit::PAGE, [PageRead::UNCHANGED, null], $arrival);

            return new PageRead(PageRead::UNCHANGED, null, $page, $last, $this->keeper->before($last), CarbonImmutable::now());
        }

        $no = $arrival->no ?? Barrier::byStatus($arrival);

        if ($no !== null) {
            $this->approach->tellPace($arrival, $no);

            return $this->left($page, $host, $no, $arrival, $isTheirs);
        }

        $read = $this->approach->extracted($arrival, $host, $allowance, $request->mayReadDocuments);
        $this->approach->tellPace($arrival, $read);
        $access = 'plain';

        if ($read instanceof Extracted && $read->needsAScript) {
            [$read, $arrival, $access] = $this->rendered($request, $page, $host, $arrival, $allowance, $against);
        }

        if (is_array($read)) {
            return $this->left($page, $host, $read, $arrival, $isTheirs);
        }

        [$version, $previous, $isNew] = $this->keeper->keep($page, $host, $read, $arrival, $access);
        $state = $isNew ? PageRead::READ : PageRead::UNCHANGED;
        $this->keeper->note($host, $page, ResearchVisit::PAGE, [$state, null], $arrival);

        return new PageRead($state, null, $page, $version, $previous, CarbonImmutable::now());
    }

    /** @return array{Extracted|array{string, string}, Arrival, string} */
    private function rendered(PageRequest $request, ResearchPage $page, ResearchHost $host, Arrival $arrival, Allowance $allowance, ?Closure $against): array
    {
        $needs = [PageRead::NEEDS_A_BROWSER, Why::A_SCRIPT];

        if ($this->browser === null || ! $request->mayRender || ! $host->may_render) {
            return [$needs, $arrival, 'plain'];
        }

        if (! $allowance->take(Allowance::RENDERS, 1)) {
            return [[PageRead::OVER_BUDGET, (string) $allowance->why()], $arrival, 'plain'];
        }

        // It is one more visit to the same site, and waits for its turn like the first.
        $no = $this->approach->turnAt($arrival->address, $host, $allowance);

        if ($no !== null) {
            return [$no, $arrival, 'plain'];
        }

        $shown = $this->browser->render($arrival->address);
        $allowance->take(Allowance::BYTES, $shown->bytes);
        $allowance->take(Allowance::SECONDS, (int) ceil($shown->milliseconds / 1_000));
        $read = $shown->no ?? Barrier::byStatus($shown) ?? $this->movedByItsScript($shown, $arrival, $host, $allowance, $against) ?? $this->approach->extracted($shown, $host, $allowance);

        // What the browser itself could not do has nothing to do with the site.
        if ($shown->no === null) {
            $this->approach->tellPace($shown, $read);
        }

        // Cut off by its time before it showed anything, it had its browser. What it lacked was the time.
        $needs = $shown->isWhole ? $needs : [PageRead::FAILED, Why::TIMED_OUT];
        $told = is_array($read) ? $read : ($read->needsAScript ? $needs : [PageRead::READ, null]);
        $this->keeper->note($host, $page, ResearchVisit::RENDER, $told, $shown);

        return [is_array($read) || $read->needsAScript ? $told : $read, $shown, 'rendered'];
    }

    /** @return array{string, string}|null why the part of the site a script went on to may not be read */
    private function movedByItsScript(Arrival $shown, Arrival $asked, ResearchHost $host, Allowance $allowance, ?Closure $against): ?array
    {
        return $shown->address->url === $asked->address->url ? null : ($against === null ? null : $against($shown->address)) ?? $this->approach->mayGoOn($shown->address, $asked->address, $host, $allowance);
    }

    /**
     * No page this time. What depends on us, a pause or an allowance, says nothing about the page and is
     * not written on it.
     *
     * @param  array{string, string|null}  $no
     * @param  bool  $isTheirs  whether it is held against the way on by whoever asked and by nobody else
     */
    private function left(ResearchPage $page, ResearchHost $host, array $no, ?Arrival $arrival = null, bool $isTheirs = false): PageRead
    {
        $this->keeper->note($host, $page, ResearchVisit::PAGE, $no, $arrival);

        if (! $isTheirs && ! in_array($no[0], [PageRead::PAUSED, PageRead::OVER_BUDGET], true) && $no[1] !== Why::WAY_OUT) {
            $this->keeper->tell($page, ...$no);
        }

        return $this->without($page, ...$no);
    }

    private function without(?ResearchPage $page, string $state, ?string $reason): PageRead
    {
        return new PageRead($state, $reason, $page, null, $page?->newestVersion(), CarbonImmutable::now());
    }
}
