<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Models\StrategyIncident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;

/** What somebody does with an incident: takes it, puts it off, silences it, closes it, says whether it was one. */
final readonly class IncidentDesk
{
    public const SNOOZED_AT_MOST_DAYS = 90;

    private const LIVE = [StrategyIncident::OPEN, StrategyIncident::TAKEN];

    public function __construct(private AuditLogger $audit) {}

    /** @return list<string> what stands in the way */
    public function take(StrategyIncident $incident, User $by, User $holder): array
    {
        if (! self::maySee($holder, $incident)) {
            return ['may_not_see_it'];
        }

        return $this->act($incident, $by, [...self::LIVE, StrategyIncident::SNOOZED], 'taken', ['who' => $holder->name], null, static fn (StrategyIncident $one): array => [
            'state' => StrategyIncident::TAKEN, 'holder_id' => $holder->id, 'quiet_until' => null,
        ]);
    }

    /** @return list<string> */
    public function snooze(StrategyIncident $incident, User $by, CarbonImmutable $until, ?string $note): array
    {
        if ($until->startOfDay()->lessThanOrEqualTo(now()->startOfDay()) || $until->greaterThan(now()->addDays(self::SNOOZED_AT_MOST_DAYS))) {
            return ['snooze_out_of_range'];
        }

        return $this->act($incident, $by, self::LIVE, 'snoozed', ['until' => $until->toDateString()], $note, static fn (): array => [
            'state' => StrategyIncident::SNOOZED, 'quiet_until' => $until->toDateString(),
        ]);
    }

    /**
     * It goes on being watched and nobody is told, until somebody says otherwise.
     *
     * @return list<string>
     */
    public function mute(StrategyIncident $incident, User $by, string $note): array
    {
        return $this->act($incident, $by, [...self::LIVE, StrategyIncident::SNOOZED], 'muted', [], $note, static fn (): array => ['state' => StrategyIncident::MUTED, 'quiet_until' => null]);
    }

    /** @return list<string> */
    public function wake(StrategyIncident $incident, User $by): array
    {
        return $this->act($incident, $by, [StrategyIncident::SNOOZED, StrategyIncident::MUTED, StrategyIncident::SETTLED, StrategyIncident::CLOSED], 'woken', [], null, static fn (StrategyIncident $one): array => [
            'state' => $one->holder_id === null ? StrategyIncident::OPEN : StrategyIncident::TAKEN, 'quiet_until' => null, 'closed_at' => null, 'closed_why' => null, 'closed_by' => null,
            'reopened_times' => $one->reopened_times + (in_array($one->state, [StrategyIncident::SETTLED, StrategyIncident::CLOSED], true) ? 1 : 0),
        ]);
    }

    /**
     * Closed with what it was. A false alarm and what is known are not asked again until they get worse;
     * the first teaches the guardian something.
     *
     * @return list<string>
     */
    public function close(StrategyIncident $incident, User $by, string $verdict, string $note, int $quietDays): array
    {
        if ($verdict !== StrategyIncident::FALSE_ALARM && self::hasWorkUnderway($incident)) {
            return ['work_is_underway'];
        }

        return $this->act($incident, $by, [...self::LIVE, StrategyIncident::SNOOZED, StrategyIncident::MUTED], 'closed', ['verdict' => GuardWords::verdict($verdict)], $note, static fn (): array => [
            'state' => StrategyIncident::CLOSED, 'closed_at' => now(), 'closed_why' => $verdict, 'closed_by' => $by->id, 'quiet_until' => now()->addDays($quietDays)->toDateString(),
            'verdict' => $verdict, 'verdict_by' => $by->id, 'verdict_at' => now(),
        ]);
    }

    /**
     * Whether it was an alarm at all, without closing it.
     *
     * @return list<string>
     */
    public function judge(StrategyIncident $incident, User $by, string $verdict, ?string $note): array
    {
        return $this->act($incident, $by, StrategyIncident::STATES, 'judged', ['verdict' => GuardWords::verdict($verdict)], $note, static fn (): array => [
            'verdict' => $verdict, 'verdict_by' => $by->id, 'verdict_at' => now(),
        ]);
    }

    /** Whether somebody may see the incident with every figure it rests on. */
    public static function maySee(User $user, StrategyIncident $incident): bool
    {
        foreach ([Permissions::STRATEGY_VIEW, ...$incident->needs] as $permission) {
            if (! CompanyAuthority::holdsForEntity($user, $permission, (int) $incident->legal_entity_id)) {
                return false;
            }
        }

        return true;
    }

    private static function hasWorkUnderway(StrategyIncident $incident): bool
    {
        return $incident->remedies()->withoutGlobalScopes()->whereIn('state', ['waiting', 'approved', 'underway'])->exists();
    }

    /**
     * @param  list<string>  $from
     * @param  array<string, mixed>  $with
     * @param  Closure(StrategyIncident): array<string, mixed>  $becomes
     * @return list<string>
     */
    private function act(StrategyIncident $incident, User $by, array $from, string $step, array $with, ?string $note, Closure $becomes): array
    {
        return DB::transaction(function () use ($incident, $by, $from, $step, $with, $note, $becomes): array {
            $held = StrategyIncident::query()->lockForUpdate()->findOrFail($incident->id);

            if (! in_array($held->state, $from, true)) {
                return ['not_in_this_state'];
            }

            $was = $held->state;
            $held->forceFill($becomes($held))->save();
            IncidentBook::step($held, $step, $with, $by, $note);
            $this->audit->log('strategy.incident.'.$step, $held, ['state' => ['from' => $was, 'to' => $held->state]], actor: $by);
            $incident->setRawAttributes($held->getAttributes(), true);

            return [];
        });
    }
}
