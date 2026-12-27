<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Fabric\Authority\NotSettled;
use App\Models\Approval;
use App\Models\EnterpriseCostRule;
use App\Models\EnterpriseProjectPlan;
use App\Models\FabricEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What one person proposes about projects and their costs and another approves. It holds as the next version until a later
 * one or until somebody ends it. Nothing in a repository, a service or a bill is changed by it.
 *
 * @template T of EnterpriseCostRule|EnterpriseProjectPlan
 */
abstract readonly class SaidByTwo implements DecisionRule, HearsWhenDropped, NamesWhoPrepared
{
    public function __construct(protected ApprovalGate $gate, protected AuditLogger $trail) {}

    abstract protected static function operation(): string;

    /** The first part of its acts on the trail: `<this>.approved`. */
    abstract protected static function act(): string;

    /** @return class-string<T> */
    abstract protected static function model(): string;

    /**
     * @param  T  $said
     * @return array<string, mixed> everything that was proposed and counts for anything
     */
    abstract public static function asked(EnterpriseCostRule|EnterpriseProjectPlan $said): array;

    /**
     * Others that are about the same thing.
     *
     * @param  T  $said
     * @return Builder<T>
     */
    abstract protected static function same(EnterpriseCostRule|EnterpriseProjectPlan $said): Builder;

    /**
     * From when on it holds, and until when what was said before does. The one before is told as replaced already.
     *
     * @param  T  $said
     */
    abstract protected function begins(EnterpriseCostRule|EnterpriseProjectPlan $said): void;

    protected static function isAProject(int $company, ?int $project): bool
    {
        return $project === null || FabricEntity::query()->where('legal_entity_id', $company)->where('kind', 'project')->whereNull('joined_into_id')->whereKey($project)->exists();
    }

    /**
     * @param  T  $said  not kept yet, without its version
     * @return T
     */
    protected function ask(EnterpriseCostRule|EnterpriseProjectPlan $said, User $by, ?callable $with = null): EnterpriseCostRule|EnterpriseProjectPlan
    {
        return DB::transaction(function () use ($said, $by, $with): EnterpriseCostRule|EnterpriseProjectPlan {
            DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', [static::act(), $said->legal_entity_id]);
            self::isAProject((int) $said->legal_entity_id, $said->fabric_entity_id) || throw new NotSettled(['no_such_project']);
            static::same($said)->where('state', $said::PROPOSED)->doesntExist() || throw new NotSettled([NotSettled::ALREADY_WAITING]);
            $said->fill(['version' => 1 + (int) static::same($said)->max('version'), 'proposed_by' => $by->id, 'proposed_at' => now()])->save();
            $with === null || $with($said);
            $said->refresh();
            [$request, $problems] = $this->gate->request(static::operation(), $by, static::asked($said), legalEntityId: (int) $said->legal_entity_id, subjectType: static::model(), subjectId: (int) $said->id, subjectVersion: (string) $said->version, note: $said->why);
            $request === null && throw new NotSettled($problems);
            $said->update(['approval_id' => $request->id]);

            return $said;
        });
    }

    /**
     * One that holds is ended by one person: from then on nothing is told by it.
     *
     * @param  T  $said
     * @return T
     */
    public function end(EnterpriseCostRule|EnterpriseProjectPlan $said, User $by): EnterpriseCostRule|EnterpriseProjectPlan
    {
        return DB::transaction(function () use ($said, $by): EnterpriseCostRule|EnterpriseProjectPlan {
            $held = $said->newQuery()->lockForUpdate()->findOrFail($said->id);
            $held->state === $held::HOLDS || throw new NotSettled(['answered_already']);
            $held->fill(['state' => $held::ENDED, 'ended_by' => $by->id, 'ended_at' => now()]);
            $held instanceof EnterpriseCostRule ? $held->until_day = now() : $held->until = now();
            $held->save();
            $this->trail->log(static::act().'.ended', $held, [], self::named($held), $by);

            return $held;
        });
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $said = $this->behind($request);

        return $said === null ? [] : [(int) $said->proposed_by];
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $said = $this->behind($request);

        return match (true) {
            $said === null || ! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_PLAN_BUDGETS, (int) $request->legal_entity_id) => ['not_permitted'],
            $decision === Approval::APPROVED && ($said->state !== $said::PROPOSED || ! ApprovalDigest::matches(static::asked($said), (string) $request->payload_digest)) => ['state_moved'],
            default => [],
        };
    }

    public function decided(Approval $decided, User $by): void
    {
        $said = $this->behind($decided, true);

        if ($said === null) {
            return;
        }

        if ($decided->isApproved()) {
            static::same($said)->where('state', $said::HOLDS)->update(['state' => $said::REPLACED]);
            $this->gate->consume(static::operation(), (int) $decided->id, $by, (array) $decided->payload, $said->getTable().':'.$said->id);
            $this->begins($said);
        }

        $said->fill(['state' => $decided->isApproved() ? $said::HOLDS : $said::REFUSED, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        $this->trail->log(static::act().($decided->isApproved() ? '.approved' : '.refused'), $said, [], self::named($said), $by);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $said = $this->behind($request, true);

        if ($said !== null && $said->state === $said::PROPOSED) {
            $said->update(['state' => $said::WITHDRAWN]);
            $this->trail->log(static::act().'.withdrawn', $said, [], self::named($said), $by);
        }
    }

    /** @return ?T */
    private function behind(Approval $request, bool $lock = false): EnterpriseCostRule|EnterpriseProjectPlan|null
    {
        return $request->legal_entity_id === null ? null : static::model()::query()->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn (Builder $its): Builder => $its->lockForUpdate())->find($request->subject_id);
    }

    /**
     * @param  T  $said
     * @return array<string, mixed>
     */
    protected static function named(EnterpriseCostRule|EnterpriseProjectPlan $said): array
    {
        return ['legal_entity_id' => (int) $said->legal_entity_id, 'project' => $said->fabric_entity_id, 'version' => $said->version] + ($said instanceof EnterpriseCostRule ? ['kind' => $said->kind] : []);
    }
}
