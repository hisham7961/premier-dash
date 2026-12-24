<?php

declare(strict_types=1);

namespace App\Domain\Legal\Profile;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\WaitingChange;
use App\Domain\Legal\LegalRegistrationKind;
use App\Jobs\ReevaluateAfterChange;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\LegalEntityRegistration;
use App\Models\User;
use Closure;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use LogicException;
use Throwable;

/**
 * A company's standing with a tax authority changes when a second person agrees, and not before.
 *
 * That is a registration that stands or is to stand, another number, state, day or cycle of one, and the
 * tax number the company itself carries. An application under way is nobody's registration yet and is
 * written down at once, and so is a note.
 *
 * What is asked is tried first with nothing kept of it, so nobody is asked to agree to what the register
 * would refuse. It is tried again when they agree, and what has moved in between is asked for again.
 */
final class RegistrationChanges implements DecisionRule
{
    /** What a request is about: a registration, or the number the company itself carries. */
    private const A_REGISTRATION = 'registration';

    private const THE_NUMBER = 'number';

    private const NUMBER = 'tax_identification_number';

    /** What says nothing of whether, where or under which number it is registered. */
    private const BESIDE_IT = ['notes', 'fiscal_position_id'];

    public function __construct(
        private readonly RegistrationRegister $register,
        private readonly IdentityRegister $identity,
        private readonly ApprovalGate $gate,
        private readonly AuditLogger $audit,
        private readonly EntityClock $clock = new EntityClock,
    ) {}

    /** @param array<string, mixed> $input */
    public function waits(?LegalEntityRegistration $row, array $input): bool
    {
        $to = $this->register->difference($row, $input)['to'];

        return LegalRegistrationKind::isTax((string) ($row->kind ?? $to['kind'] ?? ''))
            && (($row->status ?? 'pending') !== 'pending' || ($to['status'] ?? 'pending') !== 'pending')
            && array_diff(array_keys($to), self::BESIDE_IT) !== [];
    }

    /**
     * Whether what was sent says another tax number than the one the company carries.
     *
     * @param  array<string, mixed>  $input
     */
    public static function movesTheNumber(?LegalEntity $entity, array $input): bool
    {
        return array_key_exists(self::NUMBER, $input)
            && trim((string) $entity?->tax_identification_number) !== (is_scalar($input[self::NUMBER]) ? trim((string) $input[self::NUMBER]) : '');
    }

    /**
     * What was sent, without a tax number that is blank because whoever sent it may not see the one there is.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function withoutABlankNumber(array $input): array
    {
        return trim(is_scalar($input[self::NUMBER] ?? null) ? (string) $input[self::NUMBER] : '') === '' ? array_diff_key($input, [self::NUMBER => true]) : $input;
    }

    /**
     * What was sent about who a company is. Another tax number is asked for and the rest is written, both
     * or neither, so that nobody is told no and finds half of it done.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?LegalEntity, 1: list<string>, 2: array<string, array{from: mixed, to: mixed}>, 3: ?Approval}
     */
    public function change(LegalEntity $entity, array $input, Statement $said, User $by): array
    {
        if ($entity->isPlanned() || ! self::movesTheNumber($entity, $input)) {
            return [...$this->identity->change((int) $entity->id, $input, $said, $by), null];
        }

        DB::beginTransaction();

        try {
            [$asked, $problems] = $this->askForTheNumber($entity, $input, $said, $by);
            [$updated, $problems, $moved] = $asked === null
                ? [null, $problems, []]
                : $this->identity->change((int) $entity->id, array_diff_key($input, [self::NUMBER => true]), $said, $by);
        } catch (Throwable $fault) {
            DB::rollBack();

            throw $fault;
        }

        if ($updated === null) {
            // The request that was kept a moment ago goes with it.
            DB::rollBack();

            return [null, $problems, [], null];
        }

        DB::commit();

        return [$updated, [], $moved, $asked];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function ask(int $entityId, ?LegalEntityRegistration $row, array $input, Statement $said, User $by): array
    {
        ['from' => $from, 'to' => $to] = $this->register->difference($row, $input);

        return $this->raise($entityId, $row, [
            'about' => self::A_REGISTRATION,
            'legal_entity_id' => $entityId,
            'registration_id' => $row === null ? null : (int) $row->id,
            'kind' => $row->kind ?? $to['kind'] ?? null,
            'jurisdiction_id' => $row === null ? ($to['jurisdiction_id'] ?? null) : (int) $row->jurisdiction_id,
            'from' => $from,
            'to' => $row === null ? array_filter($to, static fn (mixed $value): bool => $value !== null) : $to,
            ...self::kept($said),
        ], $by);
    }

    /**
     * The number a registered company carries. The rest of what was sent is written beside it, or neither is.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function askForTheNumber(LegalEntity $entity, array $input, Statement $said, User $by): array
    {
        $number = is_scalar($input[self::NUMBER]) ? trim((string) $input[self::NUMBER]) : '';

        return $this->raise((int) $entity->id, null, [
            'about' => self::THE_NUMBER,
            'legal_entity_id' => (int) $entity->id,
            'from' => [self::NUMBER => $entity->tax_identification_number],
            'to' => [self::NUMBER => $number === '' ? null : $number],
            ...self::kept($said),
        ], $by);
    }

    /** @return Collection<int, Approval> what waits at one company, the latest first */
    public static function waitingAt(int $entityId): Collection
    {
        return Approval::query()->pending()->forOperation(ApprovalOperation::TAX_REGISTRATION_CHANGE)
            ->where('legal_entity_id', $entityId)->with('requester:id,name')->orderByDesc('id')->get();
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $asked = (array) $request->payload;

        return $decision !== Approval::APPROVED ? [] : match (true) {
            ! $this->standsAsItDid($asked) => [WaitingChange::MOVED_SINCE],
            default => self::tried(fn (): array => $this->write($asked, $request->requester ?? $by)),
        };
    }

    /** What was asked is written as whoever asked stated it, and the trail says who agreed. */
    public function decided(Approval $decided, User $by): void
    {
        if (! $decided->isApproved()) {
            return;
        }

        $asked = (array) $decided->payload;
        [$written, $problems] = $this->write($asked, $decided->requester ?? $by);

        if ($written === null) {
            // It was tried a moment ago, so this is a fault and the yes is not kept either.
            throw new LogicException('An approved change of a tax registration was not written: '.implode(', ', $problems));
        }

        $this->gate->consume(ApprovalOperation::TAX_REGISTRATION_CHANGE, (int) $decided->id, $by, $asked, "legal_entity:{$asked['legal_entity_id']}");
        $with = ['approval_id' => (int) $decided->id, 'asked_by' => (int) $decided->requested_by];

        if ($written instanceof LegalEntityRegistration) {
            $this->written($written, $asked['registration_id'] === null ? 'legal.registration.recorded' : 'legal.registration.changed', $by, $with);

            return;
        }

        [$values, $fields] = ChangeLog::forTheTrail([self::NUMBER => ['from' => $asked['from'][self::NUMBER], 'to' => $asked['to'][self::NUMBER]]]);
        $this->audit->log('legal.entity.updated', $written, $values, [
            'fields' => $fields, 'effective_on' => $asked['effective_on'], 'correction' => $asked['correction'], 'caused_by_act_id' => $asked['caused_by_act_id'], ...$with,
        ], $by);
        ReevaluateAfterChange::ask((int) $written->id);
    }

    /**
     * The trail of a registration that was written, and what the company owes is worked out again.
     *
     * @param  array<string, mixed>  $with
     */
    public function written(LegalEntityRegistration $row, string $action, User $by, array $with = []): void
    {
        $this->audit->log($action, $row, [], [
            'legal_entity_id' => (int) $row->legal_entity_id,
            'kind' => $row->kind,
            'status' => $row->status,
            'effective_from' => $row->effective_from?->toDateString(),
            'effective_to' => $row->effective_to?->toDateString(),
            ...$with,
        ], $by);
        ReevaluateAfterChange::ask((int) $row->legal_entity_id);
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array{0: ?Approval, 1: list<string>}
     */
    private function raise(int $entityId, ?LegalEntityRegistration $row, array $asked, User $by): array
    {
        return DB::transaction(function () use ($entityId, $row, $asked, $by): array {
            // Two people asking for one thing at once are taken one after the other.
            LegalEntity::query()->whereKey($entityId)->lockForUpdate()->first(['id']);
            $problems = self::tried(fn (): array => $this->write($asked, $by));

            if ($problems !== []) {
                return [null, $problems];
            }

            if (self::waitingAt($entityId)->contains(static fn (Approval $one): bool => self::aboutTheSame((array) $one->payload, $asked))) {
                return [null, [WaitingChange::ALREADY_WAITING]];
            }

            return $this->gate->request(
                ApprovalOperation::TAX_REGISTRATION_CHANGE, $by, $asked,
                legalEntityId: $entityId,
                jurisdictionId: isset($asked['jurisdiction_id']) ? (int) $asked['jurisdiction_id'] : null,
                subjectType: $row === null ? LegalEntity::class : LegalEntityRegistration::class,
                subjectId: $row === null ? $entityId : (int) $row->id,
            );
        });
    }

    /**
     * @param  array<string, mixed>  $asked
     * @return array{0: LegalEntityRegistration|LegalEntity|null, 1: list<string>}
     */
    private function write(array $asked, User $author): array
    {
        $entityId = (int) $asked['legal_entity_id'];
        $entity = LegalEntity::query()->find($entityId);
        $said = Statement::read($asked, $entity === null ? '' : $this->clock->today($entity)->toDateString(), 'effective_on');

        if ($asked['about'] === self::THE_NUMBER) {
            [$written, $problems] = $this->identity->change($entityId, (array) $asked['to'], $said, $author);

            return [$written, $problems];
        }

        return $asked['registration_id'] === null
            ? $this->register->record($entityId, (array) $asked['to'], $said, $author)
            : $this->register->change($entityId, (int) $asked['registration_id'], (array) $asked['to'], $said, $author);
    }

    /**
     * Whether what would be written over still says what it said when this was asked.
     *
     * @param  array<string, mixed>  $asked
     */
    private function standsAsItDid(array $asked): bool
    {
        if ($asked['about'] === self::THE_NUMBER) {
            return LegalEntity::query()->find($asked['legal_entity_id'])?->tax_identification_number === $asked['from'][self::NUMBER];
        }

        if ($asked['registration_id'] === null) {
            return true;
        }

        $row = LegalEntityRegistration::query()->where('legal_entity_id', $asked['legal_entity_id'])->find($asked['registration_id']);

        return $row !== null && WaitingChange::same($this->register->difference($row, (array) $asked['to'])['from'], (array) $asked['from']);
    }

    /**
     * @param  array<string, mixed>  $one
     * @param  array<string, mixed>  $other
     */
    private static function aboutTheSame(array $one, array $other): bool
    {
        // A new one has no number of ours yet, so it is known by its tax and its place.
        $by = ['about', 'registration_id', ...(($other['registration_id'] ?? null) === null ? ['kind', 'jurisdiction_id'] : [])];

        $known = static fn (array $asked): array => array_map(static fn (string $field): mixed => $asked[$field] ?? null, $by);

        return $known($one) === $known($other);
    }

    /** @return array<string, mixed> what stands behind it, under the names a statement is read by */
    private static function kept(Statement $said): array
    {
        return [
            'effective_on' => $said->effectiveOn,
            'provenance' => $said->provenance,
            'source_note' => $said->sourceNote,
            'evidence_document_id' => $said->evidenceDocumentId,
            'caused_by_act_id' => $said->causedByActId,
            'correction' => $said->isCorrection,
            'reason' => $said->reason,
        ];
    }

    /**
     * What the register would say to a writing, with nothing kept of it.
     *
     * @param  Closure(): array{0: mixed, 1: list<string>}  $write
     * @return list<string>
     */
    private static function tried(Closure $write): array
    {
        DB::beginTransaction();

        try {
            return $write()[1];
        } finally {
            DB::rollBack();
        }
    }
}
