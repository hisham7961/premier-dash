<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Access\EntityClock;
use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\Observation;
use App\Domain\Research\Observations;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Profile\Knowledge;
use App\Models\ResearchPageVersion;
use App\Models\StrategyParty;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** Takes what one version of a public page says of a competitor into its history, once for each day it was seen. */
final readonly class RivalReading
{
    public function __construct(
        private Observations $observations,
        private RivalBook $book,
        private EvidenceDesk $evidence,
        private OurOffers $offers,
        private ItemMatches $matches,
        private EntityClock $clock,
    ) {}

    /** @return list<StrategyRivalChange> what was new, written once */
    public function take(Knowledge $who, StrategyParty $party, StrategyRivalPage $page, ResearchPageVersion $version, ?CarbonImmutable $seenAt = null): array
    {
        $facts = $this->observations->of($version);
        $day = ($seenAt ?? $version->observed_at)->toImmutable()->setTimezone($this->clock->zoneOf($who->company)['zone'])->toDateString();
        $address = $version->page->canonical_address ?? $version->page->address;
        $says = PageFacts::of($facts, $page, $address);

        return DB::transaction(function () use ($who, $party, $page, $version, $day, $says): array {
            self::alone((int) $party->id);

            if (self::wentMeanwhile($party, $page)) {
                return [];
            }

            $wasTaken = $page->taken_version_id;
            // A page read anew with better eyes says more than before and has not changed.
            $tellsNews = $wasTaken !== null && ($version->because !== ResearchPageVersion::READ_ANEW || (int) $wasTaken === (int) $version->id);
            $recorder = $this->recorder($who, $party, $day, $tellsNews, $page);
            $here = [];

            foreach ($says['items'] as $one) {
                $item = $recorder->item($one['draft'], $one['seen']);
                $here[$item->id] = true;
                $this->prices($recorder, $item, $one['prices']);

                foreach ($one['sightings'] as [$draft, $seen]) {
                    $recorder->sighting($draft, $item, $seen);
                }
            }

            foreach ($says['sightings'] as [$draft, $seen]) {
                $recorder->sighting($draft, null, $seen);
            }

            // Only a page that was read whole says by its silence that something is gone.
            if ($tellsNews && ! in_array(Extracted::NOT_ALL_READ, (array) $version->signs, true)) {
                $this->whatIsGone($recorder, $page, $here, $day);
            }

            $page->update(['taken_version_id' => $version->id]);
            $this->matches->look($who, array_values($recorder->touched()));

            return $recorder->finish();
        });
    }

    /** Its page is not there any more, so what stood on it alone is gone. */
    public function pageIsGone(Knowledge $who, StrategyParty $party, StrategyRivalPage $page): array
    {
        return DB::transaction(function () use ($who, $party, $page): array {
            self::alone((int) $party->id);

            if (self::wentMeanwhile($party, $page)) {
                return [];
            }

            $day = $this->clock->today($who->company)->toDateString();
            $recorder = $this->recorder($who, $party, $day, $page->taken_version_id !== null, $page);
            $this->whatIsGone($recorder, $page, [], $day);

            return $recorder->finish();
        });
    }

    /** For what a person writes down by hand, on the day they saw it. */
    public function recorder(Knowledge $who, StrategyParty $party, string $day, bool $tellsNews, ?StrategyRivalPage $page = null, ?User $by = null, ?string $address = null): Recorder
    {
        return new Recorder($this->evidence, $who, $party, $this->book->rival($who, $party), $day, $this->clock->today($who->company)->toDateString(), $tellsNews, ...[...$this->offers->money($who), $page, $by, $address]);
    }

    /** One look at a competitor at a time, so that two of them do not both find an item new. */
    public static function alone(int $partyId): void
    {
        DB::select('select pg_advisory_xact_lock(hashtext(?))', ['strategy.rivals.'.$partyId]);
    }

    /** They were joined with another while their page was being read. It is read again under the one that stayed. */
    private static function wentMeanwhile(StrategyParty $party, StrategyRivalPage $page): bool
    {
        return StrategyParty::whichCountsFor((int) $party->id) !== (int) $party->id || StrategyRivalPage::whichCountsFor((int) $page->id) !== (int) $page->id;
    }

    /** @param  list<array{PriceDraft, Observation}>  $prices */
    private function prices(Recorder $recorder, StrategyRivalItem $item, array $prices): void
    {
        $written = [];

        foreach ($prices as [$draft, $seen]) {
            $price = $recorder->price($item, $draft, $seen);
            $written[$draft->kind] ??= $price;
        }

        if (isset($written[StrategyRivalPrice::LIST]) && ! isset($written[StrategyRivalPrice::OFFER])) {
            $recorder->offerHasEnded($item, $written[StrategyRivalPrice::LIST]);
        }
    }

    /** @param  array<int, true>  $here */
    private function whatIsGone(Recorder $recorder, StrategyRivalPage $page, array $here, string $day): void
    {
        StrategyRivalItem::query()->whateverItNeeds()->where('strategy_rival_page_id', $page->id)->whereNull('gone_since')
            ->where('last_seen_on', '<', $day)->whereKeyNot(array_keys($here))->orderBy('id')->get()
            ->each(static fn (StrategyRivalItem $one) => $recorder->gone($one));
    }
}
