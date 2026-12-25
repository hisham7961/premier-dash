<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Access\AuditLogger;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Research\NothingIsRead;
use App\Domain\Research\Observations;
use App\Domain\Research\PageReader;
use App\Domain\Research\SiteReader;
use App\Domain\Research\WebSearch;
use App\Domain\Strategy\Approval\ApprovedRecords;
use App\Domain\Strategy\Approval\StrategyDecision;
use App\Domain\Strategy\Center\GroupInView;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\FairWords;
use App\Domain\Strategy\Ports\NobodyAnswers;
use App\Domain\Strategy\Ports\NoTaskBoard;
use App\Domain\Strategy\Ports\NoWords;
use App\Domain\Strategy\Ports\OwnBooksFigures;
use App\Domain\Strategy\Ports\PutsIntoWords;
use App\Domain\Strategy\Ports\ReadsTheLaw;
use App\Domain\Strategy\Ports\StateOfTheBooks;
use App\Domain\Strategy\Ports\StrategyTasks;
use App\Domain\Strategy\Scoring\ScoreModels;
use App\Domain\Strategy\Work\KindsOfWork;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * The strategic center and the public research under it, put together from their parts.
 *
 * Each part has a provider `App\Providers\Strategy\<Part>Provider`. It registers what the part adds to the
 * common surfaces with the tag of the interface, `$this->app->tag([…], TellsTheTower::class)`, and binds
 * what it answers for real.
 */
final class StrategyServiceProvider extends ServiceProvider
{
    /** Every part, in the order they are asked in. One that is not there yet is passed over. */
    public const PARTS = [
        'Core', 'Fetch', 'Spend', 'Bridges', 'Know', 'Look', 'Presence', 'Rivals', 'Markets', 'Chances',
        'Guard', 'Plans', 'Group', 'Board', 'Office', 'Cso', 'Lawfind',
    ];

    /** What answers a port that no part answers. */
    private const UNTIL_THEN = [
        ReadsTheLaw::class => NobodyAnswers::class,
        BooksOfACompany::class => NobodyAnswers::class,
        OwnBooksFigures::class => NobodyAnswers::class,
        StateOfTheBooks::class => NobodyAnswers::class,
        StrategyTasks::class => NoTaskBoard::class,
        PutsIntoWords::class => NoWords::class,
        PageReader::class => NothingIsRead::class,
        SiteReader::class => NothingIsRead::class,
        WebSearch::class => NothingIsRead::class,
        Observations::class => NothingIsRead::class,
    ];

    public function register(): void
    {
        $this->app->scoped(GroupInView::class);
        $this->app->singleton(ScoreModels::class);
        $this->app->singleton(KindsOfWork::class);
        $this->app->singleton(ApprovedRecords::class);

        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            foreach (ApprovalOperation::OF_STRATEGY as $operation) {
                $rules->register($operation, StrategyDecision::class);
            }
        });

        foreach (self::PARTS as $part) {
            $provider = __NAMESPACE__.'\\Strategy\\'.$part.'Provider';

            if (class_exists($provider)) {
                $this->app->register($provider);
            }
        }

        foreach (self::UNTIL_THEN as $port => $answer) {
            $this->app->bindIf($port, $answer);
        }

        // Whoever answers it, now or later.
        $this->app->extend(PutsIntoWords::class, static fn (PutsIntoWords $writer, Application $app): PutsIntoWords => new FairWords($writer, $app->make(AuditLogger::class)));
    }
}
