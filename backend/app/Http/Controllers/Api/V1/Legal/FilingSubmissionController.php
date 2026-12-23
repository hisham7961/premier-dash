<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Filings\FilingSubmissions;
use App\Domain\Legal\Filings\FilingWords;
use App\Domain\Legal\Filings\SubmissionGate;
use App\Http\Controllers\Concerns\AnswersForFilings;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecentAuthentication;
use App\Http\Support\FilingPresenter;
use App\Models\LegalFiling;
use App\Models\LegalFilingSubmission;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * What was handed to the authority and what it said, written down by whoever did it, and the closed
 * door through which this platform could one day do it itself.
 */
class FilingSubmissionController extends Controller
{
    use AnswersForFilings;

    public function __construct(
        private readonly FilingSubmissions $submissions,
        private readonly SubmissionGate $gate,
        private readonly FilingPresenter $presenter,
    ) {}

    /** Write down that somebody handed an approved document in on the authority's own site or desk. */
    public function store(Request $request, LegalFiling $filing): JsonResponse
    {
        $data = $request->validate([
            // Which of the approved documents it was. The last one where it is not said.
            'document_id' => ['sometimes', 'nullable', 'integer'],
            'submitted_at' => ['required', 'date'],
            'submission_reference' => ['sometimes', 'nullable', 'string', 'max:160'],
            'receipt_document_id' => ['sometimes', 'nullable', 'integer'],
            // Whoever has neither says so.
            'nothing_to_show' => ['sometimes', 'boolean'],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        [$row, $problems] = $this->submissions->record($filing, [...$data, 'nothing_to_show' => $request->boolean('nothing_to_show')], self::reader($request));

        return $row === null ? self::refused($problems) : response()->json(['data' => $this->presented($request, $filing)], 201);
    }

    /** Put the authority's receipt beside a submission that was recorded before it came. */
    public function receipt(Request $request, LegalFilingSubmission $submission): JsonResponse
    {
        $data = $request->validate(['receipt_document_id' => ['required', 'integer']]);
        $problems = $this->submissions->addReceipt($submission, (int) $data['receipt_document_id'], self::reader($request));

        return $problems === [] ? $this->answer($request, $submission) : self::refused($problems);
    }

    /** What the authority said: from its own paper, or as somebody was told, and marked as which. */
    public function outcome(Request $request, LegalFilingSubmission $submission): JsonResponse
    {
        $data = $request->validate([
            'outcome' => ['required', Rule::in(LegalFilingSubmission::OUTCOMES)],
            'outcome_on' => ['required', 'date_format:Y-m-d'],
            'source' => ['required', Rule::in([LegalFilingSubmission::EVIDENCE, LegalFilingSubmission::SAID])],
            'outcome_reason' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'document_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $problems = $this->submissions->recordOutcome($submission, $data, self::reader($request));

        return $problems === [] ? $this->answer($request, $submission) : self::refused($problems);
    }

    /** Whether this platform could hand the filing over itself, and everything that is missing. */
    public function gate(Request $request, LegalFiling $filing): JsonResponse
    {
        $unmet = $this->gate->unmet($filing, self::reader($request));

        return response()->json(['data' => ['may_be_sent' => $unmet === [], 'missing' => FilingWords::say($unmet)]]);
    }

    public function requestSending(Request $request, LegalFiling $filing): JsonResponse
    {
        [$approval, $problems] = $this->gate->requestApproval($filing, self::reader($request));

        return $approval === null ? self::refused($problems) : response()->json(['data' => $this->presented($request, $filing)], 201);
    }

    /**
     * Hand it over. Refused, with every reason, for as long as anything at all is missing, and only
     * then is the password asked for: nobody should type one to be told that sending is off. Having
     * tried is on record either way.
     */
    public function submit(Request $request, LegalFiling $filing): Response
    {
        $unmet = $this->gate->turnAway($filing, self::reader($request));

        return $unmet !== [] ? self::refused($unmet) : app(EnsureRecentAuthentication::class)->handle($request, function () use ($request, $filing): JsonResponse {
            [$row, $problems] = $this->gate->send($filing, self::reader($request));

            return $row === null ? self::refused($problems) : response()->json(['data' => $this->presented($request, $filing)], 201);
        });
    }

    /** Ask the authority's system what became of one that was handed over from here. */
    public function check(Request $request, LegalFilingSubmission $submission): JsonResponse
    {
        [, $problems] = $this->gate->ask($submission, self::reader($request));

        return $problems === [] ? $this->answer($request, $submission) : self::refused($problems);
    }

    private function answer(Request $request, LegalFilingSubmission $submission): JsonResponse
    {
        /** @var LegalFiling $filing */
        $filing = $submission->filing()->firstOrFail();

        return response()->json(['data' => $this->presented($request, $filing)]);
    }

    /** @return array<string, mixed> */
    private function presented(Request $request, LegalFiling $filing): array
    {
        return $this->presenter->whole($filing->fresh() ?? $filing, self::reader($request));
    }
}
