<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\Permissions;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Approval\RequestsWaiting;
use App\Domain\Strategy\Board\BoardFollow;
use App\Domain\Strategy\Board\BoardHears;
use App\Domain\Strategy\Board\BoardTold;
use App\Domain\Strategy\Board\Criteria;
use App\Domain\Strategy\Board\DecisionApproval;
use App\Domain\Strategy\Board\DecisionDesk;
use App\Domain\Strategy\Board\DecisionsOnAPlan;
use App\Domain\Strategy\Board\LooksAtDecisionsAgain;
use App\Domain\Strategy\Board\PacketMaker;
use App\Domain\Strategy\Center\Inbox;
use App\Domain\Strategy\Contracts\AnswersForItself;
use App\Domain\Strategy\Contracts\HearsOfAChange;
use App\Domain\Strategy\Contracts\IsFoundBySearch;
use App\Domain\Strategy\Contracts\SaysWhatWaits;
use App\Domain\Strategy\Contracts\SpeaksInABrief;
use App\Domain\Strategy\Contracts\StandsInThePortfolio;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\TellsTheTower;
use App\Domain\Strategy\Contracts\TheBoard;
use App\Domain\Strategy\Planning\HangsOnAPlan;
use App\Domain\Strategy\Ports\SeatsOfTheBoard;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Work\KindOfWork;
use App\Domain\Strategy\Work\KindsOfWork;
use App\Http\Controllers\Api\V1\Strategy\Board\AccountabilityController;
use App\Jobs\Strategy\HoldTheBoard;
use App\Jobs\Strategy\LookAtDecisionsAgain;
use App\Models\StrategyBoardResult;
use App\Models\StrategyDecision;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/** The war room, the decisions and the one list of what waits. */
final class BoardProvider extends ServiceProvider
{
    /** Work that hangs on a decision, and on what the board could not settle. */
    public const WORK = 'strategy.board.decision';

    public const SETTLE = 'strategy.board.settle';

    public function register(): void
    {
        $this->app->bind(TheBoard::class, DecisionDesk::class);
        $this->app->bind(SeatsOfTheBoard::class, SeatsFromTheOffice::class);

        // The board does not hear itself as evidence.
        $others = static fn (Application $app): array => array_values(array_filter([...$app->tagged(SpeaksInABrief::class)], static fn (object $one): bool => ! $one instanceof BoardTold));
        $this->app->when([PacketMaker::class, BoardFollow::class])->needs('$parts')->give($others);
        $this->app->when(BoardFollow::class)->needs(\Closure::class)->give(static fn (): \Closure => static fn (int $company, int $session) => HoldTheBoard::dispatch($company, $session));
        $this->app->when(BoardHears::class)->needs(\Closure::class)->give(static fn (): \Closure => static fn (int $company) => LookAtDecisionsAgain::dispatch($company)->delay(now()->addMinutes(5)));
        $this->app->when(Inbox::class)->needs('$parts')->giveTagged(SaysWhatWaits::class);
        $this->app->when(AccountabilityController::class)->needs('$parts')->giveTagged(AnswersForItself::class);

        $this->app->tag([BoardFollow::class, LooksAtDecisionsAgain::class], TakesATurn::class);
        $this->app->tag([DecisionsOnAPlan::class], HangsOnAPlan::class);
        $this->app->tag([BoardHears::class], HearsOfAChange::class);
        $this->app->tag([RequestsWaiting::class], SaysWhatWaits::class);
        $this->app->tag([BoardTold::class], [SaysWhatWaits::class, TellsTheTower::class, IsFoundBySearch::class, SpeaksInABrief::class, StandsInThePortfolio::class]);

        $this->app->afterResolving(ApprovedRecords::class, static fn (ApprovedRecords $records) => $records->register(DecisionApproval::OPERATION, DecisionApproval::class));
        $this->app->afterResolving(ScoreModels::class, static fn (ScoreModels $models) => $models->register(
            new ScoreModel(Criteria::MODEL, Criteria::WEIGHTS, '60', 'strategy_board.criteria', 'strategy_board.model'),
        ));
        $this->app->afterResolving(KindsOfWork::class, static function (KindsOfWork $kinds): void {
            $kinds->register(new KindOfWork(StrategyDecision::class, self::WORK, 'Work of a decision', 'عمل يخص قراراً', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE, severalAtOnce: true));
            $kinds->register(new KindOfWork(StrategyBoardResult::class, self::SETTLE, 'What the board could not settle', 'ما لم يستطع المجلس حسمه', Permissions::STRATEGY_VIEW, Permissions::STRATEGY_PREPARE));
        });
    }
}
