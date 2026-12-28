<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Contracts\TakesATurn;
use App\Domain\Strategy\Contracts\Turn;
use App\Domain\Strategy\Contracts\TurnTold;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\StrategyGuardian;
use App\Models\StrategyGuardRun;
use App\Models\StrategyIncident;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Collection;
use Throwable;

/** The turn in which the guardians of a company look: all that are due, over one reading of the books. */
final readonly class GuardLook implements TakesATurn
{
    public const NAME = 'strategy.guard.look';

    /** So long a matter that nobody took may still become a task by itself, where its day had no room for one more. */
    private const TASK_WAITS_DAYS = 7;

    public function __construct(
        private GuardianDesk $desk,
        private CompanyKnowledge $knowledge,
        private EntityClock $clock,
        private Due $due,
        private LookEngine $engine,
        private RemedyDesk $remedies,
        private Telling $telling,
        private Questions $questions,
    ) {}

    public function name(): string
    {
        return self::NAME;
    }

    public function queue(): string
    {
        return 'strategy';
    }

    /** What is due names itself: the same guardians for the same reasons are the same turn, however often it is asked. */
    public function dueSlot(LegalEntity $company, CarbonImmutable $now): ?string
    {
        // One of connected sources is not there while the center above is closed, whatever it was set to.
        $guardians = StrategyGuardian::query()->where('legal_entity_id', $company->id)->whereIn('guardian', $this->questions->guardiansOf(Knowledge::none($company)))->get();

        if ($guardians->isEmpty()) {
            return $now->format('Y-m-d').'.first';
        }

        $due = $this->due->of($guardians, $now);

        if ($due === []) {
            return null;
        }

        $progress = StrategyGuardRun::query()->whateverItNeeds()->whereIn('guardian_id', array_keys($due))->whereIn('slot', array_column($due, 'slot'))->get()
            ->mapWithKeys(static fn (StrategyGuardRun $one): array => [$one->guardian_id.$one->slot => count($one->checks)])->all();
        ksort($due);

        return $now->format('Y-m-d').'.'.substr(hash('sha256', json_encode([array_map(static fn (array $one): string => $one['slot'], $due), $progress], JSON_THROW_ON_ERROR)), 0, 16);
    }

    public function take(Turn $turn): TurnTold
    {
        $who = $this->knowledge->of($turn->company);
        $now = CarbonImmutable::now($this->clock->zoneOf($turn->company)['zone']);
        $today = $now->startOfDay();
        $guardians = $this->desk->of($who);
        $due = $this->due->of($guardians, $now);

        if ($due === []) {
            return new TurnTold(TurnTold::NOTHING);
        }

        // The one over all of them comes last: it lays beside each other what the others found today.
        $its = $guardians->filter(static fn (StrategyGuardian $one): bool => isset($due[(int) $one->id]))->sortBy(static fn (StrategyGuardian $one): bool => $one->guardian === Guardians::ENTERPRISE)->values();
        $runs = [];

        foreach ($its as $guardian) {
            $runs[$guardian->id] = $this->open($guardian, $due[(int) $guardian->id], $today);
        }

        // All of them look at one moment: how far each source is read, what is doubted and at which rate is read once.
        [$did, $left, $news] = ReadOnce::during(fn (): array => $this->each($who, $guardians, $its, $runs, $due, $today, $turn));

        return new TurnTold($left === [] ? TurnTold::DONE : TurnTold::PARTLY, $did, $left, ['guardians' => count($did), 'news' => count($news), 'notices' => $this->telling->news($who)]);
    }

    /**
     * @param  Collection<int, StrategyGuardian>  $guardians
     * @param  Collection<int, StrategyGuardian>  $its  those whose turn it is
     * @param  array<int, StrategyGuardRun>  $runs
     * @param  array<int, array{slot: string, because: string, heard: list<string>, schedule: string|null}>  $due
     * @return array{0: list<Said>, 1: list<Said>, 2: list<array<string, mixed>>} what was looked at, what is left, and the news
     */
    private function each(Knowledge $who, Collection $guardians, Collection $its, array $runs, array $due, CarbonImmutable $today, Turn $turn): array
    {
        $this->engine->begin();
        // Whether the books can be trusted is asked where somebody is about to read them.
        $first = $its->first(static fn (StrategyGuardian $one): bool => ! Guardians::isConnected($one->guardian));
        $news = $first === null ? [] : $this->unlessItBreaks(fn (): array => $this->engine->gate($who, $guardians->firstOrFail('guardian', Guardians::OPERATIONAL), $runs[$first->id], $today)) ?? [];
        [$did, $left] = [[], []];

        foreach ($its as $guardian) {
            $run = $runs[$guardian->id];

            if (! $turn->hasTimeLeft()) {
                $run->forceFill(['state' => StrategyGuardRun::PARTLY])->save();
                $left[] = Said::of('strategy_guard.turn.no_time', ['guardian' => GuardWords::guardian($guardian->guardian)]);

                continue;
            }

            $began = ADay::now();
            $found = $this->unlessItBreaks(function () use ($who, $guardian, $run, $today, $turn, $began): array {
                $found = $this->engine->look($who, $guardian, $run, $today, static fn (): bool => $turn->hasTimeLeft() && ADay::hasMinutesLeft($guardian, $today, $began));
                // What a look that was cut off had found is among them.
                $its = StrategyIncident::query()->whateverItNeeds()->where('guardian_id', $guardian->id)->whereIn('state', StrategyIncident::LIVE)
                    // What found no room among the tasks of its day has its turn on one of the next.
                    ->where(static fn ($any) => $any->whereNotNull('news')->orWhere(static fn ($one) => $one->where('state', StrategyIncident::OPEN)->where('opened_at', '>=', now()->subDays(self::TASK_WAITS_DAYS))))->orderBy('id')->get();

                foreach ($its as $one) {
                    $this->remedies->openByItself($guardian, $one);
                }

                return $found;
            });

            $run->newQuery()->whateverItNeeds()->whereKey($run->id)->increment('worked_ms', ADay::now() - $began);

            // One guardian that breaks off keeps no other from looking, and nobody from being told.
            if ($found === null) {
                $run->refresh()->forceFill(['state' => StrategyGuardRun::PARTLY])->save();
                $left[] = Said::of('strategy_guard.turn.broke', ['guardian' => GuardWords::guardian($guardian->guardian)]);

                continue;
            }

            $news = [...$news, ...$found];

            if ($run->state === StrategyGuardRun::PARTLY) {
                $left[] = Said::of('strategy_guard.turn.'.(ADay::hasMinutesLeft($guardian, $today) ? 'no_time' : 'day_is_used_up'), ['guardian' => GuardWords::guardian($guardian->guardian)]);

                continue;
            }

            $this->looked($guardian, $due[(int) $guardian->id]);
            $did[] = Said::of('strategy_guard.turn.looked', ['guardian' => GuardWords::guardian($guardian->guardian)]);
        }

        return [$did, $left, $news];
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $does
     * @return T|null
     */
    private function unlessItBreaks(Closure $does): mixed
    {
        try {
            return $does();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /** @param  array{slot: string, because: string, heard: list<string>, schedule: string|null}  $why */
    private function open(StrategyGuardian $guardian, array $why, CarbonImmutable $today): StrategyGuardRun
    {
        $days = Watching::days($guardian, $today);
        $run = StrategyGuardRun::query()->whateverItNeeds()->firstOrNew(['guardian_id' => $guardian->id, 'slot' => $why['slot']]);
        $run->forceFill([
            'state' => StrategyGuardRun::RUNNING, 'updated_at' => now(),
            ...($run->exists ? [] : [
                'legal_entity_id' => $guardian->legal_entity_id, 'guardian' => $guardian->guardian, 'guardian_version' => $guardian->version, 'because' => $why['because'], 'heard' => $why['heard'],
                'days_from' => $days->startDate(), 'days_to' => $days->endDate(), 'ahead_to' => $today->addDays($guardian->horizon_days)->toDateString(), 'started_at' => now(), 'checks' => [], 'counts' => [], 'coverage' => [],
            ]),
        ])->save();

        return $run;
    }

    /** @param  array{slot: string, because: string, heard: list<string>, schedule: string|null}  $why */
    private function looked(StrategyGuardian $guardian, array $why): void
    {
        // What was heard while it looked has not been looked at.
        $heardSince = StrategyGuardian::query()->whereKey($guardian->id)->value('heard_last');
        $isHeard = $heardSince !== null && ($guardian->heard_last === null || $heardSince->greaterThan($guardian->heard_last));
        $guardian->forceFill([
            'looked_at' => now(), 'asked_at' => null, 'asked_by' => null,
            ...($why['schedule'] === null ? [] : ['last_slot' => $why['schedule']]),
            ...($isHeard ? [] : ['heard' => ['kinds' => [], 'figures' => $this->due->figures($guardian)], 'heard_since' => null, 'heard_last' => null]),
        ])->save();
    }
}
