<?php

declare(strict_types=1);

namespace App\Domain\Research\Reading;

use App\Domain\Research\Extraction\Extracted;
use App\Domain\Research\Extraction\Extractor;
use App\Domain\Research\Extraction\Fact;
use App\Domain\Research\Observation;
use App\Domain\Research\PageRead;
use App\Domain\Research\Way\Address;
use App\Domain\Research\Way\Arrival;
use App\Domain\Support\Reading\SourceDigest;
use App\Models\ResearchHost;
use App\Models\ResearchObservation;
use App\Models\ResearchPage;
use App\Models\ResearchPageVersion;
use App\Models\ResearchVisit;
use Illuminate\Support\Facades\DB;

/**
 * Keeps what was read: one row an address, a version only where a page says something else than before,
 * and a line for each attempt. It is told nothing about who asked, so it cannot write it down.
 */
final class PageKeeper
{
    /** How many times more or less a price may be than at the last reading before it is doubted. */
    private const FAR = 5;

    public function page(Address $address, ResearchHost $host): ResearchPage
    {
        return ResearchPage::query()->firstOrCreate(
            ['address_digest' => $address->digest()],
            ['research_host_id' => $host->id, 'address' => $address->url],
        );
    }

    /** @param  array{string, string|null}  $told  state and reason */
    public function note(ResearchHost $host, ?ResearchPage $page, string $what, array $told, ?Arrival $arrival = null): void
    {
        ResearchVisit::query()->create([
            'research_host_id' => $host->id, 'research_page_id' => $page?->id, 'what' => $what, 'state' => $told[0], 'reason' => $told[1],
            // A request that brought no answer was one all the same, and counts towards the day.
            'status' => $arrival === null ? null : max(1, $arrival->status),
            'hops' => $arrival->hops ?? 0, 'bytes' => $arrival->bytes ?? 0, 'milliseconds' => $arrival->milliseconds ?? 0, 'at' => now(),
        ]);
    }

    /** Until when the site can prove who it is. A proxy that signs in its place proves nothing about it. */
    public function certificate(ResearchHost $host, Arrival $arrival): void
    {
        if ($arrival->certificateUntil !== null) {
            $host->update(['certificate_until' => $arrival->certificateUntil, 'certificate_seen_at' => now()]);
        }
    }

    /** How a page was found, where nothing could be read of it. What it said before stays. */
    public function tell(ResearchPage $page, string $state, ?string $reason): void
    {
        $page->update(['state' => $state, 'reason' => $reason, 'visited_at' => now()]);
    }

    public function sentOn(ResearchPage $from, ResearchPage $to): void
    {
        $from->update(['state' => ResearchPage::MOVED, 'reason' => null, 'visited_at' => now(), 'moved_to_id' => $to->id]);
    }

    /** The site says that nothing changed. */
    public function seenAgain(ResearchPage $page): void
    {
        $page->update(['state' => PageRead::UNCHANGED, 'reason' => null, 'visited_at' => now(), 'read_at' => now(), 'moved_to_id' => null]);
    }

    /** @return array{0: ResearchPageVersion, 1: ?ResearchPageVersion, 2: bool} the version it has now, the one before, and whether the page changed */
    public function keep(ResearchPage $page, ResearchHost $host, Extracted $read, Arrival $arrival, string $access): array
    {
        return DB::transaction(function () use ($page, $host, $read, $arrival, $access): array {
            ResearchPage::query()->whereKey($page->id)->lockForUpdate()->first();
            $last = $page->newestVersion();
            $wording = SourceDigest::normalised($read->wording);
            $facts = self::digestOf($read);
            // Its words were let go of after their time. Here they are again, and whoever asks for them now gets them.
            $isBare = $last?->wasLetGoOf() === true && $read->keepsWording && $host->keeps_wording;
            $isSame = ! $isBare && $last !== null && $last->wording_digest === $wording && $last->facts_digest === $facts;
            // This program reads more than it did, and the page says what it said.
            $isAnew = ! $isSame && $last !== null && $last->wording_digest === $wording && ($isBare || $last->extraction !== Extractor::VERSION);
            $version = $isSame ? $last : $this->version($page, $host, $read, $arrival, $access, $last, $wording, $facts, $isAnew);

            $page->update([
                'state' => $isSame || $isAnew ? PageRead::UNCHANGED : PageRead::READ, 'reason' => null, 'access' => $access, 'moved_to_id' => null,
                'title' => $read->title, 'language' => $read->language, 'market' => $read->market, 'canonical_address' => $read->canonical, 'build' => $read->build ?? [],
                // What a script wrote can change while the document it wrote it into stays the same.
                'etag' => $access === 'plain' ? self::mark($arrival->header('etag'), 255) : null,
                'last_modified' => $access === 'plain' ? self::mark($arrival->header('last-modified'), 64) : null,
                'visited_at' => now(), 'read_at' => now(), ...($isSame || $isAnew ? [] : ['changed_at' => now()]),
            ]);

            return [$version, $isSame ? $this->before($version) : $last, ! $isSame && ! $isAnew];
        });
    }

    public function before(ResearchPageVersion $version): ?ResearchPageVersion
    {
        return ResearchPageVersion::query()->where('research_page_id', $version->research_page_id)->where('number', '<', $version->number)->orderByDesc('number')->first();
    }

    private function version(ResearchPage $page, ResearchHost $host, Extracted $read, Arrival $arrival, string $access, ?ResearchPageVersion $last, string $wording, string $facts, bool $isAnew): ResearchPageVersion
    {
        $keeps = $read->keepsWording && $host->keeps_wording;
        $version = ResearchPageVersion::query()->create([
            'research_page_id' => $page->id, 'number' => ($last->number ?? 0) + 1,
            'because' => $last === null ? ResearchPageVersion::FIRST : ($isAnew ? ResearchPageVersion::READ_ANEW : ResearchPageVersion::CHANGED),
            'kind' => $read->kind, 'access' => $access, 'title' => $read->title, 'language' => $read->language,
            'wording' => $keeps ? $read->wording : null,
            'wording_until' => $keeps ? now()->addDays($host->keep_days ?? max(1, (int) config('premier.research.keep_days')))->toDateString() : null,
            'wording_digest' => $wording, 'facts_digest' => $facts, 'links' => $read->links, 'signs' => $read->signs,
            'bytes' => $arrival->bytes, 'extraction' => Extractor::VERSION,
            'published_on' => $read->publishedOn, 'modified_on' => $read->modifiedOn, 'observed_at' => now(),
        ]);

        foreach (array_chunk($this->rows($version, $read->observations, $last), 200) as $rows) {
            ResearchObservation::query()->insert($rows);
        }

        return $version;
    }

    /**
     * @param  list<Fact>  $observations
     * @return list<array<string, mixed>>
     */
    private function rows(ResearchPageVersion $version, array $observations, ?ResearchPageVersion $last): array
    {
        $before = [];

        foreach ($last === null ? [] : $last->observations()->where('attribute', 'price')->whereNotNull('number')->get() as $one) {
            $before[$one->about.$one->named.$one->currency.$one->place.$one->unit][] = (string) $one->number;
        }

        return array_map(static function (Fact $one) use ($version, $before): array {
            $then = $before[$one->about.$one->named.$one->currency.$one->place.$one->unit] ?? [];
            $isFar = $one->attribute === 'price' && $one->number !== null && $then !== [] && array_all($then, static fn (string $price): bool => bccomp($one->number, bcmul($price, (string) self::FAR, 6), 6) > 0
                || bccomp(bcmul($one->number, (string) self::FAR, 6), $price, 6) < 0);
            $one = $isFar ? $one->doubted(Observation::FAR_FROM_BEFORE) : $one;

            return [
                'research_page_version_id' => $version->id, 'item' => $one->item, 'about' => $one->about, 'named' => $one->named, 'attribute' => $one->attribute,
                'said' => $one->said, 'number' => $one->number, 'currency' => $one->currency, 'unit' => $one->unit, 'place' => $one->place, 'language' => $one->language,
                'happened_on' => $one->happenedOn, 'valid_until' => $one->validUntil, 'published_on' => $one->publishedOn, 'nature' => $one->nature, 'method' => $one->method,
                'excerpt' => $one->excerpt, 'doubts' => json_encode($one->doubts), 'digest' => hash('sha256', $one->gist()), 'observed_at' => $version->observed_at,
            ];
        }, $observations);
    }

    /** What the page says beside its words. In which order, and in which of its parts, is no news. */
    private static function digestOf(Extracted $read): string
    {
        $gists = array_map(static fn (Fact $one): string => $one->gist(), $read->observations);
        sort($gists);
        // Of a list it matters whether it is kept whole: one that grew past what is kept reads the same up to there.
        $signs = in_array($read->kind, [KindOfFile::FEED, KindOfFile::SITE_MAP], true) ? $read->signs : [];

        return hash('sha256', implode("\n", [$read->title, $read->publishedOn, ...array_unique($gists), ...$signs]));
    }

    /** A mark a site gave for asking again, where it is one that may be sent back. */
    private static function mark(string $said, int $length): ?string
    {
        return $said !== '' && strlen($said) <= $length && preg_match('/^[\x20-\x7E]+$/D', $said) === 1 ? $said : null;
    }
}
