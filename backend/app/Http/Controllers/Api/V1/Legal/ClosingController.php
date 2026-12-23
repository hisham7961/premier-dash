<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Attachments\AcceptedTypes;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Closing\AdviceAwaited;
use App\Domain\Legal\Closing\ChecklistRegistry;
use App\Domain\Legal\Closing\ClosingApproval;
use App\Domain\Legal\Closing\ClosingDeadlines;
use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingOffers;
use App\Domain\Legal\Closing\ClosingProblems;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingReopening;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\ClosingVersions;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Closing\FilingDraft;
use App\Domain\Legal\Closing\InformationAsked;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Filings\SubmissionGate;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Support\ArtifactClass;
use App\Domain\Support\PeriodName;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\ClosingBlocker;
use App\Models\ClosingPeriod;
use App\Models\ClosingVersion;
use App\Models\LegalAdviceRequest;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §12's closing workspace and §13's filing draft on the wire.
 *
 * Every write goes through {@see ClosingWorkspace}, which holds the grant checks, the lifecycle and
 * the approval ordering. This controller validates shapes and turns a list of problem keys into a
 * 422; it decides nothing.
 *
 * ## The scope is the global one
 *
 * A period is bound through `CompanyScope`, so a period belonging to a company this reader does not
 * reach was never in the query and `show` answers 404 — the same shape the entity directory and the
 * obligations use. No action drops the scope, which is why this controller is absent from
 * `HttpCompanyScopeTest`'s allowlist: the only safe way to stay off that list is to never need to be
 * on it.
 *
 * ## Reading costs `legal.view`, writing costs the item's own permission
 *
 * The route group already applies `legal.view`. Completing a checklist item costs what the figure
 * behind it costs on every other screen — the bank item costs `finance.view_bank_balances`, the tax
 * item `finance.view_tax` — and that is checked in the workspace against
 * {@see ChecklistRegistry::mayComplete()}, not here, so a new route cannot forget it. §2's rule
 * against a parallel system applied to a checklist: a close must not be a cheaper address for a
 * disclosure gated elsewhere.
 *
 * ## The filing draft writes no file
 *
 * It answers the draft as JSON, with `may_be_exported` and, where false, every figure that is
 * unavailable and why. The file is made from a filing in the register, which knows who it is for:
 * see `FilingDocumentController`.
 */
class ClosingController extends Controller
{
    /** How many periods the list holds. `meta.total` says when there are more. */
    private const LISTED = 100;

    public function __construct(
        private readonly ClosingWorkspace $workspace,
        private readonly ClosingReadiness $readiness,
        private readonly CompanyContext $companies,
        private readonly TaxPosition $tax = new TaxPosition,
        private readonly FilingDraft $drafts = new FilingDraft,
    ) {}

    /**
     * What a close asks for, per scope. A catalogue of declared steps, not of anybody's data, so it
     * costs nothing beyond `legal.view`.
     */
    public function catalogue(): JsonResponse
    {
        $scopes = [];

        foreach (ClosingScope::ALL as $scope) {
            [$label, $labelAr] = ClosingScope::describe($scope) ?? [$scope, $scope];

            $scopes[] = [
                'scope' => $scope,
                'label' => $label,
                'label_ar' => $labelAr,
                'needs_fiscal_anchor' => ClosingScope::needsAnAnchor($scope),
                'items' => array_values(array_map(
                    static fn ($item): array => $item->toArray(),
                    ChecklistRegistry::forScope($scope),
                )),
            ];
        }

        return response()->json([
            'data' => ['scopes' => $scopes],
            'meta' => [
                'lifecycle' => ClosingLifecycle::ALL,
                'readiness_states' => ClosingReadiness::STATES,
                'artifact_classes' => ArtifactClass::ALL,
                'disclaimer' => ClosingReadiness::disclaimer(),
                'closing_is_not_a_filing' => __('legal.closing_is_not_a_filing'),
                // What a document of a close may be, for the client's own file dialogue.
                'accepted_extensions' => AcceptedTypes::extensions(asRecord: true),
            ],
        ]);
    }

    /** The periods within this reader's company selection, newest span first. */
    public function index(Request $request): JsonResponse
    {
        $reader = $this->user($request);
        // What is not finished comes first, so that no number of signed periods can push it off the list.
        $periods = ClosingPeriod::query()
            ->with(['company', 'legalEntity', 'opener'])
            ->orderByRaw('(status = ?) asc', [ClosingLifecycle::APPROVED])
            ->orderByDesc('period_start')
            ->orderBy('scope')
            ->limit(self::LISTED)
            ->get();

        $deadlines = ClosingDeadlines::nextFor($periods);
        $open = $this->readiness->openWork($periods);
        $versions = $this->versionsOf($periods->modelKeys());
        $waiting = $this->waitingOn($periods->modelKeys());

        return response()->json([
            'data' => [
                'periods' => $periods->map(fn (ClosingPeriod $p): array => [
                    ...$this->summarise($p),
                    'next_filing' => $deadlines[(int) $p->id] ?? null,
                    'open_work' => $p->status === ClosingLifecycle::APPROVED ? null : $open[(int) $p->id],
                    'waiting' => $waiting[(int) $p->id] ?? null,
                    'version' => $versions[(int) $p->id]['number'] ?? 1,
                    'approved' => $versions[(int) $p->id]['approved'] ?? null,
                ])->all(),
            ],
            'meta' => [
                'total' => ClosingPeriod::query()->count(),
                // The companies this reader may open a period of. A permission may be for one of several.
                'may_open_for' => array_values(array_intersect($this->companies->grantedIds(), CompanyAuthority::companyIdsHolding($reader, Permissions::LEGAL_PREPARE_CLOSING))),
                // And of the companies that are not on Odoo, whose own books are closed here.
                'may_open_own_books_of' => $this->ownBooksOf($reader),
                'disclaimer' => ClosingReadiness::disclaimer(),
            ],
        ]);
    }

    /**
     * Open the close of the period containing a date.
     *
     * The date is required and is not defaulted to today. A close is *of* a period, and a route that
     * guessed which one would open the wrong three months for anybody working on last quarter — the
     * tax position refuses to default its period for the same reason.
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'company_id' => ['required_without:legal_entity_id', 'prohibits:legal_entity_id', 'integer'],
            'legal_entity_id' => ['required_without:company_id', 'integer'],
            'scope' => ['required', 'string', 'in:'.implode(',', ClosingScope::ALL)],
            'as_of' => ['required', 'date'],
        ]);

        $book = isset($data['company_id']) ? Book::ofCompany((int) $data['company_id']) : Book::ofEntity((int) $data['legal_entity_id']);

        if (! $book->isHeld()) {
            // The same answer as for books that are not there. Distinguishing "no such company"
            // from "not yours" is itself a disclosure.
            return $this->refused(['unknown:company']);
        }

        [$period, $problems] = $this->workspace->open(
            $book,
            (string) $data['scope'],
            CarbonImmutable::parse((string) $data['as_of']),
            $this->user($request),
        );

        if ($period === null) {
            return $this->refused($problems, $problems === ['not_a_preparer'] ? 403 : 422);
        }

        return response()->json(['data' => $this->summarise($period)], 201);
    }

    /** One period's whole workspace, what is waiting on it, and what this reader may do. */
    public function show(Request $request, ClosingPeriod $period, ClosingOffers $offers): JsonResponse
    {
        $reader = $this->user($request);
        $readiness = $this->readiness->readFor($period, $reader);

        return response()->json([
            'data' => [
                ...$this->summarise($period),
                'next_filing' => ClosingDeadlines::nextFor([$period])[(int) $period->id] ?? null,
                'version' => ClosingVersions::current($period),
                'versions' => ClosingVersions::described($period),
                'readiness' => ['exceptions' => $offers->exceptions($period, $readiness['exceptions'], $reader)] + $readiness,
                ...$offers->for($period, $readiness, $reader),
            ],
            'meta' => [
                'closing_is_not_a_filing' => __('legal.closing_is_not_a_filing'),
            ],
        ]);
    }

    /** Record that a declared checklist item was done. */
    public function completeItem(Request $request, ClosingPeriod $period, string $item): JsonResponse
    {
        $data = $request->validate([
            'evidence_reference' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$row, $problems] = $this->workspace->complete(
            $period,
            $item,
            $this->user($request),
            $data['evidence_reference'] ?? null,
            $data['note'] ?? null,
        );

        if ($row === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->readiness->readFor($period->fresh() ?? $period, $this->user($request))]);
    }

    /** Take a completion back. */
    public function withdrawItem(Request $request, ClosingPeriod $period, string $item): JsonResponse
    {
        [$done, $problems] = $this->workspace->uncomplete($period, $item, $this->user($request));

        if (! $done) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->readiness->readFor($period->fresh() ?? $period, $this->user($request))]);
    }

    /** The colleagues something can be asked of for this period. */
    public function peopleToAsk(ClosingPeriod $period): JsonResponse
    {
        return response()->json(['data' => InformationAsked::people($period)]);
    }

    /** Raise an entry in the register of what the accountant does not have. */
    public function raiseMissingData(Request $request, ClosingPeriod $period): JsonResponse
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:255'],
            'subject_ar' => ['required', 'string', 'max:255'],
            'affects' => ['required', 'string', 'max:4000'],
            'affects_ar' => ['required', 'string', 'max:4000'],
            'asked_of' => ['sometimes', 'nullable', 'integer'],
            'requested_from' => ['sometimes', 'nullable', 'string', 'max:255'],
            'due_on' => ['sometimes', 'nullable', 'date'],
            'blocking' => ['sometimes', 'boolean'],
        ]);

        [$row, $problems] = $this->workspace->raise($period, $data, $this->user($request));

        if ($row === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->readiness->readFor($period->fresh() ?? $period, $this->user($request))], 201);
    }

    /** Record that the data arrived, or that the entry should not have been raised. */
    public function settleMissingData(Request $request, ClosingBlocker $blocker): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.ClosingBlocker::ANSWERED.','.ClosingBlocker::WITHDRAWN],
            'answer' => ['sometimes', 'nullable', 'string', 'max:4000'],
        ]);

        [$row, $problems] = $this->workspace->settle(
            $blocker,
            (string) $data['status'],
            $this->user($request),
            $data['answer'] ?? null,
        );

        if ($row === null) {
            // Whoever was asked answers, and whoever prepares the period. Everybody else has no part in it.
            return $this->refused($problems, $problems === ['not_a_preparer'] ? 403 : 422);
        }

        $period = $row->period;

        return response()->json([
            'data' => $period instanceof ClosingPeriod ? $this->readiness->readFor($period, $this->user($request)) : [],
        ]);
    }

    /**
     * The close waits for what an adviser of these books asked for.
     *
     * It is looked up here because it stands under no period until this is said, and every address is
     * asked before it gets this far whether the later record is the earlier one's.
     */
    public function awaitRequest(Request $request, ClosingPeriod $period, int $adviceRequest): JsonResponse
    {
        $asked = LegalAdviceRequest::query()->findOrFail($adviceRequest);
        // One of an entity these are not the books of has no address here.
        abort_unless(AdviceAwaited::concerns($period, (int) $asked->legal_entity_id), 404);

        return $this->awaited($request, $period, $this->workspace->awaitRequest($period, $asked, $this->user($request)));
    }

    /** It does not wait for it after all. */
    public function awaitNoLonger(Request $request, ClosingPeriod $period, LegalAdviceRequest $adviceRequest): JsonResponse
    {
        abort_unless((int) $adviceRequest->closing_period_id === (int) $period->id, 404);

        return $this->awaited($request, $period, $this->workspace->awaitNoLonger($period, $adviceRequest, $this->user($request)));
    }

    /** @param  list<string>  $problems */
    private function awaited(Request $request, ClosingPeriod $period, array $problems): JsonResponse
    {
        return $problems !== []
            ? $this->refused($problems)
            : response()->json(['data' => $this->readiness->readFor($period->fresh() ?? $period, $this->user($request))]);
    }

    /**
     * Raise the accountant-review stage, or the final approval stage.
     *
     * Two routes into one method because the only difference is which stage, and the ordering rule
     * — an approval may not be raised before a review is standing against this exact state — lives
     * in the workspace where a new stage would find it.
     */
    public function requestReview(Request $request, ClosingPeriod $period): JsonResponse
    {
        return $this->stage($request, $period, ClosingApproval::REVIEW);
    }

    public function requestApproval(Request $request, ClosingPeriod $period): JsonResponse
    {
        return $this->stage($request, $period, ClosingApproval::APPROVE);
    }

    /**
     * Ask for an approved period to be opened again — R12.13.
     *
     * Nothing happens to the period until two approvers have agreed. The approvals that rested on it
     * are then kept and marked, never deleted, and the version they signed stays readable.
     */
    public function reopen(Request $request, ClosingPeriod $period, ClosingReopening $reopening): JsonResponse
    {
        $data = $request->validate([
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        return $this->raised($reopening->ask($period, $this->user($request), (string) $data['reason']));
    }

    /** Move the lifecycle by hand, within the declared transitions. */
    public function moveState(Request $request, ClosingPeriod $period): JsonResponse
    {
        $data = $request->validate([
            'status' => ['required', 'string', 'in:'.implode(',', ClosingLifecycle::ALL)],
        ]);

        [$row, $problems] = $this->workspace->moveTo($period, (string) $data['status'], $this->user($request));

        if ($row === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => $this->summarise($row)]);
    }

    /**
     * §13's filing draft for one legal entity and period — the tax position shaped like a submission.
     *
     * Answers 200 with `may_be_exported: false` and every unavailable figure named when the draft is
     * refused, rather than 422: a refusal is the honest *answer* to the question, not a malformed
     * request, and the client's job is to show the owner which figures are missing and why.
     *
     * The period is required and is not defaulted. `closing_period_id` optionally binds the draft to
     * a close, which puts that period's label and state fingerprint on the artefact so a reader
     * months later can tell which close the statement was taken from.
     */
    public function filingDraft(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
            'closing_period_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $user = $this->user($request);

        $period = null;
        $readiness = null;

        if (($data['closing_period_id'] ?? null) !== null) {
            $period = ClosingPeriod::query()->whereKey((int) $data['closing_period_id'])->first();

            // A close is of one company's books and a filing is of one legal entity. Naming a close
            // of books this entity does not keep would put another company's state on its statement.
            if (! $period instanceof ClosingPeriod || ! ($period->book()->isOwn()
                ? (int) $period->legal_entity_id === (int) $entity->id
                : in_array((int) $period->company_id, EntityBooks::verifiedCompanies($entity), true))) {
                return $this->refused(['unknown:closing_period']);
            }

            /*
             * The close's live state, carried onto the artefact. The fingerprint is what makes the
             * draft checkable — a reader months later can take that hash back to the close and see
             * whether the figures have moved since — and the readiness state is what says whether
             * anything was outstanding when the statement was drawn.
             */
            $readiness = $this->readiness->for($period);
        }

        $position = $this->tax->for(
            $entity,
            CarbonImmutable::parse((string) $data['from'])->toDateString(),
            CarbonImmutable::parse((string) $data['to'])->toDateString(),
            // One answer to "which halves may this reader see", shared with the tax-position
            // endpoint. Two spellings of it would be two screens disagreeing about one reader.
            TaxDisclosure::visibleTo($user),
        );

        $draft = $this->drafts->from($position, $period, null, $readiness, ownBooks: EntityBooks::verifiedCompanies($entity) === []);

        return response()->json([
            'data' => $draft,
            'meta' => [
                // Said on the wire as well as on the file, because a client that only ever reads
                // JSON would otherwise never see it.
                'closing_is_not_a_filing' => __('legal.closing_is_not_a_filing'),
                'refusal_note' => __('legal.closing_export_refused'),
                'external_submission_enabled' => SubmissionGate::isOpen(),
            ],
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summarise(ClosingPeriod $period): array
    {
        [$scopeLabel, $scopeLabelAr] = ClosingScope::describe((string) $period->scope) ?? ['', ''];
        [$stateLabel, $stateLabelAr] = ClosingLifecycle::describe((string) $period->status) ?? ['', ''];

        return [
            'id' => (int) $period->id,
            'company_id' => $period->company_id === null ? null : (int) $period->company_id,
            // Said where the books are a company's own and not on Odoo. It is one of the two and never both.
            'legal_entity_id' => $period->legal_entity_id === null ? null : (int) $period->legal_entity_id,
            'company' => $period->books(),
            'company_ar' => $period->books('ar'),
            'scope' => (string) $period->scope,
            'scope_label' => $scopeLabel,
            'scope_label_ar' => $scopeLabelAr,
            'label' => (string) $period->label,
            'name' => PeriodName::of($period, 'en'),
            'name_ar' => PeriodName::of($period, 'ar'),
            'period_start' => $period->period_start?->toDateString(),
            'period_end' => $period->period_end?->toDateString(),
            'fiscal_year_start_month' => $period->fiscal_year_start_month,
            'fiscal_year_start_day' => $period->fiscal_year_start_day,
            'status' => (string) $period->status,
            'status_label' => $stateLabel,
            'status_label_ar' => $stateLabelAr,
            'may_move_to' => ClosingLifecycle::TRANSITIONS[(string) $period->status] ?? [],
            'opened_by' => $period->opener?->name,
            'opened_at' => $period->opened_at?->toIso8601String(),
            'reopened_at' => $period->reopened_at?->toIso8601String(),
            'reopen_reason' => $period->reopen_reason,
            'source_fingerprint' => $period->source_fingerprint,
        ];
    }

    /**
     * The companies that are not on Odoo whose own books this reader may close, by name.
     *
     * @return list<array{id: int, name: string, name_ar: string}>
     */
    private function ownBooksOf(User $reader): array
    {
        return LegalEntity::query()->registered()->withoutAnOdooCompany()
            ->orderBy('name')->orderBy('id')->get()
            ->filter(static fn (LegalEntity $entity): bool => CompanyAuthority::holdsAt($reader, Permissions::LEGAL_PREPARE_CLOSING, Book::ofEntity($entity)))
            ->map(static fn (LegalEntity $entity): array => ['id' => (int) $entity->id, 'name' => $entity->displayName(), 'name_ar' => $entity->displayName('ar')])
            ->values()->all();
    }

    /**
     * Which version each of these is, and who signed the one that stands.
     *
     * @param  list<int>  $periodIds
     * @return array<int, array{number: int, approved: array{by: string|null, with: string|null, at: string|null}|null}>
     */
    private function versionsOf(array $periodIds): array
    {
        return ClosingVersion::query()
            ->whereIn('closing_period_id', $periodIds)
            ->with(['approval.decider', 'secondApproval.decider'])
            ->orderBy('number')
            ->get()
            // The last of each period is the one that counts.
            ->mapWithKeys(static fn (ClosingVersion $row): array => [(int) $row->closing_period_id => [
                'number' => $row->isInForce() ? $row->number : $row->number + 1,
                'approved' => $row->isInForce() ? [
                    'by' => $row->approval?->decider?->name,
                    'with' => $row->secondApproval?->decider?->name,
                    'at' => $row->approved_at->toIso8601String(),
                ] : null,
            ]])
            ->all();
    }

    /**
     * What waits for somebody's answer in each of these.
     *
     * @param  list<int>  $periodIds
     * @return array<int, array{stage: string, requested_by: string|null, requested_at: string|null}>
     */
    private function waitingOn(array $periodIds): array
    {
        return Approval::query()
            ->where('subject_type', '=', ClosingPeriod::class)
            ->whereIn('subject_id', $periodIds)
            ->pending()
            ->with('requester')
            ->orderBy('id')
            ->get()
            ->mapWithKeys(static fn (Approval $waiting): array => [(int) $waiting->subject_id => [
                'stage' => ClosingOffers::stageOf($waiting),
                'requested_by' => $waiting->requester?->name,
                'requested_at' => $waiting->requested_at?->toIso8601String(),
            ]])
            ->all();
    }

    private function stage(Request $request, ClosingPeriod $period, string $operation): JsonResponse
    {
        return $this->raised($this->workspace->requestStage($period, $operation, $this->user($request)));
    }

    /**
     * What was asked for, which somebody else now has to answer.
     *
     * @param  array{0: Approval|null, 1: list<string>}  $asked
     */
    private function raised(array $asked): JsonResponse
    {
        [$approval, $problems] = $asked;

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => [
                'approval_id' => (int) $approval->id,
                'operation' => (string) $approval->operation,
                'status' => (string) $approval->status,
                'payload_digest' => (string) $approval->payload_digest,
                // What the decider has to hold. Published so a screen can say who to ask rather
                // than only that the reader cannot decide it themselves.
                'decided_by_permission' => ApprovalOperation::permissionFor((string) $approval->operation),
            ],
        ], 201);
    }

    /**
     * @param  list<string>  $problems
     */
    private function refused(array $problems, int $status = 422): JsonResponse
    {
        return response()->json([
            'error' => $status === 403 ? 'forbidden' : 'unprocessable', 'problems' => $problems, 'details' => ClosingProblems::explain($problems),
        ], $status);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
