<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Obligations\ObligationDesk;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Controllers\Api\V1\Legal\Concerns\AnswersForAnObligation;
use App\Http\Controllers\Controller;
use App\Models\LegalObligation;
use App\Models\LegalObligationEscalation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Who holds a duty, how far the work is, and who was asked to step in.
 */
final class ObligationWorkController extends Controller
{
    use AnswersForAnObligation;

    public function __construct(private readonly ObligationDesk $desk) {}

    /** Who this duty could be given to. Only for whoever may give it. */
    public function people(int $obligation): JsonResponse
    {
        $row = $this->obligation($obligation);

        return $row instanceof LegalObligation
            ? response()->json(['data' => WorkHolder::forEntity((int) $row->legal_entity_id)])
            : $this->notThere();
    }

    public function assign(Request $request, int $obligation): JsonResponse
    {
        return $this->act($request, $obligation, function (LegalObligation $row, User $by) use ($request): array {
            $data = $request->validate([
                'owner_id' => ['required', 'integer'],
                'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ]);
            $to = User::query()->find((int) $data['owner_id']);

            return $to instanceof User
                ? $this->desk->assign($row, $to, $by, $data['note'] ?? null)
                : [null, ['the_person_was_not_found']];
        });
    }

    public function progress(Request $request, int $obligation): JsonResponse
    {
        return $this->act($request, $obligation, function (LegalObligation $row, User $by) use ($request): array {
            $data = $request->validate([
                'lifecycle_state' => ['required', 'string', Rule::in(LegalObligation::LIFECYCLE_STATES)],
                'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
            ]);

            return $this->desk->progress($row, $data['lifecycle_state'], $by, $data['note'] ?? null);
        });
    }

    public function escalate(Request $request, int $obligation): JsonResponse
    {
        return $this->act($request, $obligation, function (LegalObligation $row, User $by) use ($request): array {
            $data = $request->validate([
                'raised_to' => ['required', 'integer'],
                'reason' => ['required', 'string', 'min:3', 'max:2000'],
            ]);
            $to = User::query()->find((int) $data['raised_to']);

            return $to instanceof User
                ? $this->desk->escalate($row, $to, $by, $data['reason'])
                : [null, ['the_person_was_not_found']];
        });
    }

    /** Open to whoever may read it, because the person asked need not be somebody who manages it. */
    public function answer(Request $request, int $obligation, int $escalation): JsonResponse
    {
        return $this->act($request, $obligation, function (LegalObligation $row, User $by) use ($escalation, $request): array {
            $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:2000']]);
            $asked = $row->escalations()->whereKey($escalation)->first();

            return $asked instanceof LegalObligationEscalation
                ? $this->desk->answer($asked, $by, $data['note'] ?? null)
                : [null, ['it_was_already_answered']];
        });
    }

    /**
     * What was sent is read by the act, once it is known that the duty is there.
     *
     * @param  callable(LegalObligation, User): array{0: mixed, 1: list<string>}  $act
     */
    private function act(Request $request, int $obligation, callable $act): JsonResponse
    {
        $row = $this->obligation($obligation);

        if (! $row instanceof LegalObligation) {
            return $this->notThere();
        }

        /** @var User $by */
        $by = $request->user();
        [$done, $problems] = $act($row, $by);

        return $done === null ? $this->refused($problems) : response()->json(['data' => $this->standing($obligation)]);
    }
}
