<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Legal\Filings\FilingApproval;
use App\Domain\Legal\Filings\FilingRegister;
use App\Http\Controllers\Concerns\AnswersForFilings;
use App\Http\Controllers\Controller;
use App\Http\Support\BothDigests;
use App\Http\Support\FilingPresenter;
use App\Http\Support\WhoAsked;
use App\Models\LegalFiling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The two signatures on a filing: asking for each, and giving or refusing it.
 *
 * Every decision goes through the shared approval gate with the digest the person was looking at,
 * and is a decision about the bytes of one document.
 */
class FilingDecisionController extends Controller
{
    use AnswersForFilings;

    public function __construct(
        private readonly FilingRegister $register,
        private readonly ApprovalGate $gate,
        private readonly FilingPresenter $presenter,
    ) {}

    public function requestReview(Request $request, LegalFiling $filing): JsonResponse
    {
        $problems = $this->ask($request, $filing, FilingApproval::REVIEW);

        return $problems === [] ? response()->json(['data' => $this->presented($request, $filing)], 201) : self::refused($problems);
    }

    public function requestApproval(Request $request, LegalFiling $filing): JsonResponse
    {
        $problems = $this->ask($request, $filing, FilingApproval::APPROVE);

        return $problems === [] ? response()->json(['data' => $this->presented($request, $filing)], 201) : self::refused($problems);
    }

    public function decideReview(Request $request, LegalFiling $filing): JsonResponse
    {
        return $this->decide($request, $filing, FilingApproval::REVIEW);
    }

    public function decideApproval(Request $request, LegalFiling $filing): JsonResponse
    {
        return $this->decide($request, $filing, FilingApproval::APPROVE);
    }

    /** @return list<string> */
    private function ask(Request $request, LegalFiling $filing, string $stage): array
    {
        return $this->register->requestStage($filing, $stage, self::reader($request))[1];
    }

    private function decide(Request $request, LegalFiling $filing, string $stage): JsonResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'string', 'in:approve,refuse'],
            'seen_digest' => ['required', 'string', 'size:64'],
            'qualification' => ['sometimes', 'nullable', 'string', 'max:255'],
            // Whoever gets the work back is owed the reason.
            'note' => ['required_if:decision,refuse', 'nullable', 'string', 'max:2000'],
        ]);

        $waiting = FilingApproval::waiting($filing, $stage);

        if ($waiting === null) {
            return self::refused(['nothing_waiting']);
        }

        $by = self::reader($request);
        [$decided, $problems] = $data['decision'] === 'approve'
            ? $this->gate->approve((int) $waiting->id, $by, (string) $data['seen_digest'], $data['note'] ?? null, $data['qualification'] ?? null)
            : $this->gate->reject((int) $waiting->id, $by, (string) $data['seen_digest'], $data['note'] ?? null);

        return $decided === null
            ? WhoAsked::beside(BothDigests::beside(self::refused($problems), (string) $data['seen_digest'], (string) $waiting->payload_digest), $waiting->requester?->name)
            : response()->json(['data' => $this->presented($request, $filing)]);
    }

    /** @return array<string, mixed> */
    private function presented(Request $request, LegalFiling $filing): array
    {
        return $this->presenter->whole($filing->fresh() ?? $filing, self::reader($request));
    }
}
