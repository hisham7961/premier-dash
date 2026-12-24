<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Legal\Fetch\Search\WebAddress;
use App\Domain\Legal\SourceRegistry;
use App\Domain\Research\Allowance;
use App\Domain\Research\PageRead;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Models\Jurisdiction;
use App\Models\LegalDiscoveryFind;
use App\Models\LegalObservedSource;
use App\Models\LegalSource;
use App\Models\ResearchPageVersion;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reads a page of a public body that nobody entered, and keeps it as a source that is only observed.
 *
 * It is read with the shared reader and compared with the comparison of every other source. What comes of it is
 * a text to look at: it is cited nowhere, no rule is drafted from it and nothing in force changes by it.
 */
final readonly class ObservedReading
{
    public const PURPOSE = 'law';

    /** How long a site that did not answer is left alone, in days, by how often it did not. */
    private const LEFT_ALONE = [1, 1, 3, 7, 14, 30];

    public function __construct(
        private PageReader $reader,
        private OfficialHosts $hosts,
        private SourceRegistry $registry,
        private LawAllowances $allowances,
    ) {}

    /** Whether the source is one the shared reader looks at, because nobody allowed the reading of its own copy yet. */
    public static function watches(LegalSource $source): bool
    {
        return ! $source->fetch_allowed && $source->kind !== LegalSource::GOVERNMENT_API
            && in_array($source->review_state, [LegalSource::OBSERVED, LegalSource::PROPOSED], true) && $source->observation !== null;
    }

    public static function digestOf(string $address): string
    {
        return hash('sha256', (string) WebAddress::sameAs($address));
    }

    /**
     * @param  array{address: string, title?: ?string, topic?: ?string, how: string}  $found
     * @return array{state: string, why: ?string, source: ?LegalSource} what became of the address
     */
    public function first(array $found, Jurisdiction $place, Allowance $allowance): array
    {
        $address = (string) WebAddress::kept($found['address']);
        $no = $this->whyNot($address, $place);

        if ($no !== null) {
            return self::refused($no);
        }

        $known = self::known($address);

        if ($known !== null) {
            return ['state' => LegalDiscoveryFind::KNOWN, 'why' => null, 'source' => $known];
        }

        $read = $this->read($address, $allowance);
        $outcome = $this->outcomeOf($read, $address);

        // A paper of pictures is a find as well: somebody has to read it, and it will not become readable by itself.
        if (! $outcome->ok && $outcome->reason !== 'a_picture_of_a_text') {
            return self::refused((string) $outcome->reason);
        }

        $landed = $outcome->ok ? (string) $outcome->finalUrl : $address;
        $known = self::known($landed);

        return $known !== null
            ? ['state' => LegalDiscoveryFind::KNOWN, 'why' => null, 'source' => $known]
            : ['state' => LegalDiscoveryFind::OBSERVED, 'why' => null, 'source' => $this->keep($landed, $found, $place, $read, $outcome)];
    }

    /** Another look at a source that is watched. Returns false where nobody was asked, and then nothing is written down. */
    public function again(LegalSource $source): bool
    {
        $seen = $source->observation;

        if (! $seen instanceof LegalObservedSource || $source->jurisdiction === null) {
            return false;
        }

        $no = $this->whyNot((string) $source->url, $source->jurisdiction);

        if ($no !== null) {
            // Nobody was asked. Whether the site is a public body's is for a person to put right.
            $seen->forceFill(['last_state' => LegalDiscoveryFind::REFUSED, 'last_reason' => $no, 'next_look_at' => now()->addDays(7)])->save();

            return false;
        }

        $read = $this->read((string) $source->url, $this->allowances->ofNobody());
        $outcome = $this->outcomeOf($read, (string) $source->url);

        if ($outcome->wasPutOff()) {
            $seen->forceFill(['next_look_at' => now()->addHours(6)])->save();

            return false;
        }

        $this->registry->recordFetch($source, $outcome);
        $seen->forceFill($this->seen($read, $outcome, (int) $seen->misses))->save();

        return true;
    }

    /** Why the law is not read at an address, before anybody is asked. */
    public function whyNot(string $address, Jurisdiction $place): ?string
    {
        $host = WebAddress::host($address);
        $official = $host === null ? null : $this->hosts->of($host);

        return match (true) {
            $host === null => 'not_an_address',
            $this->hosts->isRefused($host) => 'law_not_read_there',
            $official === null => 'not_a_public_body',
            ! in_array($official->jurisdictionId, array_map(static fn (Jurisdiction $one): int => (int) $one->id, $place->lineage()), true) => 'body_of_another_place',
            default => null,
        };
    }

    private function read(string $address, Allowance $allowance): PageRead
    {
        return $this->reader->read(new PageRequest($address, self::PURPOSE, 3_600, true, true), $allowance);
    }

    private function outcomeOf(PageRead $read, string $address): FetchOutcome
    {
        if (! $read->hasAPage()) {
            return FetchOutcome::ofTheReader($read->state, $read->reason, null, $address, 0);
        }

        $landed = (string) ($read->page?->address ?? $address);

        // A site may send its reader on, and then the page is somebody else's.
        return $this->hosts->isOfficial((string) WebAddress::host($landed))
            ? FetchOutcome::shown($read->version, $landed)
            : FetchOutcome::refused('host_moved', null, $landed, 1);
    }

    /** @param  array{address: string, title?: ?string, topic?: ?string, how: string}  $found */
    private function keep(string $address, array $found, Jurisdiction $place, PageRead $read, FetchOutcome $outcome): LegalSource
    {
        $official = $this->hosts->of((string) WebAddress::host($address));
        $version = $read->version;
        $title = self::cut($version?->title, 500) ?? self::cut($found['title'] ?? null, 500);
        $said = self::language($version);
        $isPaper = $version?->kind === 'pdf' || str_ends_with(mb_strtolower((string) parse_url($address, PHP_URL_PATH)), '.pdf');

        $source = DB::transaction(function () use ($address, $found, $place, $read, $official, $version, $title, $said, $isPaper): LegalSource {
            $source = LegalSource::query()->create([
                'country_code' => $place->country_code,
                'jurisdiction_id' => $official->jurisdictionId ?? $place->id,
                'authority_id' => $official?->authorityId,
                'kind' => $isPaper ? 'legal_pdf' : 'other_official',
                'name' => mb_substr($title ?? $address, 0, 255),
                'url' => $address,
                'fetch_host' => WebAddress::host($address),
                'fetch_allowed' => false,
                'original_language' => $said ?? self::byItsLetters($version),
                'trust_tier' => 'secondary',
                'text_is_permitted' => false,
                'review_state' => LegalSource::OBSERVED,
            ]);

            LegalObservedSource::query()->create([
                'legal_source_id' => $source->id,
                'address_digest' => self::digestOf($address),
                'research_page_id' => $read->page?->id,
                'topic' => $found['topic'] ?? SubjectWords::topicOf($title, $address),
                'how' => $found['how'],
                'publisher_known_by' => $official->knownBy ?? OfficialHost::LISTED_SITE,
                'title' => $title,
                'language_was_said' => $said !== null,
                'found_at' => CarbonImmutable::now(),
                'last_state' => PageRead::READ,
                'next_look_at' => CarbonImmutable::now(),
            ]);

            return $source;
        });

        $this->registry->recordFetch($source, $outcome);
        $source->load('observation')->observation?->forceFill($this->seen($read, $outcome, 0))->save();

        return $source;
    }

    /** @return array<string, mixed> */
    private function seen(PageRead $read, FetchOutcome $outcome, int $misses): array
    {
        $now = CarbonImmutable::now();

        if (! $outcome->ok || $read->version === null) {
            return [
                'last_state' => $read->state, 'last_reason' => $outcome->reason, 'misses' => min(999, $misses + 1),
                'next_look_at' => $now->addDays(self::LEFT_ALONE[min($misses, count(self::LEFT_ALONE) - 1)]),
            ];
        }

        $version = $read->version;
        $days = ObservedDays::in($version->wording);

        return [
            'research_page_id' => $read->page?->id, 'last_state' => $read->state, 'last_reason' => null, 'misses' => 0,
            'read_at' => $read->at, 'next_look_at' => $now->addDays(LawLimits::now()->limits['days_between_looks']),
            // A copy whose words are no longer kept says nothing new of its days.
            ...($version->wording === null ? [] : ['effective_on' => $days->day, 'effective_quote' => $days->quote, 'effective_doubt' => $days->doubt]),
            'published_on' => $version->published_on, 'modified_on' => $version->modified_on,
        ];
    }

    private static function known(string $address): ?LegalSource
    {
        $kept = LegalObservedSource::query()->where('address_digest', self::digestOf($address))->first()?->source;

        if ($kept !== null) {
            return $kept;
        }

        $same = WebAddress::sameAs($address);

        return LegalSource::query()->where('url', 'like', '%'.addcslashes((string) $same, '%_\\').'%')->orderBy('id')->get()
            ->first(static fn (LegalSource $one): bool => WebAddress::sameAs((string) $one->url) === $same);
    }

    /** The two letters the page itself gives. */
    private static function language(?ResearchPageVersion $version): ?string
    {
        $said = mb_strtolower(substr((string) $version?->language, 0, 2));

        return preg_match('/^[a-z]{2}$/', $said) === 1 ? $said : null;
    }

    /** Where the page does not say it: by its script, and a person is told that it was not said. */
    private static function byItsLetters(?ResearchPageVersion $version): string
    {
        $words = mb_substr($version?->title.' '.$version?->wording, 0, 4_000);

        return preg_match_all('/\p{Arabic}/u', $words) > preg_match_all('/\p{Latin}/u', $words) ? 'ar' : 'en';
    }

    private static function cut(?string $words, int $most): ?string
    {
        $words = trim((string) preg_replace('/[\p{C}\s]+/u', ' ', (string) $words));

        return $words === '' ? null : mb_substr($words, 0, $most);
    }

    /** @return array{state: string, why: string, source: null} */
    private static function refused(string $why): array
    {
        return ['state' => LegalDiscoveryFind::REFUSED, 'why' => $why, 'source' => null];
    }
}
