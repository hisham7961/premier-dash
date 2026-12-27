<?php

declare(strict_types=1);

namespace App\Providers\Enterprise;

use App\Domain\Approvals\DecisionRules;
use App\Domain\Enterprise\Views\Kept\SaysWhatMoved;
use App\Domain\Fabric\Identity\IdentityChanged;
use App\Domain\Fabric\Identity\RestsOnAThing;
use App\Domain\Fabric\Reconcile\SaidByASecond;
use App\Jobs\Enterprise\TieWhatFollows;
use App\Providers\Enterprise\Ties\CasesHold;
use App\Providers\Enterprise\Ties\CasesMoved;
use App\Providers\Enterprise\Ties\TiesOfAnOrder;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;

/** What belongs together and where it does not agree, joined to what the others ask of it. */
final class TiesProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->tag(CasesHold::class, 'fabric.holds');
        $this->app->tag(TiesOfAnOrder::class, RestsOnAThing::TAG);
        $this->app->tag(CasesMoved::class, SaysWhatMoved::TAG);
        $this->app->afterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            foreach (SaidByASecond::OPERATIONS as $operation) {
                $rules->register($operation, SaidByASecond::class);
            }
        });
    }

    public function boot(): void
    {
        // Two orders that turn out to be one are paid once.
        Event::listen(static function (IdentityChanged $told): void {
            if ($told->kind === 'order' && $told->things !== []) {
                TieWhatFollows::dispatch($told->company, null, $told->things);
            }
        });
    }
}
