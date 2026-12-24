<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\ApprovedRecord;
use App\Domain\Strategy\Approval\HearsItIsNotAskedAnyMore;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Models\Approval;
use App\Models\StrategyIncident;
use App\Models\StrategyRemedy;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/** A remedy that touches money, prices or people goes ahead with an approval and never without one. */
final readonly class ApprovalOfARemedy implements ApprovedRecord, HearsItIsNotAskedAnyMore
{
    public const TABLE = 'strategy_remedies';

    public function __construct(private ApprovalGate $gate, private CostOfAWay $costs) {}

    /**
     * @param  array<string, mixed>  $chosen  why, by whom, and until when
     * @return list<string> what stands in the way
     */
    public function ask(StrategyRemedy $remedy, array $chosen, User $by): array
    {
        DB::beginTransaction();

        try {
            if (RemedyDesk::whileOpen($remedy) === null) {
                DB::rollBack();

                return ['incident_is_closed'];
            }

            $held = StrategyRemedy::query()->lockForUpdate()->findOrFail($remedy->id);

            if ($held->state !== StrategyRemedy::OFFERED) {
                DB::rollBack();

                return ['not_in_this_state'];
            }

            $held->forceFill([...$chosen, 'title' => self::title($held, $held->incident()->firstOrFail()), 'asked' => [
                ...array_map(static fn (array $one): string => (string) __('strategy_guard.assumed', [
                    'lever' => __('strategy_guard.levers.'.$one['lever']), 'percent' => $one['percent'],
                ]), $held->assumptions),
                ...($held->cost === null ? [] : [$this->costs->inWords($held)->in(app()->getLocale())]),
            ]]);
            [$request, $problems] = $this->gate->request(
                ApprovalOperation::STRATEGY_REMEDY_APPROVE, $by, $this->whatIsApproved($held)->payload(),
                legalEntityId: (int) $held->legal_entity_id, subjectType: self::TABLE, subjectId: (int) $held->id,
                subjectVersion: (string) $held->version, note: $chosen['because'],
            );

            if ($request === null) {
                DB::rollBack();

                return $problems;
            }

            $held->forceFill(['state' => StrategyRemedy::WAITING, 'approval_id' => $request->id])->save();
            IncidentBook::step($held->incident()->firstOrFail(), 'remedy_asked', ['way' => GuardWords::way($held->way)], $by, $chosen['because']);
            DB::commit();
            $remedy->setRawAttributes($held->refresh()->getAttributes(), true);

            return [];
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }

    /** What is done, and about what, in the language of whoever chooses it. */
    public static function title(StrategyRemedy $remedy, StrategyIncident $incident): string
    {
        $locale = app()->getLocale();

        return mb_substr(GuardWords::way($remedy->way)->in($locale).': '.($incident->titled[$locale] ?? $incident->titled['en']), 0, 250);
    }

    public function find(Approval $request, bool $lock = false): ?Model
    {
        return StrategyRemedy::query()->when($lock, static fn ($remedies) => $remedies->lockForUpdate())->find($request->subject_id);
    }

    public function whatIsApproved(Model $record): WhatIsApproved
    {
        return new WhatIsApproved(
            title: $record->title,
            version: $record->version,
            contentDigest: hash('sha256', json_encode([
                $record->incident_id, $record->way, $record->version, $record->digest, $record->because, $record->holder_id, $record->due_on?->toDateString(),
                // Only where there is one, so that what was asked before a cost could be written down still holds.
                ...($record->cost === null ? [] : [$record->cost]),
            ], JSON_THROW_ON_ERROR)),
            assumptions: $record->asked ?? [],
            responsibleId: $record->holder_id === null ? null : (int) $record->holder_id,
            until: $record->due_on?->toDateString(),
        );
    }

    public function preparers(Model $record): array
    {
        return [(int) $record->asked_by];
    }

    public function objections(Model $record, User $by): array
    {
        return $record->incident()->withoutGlobalScopes()->value('state') === StrategyIncident::CLOSED ? ['incident_is_closed'] : [];
    }

    public function decided(Model $record, Approval $decided, User $by): void
    {
        $isApproved = $decided->status === Approval::APPROVED;
        $record->forceFill(['state' => $isApproved ? StrategyRemedy::APPROVED : StrategyRemedy::REFUSED])->save();
        IncidentBook::step($record->incident()->withoutGlobalScopes()->firstOrFail(), $isApproved ? 'remedy_approved' : 'remedy_refused', ['way' => GuardWords::way($record->way)], $by);
    }

    /** Asked for no more, it is a way like the others again. */
    public function notAskedAnyMore(Model $record, Approval $request, ?User $by): void
    {
        $record->forceFill(['state' => StrategyRemedy::OFFERED, 'approval_id' => null, 'holder_id' => null, 'due_on' => null, 'because' => null, 'version' => $record->version + 1])->save();
    }
}
