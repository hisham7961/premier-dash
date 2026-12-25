<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Chances;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Chances\Finders\Answer;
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
use App\Domain\Strategy\Contracts\TowerAsk;
use App\Domain\Strategy\Contracts\TowerCard;
use App\Domain\Strategy\Contracts\Waiting;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyOpportunity as One;
use App\Models\StrategyOpportunityLook;
use App\Models\StrategyOpportunityMove;
use App\Models\StrategyOpportunityReading;
use App\Models\StrategyPaper;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Rows;

/** What the opportunities have to say on the pages everybody shares. */
final readonly class ChancesTold implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower
{
    public const SECTION = 'chances';

    private const AT_MOST = 50;

    private const IN_A_BRIEF = 6;

    /** So many that nobody took are put before those who could, the newest first. */
    private const FREE_AT_MOST = 5;

    public function __construct(private EntityClock $clock) {}

    public function waiting(LegalEntity $company, User $reader, PutOff $putOff): array
    {
        $today = $this->clock->today($company);
        $soon = $today->addDays(7)->toDateString();
        $theirs = static fn (): Builder => self::open((int) $company->id)->where('owner_id', $reader->id);
        $steps = $theirs()->where('next_step_on', '<=', $soon)->orderBy('next_step_on')->orderBy('id')->limit($putOff->reading(self::AT_MOST))->get()
            ->map(static fn (One $one): Waiting => self::waits('next_step', $one, $one->next_step_on->lessThan($today) ? Severity::HIGH : Severity::MEDIUM, $one->updated_at, $one->next_step_on));
        // One whose next step is due is looked at with it.
        $reviews = $theirs()->where('next_review_on', '<=', $today->toDateString())->where(static fn (Builder $later): Builder => $later->whereNull('next_step_on')->orWhere('next_step_on', '>', $soon))
            ->orderBy('next_review_on')->orderBy('id')->limit($putOff->reading(self::AT_MOST))->get()
            ->map(static fn (One $one): Waiting => self::waits('review', $one, Severity::MEDIUM, $one->updated_at, $one->next_review_on));
        $own = One::query()->where('legal_entity_id', $company->id)->where('owner_id', $reader->id);
        $back = (clone $own)->where('stage', One::DEFERRED)->where('deferred_until', '<=', $today->toDateString())->orderBy('deferred_until')->orderBy('id')->limit($putOff->reading(self::AT_MOST))->get()
            ->map(static fn (One $one): Waiting => self::waits('put_off_until_now', $one, Severity::MEDIUM, $one->closed_at ?? $one->updated_at, $one->deferred_until));
        $over = (clone $own)->where('stage', One::COMPLETED)->orderBy('closed_at')->orderBy('id')->limit($putOff->reading(self::AT_MOST))->get()
            ->map(static fn (One $one): Waiting => self::waits('came_of_it', $one, Severity::MEDIUM, $one->closed_at ?? $one->updated_at, $one->deferred_until));
        $waits = array_merge(...array_map(static fn (iterable $all): array => Waiting::atMost(self::AT_MOST, $all, $putOff), [$steps, $reviews, $back, $over]));

        if (! CompanyAuthority::holdsForEntity($reader, Permissions::STRATEGY_PREPARE, (int) $company->id)) {
            return $waits;
        }

        // One of the two stands for both.
        $twice = self::open((int) $company->id)->whereNotNull('party_joined_at')->whereNull('joined_to_id')
            ->whereExists(static fn (Rows $twin): Rows => $twin->from('strategy_opportunities as twin')->selectRaw('1')->where('twin.legal_entity_id', $company->id)->whereColumn('twin.party_id', 'strategy_opportunities.party_id')->whereColumn('twin.idea', 'strategy_opportunities.idea')->whereColumn('twin.id', '!=', 'strategy_opportunities.id')->whereNull('twin.joined_to_id'))
            ->lazyById(self::AT_MOST)->filter(static fn (One $one): bool => $one->twins()->exists())->unique(static fn (One $one): string => $one->party_id.'|'.$one->idea)
            ->map(static fn (One $one): Waiting => self::waits('twice', $one, Severity::MEDIUM, $one->party_joined_at));
        $free = self::open((int) $company->id)->whereNull('owner_id')->orderByDesc('found_on')->orderByDesc('id')->limit($putOff->reading(self::FREE_AT_MOST))->get()
            ->map(static fn (One $one): Waiting => self::waits('nobody_took', $one, Severity::LOW, $one->found_on, isTheirs: false));

        return [...$waits, ...Waiting::atMost(self::AT_MOST, $twice, $putOff), ...Waiting::atMost(self::FREE_AT_MOST, $free, $putOff)];
    }

    public function cards(TowerAsk $ask): array
    {
        $company = (int) $ask->who->company->id;
        $link = ChancePages::all($company);
        $title = Said::of('strategy_chances.tower.title');
        $look = $this->lastLook($company);

        if ($look === null && One::query()->where('legal_entity_id', $company)->doesntExist()) {
            return [new TowerCard('chances.open', $title, TowerCard::UNKNOWN, Said::of('strategy_chances.tower.never_looked'), link: $link)];
        }

        $today = $this->clock->today($ask->who->company)->toDateString();
        $open = self::open($company)->get(['id', 'stage', 'next_step_on']);
        $late = $open->filter(static fn (One $one): bool => $one->next_step_on !== null && $one->next_step_on->toDateString() < $today)->count();
        $behind = StrategyOpportunityReading::query()->where('legal_entity_id', $company)->whereIn('opportunity_id', $open->where('stage', One::IN_PROGRESS)->pluck('id'))
            ->orderByDesc('days_to')->get(['opportunity_id', 'measure', 'state'])->unique(static fn (StrategyOpportunityReading $one): string => $one->opportunity_id.$one->measure)->where('state', StrategyOpportunityReading::WORSE)->pluck('opportunity_id')->unique()->count();
        // Whether something is hidden from this reader follows from what they hold, never from what there is.
        $isPart = $this->seesOnlyAPart($ask->reader, $company);

        return [new TowerCard(
            'chances.open', $title, $late + $behind > 0 ? TowerCard::ACT : ($open->isEmpty() && $isPart ? TowerCard::UNKNOWN : TowerCard::PLAIN),
            match (true) {
                $behind > 0 => Said::of('strategy_chances.tower.behind', ['count' => $behind]),
                $late > 0 => Said::of('strategy_chances.tower.late', ['count' => $late]),
                $isPart => Said::of('strategy_chances.tower.a_part', ['count' => $open->count()]),
                default => Said::of('strategy_chances.tower.'.($open->isEmpty() ? 'none' : 'open'), ['count' => $open->count()]),
            },
            count: $open->count(), asOf: $look?->done_at?->toIso8601String(), link: $link,
        )];
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        if (trim($words) === '') {
            return [];
        }

        $like = '%'.addcslashes(mb_strtolower(trim($words)), '%_\\').'%';
        $ones = One::query()->where('legal_entity_id', $company->id)
            ->where(static fn (Builder $either): Builder => $either->whereRaw("lower(titled->>'en') like ?", [$like])->orWhereRaw("lower(titled->>'ar') like ?", [$like]))
            ->orderByDesc('last_seen_on')->orderByDesc('id')->limit($limit)->get()
            ->map(self::found(...));
        $papers = StrategyPaper::query()->where('legal_entity_id', $company->id)->whereRaw('lower(name) like ?', [$like])->orderByDesc('id')->limit($limit)->get()
            ->map(static fn (StrategyPaper $one): Found => new Found('chances.paper', (int) $one->id, $one->name, ChancePages::paper($one), Said::of('strategy_chances.paper')));

        return $ones->concat($papers)->take($limit)->values()->all();
    }

    /** One opportunity as a search and a plan name it. */
    public static function found(One $one): Found
    {
        return new Found('chances.opportunity', (int) $one->id, $one->titled[app()->getLocale()] ?? $one->titled['en'], ChancePages::one($one), ChanceWords::of('stages', $one->stage));
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        $company = (int) $ask->who->company->id;
        $title = Said::of('strategy_chances.tower.title');
        [$from, $to] = [$ask->days->utcStart(), $ask->days->utcEndExclusive()];
        $in = static fn (Builder $query, string $column): Builder => $query->where($column, '>=', $from)->where($column, '<', $to);
        $facts = [];

        foreach ($in(StrategyOpportunityMove::query()->where('legal_entity_id', $company), 'created_at')->where('state', '!=', StrategyOpportunityMove::WAITING)
            ->whereIn('to_stage', [One::DISCOVER, One::APPROVED, One::REJECTED, One::IN_PROGRESS, One::COMPLETED, One::ABANDONED, One::LEARNED])->with('opportunity')->orderByDesc('id')->limit($ask->most(self::IN_A_BRIEF))->get() as $move) {
            if ($move->opportunity !== null) {
                $facts[] = new BriefFact(
                    Said::of('strategy_chances.brief.'.($move->kind === StrategyOpportunityMove::REOPENED ? 'reopened' : 'moved'), ['title' => $move->opportunity->titled, 'stage' => ChanceWords::of('stages', $move->to_stage)]),
                    $move->kind === StrategyOpportunityMove::REOPENED ? Severity::MEDIUM : Severity::LOW, $move->created_at->toDateString(), needs: array_values(array_unique([...$move->needs, ...$move->opportunity->needs])), link: ChancePages::one($move->opportunity),
                );
            }
        }

        foreach ($in(StrategyOpportunityReading::query()->where('legal_entity_id', $company), 'read_at')->where('state', StrategyOpportunityReading::WORSE)->with('opportunity')->limit($ask->most(self::IN_A_BRIEF))->get() as $reading) {
            if ($reading->opportunity !== null) {
                $facts[] = new BriefFact(Said::of('strategy_chances.brief.worse', ['title' => $reading->opportunity->titled, 'measure' => $reading->agreed['name']]), Severity::HIGH, $reading->days_to->toDateString(),
                    evidenceIds: array_values(array_filter([(int) $reading->evidence_id])), needs: array_values(array_unique([...$reading->needs, ...$reading->opportunity->needs])), link: ChancePages::one($reading->opportunity));
            }
        }

        foreach ($in(One::query()->where('legal_entity_id', $company), 'created_at')->orderByDesc('id')->limit($ask->most(self::IN_A_BRIEF))->get() as $one) {
            $facts[] = new BriefFact(self::said('brief.found', $one), Severity::LOW, $one->found_on->toDateString(), needs: $one->needs, link: ChancePages::one($one));
        }

        if ($facts !== []) {
            return BriefPart::of(self::SECTION, $title, $facts);
        }

        // That nothing came can only be said where every day was looked at to its end and the reader sees everything.
        return $ask->reader !== null && $this->seesOnlyAPart($ask->reader, $company) ? null : ($this->lookedOnEveryDay($ask, $company) ? BriefPart::nothingChanged(self::SECTION, $title) : null);
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        $id = (int) $company->id;
        $look = $this->lastLook($id);
        $count = self::open($id)->count();
        $isPart = $this->seesOnlyAPart($reader, $id);
        $why = $count > 0 ? null : ($look === null ? 'never_looked' : ($isPart ? 'withheld' : null));

        return new PortfolioRow($company, [new PortfolioFact(
            'chances.open', Said::of('strategy_chances.tower.title'), value: $why === null ? (string) $count : null, whyNone: $why === null ? null : Said::of('strategy_chances.tower.'.$why),
            asOf: $look?->done_at?->toIso8601String(), link: ChancePages::all($id),
        )], $isPart);
    }

    /** Opportunities rest on sales, purchases, stock and money. Whoever lacks one of these may miss some. */
    public function seesOnlyAPart(User $reader, int $company): bool
    {
        foreach ([Permissions::STRATEGY_VIEW_FINANCE, Permissions::SALES_VIEW, Permissions::PURCHASES_VIEW, Permissions::INVENTORY_VIEW] as $permission) {
            if (! CompanyAuthority::holdsForEntity($reader, $permission, $company)) {
                return true;
            }
        }

        return false;
    }

    private function lastLook(int $company): ?StrategyOpportunityLook
    {
        return StrategyOpportunityLook::query()->where('legal_entity_id', $company)->where('state', StrategyOpportunityLook::DONE)->orderByDesc('done_at')->first();
    }

    private function lookedOnEveryDay(BriefAsk $ask, int $company): bool
    {
        $looks = StrategyOpportunityLook::query()->where('legal_entity_id', $company)->where('state', StrategyOpportunityLook::DONE)
            ->whereBetween('slot', [$ask->days->startDate(), $ask->days->endDate()])->get()->filter(static fn (StrategyOpportunityLook $one): bool => array_filter(
                $one->checks, static fn (array $check): bool => in_array($check['state'], [Answer::HELD, Answer::FAILED, Answer::UNAVAILABLE], true),
            ) === []);

        return $looks->count() === $ask->days->days();
    }

    /** @return Builder<One> */
    private static function open(int $company): Builder
    {
        return One::query()->where('legal_entity_id', $company)->whereIn('stage', One::OPEN);
    }

    private static function waits(string $what, One $one, string $severity, CarbonInterface $since, ?CarbonInterface $on = null, bool $isTheirs = true): Waiting
    {
        return new Waiting('chances.'.$what, (int) $one->id, self::said('waits.'.$what, $one), $severity, $since->toDateString(), ChancePages::one($one), $on?->toDateString(), $isTheirs);
    }

    private static function said(string $line, One $one): Said
    {
        return Said::of('strategy_chances.'.$line, ['title' => $one->titled]);
    }
}
