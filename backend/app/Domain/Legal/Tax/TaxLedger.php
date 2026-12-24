<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\OpenApprovals;
use App\Models\Approval;
use App\Models\Concerns\TaxLedgerEntry;
use App\Models\Currency;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The life of a figure this business asserts about a tax — V4 §10, R10.16 to R10.18.
 *
 * Provisions, credits and period results are three registers of the same kind of thing: a figure no
 * record holds and no approved rule computes, which therefore needs somebody to propose it, a basis
 * in both languages, and somebody else's signature before anything reads it. The rules of that life
 * are here once, because they are what a reader is relying on when a number has no other support —
 * and three copies of an approval are three chances for one of them to be looser than the others.
 *
 * ## Proposing changes nothing, and that includes proposing a revision
 *
 * An approved figure is never edited. A business that changes its mind proposes a second entry
 * naming the first, and **the first goes on being the figure carried until the second is approved.**
 * Retiring it any earlier would let whoever may propose take an approved figure out of the accounts
 * without anybody approving that, and would lose it for good if the revision were then refused.
 *
 * A revision is of the figure and what supports it. The jurisdiction, the tax and the period are
 * the question the original answered, so they are inherited, and a revision asking to change one of
 * them is told so rather than quietly given the original's.
 *
 * ## Approving, in three steps
 *
 * 1. **Look for what would refuse it.** Whether it is still open, whether what it revises is still
 *    carried, whether the period is free. All of that is knowable beforehand, and learning it after
 *    the approval was spent would record an act that did not happen.
 * 2. **Spend the approval**, on a payload carrying the entry's signature recomputed from its
 *    columns. A figure, a period or a basis that moved after somebody signed no longer matches what
 *    they signed, and the gate refuses it with the approval intact.
 * 3. **Lock the row, compare the signature again, and write.** The gate keeps its own transaction,
 *    so there is a moment between its answer and this write. Whatever the row says once it is
 *    locked is what will be approved, so that is what has to match — the stored `content_digest`
 *    cannot stand in for it, because a statement that changes the amount need not touch the digest.
 *
 * The entry being replaced is retired first and only then is the new one approved. The database
 * refuses two carried entries that share a day, so the other order cannot be written at all.
 *
 * Every method answers `[$row, $problems]`, as the rest of the module does: the row, or null and a
 * list of machine keys. Nothing a caller can send makes one of them throw.
 *
 * @template TEntry of Model
 *
 * @see TaxLedgerEntry for the row's half: the states, the scopes and the signature.
 */
abstract class TaxLedger
{
    public const ALREADY_SETTLED = 'already_settled';

    /** Another entry, approved and not replaced, covers at least one day of this one's period. */
    public const PERIOD_ALREADY_CARRIED = 'the_period_is_already_carried';

    /** What this revision names was replaced, by another revision, before this one was decided. */
    public const ORIGINAL_NO_LONGER_CARRIED = 'what_it_revises_is_no_longer_carried';

    /** The row under the lock is not the row somebody signed. */
    public const CHANGED_WHILE_APPROVING = 'it_changed_while_it_was_being_approved';

    public const ONLY_CARRIED_IS_SUPERSEDED = 'only_a_carried_entry_can_be_superseded';

    public const ONLY_CARRIED_IS_RELEASED = 'only_a_carried_entry_can_be_released';

    /** Whether two carried entries may share a day. The database holds the same rule. */
    protected const ONE_CARRIED_PER_DAY = true;

    /** Whether a figure below nought means something in this register. */
    protected const MAY_BE_NEGATIVE = false;

    /** Whether a figure here reports what happened, which nobody can do before the period ends. */
    protected const PERIOD_HAS_TO_HAVE_ENDED = false;

    /** The shortest sentence accepted as a basis. Shorter is a word, and a word supports nothing. */
    private const BASIS_FLOOR = 12;

    /** What `numeric(20,6)` holds. Anything wider is an error from the database, not an answer. */
    private const INTEGER_DIGITS = 14;

    private const DECIMAL_PLACES = 6;

    /** `exclusion_violation`: the constraint that refuses two carried entries sharing a day. */
    private const EXCLUSION_VIOLATION = '23P01';

    public function __construct(
        private readonly ApprovalGate $approvals,
        private readonly AuditLogger $audit,
    ) {}

    /** @return class-string<TEntry> */
    abstract protected function entryClass(): string;

    /** The approval this register costs. */
    abstract protected function operation(): string;

    /** What an approval's subject is called. */
    abstract protected function subject(): string;

    /**
     * The columns holding the sentence that supports the figure, one per language.
     *
     * @return list<string>
     */
    abstract protected function bases(): array;

    /**
     * What a decider is shown besides the figure, the tax and the period.
     *
     * Never a basis. `approvals.payload` is kept with the approval and served to everybody who may
     * decide the operation, including somebody without the grant that reads this register, and a
     * basis can name a dispute, an adviser or a counterparty. It is read on the register, and the
     * signature binds the approval to it.
     *
     * @param  TEntry  $entry
     * @return array<string, scalar|null>
     */
    protected function shownToTheDecider(Model $entry): array
    {
        return [];
    }

    /**
     * What this register asks of an entry beyond what all three ask.
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    protected function furtherProblemsWith(array $input, LegalEntity $entity): array
    {
        return [];
    }

    /**
     * What an entry of this register holds beside its claim, as its columns keep it.
     *
     * @param  array<string, mixed>  $input  already found to have no problems
     * @return array<string, mixed>
     */
    protected function besides(array $input): array
    {
        return [];
    }

    /**
     * Put a figure on the register as a proposal. Nothing reads it until it is approved.
     *
     * @param  array<string, mixed>  $input
     * @return array{0: ?TEntry, 1: list<string>}
     */
    public function propose(LegalEntity $entity, array $input, User $by): array
    {
        $problems = $this->problemsWith($entity, $input);

        if ($problems === [] && $this->isCarriedOver((int) $entity->id, $input, except: null)) {
            // Said now rather than at the approval: a second figure for a period that has one can
            // only ever arrive as a revision of it.
            $problems[] = self::PERIOD_ALREADY_CARRIED;
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        return [$this->record((int) $entity->id, $input, supersedes: null, by: $by), []];
    }

    /**
     * Propose a revision of a carried entry, which stays carried until the revision is approved.
     *
     * @param  TEntry  $original
     * @param  array<string, mixed>  $input
     * @return array{0: ?TEntry, 1: list<string>}
     */
    public function supersede(Model $original, array $input, User $by): array
    {
        $this->mustBeOurs($original);

        if (! $original->isCarried()) {
            return [null, [self::ONLY_CARRIED_IS_SUPERSEDED]];
        }

        $problems = [];

        foreach ($this->fixedBy($original) as $key => $value) {
            $asked = $input[$key] ?? null;

            if ($asked !== null && (string) $asked !== (string) $value) {
                $problems[] = 'a_revision_keeps:'.$key;
            }

            $input[$key] = $value;
        }

        $problems = [...$problems, ...$this->problemsWith($original->legalEntity, $input = $this->inheriting($original, $input))];

        if ($problems !== []) {
            return [null, $problems];
        }

        return [$this->record((int) $original->legal_entity_id, $input, supersedes: (int) $original->id, by: $by), []];
    }

    /**
     * Ask for the approval that would let an entry be carried.
     *
     * Refused where the approval could not be used, so that nobody is asked to sign something that
     * would then be turned away.
     *
     * @param  TEntry  $entry
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestApproval(Model $entry, User $by): array
    {
        $this->mustBeOurs($entry);

        $obstacles = $this->obstaclesTo($entry);

        if ($obstacles !== []) {
            return [null, $obstacles];
        }

        return $this->approvals->request(
            $this->operation(),
            $by,
            $this->payload($entry),
            legalEntityId: (int) $entry->legal_entity_id,
            jurisdictionId: (int) $entry->jurisdiction_id,
            subjectType: $this->subject(),
            subjectId: (int) $entry->id,
            subjectVersion: $entry->signature(),
            idempotencyKey: $this->subject().':'.$entry->id.':approve:'.$entry->signature(),
        );
    }

    /**
     * Spend a granted approval and carry the entry.
     *
     * @param  TEntry  $entry
     * @return array{0: ?TEntry, 1: list<string>}
     */
    public function approve(Model $entry, User $by, int $approvalId): array
    {
        $this->mustBeOurs($entry);

        $obstacles = $this->obstaclesTo($entry);

        if ($obstacles !== []) {
            return [null, $obstacles];
        }

        $signed = $entry->signature();

        [$consumed, $problems] = $this->approvals->consume(
            $this->operation(),
            $approvalId,
            $by,
            $this->payload($entry),
            reference: $this->subject().':'.$entry->id,
        );

        if ($consumed === null) {
            return [null, $problems];
        }

        try {
            return DB::transaction(fn (): array => $this->carry($entry, $signed, $consumed, $by));
        } catch (QueryException $refused) {
            // Caught out here, where the transaction has already rolled back and the entry that was
            // about to be replaced is carried again.
            if (($refused->errorInfo[0] ?? null) !== self::EXCLUSION_VIOLATION) {
                throw $refused;
            }

            return [null, [self::PERIOD_ALREADY_CARRIED]];
        }
    }

    /**
     * Turn a proposal down. Needs no approval, because declining carries nothing.
     *
     * @param  TEntry  $entry
     * @return array{0: ?TEntry, 1: list<string>}
     */
    public function reject(Model $entry, User $by, string $note): array
    {
        return $this->close($entry, $by, $entry::REJECTED, $note);
    }

    /**
     * Take a proposal back before it is decided.
     *
     * @param  TEntry  $entry
     * @return array{0: ?TEntry, 1: list<string>}
     */
    public function withdraw(Model $entry, User $by, string $note): array
    {
        return $this->close($entry, $by, $entry::WITHDRAWN, $note);
    }

    /**
     * Ask for the approval that would take a carried entry off the register.
     *
     * For an entry recorded against the wrong period, tax or place, which a revision cannot correct
     * because it keeps all three. The reason goes in front of whoever decides and is signed with the
     * rest, so the reason kept on the row is the one that was agreed to.
     *
     * @param  TEntry  $entry
     * @return array{0: ?Approval, 1: list<string>}
     */
    public function requestRelease(Model $entry, User $by, string $reason): array
    {
        $this->mustBeOurs($entry);

        $reason = trim($reason);

        if (mb_strlen($reason) < self::BASIS_FLOOR) {
            return [null, [$reason === '' ? 'missing:reason' : 'too_short:reason']];
        }

        if (! $entry->isCarried()) {
            return [null, [self::ONLY_CARRIED_IS_RELEASED]];
        }

        return $this->approvals->request(
            ApprovalOperation::TAX_LEDGER_RELEASE,
            $by,
            $this->releasing($entry, $reason),
            legalEntityId: (int) $entry->legal_entity_id,
            jurisdictionId: (int) $entry->jurisdiction_id,
            subjectType: $this->subject(),
            subjectId: (int) $entry->id,
            subjectVersion: $entry->signature(),
        );
    }

    /**
     * Spend a granted approval and stop carrying the entry.
     *
     * The row stays with its figure, its basis and who approved it. A set of accounts that cited it
     * goes on citing something that can be read.
     *
     * @param  TEntry  $entry
     * @return array{0: ?TEntry, 1: list<string>}
     */
    public function release(Model $entry, User $by, int $approvalId): array
    {
        $this->mustBeOurs($entry);

        if (! $entry->isCarried()) {
            return [null, [self::ONLY_CARRIED_IS_RELEASED]];
        }

        $signed = $entry->signature();
        $asked = Approval::query()->forOperation(ApprovalOperation::TAX_LEDGER_RELEASE)->find($approvalId);
        $reason = (string) ($asked?->payload['reason'] ?? '');

        [$consumed, $problems] = $asked === null
            ? [null, ['unknown:approval']]
            : $this->approvals->consume(
                ApprovalOperation::TAX_LEDGER_RELEASE,
                $approvalId,
                $by,
                $this->releasing($entry, $reason),
                reference: $this->subject().':'.$entry->id.':release',
            );

        if ($consumed === null) {
            return [null, $problems];
        }

        return DB::transaction(function () use ($entry, $by, $signed, $reason, $consumed): array {
            $live = $this->query()->whereKey($entry->getKey())->lockForUpdate()->first();

            if ($live === null || ! $live->isCarried() || ! hash_equals($signed, $live->signature())) {
                return [null, [self::CHANGED_WHILE_APPROVING]];
            }

            $live->forceFill([
                'status' => $live::RELEASED,
                'released_by' => (int) ($consumed->decided_by ?? $by->id),
                'released_at' => CarbonImmutable::now(),
                'release_note' => $reason,
            ])->save();
            $this->onTheTrail('released', $live, $by);

            return [$live, []];
        });
    }

    // ------------------------------------------------------------------ what a register publishes

    /**
     * Every entry on this register, most recent period first.
     *
     * @return Collection<int, TEntry>
     */
    protected function entriesOf(LegalEntity $entity): Collection
    {
        return $this->query()
            ->where('legal_entity_id', $entity->id)
            ->with(['jurisdiction:id,code,name,name_ar'])
            ->orderByDesc('period_to')
            ->orderBy('tax_type')
            ->orderByDesc('id')
            ->get();
    }

    /**
     * The entries as a reader sees them, each with the approval that its next step waits for: one
     * that nobody has decided, or one that nobody has used. A settled entry waits for nothing.
     *
     * @param  Collection<int, TEntry>  $entries
     * @param  Closure(TEntry): array<string, mixed>  $publish
     * @return list<array<string, mixed>>
     */
    protected function published(Collection $entries, Closure $publish): array
    {
        $open = OpenApprovals::of($this->subject(), $entries->filter->isOpen()->modelKeys(), $this->operation())
            + OpenApprovals::of($this->subject(), $entries->filter->isCarried()->modelKeys(), ApprovalOperation::TAX_LEDGER_RELEASE);

        return array_values($entries
            ->map(static fn (Model $entry): array => [...$publish($entry), 'approval' => $open[(int) $entry->getKey()] ?? null])
            ->all());
    }

    /**
     * What an entry is, before what it says.
     *
     * `supersedes_id` on an open entry is a revision waiting to be decided, and the entry it names
     * is still carried. `superseded_by_id` is a replacement that has already happened.
     *
     * @param  TEntry  $entry
     * @return array<string, mixed>
     */
    protected function describe(Model $entry): array
    {
        return [
            'id' => (int) $entry->id,
            'jurisdiction' => [
                'id' => (int) $entry->jurisdiction_id,
                'code' => $entry->jurisdiction?->code,
                'name' => $entry->jurisdiction?->name,
                'name_ar' => $entry->jurisdiction?->name_ar,
            ],
            'tax_type' => (string) $entry->tax_type,
            'period' => [
                'from' => $entry->period_from?->toDateString(),
                'to' => $entry->period_to?->toDateString(),
            ],
            'currency' => (string) $entry->currency_code,
            'status' => (string) $entry->status,
            'is_carried' => $entry->isCarried(),
            'supersedes_id' => $entry->supersedes_id === null ? null : (int) $entry->supersedes_id,
            'superseded_by_id' => $entry->superseded_by_id === null ? null : (int) $entry->superseded_by_id,
            'decided_at' => $entry->decided_at?->toIso8601String(),
            'decision_note' => $entry->decision_note,
            'released_at' => $entry->released_at?->toIso8601String(),
            'release_note' => $entry->release_note,
        ];
    }

    /**
     * @param  Collection<int, TEntry>  $entries
     * @return array{carried: int, awaiting_decision: int, superseded: int, released: int}
     */
    protected function counts(Collection $entries): array
    {
        return [
            'carried' => $entries->filter(static fn (Model $e): bool => $e->isCarried())->count(),
            'awaiting_decision' => $entries->filter(static fn (Model $e): bool => $e->isOpen())->count(),
            'superseded' => $entries->filter(static fn (Model $e): bool => $e->superseded_by_id !== null)->count(),
            'released' => $entries->filter(static fn (Model $e): bool => $e->status === $e::RELEASED)->count(),
        ];
    }

    // ------------------------------------------------------------------ the mechanics

    /** @return Builder<TEntry> */
    protected function query(): Builder
    {
        return $this->entryClass()::query();
    }

    /**
     * What would refuse this entry, found before an approval is asked for or spent.
     *
     * @param  TEntry  $entry
     * @return list<string>
     */
    private function obstaclesTo(Model $entry): array
    {
        if (! $entry->isOpen()) {
            return [self::ALREADY_SETTLED];
        }

        $revises = $entry->supersedes_id === null ? null : (int) $entry->supersedes_id;

        if ($revises !== null && ! $this->query()->current()->whereKey($revises)->exists()) {
            return [self::ORIGINAL_NO_LONGER_CARRIED];
        }

        $question = [
            'jurisdiction_id' => (int) $entry->jurisdiction_id,
            'tax_type' => (string) $entry->tax_type,
            'period_from' => (string) $entry->period_from?->toDateString(),
            'period_to' => (string) $entry->period_to?->toDateString(),
        ];

        return $this->isCarriedOver((int) $entry->legal_entity_id, $question, except: $revises)
            ? [self::PERIOD_ALREADY_CARRIED]
            : [];
    }

    /**
     * The write, with the row locked and the claim checked against what was signed.
     *
     * Answers a problem only before it has written anything, so there is never half a change to
     * commit. Whoever decided it is the one who gave the approval, whoever put it on the register.
     *
     * @param  TEntry  $entry
     * @return array{0: ?TEntry, 1: list<string>}
     */
    private function carry(Model $entry, string $signed, Approval $granted, User $by): array
    {
        $live = $this->query()->whereKey($entry->getKey())->lockForUpdate()->first();

        if ($live === null || ! $live->isOpen() || ! hash_equals($signed, $live->signature())) {
            return [null, [self::CHANGED_WHILE_APPROVING]];
        }

        $now = CarbonImmutable::now();

        if ($live->supersedes_id !== null) {
            $retired = $this->query()
                ->current()
                ->whereKey($live->supersedes_id)
                ->update(['superseded_by_id' => $live->id, 'updated_at' => $now]);

            if ($retired !== 1) {
                return [null, [self::ORIGINAL_NO_LONGER_CARRIED]];
            }
        }

        $live->forceFill([
            'status' => $live::APPROVED,
            'decided_by' => (int) ($granted->decided_by ?? $by->id),
            'decided_at' => $now,
        ])->save();

        $this->onTheTrail('carried', $live, $by);

        return [$live, []];
    }

    /**
     * Close a proposal, and with it any request waiting on it.
     *
     * A request left pending would ask somebody to approve a figure that has been taken away, which
     * is the case `ApprovalGate::supersede()` was written for and `GovernanceRegistry` uses it for.
     *
     * @param  TEntry  $entry
     * @return array{0: ?TEntry, 1: list<string>}
     */
    private function close(Model $entry, User $by, string $status, string $note): array
    {
        $this->mustBeOurs($entry);

        if (! $entry->isOpen()) {
            return [null, [self::ALREADY_SETTLED]];
        }

        $note = trim($note);

        if ($note === '') {
            return [null, ['missing:note']];
        }

        return DB::transaction(function () use ($entry, $by, $status, $note): array {
            $now = CarbonImmutable::now();

            $written = $this->query()
                ->whereKey($entry->getKey())
                ->where('status', $entry::PROPOSED)
                ->update([
                    'status' => $status,
                    'decided_by' => (int) $by->id,
                    'decided_at' => $now,
                    'decision_note' => $note,
                    'updated_at' => $now,
                ]);

            if ($written === 0) {
                return [null, [self::ALREADY_SETTLED]];
            }

            $waiting = Approval::query()
                ->pending()
                ->forOperation($this->operation())
                ->forSubject($this->subject(), (int) $entry->id)
                ->pluck('id');

            foreach ($waiting as $id) {
                $this->approvals->supersede((int) $id, $by, 'the proposal this request describes was '.$status);
            }

            $this->onTheTrail($status, $entry, $by);

            return [$entry->fresh(), []];
        });
    }

    /**
     * What an approval is bound to: what the decider read, and the signature of all of it.
     *
     * @param  TEntry  $entry
     * @return array<string, scalar|null>
     */
    private function payload(Model $entry): array
    {
        return [
            ...$this->shownToTheDecider($entry),
            $this->subject().'_id' => (int) $entry->id,
            'legal_entity_id' => (int) $entry->legal_entity_id,
            'jurisdiction_id' => (int) $entry->jurisdiction_id,
            'tax_type' => (string) $entry->tax_type,
            'period_from' => $entry->period_from?->toDateString(),
            'period_to' => $entry->period_to?->toDateString(),
            $entry::figureColumn() => (string) $entry->figure(),
            'currency_code' => (string) $entry->currency_code,
            'supersedes_id' => $entry->supersedes_id === null ? null : (int) $entry->supersedes_id,
            'signature' => $entry->signature(),
        ];
    }

    /**
     * What an approval to take an entry off is bound to.
     *
     * @param  TEntry  $entry
     * @return array<string, scalar|null>
     */
    private function releasing(Model $entry, string $reason): array
    {
        return ['register' => $this->subject(), ...$this->payload($entry), 'reason' => $reason];
    }

    /**
     * @param  array<string, mixed>  $input  already found to have no problems
     * @return TEntry
     */
    private function record(int $entityId, array $input, ?int $supersedes, User $by): Model
    {
        $class = $this->entryClass();
        $figure = $class::figureColumn();
        $claim = [];

        foreach ($class::claimColumns() as $column) {
            $value = trim((string) ($input[$column] ?? ''));
            $claim[$column] = $value === '' ? null : $value;
        }

        $entry = new $class;

        $entry->forceFill([
            'legal_entity_id' => $entityId,
            'jurisdiction_id' => (int) $input['jurisdiction_id'],
            'tax_type' => (string) $input['tax_type'],
            'period_from' => (string) $input['period_from'],
            'period_to' => (string) $input['period_to'],
            $figure => (string) BigDecimal::of(trim((string) $input[$figure]))->toScale(self::DECIMAL_PLACES),
            'currency_code' => strtoupper(trim((string) $input['currency_code'])),
            ...$claim,
            ...$this->besides($input),
            'supersedes_id' => $supersedes,
            'status' => $class::PROPOSED,
            'proposed_by' => (int) $by->id,
            'proposed_at' => CarbonImmutable::now(),
        ]);

        $entry->forceFill(['content_digest' => $entry->signature()])->save();
        $this->onTheTrail('proposed', $entry, $by);

        return $entry;
    }

    /**
     * Who did what to which entry, on the audit trail: the tax and the period, never the figure or
     * the basis, which have readers of their own.
     *
     * @param  TEntry  $entry
     */
    private function onTheTrail(string $what, Model $entry, User $by): void
    {
        $this->audit->log(str_replace('legal_', 'legal.', $this->subject()).'.'.$what, $entry, context: [
            'tax_type' => (string) $entry->tax_type,
            'period_from' => $entry->period_from?->toDateString(),
            'period_to' => $entry->period_to?->toDateString(),
            'supersedes_id' => $entry->supersedes_id === null ? null : (int) $entry->supersedes_id,
            'signature' => $entry->signature(),
        ], actor: $by);
    }

    /**
     * The question the original answered, which a revision does not get to change.
     *
     * @param  TEntry  $original
     * @return array<string, int|string>
     */
    private function fixedBy(Model $original): array
    {
        return [
            'jurisdiction_id' => (int) $original->jurisdiction_id,
            'tax_type' => (string) $original->tax_type,
            'period_from' => (string) $original->period_from?->toDateString(),
            'period_to' => (string) $original->period_to?->toDateString(),
        ];
    }

    /**
     * What a revision that says nothing about a column takes from the original.
     *
     * Nothing, unless a register says otherwise: a revised figure needs its own basis, because the
     * old sentence supported the old number.
     *
     * @param  TEntry  $original
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function inheriting(Model $original, array $input): array
    {
        return $input;
    }

    /** @param  array<string, mixed>  $question */
    private function isCarriedOver(int $entityId, array $question, ?int $except): bool
    {
        if (! static::ONE_CARRIED_PER_DAY) {
            return false;
        }

        return $this->query()
            ->current()
            ->overlapping((string) $question['period_from'], (string) $question['period_to'])
            ->where('legal_entity_id', $entityId)
            ->where('jurisdiction_id', (int) $question['jurisdiction_id'])
            ->where('tax_type', (string) $question['tax_type'])
            ->when($except !== null, static fn (Builder $q): Builder => $q->whereKeyNot($except))
            ->exists();
    }

    /**
     * Everything wrong with what somebody proposed, as machine keys.
     *
     * The HTTP edge checks most of this too, and a caller that is not HTTP gets the same answers
     * here instead of an error out of PostgreSQL.
     *
     * @param  array<string, mixed>  $input
     * @return list<string>
     */
    private function problemsWith(LegalEntity $entity, array $input): array
    {
        $figure = $this->entryClass()::figureColumn();
        $problems = [];

        $required = ['jurisdiction_id', 'tax_type', 'period_from', 'period_to', $figure, 'currency_code', ...$this->bases()];

        foreach ($required as $key) {
            $value = $input[$key] ?? null;

            if (! is_scalar($value) || trim((string) $value) === '') {
                $problems[] = 'missing:'.$key;
            }
        }

        if ($problems !== []) {
            return $problems;
        }

        if (! Jurisdiction::query()->whereKey((int) $input['jurisdiction_id'])->exists()) {
            $problems[] = 'unknown:jurisdiction_id';
        }

        if (! in_array((string) $input['tax_type'], TaxType::ALL, true)) {
            $problems[] = 'unknown:tax_type';
        }

        if (! in_array(strtoupper(trim((string) $input['currency_code'])), Currency::codes(), true)) {
            $problems[] = 'unknown:currency_code';
        }

        foreach ($this->bases() as $key) {
            if (mb_strlen(trim((string) $input[$key])) < self::BASIS_FLOOR) {
                $problems[] = 'too_short:'.$key;
            }
        }

        return [
            ...$problems,
            ...$this->figureProblemsWith($figure, trim((string) $input[$figure])),
            ...$this->periodProblemsWith($entity, (string) $input['period_from'], (string) $input['period_to']),
            ...$this->furtherProblemsWith($input, $entity),
        ];
    }

    /** @return list<string> */
    protected function figureProblemsWith(string $column, string $written): array
    {
        // Plain digits, checked as text before anything parses it: `1e999999999` is a readable
        // number to a decimal library and an exhausted process to the server that expands it.
        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/D', $written, $parts) !== 1) {
            return ['unreadable:'.$column];
        }

        $problems = [];

        if ($parts[1] === '-' && ! static::MAY_BE_NEGATIVE && ! BigDecimal::of($written)->isZero()) {
            $problems[] = 'negative:'.$column;
        }

        if (strlen(ltrim($parts[2], '0')) > self::INTEGER_DIGITS) {
            $problems[] = 'too_large:'.$column;
        }

        if (strlen(rtrim($parts[3] ?? '', '0')) > self::DECIMAL_PLACES) {
            $problems[] = 'too_precise:'.$column;
        }

        return $problems;
    }

    /** @return list<string> */
    private function periodProblemsWith(LegalEntity $entity, string $from, string $to): array
    {
        $problems = [];

        foreach (['period_from' => $from, 'period_to' => $to] as $key => $written) {
            $day = DateTimeImmutable::createFromFormat('!Y-m-d', $written);

            // The comparison refuses what PHP would carry over: 31 February reads as 3 March.
            if ($day === false || $day->format('Y-m-d') !== $written) {
                $problems[] = 'unreadable:'.$key;
            }
        }

        if ($problems !== []) {
            return $problems;
        }

        if ($to < $from) {
            $problems[] = 'period_ends_before_it_begins';
        }

        if (static::PERIOD_HAS_TO_HAVE_ENDED && $to > (new EntityClock)->today($entity)->toDateString()) {
            $problems[] = 'the_period_has_not_ended';
        }

        return $problems;
    }

    /**
     * An entry of another register, handed to this one.
     *
     * A mistake in the calling code and not something a request can cause, so it is an exception
     * and not a problem key. Without it a credit passed to the provisions would be approved under
     * the provisions' operation.
     */
    private function mustBeOurs(Model $entry): void
    {
        if (! is_a($entry, $this->entryClass())) {
            throw new LogicException(static::class.' was handed a '.$entry::class.', which is another register\'s entry.');
        }
    }
}
