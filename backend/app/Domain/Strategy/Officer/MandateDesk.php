<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Officer;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Strategy\Approval\ApprovedRecord;
use App\Domain\Strategy\Approval\HearsItIsNotAskedAnyMore;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\StrategyCompany;
use App\Models\StrategyOfficerMandate;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The mandate of a company is asked for by one person and approved by another. What was approved stays as it was
 * read; a new one takes its place on the day it is approved.
 */
final readonly class MandateDesk implements ApprovedRecord, HearsItIsNotAskedAnyMore
{
    public const TABLE = 'strategy_officer_mandates';

    public function __construct(private ApprovalGate $gate, private EntityClock $clock, private AuditLogger $audit, private Pausing $pausing, private Mandates $mandates) {}

    /**
     * @param  array{duties: array<string, string>, limits: array<string, int>, quiet: array{from: string, to: string}|null, hears: list<int>}  $terms
     * @return array{0: StrategyOfficerMandate|null, 1: list<string>}
     */
    public function propose(int $companyId, array $terms, string $because, ?string $until, int $responsibleId, User $by): array
    {
        $terms = Terms::fromKept($terms)->toKept();
        $problems = $this->whyNot($companyId, $terms, $until, $responsibleId, $by);

        if ($problems !== []) {
            return [null, $problems];
        }

        DB::beginTransaction();

        try {
            self::lock($companyId);
            $waits = StrategyOfficerMandate::query()->where('legal_entity_id', $companyId)->where('state', StrategyOfficerMandate::PROPOSED)->first();

            if ($waits !== null) {
                $this->gate->supersede((int) $waits->approval_id, $by);
                $waits->refresh()->forceFill(['state' => StrategyOfficerMandate::WITHDRAWN])->save();
            }

            $mandate = StrategyOfficerMandate::query()->create([
                'legal_entity_id' => $companyId, 'version' => 1 + (int) StrategyOfficerMandate::query()->where('legal_entity_id', $companyId)->max('version'),
                'terms' => $terms, 'because' => $because, 'until' => $until, 'responsible_id' => $responsibleId, 'proposed_by' => $by->id,
            ])->refresh();

            [$request, $problems] = $this->gate->request(
                ApprovalOperation::STRATEGY_OFFICER_MANDATE, $by, $this->whatIsApproved($mandate)->payload(), legalEntityId: $companyId,
                subjectType: self::TABLE, subjectId: (int) $mandate->id, subjectVersion: (string) $mandate->version, note: $because,
            );

            if ($request === null) {
                DB::rollBack();

                return [null, $problems];
            }

            $mandate->forceFill(['approval_id' => $request->id])->save();
            DB::commit();

            return [$mandate, []];
        } catch (Throwable $e) {
            DB::rollBack();

            throw $e;
        }
    }

    /** @return list<string> */
    public function answer(StrategyOfficerMandate $mandate, bool $yes, User $by, string $seenDigest, ?string $note = null): array
    {
        return $mandate->state !== StrategyOfficerMandate::PROPOSED || $mandate->approval_id === null ? ['not_waiting']
            : ($yes ? $this->gate->approve((int) $mandate->approval_id, $by, $seenDigest, $note) : $this->gate->reject((int) $mandate->approval_id, $by, $seenDigest, $note))[1];
    }

    /** @return list<string> */
    public function takeBack(StrategyOfficerMandate $mandate, User $by): array
    {
        return $mandate->state !== StrategyOfficerMandate::PROPOSED || $mandate->approval_id === null ? ['not_waiting'] : $this->gate->withdraw((int) $mandate->approval_id, $by)[1];
    }

    public function find(Approval $request, bool $lock = false): ?Model
    {
        return StrategyOfficerMandate::query()->when($lock, static fn ($mandates) => $mandates->lockForUpdate())->find($request->subject_id);
    }

    /** @param  StrategyOfficerMandate  $record */
    public function whatIsApproved(Model $record): WhatIsApproved
    {
        // The same whoever reads it, because the yes is given to these very words.
        return new WhatIsApproved(
            title: (string) __('strategy_cso.approval.title', ['version' => $record->version], 'ar'),
            version: $record->version,
            contentDigest: hash('sha256', json_encode([
                $record->legal_entity_id, $record->version, $record->terms, $record->because, $record->until?->toDateString(), $record->responsible_id, $record->state,
            ], JSON_THROW_ON_ERROR)),
            assumptions: TermsInWords::lines($record->terms(), 'ar'),
            responsibleId: (int) $record->responsible_id,
            until: $record->until?->toDateString(),
            scope: (string) __('strategy_cso.approval.scope', [], 'ar'),
        );
    }

    /** @param  StrategyOfficerMandate  $record */
    public function preparers(Model $record): array
    {
        return [(int) $record->proposed_by];
    }

    /** @param  StrategyOfficerMandate  $record */
    public function objections(Model $record, User $by): array
    {
        return array_values(array_filter([
            $record->state === StrategyOfficerMandate::PROPOSED ? null : 'not_waiting',
            // Where an owner is the only one there is, nobody else could say yes.
            (int) $record->proposed_by === (int) $by->id && ! $by->actsAsOwner() ? 'asked_by_the_same' : null,
            $record->until !== null && $record->until->toDateString() < $this->today((int) $record->legal_entity_id) ? 'until_is_past' : null,
            self::mayAnswerForIt((int) $record->responsible_id, (int) $record->legal_entity_id) ? null : 'responsible_may_not',
        ]));
    }

    /** @param  StrategyOfficerMandate  $record */
    public function decided(Model $record, Approval $decided, User $by): void
    {
        if ($decided->status !== Approval::APPROVED) {
            $record->forceFill(['state' => StrategyOfficerMandate::REFUSED, 'decided_at' => now(), 'decided_by' => $by->id])->save();

            return;
        }

        self::lock((int) $record->legal_entity_id);
        $before = $this->mandates->of((int) $record->legal_entity_id);
        StrategyOfficerMandate::query()->where('legal_entity_id', $record->legal_entity_id)->where('state', StrategyOfficerMandate::IN_FORCE)
            ->update(['state' => StrategyOfficerMandate::REPLACED, 'ended_at' => now(), 'ended_by' => $by->id, 'updated_at' => now()]);
        $record->forceFill(['state' => StrategyOfficerMandate::IN_FORCE, 'decided_at' => now(), 'decided_by' => $by->id])->save();
        $this->pausing->beginsAnew((int) $record->legal_entity_id, $by, letsMore: array_any(Duties::ALL, static fn (string $duty): bool => $before->modeOf($duty) === Terms::OFF && $record->terms()->modeOf($duty) !== Terms::OFF));
    }

    /** @param  StrategyOfficerMandate  $record */
    public function notAskedAnyMore(Model $record, Approval $request, ?User $by): void
    {
        $record->forceFill(['state' => StrategyOfficerMandate::WITHDRAWN])->save();
    }

    /** Whoever answers for the officer has to be there and to administer the center, or nobody could stop it. */
    public static function mayAnswerForIt(int $personId, int $companyId): bool
    {
        $person = User::query()->find($personId);

        return $person !== null && $person->is_active && app(AuthorityCeiling::class)->ofTheirOwn(
            static fn (): bool => CompanyAuthority::holdsForEntity($person, Permissions::STRATEGY_ADMINISTER, $companyId),
        );
    }

    /**
     * @param  array{duties: array<string, string>, limits: array<string, int>, quiet: array{from: string, to: string}|null, hears: list<int>}  $terms
     * @return list<string>
     */
    private function whyNot(int $companyId, array $terms, ?string $until, int $responsibleId, User $by): array
    {
        $approved = StrategyOfficerMandate::query()->where('legal_entity_id', $companyId)->where('state', StrategyOfficerMandate::IN_FORCE)->first();
        $said = static fn (StrategyOfficerMandate $one): array => [$one->terms()->toKept(), $one->until?->toDateString(), (int) $one->responsible_id];

        return array_values(array_filter([
            CompanyAuthority::holdsForEntity($by, Permissions::STRATEGY_ADMINISTER, $companyId) ? null : 'not_permitted',
            $until !== null && $until < $this->today($companyId) ? 'until_is_past' : null,
            self::mayAnswerForIt($responsibleId, $companyId) ? null : 'responsible_may_not',
            $this->allMaySeeIt($terms['hears'], $companyId) ? null : 'somebody_may_not_hear',
            array_diff($terms['duties'], [Terms::OFF]) === [] ? 'nothing_is_left_to_do' : null,
            $approved !== null && $said($approved) === [$terms, $until, $responsibleId] ? 'nothing_changes' : null,
        ]));
    }

    /** @param  list<int>  $people */
    private function allMaySeeIt(array $people, int $companyId): bool
    {
        return $people === [] || count(array_filter(
            User::query()->with(['role.permissions', 'permissionOverrides'])->whereKey($people)->get()->all(),
            static fn (User $one): bool => $one->is_active && CompanyAuthority::holdsForEntity($one, Permissions::STRATEGY_VIEW, $companyId),
        )) === count($people);
    }

    private function today(int $companyId): string
    {
        return $this->clock->today(LegalEntity::query()->findOrFail($companyId))->toDateString();
    }

    private static function lock(int $companyId): void
    {
        StrategyCompany::query()->where('legal_entity_id', $companyId)->lockForUpdate()->first();
    }
}
