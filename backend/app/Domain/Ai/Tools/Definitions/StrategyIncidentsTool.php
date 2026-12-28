<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Strategy\StrategyLines;
use App\Domain\Ai\Tools\Strategy\StrategyTool;
use App\Domain\Strategy\Guard\GuardPages;
use App\Domain\Strategy\Guard\IncidentBook;
use App\Domain\Strategy\Guard\LastSeen;
use App\Domain\Strategy\Officer\Kinds;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\User;

/** What the guardians found in the figures of one company, what is done about it, and what they forecast. */
final class StrategyIncidentsTool extends StrategyTool
{
    private const OF_EACH = 20;

    public function key(): string
    {
        return 'strategy_incidents';
    }

    public function purpose(): string
    {
        return 'What the daily watch over the figures of the company found: open incidents with how serious they are, the remedies that are offered, approved, carried out or measured, and the forecasts with what came in. A possible cause is not a proven one.';
    }

    protected function read(Knowledge $who, User $reader, StrategyLines $lines, array $arguments): void
    {
        $open = self::seen($lines, static fn () => StrategyIncident::query()->whereIn('state', [StrategyIncident::OPEN, StrategyIncident::TAKEN, StrategyIncident::SNOOZED]));
        $lines->count('incidents', (clone $open)->count());

        foreach ($lines->first($open->orderByRaw("array_position(array['critical','high','medium','low'], severity::text)")->orderByDesc('last_seen_at'), self::OF_EACH) as $one) {
            $lines->add($one->titled, LastSeen::forReaders((int) $one->legal_entity_id)->said($one), Kinds::MEASURED, IncidentBook::severitySaid($one->severity), $one->on_day?->toDateString(), GuardPages::incident($one), ['incident', (int) $one->id]);
        }

        $remedies = self::seen($lines, static fn () => StrategyRemedy::query()->where('state', '!=', StrategyRemedy::DROPPED)->whereHas('incident', static fn ($its) => $its->where('state', '!=', StrategyIncident::CLOSED)));

        foreach ($lines->first($remedies->with('incident')->orderByRaw("case state when 'offered' then 1 else 0 end")->orderBy('rank')->orderByDesc('id'), self::OF_EACH) as $one) {
            $lines->add($one->titled, $one->told, match ($one->state) {
                StrategyRemedy::APPROVED, StrategyRemedy::UNDERWAY => Kinds::APPROVED,
                StrategyRemedy::DONE => Kinds::CARRIED_OUT,
                StrategyRemedy::MEASURED => Kinds::MEASURED,
                default => Kinds::SUGGESTION,
            }, Said::of('strategy_guard.remedy_states.'.$one->state), ($one->measured_at ?? $one->done_on ?? $one->due_on)?->toDateString(), $one->incident === null ? null : GuardPages::incident($one->incident), ['remedy', (int) $one->id]);
        }
    }
}
