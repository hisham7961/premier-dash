<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Legal\Fetch\Search\WebAddress;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\LinkRule;
use App\Domain\Research\PageReader;
use App\Domain\Research\PageRequest;
use App\Domain\Research\SearchRequest;
use App\Domain\Research\SiteReader;
use App\Domain\Research\WebSearch;
use App\Jobs\LookForTheLaw;
use App\Models\Jurisdiction;
use App\Models\LegalDiscovery;
use App\Models\LegalDiscoveryFind;
use App\Models\LegalEntity;
use App\Models\LegalResearchErrand;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Walks through what the public bodies of a place publish and keeps what speaks of the law as observed sources.
 *
 * Nobody enters an address of a text. What has to be known is a site of a public body, and that comes from an
 * approved text, from an accepted source or from a person. The site's own lists are read first, then its links,
 * then the lists of pages the installation keeps, and only what stands on such a site is read. It costs nothing.
 */
final readonly class Discoveries
{
    public const ASKED = 'legal.law_discovery.asked';

    public const ENDED = 'legal.law_discovery.ended';

    public const NO_OFFICIAL_SITE = 'no_official_site';

    public const CUT_OFF = 'cut_off';

    private const SITES = 5;

    /** New pages read in one walk. The rest is found by the next one. */
    private const READ_AT_ONCE = 12;

    private const AGAIN_AFTER_DAYS = 30;

    /** A walk ends before its worker is stopped, with what it has found. */
    private const SECONDS = 720;

    private const GIVEN_UP_AFTER_MINUTES = 60;

    /** What ends a walk, because nobody can be asked for more. */
    private const ENDS_IT = [FetchOutcome::PUT_OFF];

    public function __construct(
        private PageReader $reader,
        private SiteReader $sites,
        private WebSearch $web,
        private OfficialHosts $hosts,
        private ObservedReading $reading,
        private LawAllowances $allowances,
        private CompanyLawResearch $companies,
        private AuditLogger $audit,
    ) {}

    /**
     * @param  LegalEntity|null  $for  the company the walk is made for, which pays with its own budget
     * @return array{0: ?LegalDiscovery, 1: list<string>}
     */
    public function ask(Jurisdiction $place, ?string $topic, ?User $by, ?LegalEntity $for = null, bool $byOfficer = false): array
    {
        $this->hosts->forget();

        if (in_array((int) $place->id, Jurisdiction::idsSwitchedOff(), true)) {
            return [null, ['place_switched_off']];
        }

        if ($this->hosts->ofPlace((int) $place->id) === []) {
            return [null, [self::NO_OFFICIAL_SITE]];
        }

        if ($for !== null && ! $this->companies->wants($for, (int) $place->id, $topic)) {
            return [null, ['the_company_does_not_want_it']];
        }

        self::giveUpOnTheLost($place, $topic);

        try {
            $walk = DB::transaction(static function () use ($place, $topic, $by, $for, $byOfficer): LegalDiscovery {
                $walk = LegalDiscovery::query()->create([
                    'jurisdiction_id' => $place->id, 'topic' => $topic, 'state' => LegalDiscovery::WAITING, 'asked_at' => now(),
                    'cause' => match (true) {
                        $for !== null => LegalDiscovery::FOR_A_COMPANY, $by !== null => LegalDiscovery::BY_A_PERSON, default => LegalDiscovery::BY_SCHEDULE,
                    },
                    'asked_by' => $for === null ? $by?->id : null,
                ]);

                if ($for !== null) {
                    LegalResearchErrand::query()->create(['legal_entity_id' => $for->id, 'legal_discovery_id' => $walk->id, 'asked_by' => $by?->id, 'by_officer' => $byOfficer, 'asked_at' => now()]);
                }

                return $walk;
            });
        } catch (UniqueConstraintViolationException) {
            return [null, ['looked_for_already']];
        }

        $this->audit->log(self::ASKED, $walk, [], ['jurisdiction_id' => (int) $place->id, 'topic' => $topic, 'cause' => $walk->cause], $for === null ? $by : null);
        LookForTheLaw::dispatch((int) $walk->id, $for === null ? null : (int) $for->id);

        return [$walk, []];
    }

    public function carryOut(int $walkId, ?int $company = null): void
    {
        $isMine = LegalDiscovery::query()->whereKey($walkId)->where('state', LegalDiscovery::WAITING)
            ->update(['state' => LegalDiscovery::RUNNING, 'started_at' => now(), 'updated_at' => now()]) === 1;

        if (! $isMine) {
            return;
        }

        $walk = LegalDiscovery::query()->with('jurisdiction')->findOrFail($walkId);
        $errand = $this->companies->errandOf($walk, $company);

        // What a company asked for is never carried out on anybody else's account.
        if ($errand === null && $this->companies->isACompanys($walk)) {
            $this->end($walk, self::CUT_OFF);

            return;
        }

        $allowance = $errand === null ? $this->allowances->ofNobody() : $this->allowances->ofCompany($errand->legalEntity, 'law-discovery:'.$walk->id, $errand->asker, false);
        $sites = array_slice($this->hosts->ofPlace((int) $walk->jurisdiction_id), 0, self::SITES);

        if ($sites === []) {
            $this->end($walk, self::NO_OFFICIAL_SITE);

            return;
        }

        $walked = [];
        $found = collect();

        foreach ($sites as $site) {
            [$links, $state] = $this->linksOf($site, $allowance);
            $walked[] = ['host' => $site->host, 'known_by' => $site->knownBy, 'state' => $state, 'pages' => count($links)];
            $found = $found->merge($links);
        }

        $found = self::worthReading($found, $walk->topic);

        if ($walk->topic !== null && $found->count() < self::READ_AT_ONCE) {
            $found = $found->merge($this->searched($walk, $allowance))->unique('digest')->values();
        }

        $why = $this->readThem($walk, $found, $allowance);
        $walk->forceFill(['sites' => $walked, ...$this->taken($allowance)]);
        $this->end($walk, $why);
    }

    public function wasCutOff(int $walkId): void
    {
        $walk = LegalDiscovery::query()->find($walkId);

        if ($walk !== null && $walk->isUnderWay()) {
            $this->end($walk, self::CUT_OFF);
        }
    }

    /**
     * Which subjects of which places nobody has walked the public sites for in a while.
     *
     * @param  list<array{place: Jurisdiction, subject: string}>  $wanted
     * @return array{new: list<array{place: Jurisdiction, subject: string}>, rest: list<array{place: Jurisdiction, subject: string}>, under_way: int} `rest` was walked, or has no site to walk
     */
    public function notWalked(array $wanted): array
    {
        $this->hosts->forget();
        $states = LegalDiscovery::query()->whereIn('jurisdiction_id', array_map(static fn (array $one): int => (int) $one['place']->id, $wanted))
            ->where('asked_at', '>=', now()->subDays(self::AGAIN_AFTER_DAYS))->get(['jurisdiction_id', 'topic', 'state'])
            ->groupBy(static fn (LegalDiscovery $walk): string => $walk->jurisdiction_id.' '.$walk->topic);
        $found = ['new' => [], 'rest' => [], 'under_way' => 0];

        foreach ($wanted as $one) {
            $there = $states->get($one['place']->id.' '.$one['subject'])?->pluck('state') ?? collect();

            if ($there->intersect(LegalDiscovery::UNDER_WAY)->isNotEmpty()) {
                $found['under_way']++;
            } else {
                $found[$there->isEmpty() && $this->hosts->ofPlace((int) $one['place']->id) !== [] ? 'new' : 'rest'][] = $one;
            }
        }

        return $found;
    }

    /** The place whose turn has come, longest waited first. @return list<Jurisdiction> */
    public function due(): array
    {
        $limits = LawLimits::now();
        $places = array_diff($this->hosts->places(), Jurisdiction::idsSwitchedOff());

        if (! $limits->isUnattended || $places === []) {
            return [];
        }

        $last = LegalDiscovery::query()->whereIn('jurisdiction_id', $places)->whereNull('topic')->groupBy('jurisdiction_id')
            ->selectRaw('jurisdiction_id, max(asked_at) as at')->pluck('at', 'jurisdiction_id');
        $before = now()->subDays($limits->limits['days_between_walks'])->toDateTimeString();
        $waiting = array_filter($places, static fn (int $place): bool => ! isset($last[$place]) || $last[$place] <= $before);
        usort($waiting, static fn (int $a, int $b): int => [$last[$a] ?? '', $a] <=> [$last[$b] ?? '', $b]);
        $order = array_flip(array_slice($waiting, 0, $limits->limits['places_a_day']));

        return Jurisdiction::query()->findMany(array_keys($order))->sortBy(static fn (Jurisdiction $one): int => $order[$one->id])->values()->all();
    }

    /** @return array{0: list<array{address: string, title: ?string, how: string, on: ?string}>, 1: string}  the links of a site and how its reading went */
    private function linksOf(OfficialHost $site, Allowance $allowance): array
    {
        $start = $this->reader->read(new PageRequest($site->start ?? 'https://'.$site->host.'/', ObservedReading::PURPOSE, 86_400, true), $allowance);

        if ($start->version === null) {
            return [[], (string) FetchOutcome::ofTheReader($start->state, $start->reason, null, $site->host, 0)->reason];
        }

        return [array_map(static fn (array $link): array => [
            'address' => (string) $link['to'],
            'title' => isset($link['text']) ? (string) $link['text'] : null,
            'how' => ($link['rel'] ?? null) === 'entry' ? 'feed' : (filled($link['text'] ?? null) ? 'page' : 'site_map'),
            'on' => $link['on'] ?? null,
        ], $this->sites->named($start->version, new LinkRule([], ObservedReading::PURPOSE, 1, self::READ_AT_ONCE), $allowance)), $start->state];
    }

    /**
     * Those that speak of the subject, or of the law at all where no subject was named, the newest first.
     *
     * @param  Collection<int, array<string, mixed>>  $links
     * @return Collection<int, array<string, mixed>>
     */
    private static function worthReading(Collection $links, ?string $topic): Collection
    {
        return $links
            ->map(static function (array $link) use ($topic): array {
                $path = (string) parse_url($link['address'], PHP_URL_PATH);
                $speaks = $topic === null ? SubjectWords::topicOf($link['title'], $path) : (SubjectWords::speaksOf($topic, $link['title'], $path) ? $topic : null);

                return [...$link, 'topic' => $speaks, 'digest' => ObservedReading::digestOf($link['address']),
                    'worth' => ($speaks === null ? 0 : 2) + (int) SubjectWords::namesAText($link['title'], $path)];
            })
            ->filter(static fn (array $link): bool => $topic === null ? $link['worth'] > 0 : $link['topic'] !== null)
            ->unique('digest')
            ->sort(static fn (array $a, array $b): int => [$b['worth'], $b['on'] ?? ''] <=> [$a['worth'], $a['on'] ?? ''])
            ->values();
    }

    /** @return list<array<string, mixed>> */
    private function searched(LegalDiscovery $walk, Allowance $allowance): array
    {
        $words = SubjectWords::toSearch((string) $walk->topic).' '.$walk->jurisdiction->name;
        $answer = $this->web->find(new SearchRequest($words, '', self::country($walk->jurisdiction), SearchRequest::OFFICIAL, 20), $allowance);

        if ($allowance instanceof RunAllowance) {
            $allowance->heardSearch($answer);
        }

        return array_values(array_map(static fn (object $hit): array => [
            'address' => $hit->address, 'title' => $hit->title, 'how' => 'search', 'topic' => $walk->topic, 'digest' => ObservedReading::digestOf($hit->address),
        ], array_filter($answer->hits, static fn (object $hit): bool => WebAddress::kept($hit->address) !== null)));
    }

    /** @param  Collection<int, array<string, mixed>>  $found */
    private function readThem(LegalDiscovery $walk, Collection $found, Allowance $allowance): ?string
    {
        $read = 0;

        foreach ($found as $one) {
            if ($walk->started_at?->diffInSeconds(now(), true) > self::SECONDS) {
                return 'took_too_long';
            }

            if ($read >= self::READ_AT_ONCE) {
                break;
            }

            $became = $this->reading->first($one, $walk->jurisdiction, $allowance);

            if (in_array($became['why'], self::ENDS_IT, true)) {
                return $allowance->why() === null ? 'research_stands_still' : 'limit_reached';
            }

            $read += (int) ($became['state'] !== LegalDiscoveryFind::KNOWN);
            $walk->finds()->firstOrCreate(['address_digest' => $one['digest']], [
                'address' => (string) WebAddress::kept($one['address']), 'host' => (string) WebAddress::host($one['address']),
                'title' => filled($one['title']) ? mb_substr((string) $one['title'], 0, 300) : null,
                'how' => $one['how'], 'state' => $became['state'], 'why' => $became['why'], 'legal_source_id' => $became['source']?->id,
            ]);
        }

        return null;
    }

    /** @return array<string, int> */
    private function taken(Allowance $allowance): array
    {
        // What a company used is in its own ledger, and a row every company can read does not repeat it.
        return $allowance instanceof LawAllowance
            ? ['pages' => $allowance->used(Allowance::PAGES), 'bytes' => $allowance->used(Allowance::BYTES), 'seconds' => $allowance->used(Allowance::SECONDS), 'searches' => $allowance->used(Allowance::SEARCHES)]
            : [];
    }

    private function end(LegalDiscovery $walk, ?string $why): void
    {
        $walk->forceFill(['state' => $why === null ? LegalDiscovery::DONE : LegalDiscovery::STOPPED, 'why' => $why, 'ended_at' => now()])->save();
        $this->audit->log(self::ENDED, $walk, [], ['state' => $walk->state, 'why' => $why, ...$walk->finds()->groupBy('state')->reorder()->selectRaw('state, count(*) as n')->pluck('n', 'state')->all()], $walk->asker);
    }

    private static function country(Jurisdiction $place): ?string
    {
        return preg_match('/^[A-Z]{2}$/', (string) $place->country_code) === 1 ? $place->country_code : null;
    }

    private static function giveUpOnTheLost(Jurisdiction $place, ?string $topic): void
    {
        LegalDiscovery::query()->where('jurisdiction_id', $place->id)->where('topic', $topic)->whereIn('state', LegalDiscovery::UNDER_WAY)
            ->where('updated_at', '<', now()->subMinutes(self::GIVEN_UP_AFTER_MINUTES))
            ->update(['state' => LegalDiscovery::STOPPED, 'why' => self::CUT_OFF, 'ended_at' => now(), 'updated_at' => now()]);
    }
}
