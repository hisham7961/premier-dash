<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Executives\Steps\Actions;
use App\Domain\Ai\Executives\Steps\Duties;
use App\Domain\Ai\Executives\Steps\Evidence;
use App\Domain\Ai\Executives\Steps\Liquidity;
use App\Domain\Ai\Executives\Steps\Profitability;
use App\Domain\Ai\Executives\Steps\Risks;
use App\Domain\Ai\Executives\Steps\Taxes;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Officer\OfficerTurn;
use App\Domain\Legal\Officer\OnBehalfOf;
use App\Domain\Legal\Officer\ReviewsTogether;
use App\Jobs\RunExecutiveReview;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\LegalExecutiveRun;
use App\Models\LegalExecutiveStep;
use App\Models\User;
use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

/**
 * One question the executives answer together, step by step, on the authority of one person.
 *
 * The auditor goes first and the actions come last. Each step is asked for again under what that person
 * holds at that moment, reads its own engine, and writes down what it said with the engine's name and
 * version beside it. A step that breaks does not stop the others: the review ends by saying that it is
 * not known, and which step is missing.
 */
final class ExecutiveReview implements ReviewsTogether
{
    /** @var list<class-string<ExecutiveStep>> in the order they are taken */
    public const STEPS = [
        Evidence::class, Duties::class, Taxes::class, Liquidity::class, Profitability::class, Risks::class, Actions::class,
    ];

    public const ASKED = 'legal.executive_review.asked';

    public const THROUGH = 'legal.executive_review.finished';

    public const DAYS_AHEAD = 90;

    /** A review nobody has started within this long is asked for again and not waited on. */
    private const STILL_COMING_MINUTES = 60;

    public function __construct(
        private readonly OnBehalfOf $behalf,
        private readonly LegalEntityContext $entities,
        private readonly EntityClock $clock,
        private readonly ReadableBooks $books,
        private readonly SpecialistWords $words,
        private readonly Container $container,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Ask for one. The same person asking twice while the first is still coming gets the first.
     *
     * @param  array{from?: ?string, to?: ?string, days_ahead?: ?int, with_words?: bool, locale?: string}  $given
     */
    public function ask(LegalEntity $entity, User $by, array $given = []): LegalExecutiveRun
    {
        $coming = LegalExecutiveRun::query()
            ->where('legal_entity_id', $entity->id)->where('on_behalf_of', $by->id)->where('cause', LegalExecutiveRun::ASKED)
            ->whereIn('state', [LegalExecutiveRun::QUEUED, LegalExecutiveRun::RUNNING])
            ->where('created_at', '>', now()->subMinutes(self::STILL_COMING_MINUTES))
            ->latest('id')->first();

        if ($coming instanceof LegalExecutiveRun) {
            return $coming;
        }

        return $this->begin($entity, $by, 'asked:'.Str::ulid()->toBase32(), LegalExecutiveRun::ASKED, null, $given);
    }

    /** The month's review, on the leave the officer runs on. One a month, however often the officer passes. */
    public function monthly(OfficerTurn $turn): ?int
    {
        $slot = 'month:'.$turn->today->format('Y-m');

        if (LegalExecutiveRun::query()->where('legal_entity_id', $turn->entity->id)->where('slot', $slot)->exists()) {
            return null;
        }

        return (int) $this->begin($turn->entity, $turn->by, $slot, LegalExecutiveRun::BY_SCHEDULE, (int) $turn->run->id, [])->id;
    }

    /**
     * Go through it, from the first step that has no end.
     *
     * @param  bool  $takeOver  the queue handed it out again, which it does only once the first worker is gone
     */
    public function carryOut(int $legalEntityId, int $runId, bool $takeOver = false): void
    {
        $this->entities->runOnly($legalEntityId, function () use ($legalEntityId, $runId, $takeOver): void {
            // One statement decides who has it. Two workers holding the same message do it once.
            $mine = LegalExecutiveRun::query()->whereKey($runId)->where('legal_entity_id', $legalEntityId)
                ->whereIn('state', $takeOver ? [LegalExecutiveRun::QUEUED, LegalExecutiveRun::RUNNING] : [LegalExecutiveRun::QUEUED])
                ->update(['state' => LegalExecutiveRun::RUNNING, 'started_at' => DB::raw('coalesce(started_at, now())'), 'seen_at' => now(), 'updated_at' => now()]);

            if ($mine === 1) {
                $this->through(LegalExecutiveRun::query()->findOrFail($runId));
            }
        });
    }

    /** The review a worker never came back from. What it had done stays, and it says that it did not finish. */
    public function wasCutOff(int $legalEntityId, int $runId): void
    {
        $this->entities->runOnly($legalEntityId, static fn () => LegalExecutiveRun::query()
            ->whereKey($runId)->where('legal_entity_id', $legalEntityId)
            ->whereIn('state', [LegalExecutiveRun::QUEUED, LegalExecutiveRun::RUNNING])
            ->update(['state' => LegalExecutiveRun::FAILED, 'why' => 'was_cut_off', 'finished_at' => now(), 'updated_at' => now()]));
    }

    /** @param  array<string, mixed>  $given */
    private function begin(LegalEntity $entity, User $by, string $slot, string $cause, ?int $officerRunId, array $given): LegalExecutiveRun
    {
        $today = $this->clock->today($entity);
        // January has nothing of its own to look back on yet.
        [$from, $to] = $today->month === 1
            ? [$today->subYear()->startOfYear(), $today->subYear()->endOfYear()]
            : [$today->startOfYear(), $today];

        $run = LegalExecutiveRun::query()->createOrFirst(['legal_entity_id' => (int) $entity->id, 'slot' => $slot], [
            'cause' => $cause,
            'on_behalf_of' => (int) $by->id,
            'legal_officer_run_id' => $officerRunId,
            'period_from' => $given['from'] ?? $from->toDateString(),
            'period_to' => $given['to'] ?? $to->toDateString(),
            'days_ahead' => $given['days_ahead'] ?? self::DAYS_AHEAD,
            'with_words' => (bool) ($given['with_words'] ?? false),
            'locale' => $given['locale'] ?? (in_array($by->locale, ['en', 'ar'], true) ? $by->locale : 'en'),
            'because' => [],
            'open' => [],
        ]);

        if ($run->wasRecentlyCreated) {
            $this->log(self::ASKED, $run, $by, ['cause' => $cause, 'with_words' => (bool) $run->with_words]);
            RunExecutiveReview::dispatch((int) $entity->id, (int) $run->id);
        }

        return $run;
    }

    private function through(LegalExecutiveRun $run): void
    {
        $planned = [];
        $steps = array_map(fn (string $class): ExecutiveStep => $this->container->make($class), self::STEPS);
        [, $why] = $this->behalf->run($run->on_behalf_of === null ? null : (int) $run->on_behalf_of, (int) $run->legal_entity_id, [Permissions::LEGAL_VIEW], static fn (): bool => true);

        if ($why !== null) {
            $run->forceFill(['state' => LegalExecutiveRun::REFUSED, 'why' => $why, 'finished_at' => now()])->save();

            return;
        }

        foreach ($steps as $position => $step) {
            $planned[] = $step->key();
            $this->step($run, $step, $position + 1);
        }

        $done = $run->steps()->get();
        $came = Conclusion::of($done, $planned);
        $run->forceFill([
            'state' => $done->contains(static fn (LegalExecutiveStep $row): bool => $row->state !== LegalExecutiveStep::DONE) ? LegalExecutiveRun::INCOMPLETE : LegalExecutiveRun::FINISHED,
            ...$came,
            'finished_at' => now(),
        ])->save();
        $this->log(self::THROUGH, $run, $run->onBehalfOf, ['conclusion' => $came['conclusion'], 'open' => array_sum(array_column($came['open'], 'count'))]);
    }

    private function step(LegalExecutiveRun $run, ExecutiveStep $step, int $position): void
    {
        $row = LegalExecutiveStep::query()->createOrFirst(['legal_executive_run_id' => (int) $run->id, 'step' => $step->key()], [
            'legal_entity_id' => (int) $run->legal_entity_id,
            'position' => $position,
            'role' => $step->role(),
            'agent_key' => $step->task() === null ? ExecutiveRoles::all()[$step->role()]['primary'] : AgentRegistry::forTask($step->task())->key,
            'state' => LegalExecutiveStep::RUNNING,
            'started_at' => now(),
        ]);
        $run->forceFill(['seen_at' => now()])->save();

        if ($row->isOver()) {
            return;
        }

        try {
            [, $why] = $this->behalf->run((int) $run->on_behalf_of, (int) $run->legal_entity_id, array_values(array_unique([Permissions::LEGAL_VIEW, ...$step->needs()])), function (User $by, LegalEntity $entity) use ($run, $row, $step): bool {
                $mine = $this->books->of($entity);
                $at = new StepAt(
                    $run, $by, $entity, $this->clock->today($entity),
                    Company::query()->whereKey($mine)->orderBy('id')->get(),
                    count(EntityBooks::verifiedCompanies($entity)) - count($mine),
                    $run->steps()->get()->keyBy('step'),
                );
                // What a step opened and the line that says so stand together or not at all.
                DB::transaction(function () use ($row, $step, $at, $by): void {
                    $this->keep($row, $step, $step->take($at), $by);
                });

                return true;
            });

            if ($why !== null) {
                $row->forceFill(['state' => LegalExecutiveStep::REFUSED, 'why' => $why, 'finished_at' => now()])->save();
            }
        } catch (Throwable $e) {
            // The message can name a record. The log keeps it and the review does not.
            report($e);
            $row->refresh()->forceFill(['state' => LegalExecutiveStep::FAILED, 'why' => 'step_broke', 'finished_at' => now()])->save();
        }

        if ($run->with_words && $step->task() !== null && $row->state === LegalExecutiveStep::DONE) {
            $this->words($run, $row, (string) $step->task());
        }
    }

    private function keep(LegalExecutiveStep $row, ExecutiveStep $step, StepTold $told, User $by): void
    {
        $companies = array_values($told->companies);
        sort($companies);

        $row->forceFill([
            'state' => LegalExecutiveStep::DONE,
            'engine' => $told->engine,
            'engine_version' => $told->version(),
            'basis' => $told->basis(),
            'rule_version_ids' => array_values($told->ruleVersions),
            'figures' => $told->figures(),
            'findings' => $told->findings,
            'doubts' => array_map(static fn (string $code, array $with): array => ['code' => $code, 'with' => $with], array_keys($told->doubts), array_values($told->doubts)),
            'open' => $told->open,
            'not_listed' => array_sum($told->notListed()),
            'made' => $told->made,
            'company_ids' => $companies,
            'connection_ids' => Company::query()->whereKey($companies)->distinct()->pluck('odoo_connection_id')->map(static fn ($id): int => (int) $id)->values()->all(),
            // What it was read under. A reader without one of these is not shown the step at all, since
            // nobody can say which of its words rest on which of them. One that opened nothing is not
            // among them: half of what an amount of tax takes would close the step to whoever asked.
            'permissions' => array_values(array_unique([
                Permissions::LEGAL_VIEW, ...$step->needs(), ...$told->permissions,
                ...CompanyAuthority::whatOpened($by, $step->opens(), $companies),
            ])),
            'finished_at' => now(),
        ])->save();
    }

    /** After the step and outside it: a specialist who cannot answer takes nothing from what was found. */
    private function words(LegalExecutiveRun $run, LegalExecutiveStep $row, string $task): void
    {
        try {
            $this->behalf->run((int) $run->on_behalf_of, (int) $run->legal_entity_id, [Permissions::LEGAL_VIEW], function (User $by, LegalEntity $entity) use ($run, $row, $task): bool {
                $books = $this->books->of($entity);
                $ask = function () use ($run, $row, $task, $by, $entity, $books): bool {
                    $this->words->ask($run, $row, $task, $by, $entity, count($books));

                    return true;
                };

                return count($books) === 1 ? $this->behalf->company($by, $books[0], $ask) === true : $ask();
            });
        } catch (Throwable $e) {
            report($e);
            $row->forceFill(['words' => 'gateway_error'])->save();
        }
    }

    /** @param  array<string, mixed>  $with */
    private function log(string $action, LegalExecutiveRun $run, ?User $by, array $with): void
    {
        $this->audit->log($action, $run, [], ['legal_entity_id' => (int) $run->legal_entity_id, ...$with], $by);
    }
}
