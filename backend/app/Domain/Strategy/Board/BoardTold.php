<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\BriefPart;
use App\Domain\Strategy\Contracts\Found;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Contracts\PortfolioRow;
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
use App\Models\StrategyCalibration;
use App\Models\StrategyDecision;
use App\Models\StrategyDecisionStep;
use App\Models\StrategyLesson;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** What the decisions add to the surfaces every part of the center shares. */
final readonly class BoardTold implements IsFoundBySearch, SaysWhatWaits, SpeaksInABrief, StandsInThePortfolio, TellsTheTower
{
    public const SECTION = 'board';

    private const AT_MOST = 100;

    private const IN_A_BRIEF = 8;

    /** Steps that are news to somebody who was not there. */
    private const NEWS = ['approved', 'refused', 'not_the_same_any_more', 'look_again', 'done', 'measured', 'proposed'];

    public function __construct(private EntityClock $clock) {}

    public function waiting(LegalEntity $company, User $reader): array
    {
        $holds = static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, (int) $company->id);
        [$prepares, $approves] = [$holds(Permissions::STRATEGY_PREPARE), $holds(Permissions::STRATEGY_APPROVE)];
        $today = $this->clock->today($company)->toDateString();
        $told = [];

        // A question whose holder is gone is one nobody holds.
        foreach ($this->live($company)->where(static fn (Builder $either): Builder => $either->where('holder_id', $reader->id)->when($prepares, static fn (Builder $any): Builder => $any->orWhereNull('holder_id')->orWhereHas('holder', static fn (Builder $who): Builder => $who->where('is_active', false))))
            ->with('versions')->orderBy('id')->limit(self::AT_MOST)->get() as $one) {
            $version = $one->versions->sortByDesc('version')->first();
            $what = match (true) {
                $one->look_again !== [] && $one->state === StrategyDecision::IN_PROGRESS => 'look_again',
                $one->waits !== null || $one->state === StrategyDecision::CLOSED => $this->isToBeTold($one, $today) ? 'outcome_to_tell' : null,
                $one->state === StrategyDecision::AWAITING_APPROVAL, $one->state === StrategyDecision::DEFERRED => null,
                $one->state === StrategyDecision::UNDER_REVIEW => $version !== null && ! DecisionDesk::sits($version) ? 'heard' : null,
                $one->state === StrategyDecision::IN_PROGRESS => ($version->measure['to'] ?? '9999') < $today ? 'is_it_done' : null,
                default => $one->state,
            };

            if ($what !== null) {
                $told[] = new Waiting('board.decision', (int) $one->id, Said::of('strategy_board.waits.'.$what, ['title' => self::titleOf($one)]), $one->severity, $one->updated_at->toDateString(), BoardPages::decision($one),
                    $one->state === StrategyDecision::IN_PROGRESS ? null : $one->decide_by?->toDateString(), (int) $one->holder_id === (int) $reader->id);
            }
        }

        if ($approves) {
            foreach (StrategyLesson::query()->where('legal_entity_id', $company->id)->where('state', StrategyLesson::PROPOSED)->orderBy('id')->limit(self::AT_MOST)->get() as $one) {
                $told[] = new Waiting('board.lesson', (int) $one->id, Said::of('strategy_board.waits.lesson', ['text' => mb_substr($one->text, 0, 120)]), Severity::LOW, $one->created_at->toDateString(), BoardPages::ACCOUNTABILITY.'?entity='.$company->id, isTheirs: false);
            }
        }

        if ($holds(Permissions::STRATEGY_ADMINISTER)) {
            foreach (StrategyCalibration::query()->where('legal_entity_id', $company->id)->where('state', StrategyCalibration::SUGGESTED)->get() as $one) {
                $told[] = new Waiting('board.calibration', (int) $one->id, Said::of('strategy_board.waits.calibration', ['kind' => Said::of('strategy_board.kinds.'.$one->kind)]), Severity::LOW, $one->created_at->toDateString(), BoardPages::ACCOUNTABILITY.'?entity='.$company->id, isTheirs: false);
            }
        }

        return $told;
    }

    public function cards(TowerAsk $ask): array
    {
        $company = $ask->who->company;
        $today = $this->clock->today($company)->toDateString();
        $live = $this->live($company)->whereNotIn('state', [StrategyDecision::CLOSED])->get(['id', 'state', 'severity', 'decide_by', 'look_again']);
        $late = $live->filter(static fn (StrategyDecision $one): bool => $one->state !== StrategyDecision::IN_PROGRESS && $one->state !== StrategyDecision::APPROVED && $one->decide_by !== null && $one->decide_by->toDateString() < $today)->count();
        $again = $live->filter(static fn (StrategyDecision $one): bool => $one->look_again !== [])->count();
        $hidden = $live->isEmpty() && $this->live($company, true)->whereNotIn('state', [StrategyDecision::CLOSED])->exists();

        return [new TowerCard(
            'board.decisions', Said::of('strategy_board.tower.title'),
            match (true) {
                $late > 0 => TowerCard::ACT,
                $again > 0, $live->contains(static fn (StrategyDecision $one): bool => $one->severity === Severity::CRITICAL) => TowerCard::WATCH,
                $hidden => TowerCard::UNKNOWN,
                default => TowerCard::PLAIN,
            },
            match (true) {
                $hidden => Said::of('strategy_board.tower.some_are_not_shown'),
                $live->isEmpty() => Said::of('strategy_board.tower.none'),
                $late > 0 => Said::of('strategy_board.tower.late', ['count' => $live->count(), 'late' => $late]),
                $again > 0 => Said::of('strategy_board.tower.again', ['count' => $live->count(), 'again' => $again]),
                default => Said::of('strategy_board.tower.open', ['count' => $live->count()]),
            },
            count: $hidden ? null : $live->count(), asOf: now()->toIso8601String(), link: BoardPages::INBOX.'?entity='.$company->id,
        )];
    }

    public function find(LegalEntity $company, User $reader, string $words, int $limit): array
    {
        $like = '%'.addcslashes(mb_strtolower(trim($words)), '%_\\').'%';

        return trim($words) === '' ? [] : StrategyDecision::query()->where('legal_entity_id', $company->id)->whereRaw('lower(question) like ?', [$like])->orderByDesc('updated_at')->limit($limit)->get()
            ->map(static fn (StrategyDecision $one): Found => new Found('board.decision', (int) $one->id, (string) $one->question, BoardPages::decision($one), Said::of('strategy_board.states.'.$one->state)))->all();
    }

    public function part(BriefAsk $ask): ?BriefPart
    {
        $company = $ask->who->company;
        $title = Said::of('strategy_board.brief.title');
        $steps = $this->news($company, $ask)->with('decision')->orderByDesc('id')->limit(self::IN_A_BRIEF * 4)->get()->unique('decision_id')->filter(static fn (StrategyDecisionStep $one): bool => $one->decision !== null);

        if ($steps->isNotEmpty()) {
            return BriefPart::of(self::SECTION, $title, $steps->sortBy(static fn (StrategyDecisionStep $one): array => [Inbox::rank($one->decision->severity), -$one->id])->take(self::IN_A_BRIEF)
                ->map(fn (StrategyDecisionStep $one): BriefFact => new BriefFact(
                    Said::of('strategy_board.brief.'.$one->step, ['title' => self::titleOf($one->decision)]), in_array($one->step, ['not_the_same_any_more', 'look_again'], true) ? $one->decision->severity : Severity::LOW,
                    $one->created_at->setTimezone($this->clock->zoneOf($company)['zone'])->toDateString(), needs: $one->needs ?? [], link: BoardPages::decision($one->decision),
                ))->values()->all());
        }

        // What a reader may not see is not told as quiet.
        return $this->news($company, $ask)->whateverItNeeds()->exists() ? null : BriefPart::nothingChanged(self::SECTION, $title);
    }

    public function row(LegalEntity $company, User $reader): PortfolioRow
    {
        $open = $this->live($company)->whereNotIn('state', [StrategyDecision::CLOSED])->count();
        $isWhole = $open === $this->live($company, true)->whereNotIn('state', [StrategyDecision::CLOSED])->count();

        return new PortfolioRow($company, [new PortfolioFact(
            'board.decisions', Said::of('strategy_board.tower.title'), value: $isWhole ? (string) $open : null, whyNone: $isWhole ? null : Said::of('strategy_board.tower.some_are_not_shown'),
            asOf: now()->toIso8601String(), link: BoardPages::INBOX.'?entity='.$company->id,
        )], ! $isWhole);
    }

    /** @return array{en: string, ar: string} as it was written, or as the center asked it */
    public static function titleOf(StrategyDecision $decision): array
    {
        return $decision->question !== null ? ['en' => $decision->question, 'ar' => $decision->question]
            : ['en' => Said::fromKept($decision->asked)->in('en'), 'ar' => Said::fromKept($decision->asked)->in('ar')];
    }

    /** A figure no book holds is told by a person, once its days are over. */
    private function isToBeTold(StrategyDecision $decision, string $today): bool
    {
        $measure = DecisionDesk::approvedOf($decision)?->measure;

        return $decision->state === StrategyDecision::CLOSED && $decision->began_on !== null && ($measure['metric'] ?? null) === Measures::OWN && $measure['to'] < $today;
    }

    /** @return Builder<StrategyDecision> */
    private function live(LegalEntity $company, bool $evenHidden = false): Builder
    {
        return StrategyDecision::query()->when($evenHidden, static fn (Builder $all): Builder => $all->whateverItNeeds())->where('legal_entity_id', $company->id)
            ->whereNotIn('state', [StrategyDecision::REJECTED, StrategyDecision::OUTCOME_MEASURED]);
    }

    /** @return Builder<StrategyDecisionStep> */
    private function news(LegalEntity $company, BriefAsk $ask): Builder
    {
        return StrategyDecisionStep::query()->where('legal_entity_id', $company->id)->whereIn('step', self::NEWS)->where('created_at', '>=', $ask->days->utcStart())->where('created_at', '<', $ask->days->utcEndExclusive());
    }
}
