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
use App\Domain\Research\Way\Address;
use App\Domain\Research\Why;
use App\Models\Jurisdiction;
use App\Models\LegalDiscoveryFind;
use App\Models\LegalObservedSource;
use App\Models\LegalSource;
use App\Models\ResearchPageVersion;
use Carbon\CarbonImmutable;
use Closure;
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

    /** A source goes on being watched when somebody takes it up and accepts it, until its own reading is decided on. */
    public const WATCHED = [LegalSource::OBSERVED, LegalSource::PROPOSED, LegalSource::ACCEPTED];

    /** A text in a language the company that asked did not name. It is no word on the page. */
    public const ANOTHER_LANGUAGE = 'another_language';

    /** Said before anybody is asked, and settled by a person. */
    public const UNASKED = ['not_an_address', 'law_not_read_there', 'not_a_public_body', 'body_of_another_place'];

    /** How long a site that did not answer is left alone, in days, by how often it did not. */
    private const LEFT_ALONE = [1, 1, 3, 7, 14, 30];

    public function __construct(
        private PageReader $reader,
        private OfficialHosts $hosts,
        private SourceRegistry $registry,
        private LawAllowances $allowances,
    ) {}

    /** Whether the source is one the shared reader looks at, because nobody has decided yet on the reading of its own copy. */
    public static function watches(LegalSource $source): bool
    {
        return ! $source->fetch_allowed && $source->kind !== LegalSource::GOVERNMENT_API
            && in_array($source->review_state, self::WATCHED, true)
            && $source->observation !== null && $source->observation->reading_decided_at === null;
    }

    public static function digestOf(string $address): string
    {
        return hash('sha256', (string) WebAddress::sameAs($address));
    }

    /**
     * @param  array{address: string, title?: ?string, topic?: ?string, how: string}  $found
     * @param  list<string>|null  $languages  those a company asked for, or null for every one
     * @return array{state: string, why: ?string, source: ?LegalSource} what became of the address
     */
    public function first(array $found, Jurisdiction $place, Allowance $allowance, ?array $languages = null): array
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

        [$read, $ledTo] = $this->read($address, $place, $allowance);
        $outcome = $this->outcomeOf($read, $ledTo, $address, $place);

        // A paper of pictures is a find as well: somebody has to read it, and it will not become readable by itself.
        if (! $outcome->ok && $outcome->reason !== 'a_picture_of_a_text') {
            return self::refused((string) $outcome->reason);
        }

        $said = self::language($read->version);

        if ($languages !== null && $said !== null && ! in_array($said, $languages, true)) {
            return self::refused(self::ANOTHER_LANGUAGE);
        }

        $landed = (string) $outcome->finalUrl;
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

        [$read, $ledTo] = $this->read((string) $source->url, $source->jurisdiction, $this->allowances->ofNobody());
        $outcome = $this->outcomeOf($read, $ledTo, (string) $source->url, $source->jurisdiction);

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

        return match (true) {
            $host === null => 'not_an_address',
            $this->hosts->isRefused($host) => 'law_not_read_there',
            ! $this->hosts->isOfficial($host) => 'not_a_public_body',
            ! $this->hosts->publishesFor($host, $place) => 'body_of_another_place',
            default => null,
        };
    }

    /**
     * What the law holds against an address a site sends on to. It is asked before anybody is asked there.
     *
     * @return Closure(Address): ?array{string, string}
     */
    public function against(Jurisdiction $place): Closure
    {
        return fn (Address $next): ?array => match ($this->whyNot($next->url, $place)) {
            null => null,
            'law_not_read_there' => [PageRead::REFUSED, Why::EXCLUDED],
            default => [PageRead::REFUSED, Why::LED_ELSEWHERE],
        };
    }

    /** @return array{0: PageRead, 1: ?string} and where a way on that was refused would have led */
    private function read(string $address, Jurisdiction $place, Allowance $allowance): array
    {
        $against = $this->against($place);
        $ledTo = null;
        $read = $this->reader->read(new PageRequest($address, self::PURPOSE, 3_600, true, true, static function (Address $next) use ($against, &$ledTo): ?array {
            $no = $against($next);
            $ledTo = $no === null ? null : $next->url;

            return $no;
        }), $allowance);

        return [$read, $ledTo];
    }

    private function outcomeOf(PageRead $read, ?string $ledTo, string $address, Jurisdiction $place): FetchOutcome
    {
        $landed = (string) ($read->page?->address ?? $address);
        $outcome = $read->hasAPage()
            ? FetchOutcome::shown($read->version, $landed)
            : FetchOutcome::ofTheReader($read->state, $read->reason, null, $ledTo ?? $landed, (int) ($ledTo !== null));

        // Also of a copy that is held already, and of a paper nobody could read: what stands on another's site is another's.
        return $outcome->wasPutOff() || $this->whyNot($landed, $place) === null ? $outcome : FetchOutcome::refused('host_moved', null, $landed, 1);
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
