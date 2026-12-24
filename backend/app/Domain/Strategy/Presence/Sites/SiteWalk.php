<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence\Sites;

use App\Domain\Access\EntityClock;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\LinkRule;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\SiteReader;
use App\Domain\Research\Why;
use App\Domain\Strategy\Presence\OurSide;
use App\Domain\Strategy\Presence\PresencePlaces;
use App\Domain\Strategy\Presence\Stops;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\ResearchPageVersion;
use App\Models\ResearchVisit;
use App\Models\StrategyPresencePlace;
use App\Models\StrategySiteCheck;
use Carbon\CarbonImmutable;

/**
 * Goes through a site as a careful visitor would: the first page, some articles, the rules for customers, a
 * few others. One page after the other, few of them, and never a cart, an account or a form.
 *
 * Every look is kept as it came out. Whether a site answers is said of our own visits and of no moment
 * between them.
 */
final readonly class SiteWalk
{
    /** Asked for at the most in one walk through a site of ours, by what is looked for. A peer is looked at more briefly. */
    /** Beside its first page. */
    public const MOST = 46;

    private const PAGES = ['shop' => 30, 'rules' => 10, 'rest' => self::MOST - 40];

    private const PAGES_OF_A_PEER = ['shop' => 8, 'rules' => 5, 'rest' => 0];

    private const PURPOSE = 'presence';

    public function __construct(private PageReader $pages, private SiteReader $site, private PageFound $found, private PresencePlaces $places, private EntityClock $clock) {}

    /**
     * The first page alone, to see whether the site answers. Where its host rests or is paused, that nobody asked is kept as well.
     *
     * @return StrategySiteCheck|null null where nothing at all may be asked now
     */
    public function knock(Knowledge $who, StrategyPresencePlace $place, RunAllowance $allowance, string $round): ?StrategySiteCheck
    {
        $read = $this->pages->read(new PageRequest($place->address, self::PURPOSE, 0, mayRender: true), $allowance);
        $allowance->heard($read);

        return Stops::theRound($read) ? null : $this->keep($who, $place, $round, $read, $place->address, PageKinds::HOME);
    }

    /** @return array{pages: int, is_over: bool, home: StrategySiteCheck|null, answered: bool} `is_over` where nothing more may be asked of any site */
    public function through(Knowledge $who, StrategyPresencePlace $place, RunAllowance $allowance, string $round): array
    {
        $home = $this->knock($who, $place, $allowance, $round);

        if ($home === null) {
            return ['pages' => 0, 'is_over' => true, 'home' => null, 'answered' => false];
        }

        // The door is knocked at more often. This is when it was the turn of its pages, whatever came of it.
        $place->update(['turn_at' => now()]);

        $version = $home->research_version_id === null ? null : ResearchPageVersion::query()->find($home->research_version_id);

        if ($version === null) {
            return ['pages' => SiteState::wasAsked($home) ? 1 : 0, 'is_over' => false, 'home' => $home, 'answered' => false];
        }

        $this->places->foundOn($who, $place, $version);
        $most = $place->isOurs() ? self::PAGES : self::PAGES_OF_A_PEER;
        [$pages, $isOver, $isStopped, $told] = [[$home->id => true], false, false, []];

        foreach ([
            'shop' => [PageKinds::pattern(PageKinds::PRODUCT, PageKinds::CATALOGUE, PageKinds::OFFERS), 2],
            'rules' => [PageKinds::pattern(PageKinds::POLICY, PageKinds::HELP), 1],
            'rest' => [PageKinds::anything(), 1],
        ] as $what => [$patterns, $depth]) {
            if ($most[$what] === 0 || $isStopped) {
                continue;
            }

            // What was read before is handed over again and takes no page away from what is left.
            $upTo = $most[$what] + ($what === 'rest' ? count($pages) : 0);
            $read = $this->site->follow($version, new LinkRule($patterns, self::PURPOSE, $depth, $upTo, mayRender: true), $allowance);

            foreach ($read as $one) {
                $allowance->heard($one);

                if (Stops::wasNotAsked($one)) {
                    $isStopped = $isStopped || Stops::theSite($one);
                    $isOver = $isOver || Stops::theRound($one);

                    continue;
                }

                $address = $one->page?->address;
                // One page can be reached in more than one of these ways, and it is one page.
                $address !== null && $pages[$this->keep($who, $place, $round, $one, $address)->id] = true;
            }

            $cameAll = ! array_any($read, static fn (PageRead $one): bool => ! $one->hasAPage() && ! in_array($one->state, [PageRead::GONE, PageRead::REFUSED], true));
            $told[$what] = ['pages' => count($read), 'is_all' => count($read) < $upTo && $cameAll && ! array_any($read, static fn (PageRead $one): bool => $one->state === PageRead::REFUSED), 'came_all' => $cameAll];
        }

        $place->update(['round' => $round, 'walked_at' => now(), 'walked' => $told]);

        return ['pages' => count($pages), 'is_over' => $isOver, 'home' => $home, 'answered' => true];
    }

    private function keep(Knowledge $who, StrategyPresencePlace $place, string $round, PageRead $read, string $address, ?string $kind = null): StrategySiteCheck
    {
        $one = ['legal_entity_id' => $who->company->id, 'strategy_presence_place_id' => $place->id, 'round' => $round, 'address_digest' => hash('sha256', $address)];
        $before = $read->reason === Why::KEPT_COPY || Stops::wasNotAsked($read) ? StrategySiteCheck::query()->whateverItNeeds()->where($one)->first() : null;

        // It was looked at a moment ago in this same round, and that look knows more than one that asked for nothing.
        if ($before !== null) {
            return $before;
        }

        $found = $read->version === null ? [] : $this->found->on($read->version, OurSide::of($who));
        $kind ??= PageKinds::of($address);
        // A page with one article and an address that says nothing is the page of that article.
        $kind = $kind === PageKinds::OTHER && count($found['products'] ?? []) === 1 ? PageKinds::PRODUCT : $kind;
        $visit = $read->page === null ? null : ResearchVisit::query()->where('research_page_id', $read->page->id)->where('what', ResearchVisit::PAGE)->orderByDesc('id')->first();
        // A copy read yesterday was timed yesterday.
        $isTimed = $visit !== null && $read->reason !== Why::KEPT_COPY && $visit->at->isAfter(now()->subMinutes(10)) && (int) $visit->milliseconds > 0;
        $at = CarbonImmutable::now();
        $page = $read->page;

        if ($kind === PageKinds::HOME && (! Stops::wasNotAsked($read) || $place->state === null)) {
            $place->update([
                'state' => $read->state, 'reason' => $read->reason, ...Stops::wasNotAsked($read) ? [] : ['tried_at' => $at], ...$read->hasAPage() ? ['read_at' => $at] : [],
                'certificate_until' => $page?->host()->value('certificate_until') ?? $place->certificate_until,
            ]);
        }

        return StrategySiteCheck::query()->whateverItNeeds()->updateOrCreate(
            $one,
            [
                'kind' => $kind, 'address' => $address, 'research_page_id' => $page?->id, 'research_version_id' => $read->version?->id,
                'state' => $read->state, 'reason' => $read->reason, 'status' => $visit?->status > 1 ? $visit->status : null, 'hops' => (int) ($visit->hops ?? 0),
                'led_to' => $page !== null && PresencePlaces::digest($page->address) !== PresencePlaces::digest($address) ? $page->address : null,
                'milliseconds' => $isTimed ? $visit->milliseconds : null, 'bytes' => $isTimed ? $visit->bytes : null,
                'found' => $found, 'checked_on' => $this->clock->today($who->company)->toDateString(), 'checked_at' => $at, 'needs' => $place->needs,
            ],
        );
    }
}
