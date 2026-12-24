<?php

declare(strict_types=1);

namespace App\Domain\Legal\Discovery;

use App\Domain\Access\AuditLogger;
use App\Domain\Legal\Fetch\FetchOutcome;
use App\Domain\Legal\Fetch\Search\WebAddress;
use App\Domain\Research\Allowance;
use App\Domain\Research\Limits\RunAllowance;
use App\Domain\Research\LinkRule;
use App\Domain\Research\PageRead;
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
use App\Models\LegalObservedSource;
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

    /** None of the sites of the place gave its page, so nothing is known of what they publish. */
    public const NO_SITE_READ = 'no_site_read';

    /** How a site stands that this walk did not come to. Its turn is with the next one. */
    public const NOT_REACHED = 'not_reached';

    public const NOT_WANTED = 'the_company_does_not_want_it';

    /** Sites of one walk, those that waited longest first. */
    private const SITES = 5;

    /** New pages read in one walk. The rest is found by the next one. */
    private const READ_AT_ONCE = 12;

    /** Days a page that could not be kept is left alone, by how often that was so. */
    private const LEFT_ALONE = [3, 7, 14, 30, 60];

    /** Tries after which a site that never gives its page counts as walked. */
    private const TRIES = 3;

    private const GAVE_ITS_PAGE = [PageRead::READ, PageRead::UNCHANGED];

    private const AGAIN_AFTER_DAYS = 30;

    /** A walk ends before its worker is stopped, with what it has found. */
    private const SECONDS = 720;

    private const GIVEN_UP_AFTER_MINUTES = 60;

    /** What can be used up while pages are still read. Anything else that is gone ends the walk. */
    private const ENDS_NO_WALK = [Allowance::RENDERS, Allowance::SEARCHES, Allowance::MONEY];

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
            return [null, [self::NOT_WANTED]];
        }

        self::giveUpOnTheLost($place, $topic);

        try {
            [$walk, $errand] = DB::transaction(static function () use ($place, $topic, $by, $for, $byOfficer): array {
                $walk = LegalDiscovery::query()->create([
                    'jurisdiction_id' => $place->id, 'topic' => $topic, 'state' => LegalDiscovery::WAITING, 'asked_at' => now(),
                    'cause' => match (true) {
                        $for !== null => LegalDiscovery::FOR_A_COMPANY, $by !== null => LegalDiscovery::BY_A_PERSON, default => LegalDiscovery::BY_SCHEDULE,
                    },
                    'asked_by' => $for === null ? $by?->id : null,
                ]);

                return [$walk, $for === null ? null : LegalResearchErrand::query()->create(['legal_entity_id' => $for->id, 'legal_discovery_id' => $walk->id, 'asked_by' => $by?->id, 'by_officer' => $byOfficer, 'asked_at' => now()])];
            });
        } catch (UniqueConstraintViolationException) {
            return [null, ['looked_for_already']];
        }

        // For a company it stands on that company's own trail, with who asked, and nowhere else.
        $this->audit->log(self::ASKED, $errand ?? $walk, [], ['jurisdiction_id' => (int) $place->id, 'topic' => $topic, 'cause' => $walk->cause, 'legal_discovery_id' => (int) $walk->id], $by);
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

        // Either can have been taken back while this waited its turn.
        $no = match (true) {
            in_array((int) $walk->jurisdiction_id, Jurisdiction::idsSwitchedOff(), true) => 'place_switched_off',
            $errand !== null && ! $this->companies->wants($errand->legalEntity, (int) $walk->jurisdiction_id, $walk->topic) => self::NOT_WANTED,
            default => null,
        };
        $sites = $no === null ? $this->inTurn($walk) : [];

        if ($sites === []) {
            $this->end($walk, $no ?? self::NO_OFFICIAL_SITE, $errand);

            return;
        }

        $allowance = $errand === null ? $this->allowances->ofNobody() : $this->allowances->ofCompany($errand->legalEntity, 'law-discovery:'.$walk->id, $errand->asker, false);
        $walked = [];
        $found = collect();

        foreach ($sites as $at => $site) {
            [$links, $state, $isWhole] = $at < self::SITES ? $this->linksOf($site, $walk->jurisdiction, $allowance) : [[], self::NOT_REACHED, false];
            $walked[] = ['host' => $site->host, 'known_by' => $site->knownBy, 'state' => $state, 'pages' => count($links), 'is_listed_whole' => $isWhole];
            $found = $found->merge($links);
        }

        $isUsedUp = self::isUsedUp($allowance);
        $found = self::worthReading($found, $walk->topic);

        if ($walk->topic !== null && $found->count() < self::READ_AT_ONCE) {
            $found = $found->merge($this->searched($walk, $allowance))->unique('digest')->values();
        }

        [$why, $left] = $this->readThem($walk, $found, $allowance, $errand);
        $states = array_diff(array_column($walked, 'state'), [self::NOT_REACHED]);
        $why ??= match (true) {
            $isUsedUp => 'limit_reached',
            array_intersect($states, self::GAVE_ITS_PAGE) !== [] => null,
            in_array(FetchOutcome::PUT_OFF, $states, true) => 'research_stands_still',
            default => self::NO_SITE_READ,
        };
        $walk->forceFill(['sites' => $walked, 'left_over' => $left, ...$this->taken($allowance)]);
        $this->end($walk, $why, $errand);
    }

    public function wasCutOff(int $walkId, ?int $company = null): void
    {
        $walk = LegalDiscovery::query()->find($walkId);

        if ($walk !== null && $walk->isUnderWay()) {
            $this->end($walk, self::CUT_OFF, $this->companies->errandOf($walk, $company));
        }
    }

    /**
     * Which subjects of which places have a public site that was not read for them in a while.
     *
     * A walk that could read nothing is no walk. Another is made a day later, and a site that never gave its page
     * is let go after a few tries. One that was put off by a limit of ours is never let go for it.
     *
     * @param  list<array{place: Jurisdiction, subject: string}>  $wanted
     * @return array{new: list<array{place: Jurisdiction, subject: string}>, rest: list<array{place: Jurisdiction, subject: string}>, under_way: int, later: int} `rest` was walked, or has no site to walk
     */
    public function notWalked(array $wanted): array
    {
        $this->hosts->forget();
        $walks = LegalDiscovery::query()->whereIn('jurisdiction_id', array_map(static fn (array $one): int => (int) $one['place']->id, $wanted))
            ->where('asked_at', '>=', now()->subDays(self::AGAIN_AFTER_DAYS))->latest('id')->get(['jurisdiction_id', 'topic', 'state', 'sites', 'asked_at'])
            ->groupBy(static fn (LegalDiscovery $walk): string => $walk->jurisdiction_id.' '.$walk->topic);
        $found = ['new' => [], 'rest' => [], 'under_way' => 0, 'later' => 0];

        foreach ($wanted as $one) {
            $there = $walks->get($one['place']->id.' '.$one['subject']) ?? collect();

            if ($there->contains(static fn (LegalDiscovery $walk): bool => $walk->isUnderWay())) {
                $found['under_way']++;

                continue;
            }

            $been = self::been($there);
            $open = array_filter($this->hosts->ofPlace((int) $one['place']->id), static fn (OfficialHost $site): bool => ($been[$site->host]['read'] ?? null) === null && ($been[$site->host]['failed'] ?? 0) < self::TRIES);
            $isNextInTurn = array_any($open, static fn (OfficialHost $site): bool => ! isset($been[$site->host])) && $been !== [];

            if ($open === []) {
                $found['rest'][] = $one;
            } elseif ($there->isEmpty() || $isNextInTurn || $there->first()->asked_at <= now()->subDay()) {
                $found['new'][] = $one;
            } else {
                $found['later']++;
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

        // One that could read no site is tried again the next day, behind those that waited longer.
        $last = LegalDiscovery::query()->whereIn('jurisdiction_id', $places)->whereNull('topic')->groupBy('jurisdiction_id')
            ->selectRaw(<<<'SQL'
                jurisdiction_id, max(asked_at) as at,
                max(asked_at) filter (where sites @> '[{"state": "read"}]' or sites @> '[{"state": "unchanged"}]') as read_at
                SQL)->toBase()->get()->keyBy('jurisdiction_id');
        $aDayAgo = now()->subDay()->toDateTimeString();
        $before = now()->subDays($limits->limits['days_between_walks'])->toDateTimeString();
        $waiting = array_filter($places, static fn (int $place): bool => ! isset($last[$place]) || ($last[$place]->at <= $aDayAgo && ($last[$place]->read_at === null || $last[$place]->read_at <= $before)));
        usort($waiting, static fn (int $a, int $b): int => [$last[$a]->at ?? '', $a] <=> [$last[$b]->at ?? '', $b]);
        $order = array_flip(array_slice($waiting, 0, $limits->limits['places_a_day']));

        return Jurisdiction::query()->findMany(array_keys($order))->sortBy(static fn (Jurisdiction $one): int => $order[$one->id])->values()->all();
    }

    /**
     * The sites of the place, the one that waited longest for a walk on this subject first.
     *
     * @return list<OfficialHost>
     */
    private function inTurn(LegalDiscovery $walk): array
    {
        $been = self::been(LegalDiscovery::query()->where('jurisdiction_id', $walk->jurisdiction_id)->where('topic', $walk->topic)
            ->where('id', '<', $walk->id)->latest('id')->limit(60)->get(['sites', 'asked_at']));
        $sites = $this->hosts->ofPlace((int) $walk->jurisdiction_id);
        usort($sites, static fn (OfficialHost $a, OfficialHost $b): int => [$been[$a->host]['asked'] ?? 0, $been[$a->host]['read'] ?? 0] <=> [$been[$b->host]['asked'] ?? 0, $been[$b->host]['read'] ?? 0]);

        return $sites;
    }

    /**
     * When each site was last asked and last read, and how often it gave nothing. One no walk came to is not named.
     *
     * @param  Collection<int, LegalDiscovery>  $walks  the latest first
     * @return array<string, array{asked: int, read: ?int, failed: int}>
     */
    private static function been(Collection $walks): array
    {
        $been = [];

        foreach ($walks as $walk) {
            foreach ($walk->sites ?? [] as $site) {
                if ($site['state'] === self::NOT_REACHED) {
                    continue;
                }

                $isRead = in_array($site['state'], self::GAVE_ITS_PAGE, true);
                $been[$site['host']] ??= ['asked' => $walk->asked_at->getTimestamp(), 'read' => null, 'failed' => 0];
                $been[$site['host']]['read'] ??= $isRead ? $walk->asked_at->getTimestamp() : null;
                $been[$site['host']]['failed'] += (int) (! $isRead && $site['state'] !== FetchOutcome::PUT_OFF);
            }
        }

        return $been;
    }

    /** @return array{0: list<array{address: string, title: ?string, how: string, on: ?string}>, 1: string, 2: bool}  the links of a site, how its reading went, and whether its own lists were read whole */
    private function linksOf(OfficialHost $site, Jurisdiction $place, Allowance $allowance): array
    {
        $against = $this->reading->against($place);
        $start = $this->reader->read(new PageRequest($site->start ?? 'https://'.$site->host.'/', ObservedReading::PURPOSE, 86_400, true, against: $against), $allowance);

        if ($start->version === null) {
            return [[], (string) FetchOutcome::ofTheReader($start->state, $start->reason, null, $site->host, 0)->reason, false];
        }

        $named = $this->sites->named($start->version, new LinkRule([], ObservedReading::PURPOSE, 1, self::READ_AT_ONCE, against: $against), $allowance);

        return [array_map(static fn (array $link): array => [
            'address' => (string) $link['to'],
            'title' => isset($link['text']) ? (string) $link['text'] : null,
            'how' => ($link['rel'] ?? null) === 'entry' ? 'feed' : (filled($link['text'] ?? null) ? 'page' : 'site_map'),
            'on' => $link['on'] ?? null,
        ], $named->links), $start->state, $named->isWhole];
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
        // The lists of the installation stand on sites of their own. Where the operator named the only ones, none is asked.
        if (array_filter((array) config('premier.legal.fetch.allowed_hosts', [])) !== []) {
            return [];
        }

        $words = SubjectWords::toSearch((string) $walk->topic).' '.$walk->jurisdiction->name;
        $answer = $this->web->find(new SearchRequest($words, '', self::country($walk->jurisdiction), SearchRequest::OFFICIAL, 20), $allowance);

        if ($allowance instanceof RunAllowance) {
            $allowance->heardSearch($answer);
        }

        return array_values(array_map(static fn (object $hit): array => [
            'address' => $hit->address, 'title' => $hit->title, 'how' => 'search', 'topic' => $walk->topic, 'digest' => ObservedReading::digestOf($hit->address),
        ], array_filter($answer->hits, static fn (object $hit): bool => WebAddress::kept($hit->address) !== null)));
    }

    /**
     * @param  Collection<int, array<string, mixed>>  $found
     * @return array{0: ?string, 1: int} what ended it early, and how many pages it knows of and did not open
     */
    private function readThem(LegalDiscovery $walk, Collection $found, Allowance $allowance, ?LegalResearchErrand $errand): array
    {
        $languages = $errand === null ? null : $this->companies->of($errand->legalEntity)->languages;
        $known = LegalObservedSource::query()->whereIn('address_digest', $found->pluck('digest'))->pluck('address_digest')->flip();
        $before = $this->notKeptBefore($found, $errand);
        $isLeftAlone = static fn (array $one): bool => isset($before[$one['digest']]) && ! isset($known[$one['digest']]) && $before[$one['digest']]['until'] > now()->getTimestamp();
        // What was never tried comes first, then what was tried longest ago.
        $turn = $found->reject($isLeftAlone)->sortBy(static fn (array $one): int => $before[$one['digest']]['at'] ?? 0)->values();
        $left = $found->count() - $turn->count();
        $resting = [];
        $read = 0;
        $why = null;

        foreach ($turn as $at => $one) {
            $host = (string) WebAddress::host($one['address']);
            $isOver = $walk->started_at?->diffInSeconds(now(), true) > self::SECONDS;

            if ($isOver || $read >= self::READ_AT_ONCE) {
                $left += $turn->slice($at)->reject(static fn (array $one): bool => isset($known[$one['digest']]))->count();
                $why = $isOver ? 'took_too_long' : $why;

                break;
            }

            $became = isset($resting[$host]) ? null : $this->reading->first($one, $walk->jurisdiction, $allowance, $languages);

            if ($became === null || $became['why'] === FetchOutcome::PUT_OFF) {
                if ($became !== null && self::isUsedUp($allowance)) {
                    $left += $turn->slice($at)->reject(static fn (array $one): bool => isset($known[$one['digest']]))->count();
                    $why = 'limit_reached';

                    break;
                }

                // One site that is left alone for now keeps nobody from the others.
                $resting[$host] = true;
                $left++;
                $why = 'research_stands_still';

                continue;
            }

            $read += (int) ($became['state'] !== LegalDiscoveryFind::KNOWN && ! in_array($became['why'], ObservedReading::UNASKED, true));
            $walk->finds()->firstOrCreate(['address_digest' => $one['digest']], [
                'address' => (string) WebAddress::kept($one['address']), 'host' => $host,
                'title' => filled($one['title']) ? mb_substr((string) $one['title'], 0, 300) : null,
                'how' => $one['how'], 'state' => $became['state'], 'why' => $became['why'], 'legal_source_id' => $became['source']?->id,
            ]);
        }

        return [$why, $left];
    }

    /**
     * What earlier walks opened and did not keep, and until when it is left alone.
     *
     * A page in a language a company did not name is left alone in the walks of that company alone, for as long as it
     * asks for the same ones.
     *
     * @param  Collection<int, array<string, mixed>>  $found
     * @return array<string, array{at: int, until: int}>
     */
    private function notKeptBefore(Collection $found, ?LegalResearchErrand $errand): array
    {
        $said = $errand === null ? null : $this->companies->of($errand->legalEntity)->updated_at;

        return LegalDiscoveryFind::query()->whereIn('address_digest', $found->pluck('digest'))->where('state', LegalDiscoveryFind::REFUSED)
            ->whereNotIn('why', ObservedReading::UNASKED)
            ->where(fn ($find) => $find->where('why', '<>', ObservedReading::ANOTHER_LANGUAGE)
                ->when($errand !== null, fn ($find) => $find->orWhere(fn ($own) => $own->whereIn('legal_discovery_id', $this->companies->walksOf($errand->legalEntity))
                    ->when($said !== null, static fn ($own) => $own->where('created_at', '>=', $said)))))
            ->groupBy('address_digest')->selectRaw('address_digest, count(*) as times, extract(epoch from max(created_at))::bigint as at')->toBase()->get()
            ->mapWithKeys(static fn (object $one): array => [$one->address_digest => [
                'at' => (int) $one->at, 'until' => (int) $one->at + 86_400 * self::LEFT_ALONE[min((int) $one->times, count(self::LEFT_ALONE)) - 1],
            ]])->all();
    }

    private static function isUsedUp(Allowance $allowance): bool
    {
        return $allowance->why() !== null && ! in_array($allowance->why(), self::ENDS_NO_WALK, true);
    }

    /** @return array<string, int> */
    private function taken(Allowance $allowance): array
    {
        // What a company used is in its own ledger, and a row every company can read does not repeat it.
        return $allowance instanceof LawAllowance
            ? ['pages' => $allowance->used(Allowance::PAGES), 'bytes' => $allowance->used(Allowance::BYTES), 'seconds' => $allowance->used(Allowance::SECONDS), 'searches' => $allowance->used(Allowance::SEARCHES)]
            : [];
    }

    /** For a company, that it ended stands on that company's own trail like that it began. */
    private function end(LegalDiscovery $walk, ?string $why, ?LegalResearchErrand $errand = null): void
    {
        $walk->forceFill(['state' => $why === null ? LegalDiscovery::DONE : LegalDiscovery::STOPPED, 'why' => $why, 'ended_at' => now()])->save();
        $this->audit->log(self::ENDED, $errand ?? $walk, [], ['state' => $walk->state, 'why' => $why, ...$walk->finds()->groupBy('state')->reorder()->selectRaw('state, count(*) as n')->pluck('n', 'state')->all()], $errand === null ? $walk->asker : $errand->asker);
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
