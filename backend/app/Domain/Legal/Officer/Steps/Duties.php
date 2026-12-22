<?php

declare(strict_types=1);

namespace App\Domain\Legal\Officer\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Obligations\ObligationEngine;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvaluation;
use App\Models\LegalOfficerItem;
use Illuminate\Support\Facades\DB;

/** Ask the rules in force what the entity owes, and write down which duties are new or were judged differently. */
final class Duties implements OfficerStep
{
    public function __construct(private readonly ObligationEngine $engine) {}

    public function key(): string
    {
        return 'duties';
    }

    public function operation(): string
    {
        return AutonomyCatalogue::FIND_DUTIES_AND_RISKS;
    }

    public function part(): ?string
    {
        return null;
    }

    public function permissions(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function take(OfficerTurn $turn): void
    {
        DB::transaction(function () use ($turn): void {
            $line = LegalObligationEvaluation::latestFor($turn->entity);
            $newest = (int) LegalObligation::query()->where('legal_entity_id', '=', $turn->entity->id)->max('id');
            $said = $this->engine->evaluateEntity($turn->entity, null, LegalObligationEvaluation::SCHEDULED);
            $judged = array_column(LegalObligationEvaluation::dutiesMovedSince($turn->entity, $line), 'id');

            foreach (array_filter($judged, static fn (int $id): bool => $id > $newest) as $id) {
                $turn->make('duty', LegalOfficerItem::AS_A_DRAFT, static fn (): int => $id);
            }

            $turn->read('duty', array_filter($judged, static fn (int $id): bool => $id <= $newest));
            $turn->saw('rule_put_to_it', (int) $said['considered']);
            $turn->couldNot('rule_could_not_be_put_to_it', count($said['declined']));
            $turn->couldNot('rule_could_not_be_worked_out', count($said['incomplete']));
        });
    }
}
