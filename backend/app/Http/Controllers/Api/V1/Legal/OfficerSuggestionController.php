<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Officer\OfficerProposals;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Work\TaskTrail;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\OfficerView;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\LegalOfficerProposal;
use App\Models\LegalRiskEvidence;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What the legal officer suggests about the gaps it found, and what a person decides about each. */
final class OfficerSuggestionController extends Controller
{
    private const SORTS = ['found_at' => 'created_at'];

    public function __construct(
        private readonly OfficerProposals $proposals,
        private readonly OfficerView $view,
    ) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $request->validate(ListQuery::rules(self::SORTS) + [
            'state' => ['sometimes', Rule::in(LegalOfficerProposal::STATES)],
            'kind' => ['sometimes', Rule::in(LegalOfficerProposal::KINDS)],
        ]);

        $page = ListQuery::apply(
            LegalOfficerProposal::query()
                ->where('legal_entity_id', $entity->id)
                ->when($request->filled('state'), static fn ($query) => $query->where('state', (string) $request->string('state')))
                ->when($request->filled('kind'), static fn ($query) => $query->where('kind', (string) $request->string('kind')))
                ->with(OfficerView::PROPOSAL_WITH),
            $request,
            self::SORTS,
            'found_at',
        );

        return response()->json([
            'data' => array_map(fn (LegalOfficerProposal $row): array => $this->view->proposal($row, $request->user()), $page->items()),
            'meta' => ListQuery::meta($page, $request, self::SORTS, 'found_at') + [
                'severities' => RiskVocabulary::SEVERITIES,
                'likelihoods' => RiskVocabulary::LIKELIHOODS,
                'evidence_kinds' => LegalRiskEvidence::KINDS,
            ],
        ]);
    }

    /** Take it up: what is to be done becomes a task, and a risk goes on the register as this person rates it. */
    public function accept(Request $request, LegalOfficerProposal $suggestion, TaskTrail $trail): JsonResponse
    {
        $asked = $request->validate([
            'severity' => ['sometimes', 'nullable', 'string', 'max:16'],
            'likelihood' => ['sometimes', 'nullable', 'string', 'max:16'],
            'assigned_to' => ['sometimes', 'nullable', 'integer'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            // The rest is of a risk: how sure somebody is, the day the law gives, what is to be done and
            // which papers are needed before it is closed.
            'confidence' => ['sometimes', 'nullable', 'numeric', 'between:0,1'],
            'statutory_deadline' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'remediation_plan' => ['sometimes', 'nullable', 'string'],
            'required_closure_documents' => ['sometimes', 'array'],
            'required_closure_documents.*' => ['string', Rule::in(LegalRiskEvidence::KINDS)],
        ]);

        $holder = ($asked['assigned_to'] ?? null) === null ? null : User::query()->find((int) $asked['assigned_to']);

        if (($asked['assigned_to'] ?? null) !== null && $holder === null) {
            return Refusal::because(['the_person_has_no_active_account'], 'officer');
        }

        [$row, $problems] = $this->proposals->accept($suggestion, ['assigned_to' => $holder] + $asked, $request->user());

        if ($row === null) {
            return $this->refused($problems);
        }

        $row->load(OfficerView::PROPOSAL_WITH);

        if ($row->task !== null) {
            $trail->opened($row->task()->firstOrFail(), $request->user(), ['officer_proposal_id' => (int) $row->id]);
        }

        return response()->json(['data' => $this->view->proposal($row, $request->user())]);
    }

    public function decline(Request $request, LegalOfficerProposal $suggestion): JsonResponse
    {
        $asked = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']]);

        [$row, $problems] = $this->proposals->decline($suggestion, $asked['note'] ?? null, $request->user());

        return $row === null
            ? $this->refused($problems)
            : response()->json(['data' => $this->view->proposal($row->load(OfficerView::PROPOSAL_WITH), $request->user())]);
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return Refusal::because($problems, 'officer', match (true) {
            in_array('needs_somebody_else', $problems, true) => 403,
            in_array('suggestion_is_settled', $problems, true) => 409,
            default => 422,
        });
    }
}
