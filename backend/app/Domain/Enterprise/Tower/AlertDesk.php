<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions as P;
use App\Domain\Enterprise\Tower\Raised\OfTheGuardians;
use App\Domain\Strategy\Guard\IncidentDesk;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScorePart;
use App\Models\LegalEntity;
use App\Models\StrategyInboxMark;
use App\Models\StrategyIncident;
use App\Models\User;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What somebody does with an alert. It is done where the thing itself lives: an incident is taken, put off and closed as
 * an incident, for everybody. What has no putting off of its own is put off for whoever says so, in the marks the inbox
 * keeps, and what has no closing is closed on its own page and never here.
 */
final readonly class AlertDesk
{
    /** Nobody puts a thing off for longer than this. */
    private const DAYS = 90;

    public function __construct(private Alerts $alerts, private Priority $priority, private IncidentDesk $incidents, private EntityClock $clock, private AuditLogger $audit) {}

    /** @return array<string, mixed>|null null where there is no such alert for this reader */
    public function one(LegalEntity $company, User $reader, string $key): ?array
    {
        $its = $this->alerts->of($reader, [(int) $company->id])->find($key);

        if ($its === null) {
            return null;
        }

        $ranked = $this->priority->of([$its], $reader)[0];
        $names = User::query()->whereKey(array_filter(array_map(static fn (Signal $one): ?int => $one->holder, $its->signals)))->pluck('name', 'id');

        return [
            'key' => $its->key(), 'company' => ['id' => (int) $company->id, 'name' => $company->displayName('en'), 'name_ar' => $company->displayName('ar')], 'title' => $its->title(), 'says' => $its->says(),
            'severity' => $its->severity(), 'severity_said' => Said::of('strategy_guard.severity.'.$its->severity()), 'state' => $its->state(), 'state_said' => Said::of('enterprise_tower.states.'.$its->state()),
            'since' => $its->since(), 'due' => $its->due(), 'worth' => $its->worth(), 'sure' => Said::of('enterprise_tower.sure.'.($its->sure() ?? 'unknown')), 'who' => $names[$its->holder()] ?? null, 'link' => $its->lead->link,
            'areas' => array_map(static fn (string $one): Said => Said::of('enterprise_tower.areas.'.$one), $its->areas()),
            'told' => array_map(static function (Signal $one) use ($names): array {
                $words = ($one->words)();

                return [
                    'key' => $one->key(), 'from' => Signal::nameOf($one->from), 'title' => $words['title'], 'says' => $words['says'], 'severity' => $one->severity, 'severity_said' => Said::of('strategy_guard.severity.'.$one->severity),
                    'state' => $one->state, 'state_said' => Said::of('enterprise_tower.states.'.$one->state), 'since' => $one->since, 'due' => $one->due, 'as_of' => $one->asOf, 'until' => $one->until, 'worth' => $one->worth, 'who' => $names[$one->holder] ?? null, 'link' => $one->link,
                ];
            }, $its->signals),
            'rank' => [
                'score' => $ranked->score, 'version' => $ranked->score->modelVersion, 'why' => $ranked->why(), 'first' => $its->isCritical() && $its->state() !== Signal::PUT_OFF,
                'names' => array_column(array_map(static fn (ScorePart $one): array => ['key' => $one->key, 'said' => Said::of('enterprise_tower.priority.parts.'.$one->key)], $ranked->score->parts), 'said', 'key'),
            ],
            'may' => $may = $this->may($its, $company, $reader),
            'verdicts' => $may['close'] ? array_map(static fn (string $one): array => ['key' => $one, 'said' => Said::of('strategy_guard.verdicts.'.$one)], StrategyIncident::VERDICTS) : [],
            'last_day' => $may['put_off'] ? $this->clock->today($company)->addDays(self::DAYS)->toDateString() : null,
        ];
    }

    /** @return list<string> why it was not done */
    public function take(LegalEntity $company, User $by, string $key): array
    {
        return $this->on($company, $by, $key, 'take', fn (Alert $its): array => $this->eachIncident($its, fn (StrategyIncident $one): array => $one->holder_id === null || (int) $one->holder_id !== (int) $by->id ? $this->incidents->take($one, $by, $by) : []));
    }

    /** @return list<string> */
    public function putOff(LegalEntity $company, User $by, string $key, string $until, string $why): array
    {
        $today = $this->clock->today($company);

        if ($until <= $today->toDateString()) {
            return ['the_day_has_gone'];
        }

        if ($until > $today->addDays(self::DAYS)->toDateString()) {
            return ['too_far_away'];
        }

        return $this->on($company, $by, $key, 'put_off', function (Alert $its) use ($company, $by, $until, $why): array {
            $problems = $this->eachIncident($its, fn (StrategyIncident $one): array => $this->incidents->snooze($one, $by, CarbonImmutable::parse($until), $why));

            foreach ($problems === [] ? $its->signals : [] as $one) {
                if ($one->kind !== OfTheGuardians::KIND) {
                    $mark = StrategyInboxMark::query()->updateOrCreate(['legal_entity_id' => $company->id, 'user_id' => $by->id, 'kind' => $one->kind, 'record_id' => $one->record], ['seen_at' => now(), 'put_off_until' => $until, 'severity' => $one->severity, 'holds' => $one->holds, 'note' => $why]);
                    $this->audit->log('strategy.inbox.marked', $mark, [], ['kind' => $one->kind, 'put_off_until' => $until], actor: $by);
                }
            }

            return $problems;
        });
    }

    /** @return list<string> */
    public function wake(LegalEntity $company, User $by, string $key): array
    {
        return $this->on($company, $by, $key, 'wake', function (Alert $its) use ($company, $by): array {
            foreach ($its->signals as $one) {
                $marks = $one->kind === OfTheGuardians::KIND ? [] : StrategyInboxMark::query()->where(['legal_entity_id' => $company->id, 'user_id' => $by->id, 'kind' => $one->kind])->whereIn('record_id', [$one->record, ...$one->earlier])->whereNotNull('put_off_until')->get();

                foreach ($marks as $mark) {
                    $mark->update(['put_off_until' => null]);
                    $this->audit->log('strategy.inbox.marked', $mark, [], ['kind' => $one->kind, 'put_off_until' => null], actor: $by);
                }
            }

            return $this->eachIncident($its, fn (StrategyIncident $one): array => in_array($one->state, StrategyIncident::PUT_OFF, true) ? $this->incidents->wake($one, $by) : []);
        });
    }

    /** Only what the guardians found alone. Whoever closes that says whether it was right. @return list<string> */
    public function close(LegalEntity $company, User $by, string $key, string $verdict, string $why): array
    {
        return $this->on($company, $by, $key, 'close', fn (Alert $its): array => $this->eachIncident($its, fn (StrategyIncident $one): array => $this->incidents->close($one, $by, $verdict, $why, (int) $one->watcher()->value('quiet_days'))));
    }

    /**
     * What this reader may do with it now, and why not the rest.
     *
     * @return array{take: bool, put_off: bool, wake: bool, close: bool, closed_where: ?string}
     */
    private function may(Alert $its, LegalEntity $company, User $reader): array
    {
        $incidents = array_filter($its->signals, static fn (Signal $one): bool => $one->kind === OfTheGuardians::KIND);
        $others = array_filter($its->signals, static fn (Signal $one): bool => $one->kind !== OfTheGuardians::KIND && $one->from !== Signal::NOTICES);
        $prepares = CompanyAuthority::holdsForEntity($reader, P::STRATEGY_PREPARE, (int) $company->id);
        $isOff = $its->state() === Signal::PUT_OFF;

        return [
            'take' => $incidents !== [] && $prepares && ! $isOff && array_any($incidents, static fn (Signal $one): bool => $one->holder !== (int) $reader->id),
            'put_off' => ! $isOff && ($incidents === [] || $prepares), 'wake' => $isOff && ($incidents === [] || $prepares), 'close' => $incidents !== [] && $others === [] && $prepares,
            // What is kept elsewhere ends there: a case is explained, a paper renewed, a source put right.
            'closed_where' => $others === [] ? null : reset($others)->link,
        ];
    }

    /** @param  Closure(Alert): list<string>  $do @return list<string> */
    private function on(LegalEntity $company, User $by, string $key, string $act, Closure $do): array
    {
        $its = $this->alerts->of($by, [(int) $company->id])->find($key);

        if ($its === null) {
            return ['not_here'];
        }

        if (! $this->may($its, $company, $by)[$act]) {
            return ['not_this_one'];
        }

        // All of it or nothing: an alert half put off would be neither here nor gone.
        DB::beginTransaction();

        try {
            $problems = $do($its);
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $problems === [] ? DB::commit() : DB::rollBack();

        return $problems;
    }

    /** @param  Closure(StrategyIncident): list<string>  $do @return list<string> */
    private function eachIncident(Alert $its, Closure $do): array
    {
        // Several guardians may see one incident, and what is done is done to it once.
        foreach (array_unique(array_map(static fn (Signal $one): ?int => $one->kind === OfTheGuardians::KIND ? $one->record : null, $its->signals)) as $id) {
            $one = $id === null ? null : StrategyIncident::query()->find($id);
            $problems = $one === null ? [] : $do($one);

            if ($problems !== []) {
                return $problems;
            }
        }

        return [];
    }
}
