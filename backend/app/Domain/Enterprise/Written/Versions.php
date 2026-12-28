<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Written;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Approvals\ToldOnlyToSome;
use App\Domain\Approvals\WaitingChange;
use App\Domain\Fabric\Identity\DecisionRefused;
use App\Domain\Fabric\Reconcile\OneAtATime;
use App\Models\Approval;
use App\Models\EnterpriseProcedureVersion;
use App\Models\EnterpriseRecoveryPlanVersion;
use App\Models\LegalDocumentExtraction;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The way from a draft to what is in force. A version is asked for with the day it begins and the day it is looked at
 * again; somebody else says yes; on its first day it takes the place of the one before, which stays as it was with its
 * last day. Nobody writes that something is in force: it follows from the days.
 */
final readonly class Versions implements DecisionRule, HearsWhenDropped, NamesWhoPrepared, ToldOnlyToSome
{
    public function __construct(private ApprovalGate $gate, private AuditLogger $audit, private EntityClock $clock) {}

    /** @throws DecisionRefused */
    public function ask(LegalEntity $company, EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion $draft, int $seen, string $from, string $reviewOn, User $by): void
    {
        $kind = Written::of($draft);

        DB::transaction(function () use ($company, $draft, $seen, $from, $reviewOn, $by, $kind): void {
            OneAtATime::forAPerson((int) $company->id);
            $draft->refresh();
            $draft->state === $draft::DRAFT && $draft->lock_version === $seen || throw new DecisionRefused('changed_meanwhile', 409);
            $from >= $this->clock->today($company)->toDateString() || throw new DecisionRefused('begins_in_the_past');
            $reviewOn > $from || throw new DecisionRefused('review_after_it_begins');
            $draft->newQuery()->where($kind->head(), $draft->{$kind->head()})->where('state', $draft::WAITING)->exists() && throw new DecisionRefused('another_waits', 409);
            $this->oneBeginsLater($draft, $from) && throw new DecisionRefused('another_begins_later', 409);
            $reading = $draft instanceof EnterpriseProcedureVersion && $draft->legal_document_id !== null ? ['legal_document_extraction_id' => LegalDocumentExtraction::query()->where('legal_document_id', $draft->legal_document_id)->orderByDesc('version')->value('id')] : [];
            $draft->forceFill(['state' => $draft::WAITING, 'from_day' => $from, 'review_on' => $reviewOn, 'lock_version' => $seen + 1] + $reading)->save();
            [$request, $problems] = $this->gate->request($kind->operation(), $by, self::asked($draft->refresh()), legalEntityId: (int) $company->id, subjectType: $draft::class, subjectId: (int) $draft->id, subjectVersion: (string) $draft->version, note: $draft->because);
            $request !== null || throw new DecisionRefused($problems[0] ?? 'not_asked');
            $draft->forceFill(['approval_id' => $request->id])->save();
        });
    }

    /**
     * Everything that counts of a version, as it is asked for. Its words are there as their digest: who may say yes reads
     * them on the page, and a request is seen by more people than that.
     *
     * @return array<string, mixed>
     */
    public static function asked(EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion $one): array
    {
        $its = ['version' => $one->version, 'from' => $one->from_day?->toDateString(), 'review_on' => $one->review_on?->toDateString()];

        return $one instanceof EnterpriseProcedureVersion ? [
            'about' => 'procedure', 'number' => $one->procedure->number, 'kind' => $one->procedure->kind, 'title' => $one->needs === [] ? $one->title : null, ...$its, 'because' => $one->needs === [] ? $one->because : null,
            'needs' => $one->needs, ...($one->needs_then === null ? [] : ['needs_then' => $one->needs_then]), 'paper' => $one->legal_document_id, ...($one->legal_document_id === null ? [] : ['reading' => $one->legal_document_extraction_id]), 'words' => hash('sha256', json_encode([$one->title, $one->summary, $one->text, $one->steps], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        ] : [
            'about' => 'plan', 'name' => $one->plan->name, ...$its, 'because' => $one->because, 'back_within' => $one->back_within_minutes, 'loses_at_most' => $one->loses_at_most_minutes, 'steps' => count($one->steps),
            'papers' => $one->papers, 'words' => hash('sha256', json_encode([$one->says, $one->steps], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)),
        ];
    }

    /** The day a version is the last of its kind to hold, said by a person. Nothing takes its place by that. */
    public function endOn(LegalEntity $company, EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion $standing, string $lastDay): void
    {
        $lastDay >= $standing->from_day->toDateString() || throw new DecisionRefused('ends_before_it_begins');
        $lastDay >= $this->clock->today($company)->toDateString() || throw new DecisionRefused('ends_in_the_past');
        $standing->to_day === null || throw new DecisionRefused('has_its_last_day', 409);
        $standing->forceFill(['to_day' => $lastDay, 'lock_version' => $standing->lock_version + 1])->save();
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        $one = self::behind($request);

        return $one === null ? [] : array_map(intval(...), $one->writers);
    }

    /** Nobody says yes to what they may not read, nor to what rests on a paper they may not open. */
    public static function isReadBy(EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion $one, User $by): bool
    {
        return $one instanceof EnterpriseProcedureVersion ? $one->mayBeReadBy($by) && ($one->legal_document_id === null || Papers::mayReadAll((int) $one->legal_entity_id, [(int) $one->legal_document_id], $by))
            : Papers::mayReadAll((int) $one->legal_entity_id, $one->papers, $by);
    }

    public function isKeptFrom(Approval $request, User $reader): bool
    {
        $one = self::behind($request);

        return $one !== null && ! self::isReadBy($one, $reader);
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $one = self::behind($request);

        if ($one === null || ! CompanyAuthority::holdsForEntity($by, Written::of($one)->permission(), (int) $request->legal_entity_id) || ! self::isReadBy($one, $by)) {
            return ['not_permitted'];
        }

        if ($decision !== Approval::APPROVED) {
            return [];
        }

        return $one->state !== $one::WAITING || ! ApprovalDigest::matches(self::asked($one), (string) $request->payload_digest) || $this->oneBeginsLater($one, $this->begins($one)) ? [WaitingChange::MOVED_SINCE] : [];
    }

    public function decided(Approval $decided, User $by): void
    {
        $one = self::behind($decided, true);

        if ($one === null) {
            return;
        }

        $kind = Written::of($one);

        if (! $decided->isApproved()) {
            $one->forceFill(['state' => $one::REFUSED, 'decided_by' => $by->id, 'decided_at' => now()])->save();
            $this->audit->log('enterprise.'.$kind->value.'.refused', $one, [], Written::named($one), $by);

            return;
        }

        $from = $this->begins($one);
        $its = $one->newQueryWithoutScopes()->where('legal_entity_id', $one->legal_entity_id)->where($kind->head(), $one->{$kind->head()})->where('state', $one::APPROVED);
        (clone $its)->where(static fn ($any) => $any->whereNull('to_day')->orWhere('to_day', '>=', $from))->update(['to_day' => date('Y-m-d', strtotime($from.' -1 day')), 'updated_at' => now()]);
        $one instanceof EnterpriseProcedureVersion && $one->needs_then !== null && $this->opens($one, $by);
        $one->forceFill(['state' => $one::APPROVED, 'from_day' => $from, 'decided_by' => $by->id, 'decided_at' => now()])->save();
        $this->audit->log('enterprise.'.$kind->value.'.approved', $one, [], Written::named($one) + ['from' => $from], $by);
        $on = 'enterprise_'.$kind->value.':'.$one->id;
        match ($kind) {
            Written::Plan => $this->gate->consume(ApprovalOperation::ENTERPRISE_PLAN_APPROVE, (int) $decided->id, $by, (array) $decided->payload, $on),
            Written::Procedure => $this->gate->consume(ApprovalOperation::ENTERPRISE_PROCEDURE_APPROVE, (int) $decided->id, $by, (array) $decided->payload, $on),
        };
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $one = self::behind($request, true);

        if ($one !== null && $one->state === $one::WAITING) {
            $one->forceFill(['state' => $one::WITHDRAWN])->save();
            $this->audit->log('enterprise.'.Written::of($one)->value.'.withdrawn', $one, [], Written::named($one), $by);
        }
    }

    public static function behind(Approval $request, bool $lock = false): EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion|null
    {
        return $request->legal_entity_id === null ? null : Written::byOperation($request->operation)->model()::query()->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn ($its) => $its->lockForUpdate())->find($request->subject_id);
    }

    /** It asks less of its reader from now on, and so does whatever is written after it. The versions before it are not opened: nobody was asked about those. */
    private function opens(EnterpriseProcedureVersion $one, User $by): void
    {
        $its = $one->procedure()->withoutGlobalScopes()->lockForUpdate()->firstOrFail();
        $this->audit->log('enterprise.procedure.readers_changed', $its, ['needs' => ['from' => $its->needs, 'to' => $one->needs_then]], ['procedure' => (int) $its->id], $by);
        $its->forceFill(['needs' => $one->needs_then])->save();
        $one->forceFill(['needs' => $one->needs_then]);
    }

    /** It never held before somebody said yes: one that was agreed late begins on the day it was agreed. */
    private function begins(EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion $one): string
    {
        return max($one->from_day->toDateString(), $this->clock->today(LegalEntity::query()->withoutGlobalScopes()->findOrFail($one->legal_entity_id))->toDateString());
    }

    private function oneBeginsLater(EnterpriseRecoveryPlanVersion|EnterpriseProcedureVersion $one, string $from): bool
    {
        return $one->newQueryWithoutScopes()->where('legal_entity_id', $one->legal_entity_id)->where(Written::of($one)->head(), $one->{Written::of($one)->head()})->where('state', $one::APPROVED)->where('from_day', '>=', $from)->exists();
    }
}
