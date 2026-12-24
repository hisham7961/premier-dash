<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Strategy\Contracts\BriefAsk;
use App\Domain\Strategy\Contracts\BriefFact;
use App\Domain\Strategy\Contracts\Proposal;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\StrategyBoardSession;
use App\Models\StrategyDecision;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What nobody has to ask for: questions put off come back on their day, what decisions rest on is looked at,
 * outcomes are measured once their days are read, and what is critical is brought as a question.
 */
final readonly class BoardFollow implements TakesATurn
{
    public const NAME = 'strategy.board.follow';

    /** The morning, after the night's reading of the books. */
    private const HOUR = 6;

    /** Bringing more in one day would bury them. */
    private const MOST_BROUGHT = 5;

    private const LOOK_BACK_DAYS = 7;

    /**
     * @param  iterable<SpeaksInABrief>  $parts  without the board itself
     * @param  Closure(int, int): void  $hold  puts a meeting into the queue
     */
    public function __construct(
        private DecisionDesk $desk,
        private BoardRoom $room,
        private OutcomeDesk $outcomes,
        private CompanyKnowledge $knowledge,
        private EntityClock $clock,
        private iterable $parts,
        private Closure $hold,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function queue(): string
    {
        return 'strategy';
    }

    /** Once a morning, and at once for a meeting whose holder died. */
    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        $stuck = self::stuck($company);

        return match (true) {
            $stuck !== [] => $now->format('Y-m-d').'.held.'.substr(hash('sha256', json_encode($stuck, JSON_THROW_ON_ERROR)), 0, 12),
            $now->hour < self::HOUR => null,
            default => $now->format('Y-m-d'),
        };
    }

    public function take(Turn $turn): TurnTold
    {
        $company = $turn->company;
        $who = $this->knowledge->of($company);
        $today = $this->clock->today($company);
        $counts = array_fill_keys(['held_again', 'came_back', 'looked', 'changed', 'measured', 'brought', 'prepared'], 0);
        $failed = 0;
        $isWhole = true;

        foreach (self::stuck($company) as [$session, $attempts]) {
            $attempts >= BoardRoom::TRIES ? $this->room->failed($session) : ($this->hold)((int) $company->id, $session);
            $counts['held_again']++;
        }

        $of = static fn (array $states) => StrategyDecision::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->whereIn('state', $states)->orderBy('looked_again_at')->orderBy('id');
        $work = [
            ...$of([StrategyDecision::DEFERRED])->where('deferred_until', '<=', $today->toDateString())->get()->map(fn (StrategyDecision $one): array => ['came_back', fn (): bool => $this->desk->resume($one, null) === []])->all(),
            ...$of([StrategyDecision::AWAITING_APPROVAL, StrategyDecision::APPROVED, StrategyDecision::IN_PROGRESS])->get()->map(fn (StrategyDecision $one): array => ['changed', fn (): bool => $this->desk->lookAgain($one)])->all(),
            ...$of([StrategyDecision::CLOSED])->whereNotNull('began_on')->get()->map(fn (StrategyDecision $one): array => ['measured', fn (): bool => $this->outcomes->measure($who, $one) === []])->all(),
            ...$of([StrategyDecision::OPEN])->get()->filter(static fn (StrategyDecision $one): bool => ($one->origin['options'] ?? []) !== [])->map(fn (StrategyDecision $one): array => ['prepared', fn (): bool => $this->ready($who, $one)])->all(),
        ];

        foreach ($work as [$what, $act]) {
            if (! $turn->hasTimeLeft()) {
                $isWhole = false;

                break;
            }

            try {
                $counts[$what] += (int) DB::transaction($act);
                $counts['looked']++;
            } catch (Throwable $e) {
                // One decision that breaks keeps no other from being looked at.
                report($e);
                $failed++;
            }
        }

        if ($isWhole) {
            [$counts['brought'], $silent] = $this->bring($who, $today);
            $failed += $silent;
        }

        $could = array_values(array_filter([
            $failed > 0 ? Said::of('strategy_board.turn.failed', ['count' => $failed]) : null,
            $isWhole ? null : Said::of('strategy_board.turn.goes_on'),
        ]));
        $did = array_sum(array_diff_key($counts, ['looked' => 0])) > 0;

        return new TurnTold(match (true) {
            $could !== [] => TurnTold::PARTLY,
            $did => TurnTold::DONE,
            default => TurnTold::NOTHING,
        }, $did ? [Said::of('strategy_board.turn.did', ['count' => array_sum(array_diff_key($counts, ['looked' => 0]))])] : [], $could, $counts);
    }

    /** A first version out of the options that came with the question, and the board called about it. */
    private function ready(Knowledge $who, StrategyDecision $decision): bool
    {
        if ($this->desk->prepare($who, $decision, (string) config('app.locale', 'en')) !== []) {
            return false;
        }

        [$session, $problems] = $this->room->convene($decision, null, 'opportunity');

        if ($session === null || $problems !== []) {
            return false;
        }

        DB::afterCommit(fn () => ($this->hold)((int) $who->company->id, (int) $session->id));

        return true;
    }

    /** @return array{0: int, 1: int} how many questions were brought, and how many parts could not answer */
    private function bring(Knowledge $who, CarbonImmutable $today): array
    {
        [$brought, $failed] = [0, 0];

        foreach ($this->parts as $speaks) {
            try {
                $part = DB::transaction(static fn () => $speaks->part(new BriefAsk($who, DateRange::of($today->subDays(self::LOOK_BACK_DAYS), $today))));
            } catch (Throwable $e) {
                report($e);
                $failed++;

                continue;
            }

            foreach (array_filter($part->facts ?? [], static fn (BriefFact $one): bool => $one->severity === Severity::CRITICAL && $one->link !== null) as $fact) {
                if ($brought >= self::MOST_BROUGHT) {
                    break 2;
                }

                $origin = 'alert.'.$part->section.':'.$fact->link;

                // Once it was decided on, the same thing is not brought again every morning.
                if (StrategyDecision::query()->whateverItNeeds()->where('legal_entity_id', $who->company->id)->where('origin_key', hash('sha256', $origin))->exists()) {
                    continue;
                }

                $this->desk->propose($who, new Proposal('market_shift', Said::of('strategy_board.asked.alert', ['what' => $fact->said]), Severity::CRITICAL, $origin, $fact->link, needs: $fact->needs));
                $brought++;
            }
        }

        return [$brought, $failed];
    }

    /** @return list<array{0: int, 1: int}> meetings nobody holds any more, with how often they were tried */
    private static function stuck(LegalEntity $company): array
    {
        return StrategyBoardSession::query()->whateverItNeeds()->where('legal_entity_id', $company->id)->where(static fn ($either) => $either
            ->where(static fn ($asked) => $asked->where('state', StrategyBoardSession::ASKED)->where('updated_at', '<', now()->subMinutes(BoardRoom::MINUTES)))
            ->orWhere(static fn ($sits) => $sits->where('state', StrategyBoardSession::SITTING)->where('started_at', '<', now()->subMinutes(BoardRoom::MINUTES))))
            ->orderBy('id')->get(['id', 'attempts'])->map(static fn (StrategyBoardSession $one): array => [(int) $one->id, $one->attempts])->all();
    }
}
