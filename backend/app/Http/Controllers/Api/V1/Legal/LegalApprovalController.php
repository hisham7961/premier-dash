<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\MissingPermission;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Capabilities\PagesOfParts;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\Closing\ClosingExceptions;
use App\Domain\Legal\Closing\ClosingProblems;
use App\Domain\Legal\Documents\DocumentDisclosure;
use App\Domain\Legal\Filings\FilingWords;
use App\Domain\Legal\Risk\RiskProblems;
use App\Domain\Legal\Tax\TaxSettlementWords;
use App\Domain\Legal\Work\Inbox;
use App\Domain\Legal\Work\RequestedRecords;
use App\Domain\Legal\Work\RequestsOutOfReach;
use App\Domain\Strategy\Approval\WhatIsApproved;
use App\Http\Controllers\Controller;
use App\Http\Support\BothDigests;
use App\Http\Support\Consolidation\DecisionWords;
use App\Http\Support\GateWords;
use App\Http\Support\Refusal;
use App\Http\Support\Requests\RequestInWords;
use App\Http\Support\RequestsInAList;
use App\Http\Support\RoomView;
use App\Http\Support\WhoAsked;
use App\Http\Support\WordsOfTheCenters;
use App\Models\Approval;
use App\Models\ApprovalEvent;
use App\Models\LegalDataRoom;
use App\Models\LegalDocument;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Deciding an approval — V4 §4's "an authorized human approval", and the half of §29's approval
 * primitive that was never reachable.
 *
 * ## This repairs a defect, it does not add a feature
 *
 * {@see ApprovalGate} has been complete since M1: it can raise a request, approve it, reject it,
 * withdraw it, supersede it and spend it, with the digest check, the expiry, the single use and
 * the second person all enforced inside it. **Nothing ever called `approve()` or `reject()`, and
 * no route reached them.** Three routes already consume an approval — `legal.sources.versions.accept`,
 * `legal.packs.versions.publish` and `legal.rules.versions.activate` — and `consume()` refuses
 * with `not_approved` unless the row is approved, so on a real installation a curator could raise
 * a request, watch it sit `pending` for ever, and never put a single rule in force. Every engine
 * built on top of the rule registry — obligations, deadlines, the tax position, the rate decision,
 * the registration thresholds — reads only *active* rule versions, so all of them would answer
 * "no approved rule" permanently. The tests never caught it because their fixtures call the gate
 * from PHP, which no HTTP caller can do.
 *
 * ## The digest is a parameter, and that is the whole point
 *
 * A decider sends back the digest they were shown. If the payload changed between the screen
 * being drawn and the button being pressed — a figure corrected, a recipient edited — the digests
 * differ and the decision is refused. §4: *"Bind approvals to exact immutable payload hashes;
 * changes invalidate approval."* Reading the digest from the row here would compare the payload
 * with itself and prove nothing, so the client must echo what it rendered, and `show` returns the
 * payload and the digest together for exactly that reason.
 *
 * ## What this route does not do
 *
 * It does not perform the act. Approving a rule version does not activate it: the curator calls
 * `activate` afterwards, which spends the approval through `consume()`. §4 is explicit that
 * approval "is necessary but not sufficient", and keeping them apart is what makes the digest
 * check at spend time mean something.
 */
class LegalApprovalController extends Controller
{
    /**
     * Where a request names papers of the register by their numbers: the list they stand in, and the place
     * of the number in a line of it.
     *
     * @var array<string, array{0: string|null, 1: string|int}>
     */
    private const PAPERS = [
        ApprovalOperation::PRODUCT_CLAIM_DECIDE => [null, 'legal_document_id'],
        ApprovalOperation::CORRESPONDENCE_SEND => ['attachments', 'document_id'],
        ApprovalOperation::WORKFLOW_STEP_APPROVE => ['documents', 0],
        ApprovalOperation::CONTRACT_SIGN => [null, 'document_id'],
        ApprovalOperation::DOCUMENT_SHARE_EXTERNAL => [null, 'document_id'],
        ApprovalOperation::GOVERNANCE_REGISTRATION_ATTEST => [null, 'evidence_document_id'],
        ApprovalOperation::TAX_LIABILITY_RESOLVE => [null, 'document_id'],
        ApprovalOperation::RISK_FINE_LOWER => [null, 'document_id'],
        ApprovalOperation::TAX_REGISTRATION_CHANGE => [null, 'evidence_document_id'],
    ];

    /** Where the words are for why a change of how tax is set up cannot be agreed to: with the page it was asked on. */
    private const ASKED_ELSEWHERE = [
        ApprovalOperation::TAX_SETTINGS_CHANGE => 'company_tax',
        ApprovalOperation::EXPENSE_KIND_APPROVE => 'account_kinds',
        ApprovalOperation::TAX_REGISTRATION_CHANGE => 'legal_entities',
        ApprovalOperation::TAX_REGISTER_SWITCH => 'legal_modules',
        ApprovalOperation::OWN_BOOKS_RECORD => 'legal_books',
        ApprovalOperation::OWN_BOOKS_COMPLETE => 'legal_books',
        ApprovalOperation::WORKFORCE_VERSION_APPROVE => 'workforce_staff',
        ApprovalOperation::WORKFORCE_GRANT_GIVE => 'workforce_gov',
        ApprovalOperation::WORKFORCE_WORK_APPROVE => 'workforce_gov',
        ApprovalOperation::WORKFORCE_LESSON_ADOPT => 'workforce_academy',
        ApprovalOperation::WORKFORCE_PLAN_START => 'workforce_chief',
        ApprovalOperation::WORKFORCE_DELIVERABLE_ACCEPT => 'workforce_chief',
        ApprovalOperation::ENTERPRISE_AUTHORITY_APPROVE => 'enterprise_trust',
        ApprovalOperation::ENTERPRISE_CONNECTOR_APPROVE => 'enterprise_builder',
        ApprovalOperation::ENTERPRISE_PLAN_APPROVE => 'enterprise_keep',
        ApprovalOperation::ENTERPRISE_PROCEDURE_APPROVE => 'enterprise_keep',
        ApprovalOperation::ENTERPRISE_ASKING_BUDGET => 'enterprise_life',
        ApprovalOperation::ENTERPRISE_PROCESS_AGREE => 'enterprise_ops',
        ApprovalOperation::ENTERPRISE_IMPROVEMENT_APPROVE => 'enterprise_assure',
        ApprovalOperation::ENTERPRISE_LEAK_ACCEPT => 'enterprise_assure',
        ApprovalOperation::ENTERPRISE_PROJECT_PLAN_APPROVE => 'enterprise_tech',
        ApprovalOperation::ENTERPRISE_COST_RULE_CHANGE => 'enterprise_tech',
        ApprovalOperation::ENTERPRISE_BUDGET_APPROVE => 'enterprise_plan',
        ApprovalOperation::ENTERPRISE_CASE_ACCEPT => 'enterprise_ties',
        ApprovalOperation::ENTERPRISE_TIE_DECIDE => 'enterprise_ties',
        ApprovalOperation::ENTERPRISE_TOLERANCE_CHANGE => 'enterprise_ties',
        ApprovalOperation::ENTERPRISE_PRICE_RULE_CHANGE => 'enterprise_commerce',
        ApprovalOperation::ENTERPRISE_SUPPLY_RULE_CHANGE => 'enterprise_supply',
        ApprovalOperation::ENTERPRISE_TERM_VERIFY => 'enterprise_terms',
    ];

    /** The requests that say who something goes to, who is paid or whom somebody deals with. A note beside one does too. */
    private const NAMES_THE_OTHER_SIDE = [
        ApprovalOperation::CORRESPONDENCE_SEND, ApprovalOperation::DOCUMENT_SHARE_EXTERNAL, ApprovalOperation::PAYMENT_AUTHORISE,
        ApprovalOperation::CONTRACT_SIGN, ApprovalOperation::PROCEDURE_PERFORM, ApprovalOperation::CONTRACT_TEXT_APPROVE,
    ];

    /** How many requests are read at once. More than this and a count is said to be at least that. */
    private const MOST = 200;

    /** Requests in hand about what a company keeps that this reader does not reach. @var list<int> */
    private array $withheld = [];

    /** @var array<int, ?string> by request, where what it is about can be read */
    private array $records = [];

    public function __construct(
        private readonly ApprovalGate $gate,
        private readonly RequestsOutOfReach $elsewhere,
        private readonly PagesOfParts $pages,
        private readonly RequestInWords $words,
    ) {}

    /**
     * What is waiting, and what has been decided.
     *
     * Scoped by `ApprovalScope` on the model, which is a three-branch scope rather than one
     * predicate: a global approval is visible to anyone who may open the centre, a company-scoped
     * one only inside the reader's company selection, and an entity-scoped one only inside their
     * legal-entity scope. So the list answers the scope the reader is standing in, and a reader
     * who wants every company's queue changes the company selector — which is what §3's "cancel
     * or segregate stale requests after scope switches" means when applied to a list.
     */
    public function index(Request $request, Inbox $inbox, RequestsInAList $list, WordsOfTheCenters $centers): JsonResponse
    {
        $filters = $request->validate([
            'status' => ['sometimes', Rule::in(Approval::STATUSES)],
            'operation' => ['sometimes', Rule::in(ApprovalOperation::keys())],
        ]);

        $rows = Approval::query()
            ->when(isset($filters['status']), fn ($q) => $q->where('status', $filters['status']))
            ->when(isset($filters['operation']), fn ($q) => $q->where('operation', $filters['operation']))
            ->with(['requester:id,name', 'decider:id,name', 'takenBack.actor:id,name'])
            // Pending first whatever else is asked for: this list exists because things were
            // waiting and nobody could see them. Then newest request first.
            ->orderByRaw("case when status = 'pending' then 0 else 1 end")
            ->orderByDesc('requested_at')
            ->limit(self::MOST + 1)
            ->get();
        $more = $rows->count() > self::MOST;
        $rows = $rows->take(self::MOST);

        $user = $request->user();
        $this->withheld = $this->elsewhere->among($rows);
        $about = RequestedRecords::recordsOf($rows);
        $this->records = RequestedRecords::pagesOf($rows, $about);
        $said = $list->of($rows, $about, $user, fn (Approval $row): bool => $this->mayReadWhatIsAsked($row, $user));

        return response()->json([
            'data' => $rows->map(fn (Approval $row): array => $this->present($row, $user) + ($said[(int) $row->id] ?? []))->values()->all(),
            'meta' => [
                'statuses' => Approval::STATUSES,
                'operations' => array_map(
                    static fn (string $key): array => ['key' => $key] + (ApprovalOperation::describe($key) ?? []),
                    // One that is answered on a page of its own never stands in this list.
                    array_values(array_diff($user === null ? [] : $centers->in(ApprovalOperation::keys(), $user), ApprovalOperation::ON_THEIR_OWN_PAGE)),
                ),
                'pending' => $rows->where('status', Approval::PENDING)->count(),
                // There are more than one answer holds, so a client can say that this is not all of them.
                'more' => $more,
                // What the menu shows from now on, so that it need not ask.
                'waiting' => $user === null ? 0 : $inbox->waiting($user),
                // What this reader may decide at all, so a client can tell "nothing is waiting"
                // from "things are waiting and none of them are yours".
                'may_decide' => array_values(array_filter(
                    $user === null ? [] : $centers->in(ApprovalOperation::keys(), $user),
                    fn (string $key): bool => $user !== null && $this->gate->mayDecide($user, $key),
                )),
                'note' => __('legal.approval_is_necessary_but_not_sufficient'),
            ],
        ]);
    }

    /**
     * One request, with the payload a decider is deciding on and the digest of it.
     *
     * ## Who may read the payload, and why it is not everyone who may read the queue
     *
     * The payload goes **in full** to somebody who is entitled to act on it. A decision recorded
     * against something the decider could not read is the thing §4's digest exists to prevent, and
     * showing a hash without the text it hashes would be exactly that. So the decider sees it, and
     * so does the requester — they asked for it, and a second-person rule that stops them deciding
     * their own request does not stop them seeing what they wrote.
     *
     * Everybody else who may open the centre sees the request **without** it. M5a put reading the
     * queue behind `legal.view` on the principle that *seeing that something needs a decision is
     * not deciding it* — and reading what the decision is **about** is not the same thing as either.
     * Eleven operations exist and three have a caller; the eight waiting include authorising a
     * payment, sharing a document outside the organisation and sending correspondence, and their
     * payloads will name a payee, an instrument and a recipient. §5's protected kinds are masked
     * behind `legal.view_sensitive_parties` everywhere else they appear, and a payload served
     * through here would be a side door around that mask rather than a view of it.
     *
     * Nothing leaks today: the three live operations carry rule, pack and source identifiers,
     * labels, digests, dates and citations — public legal knowledge, readable through the registry
     * already. This is closed while it is still latent, which is the only time it is cheap.
     */
    public function show(Request $request, Approval $approval): JsonResponse
    {
        $user = $request->user();

        $this->withheld = $this->elsewhere->among([$approval]);
        $this->records = RequestedRecords::pagesOf([$approval]);
        $lost = $this->withheld !== [];
        $mayRead = $this->mayReadWhatIsAsked($approval, $user);
        $words = $this->mayReadWordsOf($approval, $user);
        $asked = $mayRead ? self::asked($approval, $user) : null;

        return response()->json([
            'data' => $this->present($approval, $user) + [
                // Said here and not in the list: what has rested on it since may have to be read.
                'may_take_back' => $user !== null && ! $lost && $this->gate->letsTakeBack($user, $approval),
                // The same request twice: in words for whoever decides, and as it was signed.
                'summary' => $asked === null ? null : $this->words->of($approval, $asked, $user),
                'payload' => $asked,
                // Named rather than absent, for the reason a withheld figure is named everywhere
                // else in this product: a payload that simply vanished would read as a request
                // about nothing.
                'payload_withheld_because' => match (true) {
                    $lost => 'it_is_about_a_company_you_do_not_reach',
                    $mayRead => null,
                    default => 'the_operation_is_decided_by_somebody_else',
                },
                'events' => ApprovalEvent::query()
                    ->where('approval_id', $approval->id)
                    ->with('actor:id,name')
                    ->orderBy('id')
                    ->get()
                    ->map(static fn (ApprovalEvent $event): array => [
                        'action' => $event->action,
                        'from_status' => $event->from_status,
                        'to_status' => $event->to_status,
                        'actor' => $event->actor?->name,
                        'note' => $words && $event->action !== ApprovalEvent::REFUSED ? $event->note : null,
                        // The gate keeps its reasons as keys, and a reader is told them in words.
                        'because' => $words && $event->action === ApprovalEvent::REFUSED
                            ? self::inWords($approval, array_values(array_filter(explode(' ', (string) $event->note))))
                            : [],
                        // `occurred_at`: the event table keeps no Eloquent timestamps, because
                        // when a transition happened is a fact about the approval and not a
                        // row's housekeeping.
                        'at' => $event->occurred_at?->toIso8601String(),
                    ])->all(),
            ],
            'meta' => ['note' => __('legal.approval_is_necessary_but_not_sufficient')],
        ]);
    }

    /**
     * What is asked, less the papers this reader is not told of. The digest stays that of the whole request.
     *
     * @return array<array-key, mixed>|null
     */
    private static function asked(Approval $approval, User $reader): ?array
    {
        $payload = $approval->payload;

        // What the ledger checks found is for whoever may see the figures it is about, here as on the close.
        if (is_array($payload) && ClosingApproval::subjectOf($approval) === ClosingApproval::EXCEPTION) {
            return ClosingExceptions::shownTo($reader, $payload);
        }

        if (is_array($payload) && isset($payload['to_know'])) {
            return WhatIsApproved::shownTo($reader, $approval->legal_entity_id === null ? null : (int) $approval->legal_entity_id, $payload);
        }

        [$list, $number] = self::PAPERS[(string) $approval->operation] ?? [null, null];
        // A room of papers goes out as a list, where one paper on its own goes out by its number.
        $list ??= $approval->subject_type === LegalDataRoom::class ? 'documents' : null;

        if (! is_array($payload) || $number === null) {
            return $payload;
        }

        $lines = $list === null ? [$payload] : (array) ($payload[$list] ?? []);
        $named = array_filter(array_column($lines, $number));
        $told = $named === [] ? collect() : LegalDocument::query()->whereKey($named)->with(LegalDocument::FILED_UNDER)->get()->keyBy('id');
        $isTold = static fn (array $line): bool => ($line[$number] ?? null) === null || $told->has((int) $line[$number]);
        $shown = DocumentDisclosure::visibleTo($reader);
        // The title of a contract names the other side, to whoever may be told of that.
        $asNamed = static fn (array $line): array => isset($line['title'], $line[$number]) && ! $shown->showsWordsOf($told[(int) $line[$number]])
            ? array_replace($line, ['title' => DocumentDisclosure::MASK]) : $line;

        return match (true) {
            $list !== null => array_replace($payload, [$list => array_map($asNamed, array_values(array_filter($lines, $isTold)))]),
            $isTold($payload) => $payload,
            default => array_replace($payload, [$number => null]),
        };
    }

    /** Approve a pending request, against the digest the decider was shown. */
    public function approve(Request $request, Approval $approval): JsonResponse
    {
        $data = $request->validate([
            'seen_digest' => ['required', 'string', 'size:64'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'qualification' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]);

        [$row, $problems] = $this->gate->approve(
            (int) $approval->id,
            $request->user(),
            $data['seen_digest'],
            $data['note'] ?? null,
            $data['qualification'] ?? null,
        );

        return $this->answer($approval, $row, $problems, $request);
    }

    /** Refuse a pending request, against the digest the decider was shown. */
    public function reject(Request $request, Approval $approval): JsonResponse
    {
        $data = $request->validate([
            'seen_digest' => ['required', 'string', 'size:64'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$row, $problems] = $this->gate->reject(
            (int) $approval->id,
            $request->user(),
            $data['seen_digest'],
            $data['note'] ?? null,
        );

        return $this->answer($approval, $row, $problems, $request);
    }

    /**
     * Take back a request nobody has decided.
     *
     * No digest: withdrawing makes no claim about what the payload said. The requester may always
     * withdraw their own, and so may anybody who could have decided it — the gate decides which.
     */
    public function withdraw(Request $request, Approval $approval): JsonResponse
    {
        $data = $request->validate([
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        $this->withheld = $this->elsewhere->among([$approval]);

        // Whoever asked may always. For anybody else it takes reaching what it is about, which the gate asks.
        [$row, $problems] = $this->gate->withdraw((int) $approval->id, $request->user(), $data['note'] ?? null);

        return $this->answer($approval, $row, $problems, $request);
    }

    /**
     * Take back a yes that was given, with effect at once.
     *
     * Only of what holds no longer than somebody stands behind it. The yes stays on record as it was
     * given, and beside it who took it back, when and why.
     */
    public function takeBack(Request $request, Approval $approval): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        [$row, $problems] = $this->gate->takeBack((int) $approval->id, $request->user(), $data['reason']);

        return $this->answer($approval, $row, $problems, $request);
    }

    /**
     * Why it was refused, in the words of whatever was being decided.
     *
     * @param  list<string>  $problems
     * @return list<array{code: string, en: string, ar: string}>
     */
    private static function inWords(Approval $asked, array $problems): array
    {
        $operation = (string) $asked->operation;

        return match (true) {
            in_array($operation, ClosingApproval::DECISIONS, true) => ClosingProblems::explain($problems),
            $operation === ApprovalOperation::ADVISER_ENGAGE, in_array($operation, AdviceSubject::SIGNED, true) => Refusal::sentences($problems, 'legal_advisers'),
            $operation === ApprovalOperation::DOCUMENT_SHARE_EXTERNAL => Refusal::sentences($problems, RoomView::WORDS),
            $operation === ApprovalOperation::CONTRACT_TEXT_APPROVE => Refusal::sentences($problems, 'legal_contracts'),
            $operation === ApprovalOperation::TAX_LIABILITY_RESOLVE => TaxSettlementWords::explain($problems),
            $operation === ApprovalOperation::RISK_FINE_LOWER => RiskProblems::explain($problems),
            isset(self::ASKED_ELSEWHERE[$operation]) => Refusal::sentences($problems, self::ASKED_ELSEWHERE[$operation]),
            in_array($operation, ApprovalOperation::FOR_A_GROUP, true) => DecisionWords::of($problems),
            in_array($operation, [ApprovalOperation::PLANNED_CASH_APPROVE, ApprovalOperation::REORDER_APPROVE], true) => GateWords::of($problems, 'planning'),
            default => FilingWords::explain($problems),
        };
    }

    /**
     * The gate's own answer, turned into a status code.
     *
     * What is not this reader's to do is 403 and everything else a refusal, because the two are
     * different questions: one says this reader may not, the other says this request may not be
     * decided in the state it is in. The reasons travel as the gate's own machine keys so a client can act
     * on them and a test can assert on them.
     *
     * @param  Approval  $asked  as it stood before
     * @param  list<string>  $problems
     */
    private function answer(Approval $asked, ?Approval $row, array $problems, Request $request): JsonResponse
    {
        if ($row === null) {
            $refusal = response()->json([
                'message' => __('legal.approval_rejected'),
                'problems' => $problems,
                'details' => self::inWords($asked, $problems),
            ], array_intersect(['not_permitted', 'not_yours_to_take_back'], $problems) !== [] ? 403 : 422);

            return WhoAsked::beside(BothDigests::beside($refusal, $request->input('seen_digest'), (string) $asked->payload_digest), $asked->requester?->name);
        }

        $this->records = RequestedRecords::pagesOf([$row]);

        return response()->json(['data' => $this->present($row, $request->user())]);
    }

    /**
     * One row as a client needs it.
     *
     * `may_decide` is per row and not per reader: an approval needing a second person cannot be
     * decided by the person who raised it, whoever they are, so a client that drew the button
     * from the reader's permission alone would offer an act the gate will refuse.
     *
     * @return array<string, mixed>
     */
    private function present(Approval $row, ?User $user): array
    {
        $second = ApprovalOperation::needsASecondPerson($row->operation);
        $mine = $user !== null && (int) $row->requested_by === (int) $user->id;
        $words = $this->mayReadWordsOf($row, $user);
        $undone = $row->loadMissing('takenBack.actor')->takenBack;

        return [
            'id' => (int) $row->id,
            'operation' => $row->operation,
            'operation_label' => $this->labelOf((string) $row->operation),
            'subject_type' => $row->subject_type,
            'subject_id' => $row->subject_id === null ? null : (int) $row->subject_id,
            'subject_version' => $row->subject_version,
            'record' => $this->recordOf($row),
            'scope_kind' => $row->scope_kind,
            'company_id' => $row->company_id === null ? null : (int) $row->company_id,
            'legal_entity_id' => $row->legal_entity_id === null ? null : (int) $row->legal_entity_id,
            // The office of a group is of no single company, so its request is found by the office.
            'workforce_office_id' => $row->workforce_office_id === null ? null : (int) $row->workforce_office_id,
            'consolidation_group_id' => $row->consolidation_group_id === null ? null : (int) $row->consolidation_group_id,
            'status' => $row->status,
            'payload_digest' => $row->payload_digest,
            'requested_by' => $row->requester?->name,
            'requested_at' => $row->requested_at?->toIso8601String(),
            'request_note' => $words ? $row->request_note : null,
            'decided_by' => $row->decider?->name,
            'decided_at' => $row->decided_at?->toIso8601String(),
            'decision_note' => $words ? $row->decision_note : null,
            'decider_qualification' => $row->decider_qualification,
            // A yes that was given and is no longer stood behind. The status stays what was decided.
            'taken_back' => $undone === null ? null : [
                'by' => $undone->actor?->name,
                'at' => $undone->occurred_at?->toIso8601String(),
                'reason' => $words ? $undone->note : null,
            ],
            'expires_at' => $row->expires_at?->toIso8601String(),
            'consumed_at' => $row->consumed_at?->toIso8601String(),
            'needs_a_second_person' => $second,
            'needs_a_stated_qualification' => ApprovalOperation::needsAQualifiedReviewer($row->operation),
            // Said beside the button that is not there: their permission is not what stops them.
            'you_prepared_it' => $row->status === Approval::PENDING && $user !== null && $this->gate->prepared($user, $row),
            'why_not_yours' => $this->whyNotTheirs($row, $user),
            'may_decide' => $this->mayDecideNow($row, $user),
            'is_mine' => $mine,
            // Whatever it is about. The route asks, so there is no weaker way in.
            'needs_a_recent_password' => true,
        ];
    }

    /** The page of what a request is about, for a reader who can open it. A letter they lost has none. */
    private function recordOf(Approval $row): ?string
    {
        $page = $this->records[(int) $row->id] ?? null;

        return ! in_array((int) $row->id, $this->withheld, true)
            && $this->pages->isOpen($page, $row->legal_entity_id === null ? null : (int) $row->legal_entity_id, $row->company_id === null ? null : (int) $row->company_id)
                ? $page
                : null;
    }

    /**
     * Whether this reader may read what is asked, and not only that it waits.
     *
     * The operation's own authority, not the route's: the same source `may_decide` reads, and deliberately
     * without the second-person rule, which governs deciding and not reading.
     */
    private function mayReadWhatIsAsked(Approval $row, ?User $user): bool
    {
        return $user !== null
            && ! in_array((int) $row->id, $this->withheld, true)
            && ($this->gate->holdsItsPermission($user, $row)
                || $this->gate->mayDecideThis($user, $row)
                || (int) $row->requested_by === (int) $user->id);
    }

    /**
     * Whether what somebody wrote beside a request may be shown to this reader.
     *
     * A note about a letter to an authority names what the letter names, so it goes to whoever may
     * read the letter in the request and to nobody else. The same goes for one about a payment, a paper
     * that is shared or signed, and dealings with somebody. About what a company keeps that they do not
     * reach, no note is shown at all.
     */
    private function mayReadWordsOf(Approval $row, ?User $user): bool
    {
        return ! in_array((int) $row->id, $this->withheld, true)
            && (! in_array($row->operation, self::NAMES_THE_OTHER_SIDE, true)
                || ($user !== null && ((int) $row->requested_by === (int) $user->id || $this->gate->mayDecideThis($user, $row))));
    }

    /** Whether this reader could answer this one now, with everything the gate asks that can be told beforehand. */
    private function mayDecideNow(Approval $row, ?User $user): bool
    {
        return $user !== null
            && ! in_array((int) $row->id, $this->withheld, true)
            && $this->gate->mayAnswer($user, $row);
    }

    /**
     * What keeps this reader from saying yes to this one, in both languages: the permission they lack,
     * by its name, or what stops them although they hold it.
     *
     * @return array{code: string, en: string, ar: string}|null
     */
    private function whyNotTheirs(Approval $row, ?User $user): ?array
    {
        if ($user === null || ! $row->isPending()) {
            return null;
        }

        $lacks = MissingPermission::field($this->gate->permissionMissingFor($user, $row), $user);

        if ($lacks !== null) {
            return ['code' => 'needs_a_permission', ...$lacks];
        }

        $why = $this->gate->mayDecideThis($user, $row) ? $this->gate->whyNotTheirs($user, $row) : null;

        return $why === null ? null : (self::inWords($row, [$why])[0] ?? null);
    }

    /**
     * What an operation is called, in the reader's language.
     *
     * Looked up in the list rather than asked for by its path. An operation's key has dots in it
     * and the translator reads every dot as a level down, so `legal.approval_operation.legal.…`
     * was never found and the queue showed the key itself.
     */
    private function labelOf(string $operation): string
    {
        $labels = __('legal.approval_operation');

        return is_array($labels) && is_string($labels[$operation] ?? null) ? $labels[$operation] : $operation;
    }
}
