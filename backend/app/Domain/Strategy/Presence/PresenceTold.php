<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Presence;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Research\PageRead;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Contracts\PortfolioRow;
use App\Domain\Strategy\Contracts\PutOff;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TellsWhatStands;
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Models\LegalEntity;
use App\Models\StrategyMention;
use App\Models\StrategyPresenceAdvice;
use App\Models\StrategyPresenceFinding as Finding;
use App\Models\StrategyPresencePlace;
use App\Models\StrategyScore;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;

/** What our sites, channels and name put on the pages that all parts of the center share. */
final readonly class PresenceTold implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower, TellsWhatStands
{
    private const READ_WITHIN_DAYS = 8;

    private const MOST_WAITING = 20;

    /** From this severity on a brief and a guardian are told. */
    private const TOLD = [Severity::CRITICAL, Severity::HIGH, Severity::MEDIUM];

    private const MOST_FACTS = 6;

    public const BY_SEVERITY = "case severity when 'critical' then 0 when 'high' then 1 when 'medium' then 2 else 3 end";

    public function __construct(private ScoreDesk $scores, private EntityClock $clock) {}

    public function cards(TowerAsk $ask): array
    {
        $title = Said::of('strategy_presence.tower.sites');
        $sites = PresencePlaces::ours()->where('kind', StrategyPresencePlace::SITE)->get();

        if ($sites->isEmpty()) {
            return [new TowerCard('presence.sites', $title, TowerCard::UNKNOWN, Said::of('strategy_presence.tower.no_site'), link: PresenceLinks::ALL), $this->scoreCard($ask->who->company)];
        }

        [$readOn, $coverage, $lately] = $this->reading($ask->who->company);
        $open = $this->open()->selectRaw("count(*) filter (where severity = 'critical') as critical, count(*) filter (where severity = 'high') as high")->toBase()->first();
        [$state, $said, $count] = match (true) {
            $open->critical > 0 => [TowerCard::ACT, 'critical', (int) $open->critical],
            $open->high > 0 => [TowerCard::WATCH, 'high', (int) $open->high],
            // Quiet says something only where somebody went through the pages lately.
            $lately > 0 => [TowerCard::GOOD, 'nothing_urgent', 0],
            default => [TowerCard::UNKNOWN, match (true) {
                $readOn !== null => 'not_read_lately', $sites->contains(static fn (StrategyPresencePlace $one): bool => $one->state === PageRead::BLOCKED) => 'shut_to_us', default => 'nothing_read',
            }, null],
        };

        return [new TowerCard('presence.sites', $title, $state, Said::of('strategy_presence.tower.'.$said, ['count' => (int) $count]), count: $count, asOf: $readOn, coverage: $coverage, link: PresenceLinks::ALL), $this->scoreCard($ask->who->company)];
    }

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $may = static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, (int) $company->id);
        $findings = $this->open()->with('place')->whereIn('severity', [Severity::CRITICAL, Severity::HIGH])->orderByRaw(self::BY_SEVERITY)->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (Finding $one): Waiting => new Waiting('presence.finding', (int) $one->id, Said::of('strategy_presence.waits.finding', ['where' => (string) $one->place->host, 'said' => Said::fromKept($one->said)]), $one->severity, $one->first_seen_on->toDateString(), PresenceLinks::finding((int) $one->strategy_presence_place_id, (int) $one->id), isTheirs: $may(Permissions::STRATEGY_EVALUATE_SOURCES)));
        $mentions = StrategyMention::query()->where('state', StrategyMention::OPEN)->whereNotNull('issue')->orderByRaw("case strength when 'strong' then 0 when 'moderate' then 1 else 2 end")->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (StrategyMention $one): Waiting => new Waiting('presence.mention', (int) $one->id, Said::of('strategy_presence.waits.mention', ['where' => $one->host, 'issue' => Said::of('strategy_presence.issues.'.$one->issue)]),
                $one->strength === 'strong' ? Severity::HIGH : Severity::MEDIUM, $one->first_seen_on->toDateString(), PresenceLinks::mention((int) $one->id), isTheirs: $may(Permissions::STRATEGY_EVALUATE_SOURCES)));
        $advice = StrategyPresenceAdvice::query()->where('state', StrategyPresenceAdvice::PROPOSED)->where('priority', 1)->orderBy('id')->limit($putOff->reading(self::MOST_WAITING))->get()
            ->map(static fn (StrategyPresenceAdvice $one): Waiting => new Waiting('presence.advice', (int) $one->id, Said::fromKept($one->said), Severity::MEDIUM, $one->created_at->toDateString(), PresenceLinks::advice((int) $one->id), isTheirs: $may(Permissions::STRATEGY_PREPARE)));

        return array_merge(...array_map(static fn (iterable $all): array => Waiting::atMost(self::MOST_WAITING, $all, $putOff), [$findings, $mentions, $advice]));
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $like = '%'.addcslashes(trim($words), '%_\\').'%';

        if ($like === '%%') {
            return [];
        }

        $has = static fn (array $columns): \Closure => static function (Builder $any) use ($columns, $like): void {
            foreach ($columns as $column) {
                $any->orWhere($column, 'ilike', $like);
            }
        };
        $found = [];

        foreach (PresencePlaces::ours()->where($has(['host', 'name', 'name_ar', 'address']))->orderBy('id')->limit($limit)->get() as $one) {
            $found[] = new Found($one->isASite() ? 'our_site' : 'our_channel', (int) $one->id, $one->name ?? $one->address, $one->isASite() ? PresenceLinks::site((int) $one->id) : PresenceLinks::channel((int) $one->id), Said::of('strategy_presence.places.'.$one->kind));
        }

        $left = $limit - count($found);

        foreach ($left <= 0 ? [] : StrategyMention::query()->where($has(['host', 'title']))->orderByDesc('last_seen_on')->orderByDesc('id')->limit($left)->get() as $one) {
            $found[] = new Found('mention', (int) $one->id, $one->title ?? $one->host, PresenceLinks::mention((int) $one->id), Said::of('strategy_presence.a_mention', ['where' => $one->host, 'day' => $one->last_seen_on->toDateString()]));
        }

        return $found;
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        [$from, $to] = [$ask->days->start->toDateString(), $ask->days->end->toDateString()];
        $title = Said::of('strategy_presence.brief.title');
        $forWhoeverMayRead = $ask->isForWhoeverMayRead();
        $findings = Finding::query()->when($forWhoeverMayRead, static fn (Builder $all): Builder => $all->whateverItNeeds())->with(self::itsPlace())->where('state', Finding::OPEN)->whereIn('severity', self::TOLD)
            ->whereBetween('first_seen_on', [$from, $to])->orderByRaw(self::BY_SEVERITY)->orderByDesc('id')->limit($ask->most(self::MOST_FACTS))->get()->map(self::ofAFinding(...));
        $mentions = StrategyMention::query()->when($forWhoeverMayRead, static fn (Builder $all): Builder => $all->whateverItNeeds())->where('state', '!=', StrategyMention::SET_ASIDE)
            ->whereBetween('first_seen_on', [$from, $to])->orderByRaw('issue is null')->orderByDesc('id')->limit($ask->most(self::MOST_FACTS))->get()->map(self::ofAMention(...));
        $facts = [...$findings, ...$mentions];

        // That nothing is new, or nothing else, is only known where every site was gone through in these days or since.
        $sites = PresencePlaces::ours()->whateverItNeeds()->where('kind', StrategyPresencePlace::SITE)->get();
        $isAllRead = $sites->isNotEmpty() && $sites->every(static fn (StrategyPresencePlace $one): bool => $one->walked_at !== null && $one->walked_at->toDateString() >= $from);

        if ($facts !== []) {
            return BriefPart::of('presence', $title, array_slice($facts, 0, $ask->most(2 * self::MOST_FACTS)), $isAllRead);
        }

        return $isAllRead ? BriefPart::nothingChanged('presence', $title) : null;
    }

    public function section(): string
    {
        return 'presence';
    }

    /** What is open on our own sites, and what looks wrong elsewhere and nobody has looked at, whenever it was first seen. */
    public function standing(Knowledge $who): array
    {
        return [
            ...Finding::query()->whateverItNeeds()->with(self::itsPlace())->where('state', Finding::OPEN)->whereHas('place', static fn (Builder $place): Builder => $place->whateverItNeeds()->whereNull('strategy_party_id')->where('is_followed', true))->where('legal_entity_id', $who->company->id)->whereIn('severity', self::TOLD)->orderByRaw(self::BY_SEVERITY)->orderByDesc('id')->get()->map(self::ofAFinding(...)),
            ...StrategyMention::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('state', StrategyMention::OPEN)->whereNotNull('issue')->orderByDesc('id')->get()->map(self::ofAMention(...)),
        ];
    }

    /** The place a finding is on, for everybody the finding itself is told to. */
    private static function itsPlace(): array
    {
        return ['place' => static fn (Relation $place): Relation => $place->whateverItNeeds()];
    }

    private static function ofAFinding(Finding $one): BriefFact
    {
        return new BriefFact(Said::of('strategy_presence.waits.finding', ['where' => (string) $one->place->host, 'said' => Said::fromKept($one->said)]), $one->severity, $one->first_seen_on->toDateString(), needs: $one->needs, link: PresenceLinks::finding((int) $one->strategy_presence_place_id, (int) $one->id),
            // Which site it is on is said with it: several sites have the same to show, and the lists stand beside one another.
            // One that was cleared and is there again is seen from another day on.
            about: 'finding:'.$one->id.':'.$one->first_seen_on->toDateString(), matter: 'presence:'.$one->id);
    }

    private static function ofAMention(StrategyMention $one): BriefFact
    {
        return new BriefFact(
            $one->issue === null ? Said::of('strategy_presence.brief.named', ['where' => $one->host]) : Said::of('strategy_presence.waits.mention', ['where' => $one->host, 'issue' => Said::of('strategy_presence.issues.'.$one->issue)]),
            $one->issue === null ? Severity::LOW : Severity::MEDIUM, $one->first_seen_on->toDateString(), needs: $one->needs, link: PresenceLinks::mention((int) $one->id),
            matter: 'mention:'.mb_substr($one->host, 0, 150).':'.$one->issue,
        );
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        [$readOn, $coverage] = $this->reading($company);
        $score = $this->newestScore($company);
        $value = $score?->value;
        $many = $this->open()->whereIn('severity', [Severity::CRITICAL, Severity::HIGH])->count();
        $open = $readOn === null && $many === 0 ? null : $many;
        $all = PresencePlaces::ours()->where('kind', StrategyPresencePlace::SITE);

        return new PortfolioRow($company, [
            new PortfolioFact('presence.score', Said::of('strategy_presence.score.name'), value: $value === null ? null : (string) $value,
                whyNone: $value === null ? Said::of('strategy_presence.tower.score_'.($score === null ? 'none' : 'withheld')) : null, asOf: $score?->worked_on->toDateString(), coverage: $score?->coverage, link: PresenceLinks::SCORE),
            new PortfolioFact('presence.open', Said::of('strategy_presence.portfolio.open'), value: $open === null ? null : (string) $open,
                whyNone: $open === null ? Said::of('strategy_presence.tower.'.((clone $all)->exists() ? 'nothing_read' : 'no_site')) : null, asOf: $readOn, coverage: $coverage, link: PresenceLinks::ALL),
        ], (clone $all)->count() !== $all->whateverItNeeds()->count());
    }

    private function scoreCard(LegalEntity $company): TowerCard
    {
        $score = $this->newestScore($company);
        $value = $score?->value;

        return new TowerCard('presence.score', Said::of('strategy_presence.score.name'), $value === null ? TowerCard::UNKNOWN : TowerCard::PLAIN, $value === null
            ? Said::of('strategy_presence.tower.score_'.($score === null ? 'none' : 'withheld'))
            : Said::of('strategy_presence.tower.score', ['value' => Written::plain((string) $value, 0)]), asOf: $score?->worked_on->toDateString(), coverage: $score?->coverage, link: PresenceLinks::SCORE);
    }

    private function newestScore(LegalEntity $company): ?StrategyScore
    {
        $points = $this->scores->trend(BrandScore::MODEL, $company)->scores;

        return $points === [] ? null : end($points);
    }

    /** @return Builder<Finding> what is open on the sites that are ours */
    private function open(): Builder
    {
        return Finding::query()->where('state', Finding::OPEN)->whereHas('place', static fn (Builder $place): Builder => $place->whereNull('strategy_party_id')->where('is_followed', true));
    }

    /** @return array{?string, ?string, int} the last day the pages of a site of ours were gone through, how many sites of a hundred lately, and how many that is. A channel that is read says nothing of a site */
    private function reading(LegalEntity $company): array
    {
        $all = PresencePlaces::ours()->where('kind', StrategyPresencePlace::SITE)->get();
        $zone = $this->clock->today($company)->getTimezone();
        $since = $this->clock->today($company)->subDays(self::READ_WITHIN_DAYS);
        $lately = $all->filter(static fn (StrategyPresencePlace $one): bool => $one->walked_at?->greaterThanOrEqualTo($since) === true)->count();
        $last = $all->max('walked_at');

        return [$last?->setTimezone($zone)->toDateString(), $all->isEmpty() ? null : (string) intdiv(100 * $lately, $all->count()), $lately];
    }
}
