<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\FactField;
use App\Domain\Legal\Governance\ActField;
use App\Domain\Legal\Governance\Dividend;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Models\Approval;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalDocument;
use App\Models\LegalEntityRegistration;
use App\Models\LegalEntitySuccession;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalGovernanceOutcome;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;

/**
 * An entity's decisions as one reader may see them.
 *
 * Half the kinds name people, so a reader without `legal.view_sensitive_parties` gets the kind, the
 * dates, where it stands and the proofs, and not the words. Both titles are withheld together:
 * publishing the Arabic one would return the protected name a field lower down, on an answer that
 * says it is protected.
 *
 * A registrar is not a protected party. A certificate number and the name of a government
 * department are what makes a proof checkable against the register it came from.
 *
 * Every act says what it has done in law. A decision recorded here has done nothing there until an
 * authority registers it, and a screen that left the reader to work that out would be read as
 * saying the opposite.
 */
final readonly class EntityActs
{
    /** What a request to enter a proof says it will enter, for whoever decides or carries it out. */
    private const SAID_BY_A_PROOF = [
        'outcome', 'external_party', 'filed_on', 'registered_on', 'authority_reference', 'instrument_kind', 'requirement', 'requirement_basis',
        'supersedes_registration_id',
    ];

    private function __construct(private bool $mayReadParties, private EntityRecords $records) {}

    public static function for(?User $reader): self
    {
        return new self(
            $reader?->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) === true,
            EntityRecords::for($reader),
        );
    }

    public function isMasked(LegalGovernanceAct $act): bool
    {
        return GovernanceActKind::isSensitive((string) $act->kind) && ! $this->mayReadParties;
    }

    /**
     * @param  iterable<LegalGovernanceAct>  $acts
     * @return list<array<string, mixed>>
     */
    public function all(iterable $acts): array
    {
        $acts = LegalGovernanceAct::query()->getModel()->newCollection([...$acts])
            ->load(['registrations.evidenceDocument.'.LegalDocument::FILED_UNDER]);
        $approvals = self::askedFor($acts->toBase());
        $papers = $this->papersOf($acts->toBase());
        // Of a dividend, what is on record as paid and what is not, so that a list says where each one stands.
        $paid = Dividend::paidOf($acts->toBase()->reject($this->isMasked(...)));

        return $acts->toBase()->map(fn (LegalGovernanceAct $act): array => [
            ...$this->present($act, $approvals->get($act->id), $papers),
            'dividend_paid' => isset($paid[(int) $act->id]) ? Arr::only($paid[(int) $act->id], ['paid', 'left']) : null,
        ])->all();
    }

    /** @return array<string, mixed> */
    public function act(LegalGovernanceAct $act): array
    {
        return $this->all([$act])[0];
    }

    /**
     * One act with everything it says, by name, in the order its kind asks for it.
     *
     * @return array<string, mixed>
     */
    public function inFull(LegalGovernanceAct $act): array
    {
        $said = $this->isMasked($act) || ! is_array($act->particulars) ? [] : $act->particulars;
        [, $required, $optional] = GovernanceActKind::catalogue()[(string) $act->kind] ?? [true, [], []];
        $order = array_flip([...$required, ...$optional, ...GovernanceActKind::ON_ANY]);

        uksort($said, static fn (string $one, string $other): int => ($order[$one] ?? 999) <=> ($order[$other] ?? 999));
        $act->loadMissing(['outcome.plannedEntity', 'outcome.establishment', 'outcome.registration']);

        return [
            ...$this->act($act),
            'outcome' => $this->outcome($act->outcome),
            'details' => array_map(static fn (string $field, mixed $value): array => [
                ...self::field((string) $act->kind, $field, required: false),
                'value' => $value,
                'named' => self::named(ActField::typeOf((string) $act->kind, $field), $value),
            ], array_keys($said), array_values($said)),
        ];
    }

    /**
     * What a place's code or a study's number stands for, so that a page never prints either.
     *
     * A study belongs to the company whose decision this is, so whoever reads the one reads the other.
     *
     * @return array{name: ?string, name_ar: ?string}|null
     */
    private static function named(string $type, mixed $value): ?array
    {
        return match ($type) {
            FactField::JURISDICTION => Jurisdiction::query()->where('code', $value)->first(['name', 'name_ar'])?->only(['name', 'name_ar']),
            ActField::STUDY => ($study = ExpansionStudy::query()->find($value, ['title', 'title_ar'])) === null
                ? null
                : ['name' => $study->title, 'name_ar' => $study->title_ar],
            default => null,
        };
    }

    /**
     * What a decision's particular is, for a form that asks for it and a page that shows it.
     *
     * @return array{key: string, name: string, name_ar: string, type: string, required: bool, choices: list<array{key: string, name: string, name_ar: string}>}
     */
    public static function field(string $kind, string $field, bool $required): array
    {
        $type = ActField::typeOf($kind, $field);
        $named = static fn (string $group, array $keys): array => array_map(
            static fn (string $key): array => ['key' => $key, ...Words::name('legal_governance.'.$group.'.'.$key)],
            $keys,
        );

        return [
            'key' => $field,
            ...Words::name('legal_governance.fields.'.$field),
            'type' => $type,
            'required' => $required,
            'choices' => $type === ActField::CHANGES
                ? $named('amendable', ActField::AMENDABLE)
                : $named('choices', ActField::choicesFor($kind, $field)),
        ];
    }

    /** @return array<string, mixed> */
    public function proof(LegalGovernanceActRegistration $proof): array
    {
        return [
            'id' => (int) $proof->id,
            'legal_governance_act_id' => (int) $proof->legal_governance_act_id,
            'outcome' => $proof->outcome,
            'standing' => $proof->isStanding(),
            'requirement' => $proof->requirement,
            'requirement_basis' => $proof->requirement_basis,
            'external_party' => $proof->external_party,
            'authority_id' => $proof->authority_id === null ? null : (int) $proof->authority_id,
            'jurisdiction_id' => $proof->jurisdiction_id === null ? null : (int) $proof->jurisdiction_id,
            'filed_on' => $proof->filed_on?->toDateString(),
            'registered_on' => $proof->registered_on?->toDateString(),
            'authority_reference' => $proof->authority_reference,
            'instrument_kind' => $proof->instrument_kind,
            'evidence_reference' => $proof->evidence_reference,
            'evidence' => $this->records->paper($proof->evidenceDocument),
            'provenance' => $proof->provenance,
            'confidence' => $proof->confidence,
            'supersedes_registration_id' => $proof->supersedes_registration_id === null
                ? null
                : (int) $proof->supersedes_registration_id,
            'recorded_at' => $proof->recorded_at?->toIso8601String(),
            'withdrawn_at' => $proof->withdrawn_at?->toIso8601String(),
            'withdrawal_reason' => $proof->withdrawal_reason,
        ];
    }

    /**
     * An act in one line, for a page about another one.
     *
     * @return array<string, mixed>|null
     */
    public function summary(?LegalGovernanceAct $act): ?array
    {
        if ($act === null) {
            return null;
        }

        $masked = $this->isMasked($act);

        return [
            'id' => (int) $act->id,
            'kind' => $act->kind,
            'masked' => $masked,
            'title' => $masked ? null : $act->title,
            'title_ar' => $masked ? null : $act->title_ar,
            'record_state' => $act->record_state,
            'decided_on' => $act->decided_on?->toDateString(),
        ];
    }

    /**
     * What a decision to expand led to. A new company this reader does not hold is not named.
     *
     * @return array{type: string, id: ?int, name: ?string, name_ar: ?string, withheld: bool}|null
     */
    public function outcome(?LegalGovernanceOutcome $outcome): ?array
    {
        if ($outcome === null) {
            return null;
        }

        [$type, $row, $name, $nameAr] = match (true) {
            $outcome->planned_entity_id !== null => ['planned_entity', $outcome->plannedEntity, $outcome->plannedEntity?->name, $outcome->plannedEntity?->name_ar],
            $outcome->legal_entity_establishment_id !== null => ['establishment', $outcome->establishment, $outcome->establishment?->name, $outcome->establishment?->name_ar],
            default => ['registration', $outcome->registration, ...$this->registrationCalled($outcome->registration)],
        };

        return [
            'type' => $type,
            'id' => $row === null ? null : (int) $row->getKey(),
            'name' => $name,
            'name_ar' => $nameAr,
            'withheld' => $row === null,
        ];
    }

    /** @return array{0: ?string, 1: ?string} its number, or that it is a tax registration for a reader who may not see which */
    private function registrationCalled(?LegalEntityRegistration $row): array
    {
        return match (true) {
            $row === null => [null, null],
            $this->records->taxes()->opens((int) $row->legal_entity_id, (string) $row->kind) => [$row->number, $row->number],
            default => RegistrationDisclosure::called(),
        };
    }

    /**
     * One company's business passing to another, seen from one of the two.
     *
     * @return array<string, mixed>
     */
    public function succession(LegalEntitySuccession $row, int $from): array
    {
        $went = (int) $row->legal_entity_id === $from;
        $other = $went ? $row->successor : $row->predecessor;
        $act = $row->act;
        $said = $act === null || $this->isMasked($act) || ! is_array($act->particulars) ? [] : $act->particulars;

        return [
            'id' => (int) $row->id,
            'side' => $went ? 'successor' : 'predecessor',
            'company' => $other === null ? null : [
                'id' => (int) $other->id, 'name' => $other->name, 'name_ar' => $other->name_ar, 'kind' => $other->kind, 'status' => $other->status,
            ],
            'withheld' => $other === null,
            'structure' => ['key' => $row->structure, ...Words::name('legal_governance.choices.'.$row->structure)],
            'effective_on' => $row->effective_on->toDateString(),
            'decision' => $this->summary($act),
            'masked' => $act !== null && $this->isMasked($act),
            'consideration' => isset($said['consideration_amount'], $said['consideration_currency']) ? [
                'amount' => $said['consideration_amount'], 'currency' => $said['consideration_currency'], 'on' => $said['consideration_on'] ?? null,
            ] : null,
            'conditions' => $said['conditions'] ?? [],
            // A purchase nobody has registered has moved nothing in law, here least of all.
            'effect' => $act === null ? null : Words::text('legal_governance.succession.'.($act->isRegistered() ? 'registered' : 'internal')),
            'recorded_at' => $row->recorded_at?->toIso8601String(),
            'recorded_by' => $row->recordedBy?->name,
            'withdrawn_at' => $row->withdrawn_at?->toIso8601String(),
            'withdrawal_reason' => $row->withdrawal_reason,
        ];
    }

    /**
     * One authority to bind the company, with who holds it where the reader may know.
     *
     * @param  array{act: LegalGovernanceAct, state: string, from: ?string, to: ?string, because: ?string, ended_by: ?LegalGovernanceAct}  $standing
     * @return array<string, mixed>
     */
    public function authority(array $standing): array
    {
        $act = $standing['act'];
        $masked = $this->isMasked($act);
        $said = $masked || ! is_array($act->particulars) ? [] : $act->particulars;
        $holder = $said['signatory'] ?? $said['delegate'] ?? null;

        return [
            'act_id' => (int) $act->id,
            'kind' => $act->kind,
            'masked' => $masked,
            'state' => $standing['state'],
            'state_name' => Words::name('legal_governance.authorities.'.$standing['state']),
            'from' => $standing['from'],
            'to' => $standing['to'],
            'ended_because' => $standing['because'] === null ? null : Words::text('legal_governance.endings.'.$standing['because']),
            'ended_by' => $this->summary($standing['ended_by']),
            // A mandate recorded before its holder had a field of their own still has its title.
            'holder' => $holder ?? ($masked ? null : $act->title),
            'delegator' => $said['delegator'] ?? null,
            'role' => $said['role'] ?? null,
            'scope' => $said['scope'] ?? null,
            'signs' => $said['signs'] ?? null,
            'signs_name' => isset($said['signs']) ? Words::name('legal_governance.choices.'.$said['signs']) : null,
            'jointly_with' => $said['jointly_with'] ?? null,
            'limit' => isset($said['limit_amount'], $said['limit_currency'])
                ? ['amount' => (string) $said['limit_amount'], 'currency' => (string) $said['limit_currency']]
                : null,
            'specimen_reference' => $said['specimen_reference'] ?? null,
            'authorised_by' => $this->summary($act->authorisedBy),
        ];
    }

    /**
     * What a recorded meeting came to. Null where the reader may not read the meeting itself.
     *
     * @param  array<string, mixed>  $meeting  as `Meeting::of()` answers it
     * @return array<string, mixed>
     */
    public function meeting(array $meeting): array
    {
        $why = static fn (?string $because): ?array => $because === null ? null : Words::text('legal_governance.unanswered.'.$because);
        $verdict = static fn (string $group, array $answer): array => [
            'state' => $answer['state'],
            ...Words::text('legal_governance.'.$group.'.'.$answer['state']),
            'because' => $why($answer['because']),
            'needed' => $answer['needed'],
        ];

        return [
            'held_on' => $meeting['held_on'],
            'notice_on' => $meeting['notice_on'],
            'notice_days' => $meeting['notice_days'],
            'agenda' => $meeting['agenda'],
            'attendance' => array_map(fn (array $row): array => [
                'holding' => $row['holding'] === null ? null : $this->records->fact($row['holding']),
                'name' => $row['name'],
                'represented_by' => $row['represented_by'],
                'percentage' => $row['percentage'],
            ], $meeting['attendance']),
            'represented' => [...$meeting['represented'], 'because' => $why($meeting['represented']['because'])],
            'quorum' => $verdict('quorum', $meeting['quorum']) + ['rule_version_id' => $meeting['quorum']['rule_version_id']],
            'notice' => $verdict('notice', $meeting['notice']),
        ];
    }

    /**
     * @param  Collection<int, LegalDocument>  $papers
     * @return array<string, mixed>
     */
    private function present(LegalGovernanceAct $act, ?Approval $asked, Collection $papers): array
    {
        $masked = $this->isMasked($act);
        $stage = self::stageOf($act, $asked);
        $effect = self::effectOf($act);

        return [
            'id' => (int) $act->id,
            'kind' => $act->kind,
            'sensitive' => GovernanceActKind::isSensitive((string) $act->kind),
            'masked' => $masked,
            'title' => $masked ? null : $act->title,
            'title_ar' => $masked ? null : $act->title_ar,
            'particulars' => $masked ? null : ($act->particulars ?? []),
            'record_state' => $act->record_state,
            'stage' => ['key' => $stage, ...Words::name('legal_governance.stages.'.$stage)],
            'effect' => ['state' => $effect, ...Words::text('legal_governance.effects.'.$effect)],
            'decided_by_body' => $act->decided_by_body,
            'body_detail' => $masked ? null : $act->body_detail,
            'decision_mode' => $act->decision_mode,
            'decided_on' => $act->decided_on?->toDateString(),
            'decided_on_is_unknown' => (bool) $act->decided_on_is_unknown,
            'operative_from' => $act->operative_from?->toDateString(),
            'operative_to' => $act->operative_to?->toDateString(),
            'minute_reference' => $masked ? null : $act->minute_reference,
            'subject_type' => $act->subject_type,
            'subject_id' => $act->subject_id === null ? null : (int) $act->subject_id,
            'content_digest' => $act->content_digest,
            'approval_id' => $act->approval_id === null ? null : (int) $act->approval_id,
            // The request a draft is waiting on, and the version of the draft it was made for.
            'asked' => $asked === null ? null : [
                'approval_id' => (int) $asked->id,
                'status' => $asked->status,
                'signed_digest' => $asked->subject_version,
                'is_this_version' => $asked->subject_version === $act->content_digest,
            ],
            'recorded_at' => $act->recorded_at?->toIso8601String(),
            'settled_reason' => $masked ? null : $act->settled_reason,
            'settled_at' => $act->settled_at?->toIso8601String(),
            'default_requirement' => GovernanceActKind::defaultRequirement((string) $act->kind),
            'may_cause' => GovernanceActKind::mayCause((string) $act->kind),
            'documents' => $masked ? null : array_values(array_filter(array_map(
                fn (int $id): ?array => $this->records->paper($papers->get($id)),
                self::documentIds($act),
            ))),
            'registrations' => $act->registrations->sortBy('id')->map($this->proof(...))->values()->all(),
        ];
    }

    private static function stageOf(LegalGovernanceAct $act, ?Approval $asked): string
    {
        return match (true) {
            $act->record_state !== LegalGovernanceAct::DRAFTED => (string) $act->record_state,
            $asked === null, $asked->subject_version !== $act->content_digest => 'draft',
            default => $asked->status === Approval::APPROVED ? 'agreed' : 'proposed',
        };
    }

    /** What it has done in law. Never more than the proof on record says. */
    private static function effectOf(LegalGovernanceAct $act): string
    {
        $outcomes = $act->registrations->whereNull('withdrawn_at')->pluck('outcome');

        return match (true) {
            $act->record_state === LegalGovernanceAct::DRAFTED => 'draft',
            $act->record_state !== LegalGovernanceAct::RECORDED => 'ended',
            $outcomes->contains(LegalGovernanceActRegistration::REGISTERED) => 'registered',
            $outcomes->contains(LegalGovernanceActRegistration::REFUSED) => 'refused',
            default => match (GovernanceActKind::defaultRequirement((string) $act->kind)) {
                GovernanceActKind::REGISTRATION_REQUIRED => 'awaiting_registration',
                GovernanceActKind::REGISTRATION_NOT_REQUIRED => 'no_registration_expected',
                default => 'registration_not_settled',
            },
        };
    }

    /**
     * The request each draft is waiting on: the newest, whether or not somebody has decided it.
     *
     * @param  Collection<int, LegalGovernanceAct>  $acts
     * @return Collection<int, Approval>
     */
    private static function askedFor(Collection $acts): Collection
    {
        $drafts = $acts->where('record_state', LegalGovernanceAct::DRAFTED)->map(static fn (LegalGovernanceAct $act): int => (int) $act->id);

        return $drafts->isEmpty() ? collect() : self::open(ApprovalOperation::GOVERNANCE_ACT_RECORD, 'legal_governance_act', $drafts->all())
            ->keyBy('subject_id');
    }

    /**
     * Requests somebody has still to decide or to carry out, the oldest first.
     *
     * @param  array<array-key, int>  $subjects
     * @return Collection<int, Approval>
     */
    private static function open(string $operation, string $subject, array $subjects): Collection
    {
        return Approval::query()
            ->forOperation($operation)
            ->where('subject_type', $subject)
            ->whereIn('subject_id', $subjects)
            ->whereIn('status', [Approval::PENDING, Approval::APPROVED])
            ->whereNull('consumed_at')
            ->where(static fn ($open) => $open->whereNull('expires_at')->orWhere('expires_at', '>', now()))
            ->orderBy('id')
            ->get()->toBase();
    }

    /**
     * What has been asked for about a decision on record and not been done yet: to enter what an
     * authority did, to take one of those back, or to take the decision itself back.
     *
     * Its words are under the same mask as the decision's own.
     *
     * @return list<array<string, mixed>>
     */
    public function requests(LegalGovernanceAct $act): array
    {
        $masked = $this->isMasked($act);
        $proofs = $act->registrations->keyBy('id');
        $line = static fn (string $does, Approval $asked, array $more): array => [
            'does' => $does, 'approval_id' => (int) $asked->id, 'status' => $asked->status, 'registration_id' => null, 'reason' => null, 'says' => null, ...$more,
        ];

        return [
            ...self::open(ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST, 'legal_governance_act', [(int) $act->id])
                ->map(static fn (Approval $asked): array => $line('attest', $asked, [
                    'says' => $masked ? null : array_intersect_key((array) $asked->payload, array_flip(self::SAID_BY_A_PROOF)),
                ])),
            ...self::open(ApprovalOperation::GOVERNANCE_ACT_WITHDRAW, 'legal_governance_act', [(int) $act->id])
                ->map(static fn (Approval $asked): array => $line('withdraw', $asked, [
                    'reason' => $masked ? null : $act->withdrawal_asked_because,
                ])),
            ...self::open(ApprovalOperation::GOVERNANCE_REGISTRATION_WITHDRAW, 'legal_governance_act_registration', $proofs->keys()->all())
                ->map(static fn (Approval $asked): array => $line('withdraw_proof', $asked, [
                    'registration_id' => (int) $asked->subject_id,
                    'reason' => $masked ? null : $proofs->get($asked->subject_id)?->withdrawal_asked_because,
                ])),
        ];
    }

    /**
     * @param  Collection<int, LegalGovernanceAct>  $acts
     * @return Collection<int, LegalDocument>
     */
    private function papersOf(Collection $acts): Collection
    {
        $ids = $acts->reject($this->isMasked(...))->flatMap(self::documentIds(...))->unique();

        return $ids->isEmpty() ? collect() : LegalDocument::query()
            ->whereIn('legal_entity_id', $acts->pluck('legal_entity_id')->unique()->all())
            ->whereKey($ids->all())
            ->with(LegalDocument::FILED_UNDER)
            ->get()->toBase()
            ->keyBy('id');
    }

    /** @return list<int> */
    private static function documentIds(LegalGovernanceAct $act): array
    {
        $ids = is_array($act->particulars) ? ($act->particulars['document_ids'] ?? []) : [];

        return is_array($ids) ? array_values(array_map(intval(...), $ids)) : [];
    }
}
