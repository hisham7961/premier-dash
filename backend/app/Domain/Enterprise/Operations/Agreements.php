<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Models\EnterpriseProcess;
use App\Models\EnterpriseTarget;
use App\Models\EnterpriseTargetException;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * What a company agrees on how its work goes: how a process is meant to go and how long it may take, and what it should
 * come to. One person proposes with a reason, another one approves in the one approval center, and it counts from then on.
 * What stood before is ended and never changed.
 */
final readonly class Agreements
{
    public function __construct(private Processes $processes, private Looks $looks, private ApprovalGate $gate, private AuditLogger $audit, private EntityClock $clock) {}

    /**
     * @param  array<string, mixed>  $definition
     *
     * @throws DecisionRefused
     */
    public function process(LegalEntity $company, string $process, ?string $name, array $definition, string $why, User $by): EnterpriseProcess
    {
        $cases = $this->mine($company, $process, $by);
        $isTold = Processes::isTold($process);
        ($problems = Definition::problems($definition, $cases->template(), $isTold)) === [] || throw new DecisionRefused($problems[0]);

        return $this->proposed($company, EnterpriseProcess::class, ['process' => $process], ['name' => $isTold ? $name : null, 'definition' => $definition, 'why' => $why], $by);
    }

    /**
     * What it was stands beside it as it is told today, over the last ninety days, so that nobody has to type what they
     * think it was.
     *
     * @param  array{measure: string, value: string, currency: ?string, owner: int, from_day: string, until_day: ?string}  $said
     *
     * @throws DecisionRefused
     */
    public function target(LegalEntity $company, string $process, array $said, string $why, User $by): EnterpriseTarget
    {
        $this->mine($company, $process, $by);
        $owner = User::query()->where('is_active', true)->find($said['owner']);
        $owner !== null && CompanyAuthority::holdsForEntity($owner, Permissions::ENTERPRISE_VIEW_OPERATIONS, (int) $company->id) || throw new DecisionRefused('owner_not_here');
        ($said['measure'] === Measures::COST_EACH) === ($said['currency'] !== null) || throw new DecisionRefused('currency_of_a_cost');
        $today = $this->clock->today($company);
        $days = DateRange::of($today->subDays(90), $today->subDay());
        $was = Measures::of($said['measure'], $this->looks->one($company, $process, $days), $days);
        $value = $was->isRange() ? null : ($was->money() === null ? $was->decimal() : (string) $was->money()->amount);
        $was->money() === null || $was->money()->currency === $said['currency'] || $value = null;

        return $this->proposed($company, EnterpriseTarget::class, ['process' => $process, 'measure' => $said['measure']], [
            'value' => $said['value'], 'currency' => $said['currency'], 'was' => $value, 'was_from' => $value === null ? null : $days->startDate(), 'was_to' => $value === null ? null : $days->endDate(),
            'owner_id' => $owner->id, 'from_day' => $said['from_day'], 'until_day' => $said['until_day'], 'why' => $why,
        ], $by);
    }

    /** @throws DecisionRefused */
    public function end(EnterpriseProcess|EnterpriseTarget $one, User $by): void
    {
        DB::transaction(function () use ($one, $by): void {
            $now = $one::query()->lockForUpdate()->findOrFail($one->id);
            in_array($now->state, [EnterpriseProcess::PROPOSED, EnterpriseProcess::APPROVED], true) || throw new DecisionRefused('changed_meanwhile', 409);
            $wasAsked = $now->state === EnterpriseProcess::PROPOSED;
            $now->forceFill(['state' => EnterpriseProcess::ENDED, 'ended_at' => now(), 'ended_by' => $by->id])->save();
            $wasAsked && $now->approval_id !== null && $this->gate->supersede((int) $now->approval_id, $by);
            $this->audit->log(self::word($now).'.ended', $now, [], self::about($now), $by);
        });
    }

    /** Some days on which a target is not asked, and why. It changes neither the target nor what was measured. */
    public function except(EnterpriseTarget $target, string $from, string $until, string $why, User $by): EnterpriseTargetException
    {
        return DB::transaction(function () use ($target, $from, $until, $why, $by): EnterpriseTargetException {
            $now = EnterpriseTarget::query()->lockForUpdate()->findOrFail($target->id);
            $now->state === EnterpriseTarget::APPROVED || throw new DecisionRefused('changed_meanwhile', 409);
            $now->exceptions()->whereNull('ended_at')->whereDate('from_day', '<=', $until)->whereDate('until_day', '>=', $from)->exists() && throw new DecisionRefused('excepted_already', 409);
            $made = $now->exceptions()->create(['legal_entity_id' => $now->legal_entity_id, 'from_day' => $from, 'until_day' => $until, 'why' => $why, 'recorded_by' => $by->id])->refresh();
            $this->audit->log('enterprise.target.excepted', $now, [], [...self::about($now), 'from' => $from, 'until' => $until], $by);

            return $made;
        });
    }

    /** @throws DecisionRefused */
    public function exceptNoMore(EnterpriseTargetException $one, User $by): void
    {
        DB::transaction(function () use ($one, $by): void {
            $now = EnterpriseTargetException::query()->lockForUpdate()->findOrFail($one->id);
            $now->ended_at === null || throw new DecisionRefused('changed_meanwhile', 409);
            $now->forceFill(['ended_at' => now(), 'ended_by' => $by->id])->save();
            $this->audit->log('enterprise.target.exception_ended', EnterpriseTarget::query()->findOrFail($now->enterprise_target_id), [], [], $by);
        });
    }

    /** @return array<string, mixed> everything a second person says yes to */
    public static function asked(EnterpriseProcess|EnterpriseTarget $one): array
    {
        return ['about' => $one instanceof EnterpriseProcess ? 'process' : 'target', 'process' => $one->process, 'version' => (int) $one->version, 'why' => $one->why] + ($one instanceof EnterpriseProcess
            ? ['name' => $one->name, 'definition' => $one->definition]
            : ['measure' => $one->measure, 'value' => $one->value, 'currency' => $one->currency === null ? null : trim($one->currency), 'was' => $one->was, 'owner' => (int) $one->owner_id, 'owner_name' => $one->owner?->name, 'from' => $one->from_day->toDateString(), 'until' => $one->until_day?->toDateString()]);
    }

    /** @return array<string, mixed> for the trail: which one, and no sentence of anybody */
    public static function about(EnterpriseProcess|EnterpriseTarget $one): array
    {
        return array_filter(['process' => $one->process, 'measure' => $one instanceof EnterpriseTarget ? $one->measure : null, 'version' => (int) $one->version]);
    }

    public static function word(EnterpriseProcess|EnterpriseTarget $one): string
    {
        return $one instanceof EnterpriseProcess ? 'enterprise.process' : 'enterprise.target';
    }

    private function mine(LegalEntity $company, string $process, User $by): Cases\MakesCases
    {
        return $this->processes->openTo($by, $company)[$process] ?? throw new DecisionRefused('no_such_process', 404);
    }

    /**
     * @template T of EnterpriseProcess|EnterpriseTarget
     *
     * @param  class-string<T>  $kind
     * @param  array<string, string>  $of
     * @param  array<string, mixed>  $said
     * @return T
     */
    private function proposed(LegalEntity $company, string $kind, array $of, array $said, User $by): EnterpriseProcess|EnterpriseTarget
    {
        return DB::transaction(function () use ($company, $kind, $of, $said, $by): EnterpriseProcess|EnterpriseTarget {
            LegalEntity::query()->whereKey($company->id)->lockForUpdate()->firstOrFail();
            $its = $kind::query()->where('legal_entity_id', $company->id)->where($of);
            (clone $its)->where('state', EnterpriseProcess::PROPOSED)->exists() && throw new DecisionRefused('waits_already', 409);
            $made = $kind::query()->create([...$of, ...$said, 'legal_entity_id' => $company->id, 'version' => 1 + (int) (clone $its)->max('version'), 'state' => EnterpriseProcess::PROPOSED, 'proposed_by' => $by->id, 'proposed_at' => CarbonImmutable::now()])->refresh();
            [$request, $problems] = $this->gate->request(ApprovalOperation::ENTERPRISE_PROCESS_AGREE, $by, self::asked($made), legalEntityId: (int) $company->id, subjectType: $kind, subjectId: (int) $made->id, subjectVersion: (string) $made->version, note: $said['why']);
            $request ?? throw new DecisionRefused($problems[0] ?? 'not_asked');
            $made->forceFill(['approval_id' => $request->id])->save();
            $this->audit->log(self::word($made).'.proposed', $made, [], self::about($made), $by);

            return $made;
        });
    }
}
