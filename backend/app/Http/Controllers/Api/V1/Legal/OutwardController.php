<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Outward\OutwardAct;
use App\Domain\Legal\Outward\OutwardActs;
use App\Domain\Legal\Outward\OutwardCaller;
use App\Domain\Legal\Outward\OutwardDoor;
use App\Domain\Legal\Outward\OutwardOutcomes;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureRecentAuthentication;
use App\Http\Support\OutwardRecords;
use App\Http\Support\OutwardView;
use App\Http\Support\Refusal;
use App\Jobs\CarryOutwardAct;
use App\Models\Approval;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/**
 * What somebody wants done outside the platform for one entity: asked for, allowed, tried, and written
 * down once it was done.
 *
 * Nothing is connected to the other side, so an attempt from here is stopped, by name, and leaves a line.
 * The act is done by a person, and it counts as done when the paper that shows it is on file.
 */
final class OutwardController extends Controller
{
    /** The words an act can need besides the record it is about. */
    private const SAID = ['recipient', 'purpose', 'pay_to', 'reference', 'what', 'with_whom'];

    public function __construct(private readonly OutwardOutcomes $outcomes) {}

    public function index(Request $request, LegalEntity $entity, OutwardView $view): JsonResponse
    {
        return response()->json($view->of($entity, self::reader($request)));
    }

    /** The records an act can be about, for whoever is asking to find one by typing. */
    public function records(Request $request, LegalEntity $entity, OutwardRecords $records): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in(OutwardRecords::kinds())],
            'q' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        return response()->json($records->of($entity, (string) $asked['kind'], (string) ($asked['q'] ?? ''), self::reader($request)));
    }

    /** Ask for somebody to be allowed to do exactly this, once. */
    public function requestApproval(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(self::anAct() + ['note' => ['sometimes', 'nullable', 'string', 'max:2000']]);

        [$approval, $problems] = $this->outcomes->ask((string) $asked['operation'], $entity, $asked, self::reader($request), $asked['note'] ?? null);

        return $approval === null
            ? Refusal::because($problems, 'officer')
            : response()->json(['data' => ['approval_id' => (int) $approval->id, 'to' => '/legal/approvals?request='.(int) $approval->id]], 201);
    }

    /**
     * Try to have it done from here.
     *
     * Refused with every reason while anything is missing, and only when nothing is does it ask for the
     * password: nobody should type one to be told that nothing is connected. Either way a line is kept.
     */
    public function attempt(Request $request, LegalEntity $entity, OutwardActs $acts, OutwardDoor $door): Response
    {
        $asked = $request->validate(self::anAct() + ['approval_id' => ['sometimes', 'nullable', 'integer']]);
        $operation = (string) $asked['operation'];
        $caller = OutwardCaller::person(self::reader($request));
        $approvalId = isset($asked['approval_id']) ? (int) $asked['approval_id'] : null;
        $approval = $approvalId === null ? null : Approval::query()->whereKey($approvalId)->where('legal_entity_id', '=', $entity->id)->first();

        [$act, $problems] = $approval !== null && ! isset($asked['subject_kind'])
            ? $acts->again($operation, $entity, $approval)
            : $acts->compose($operation, $entity, $asked);

        $reasons = $act === null ? $problems : $door->whyNot($act, $caller, null, $approvalId);

        if ($act === null || $reasons !== []) {
            $answer = $door->refuse($act ?? new OutwardAct($operation, (int) $entity->id), $caller, $reasons, $approvalId);

            return Refusal::because($answer->reasons, 'officer', in_array('not_permitted', $answer->reasons, true) ? 403 : 422);
        }

        return app(EnsureRecentAuthentication::class)->handle($request, static function () use ($operation, $entity, $caller, $act, $approvalId): JsonResponse {
            $approval = $approvalId ?? (int) Approval::query()
                ->forSubject((string) $act->subjectType, (int) $act->subjectId)
                ->where('payload_digest', '=', (string) $act->digest())
                ->usable()
                ->latest('id')
                ->value('id');
            CarryOutwardAct::dispatch($operation, (int) $entity->id, (int) $caller->user?->id, $approval);

            return response()->json(['data' => ['queued' => true]], 202);
        });
    }

    /** Write down that it was done, by a person, outside. */
    public function recordOutcome(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate([
            'approval_id' => ['required', 'integer'],
            'evidence_document_id' => ['required', 'integer'],
            'done_on' => ['required', 'date_format:Y-m-d'],
            'reference' => ['sometimes', 'nullable', 'string', 'max:160'],
        ]);

        [$row, $problems] = $this->outcomes->record($entity, $asked, self::reader($request));

        return $row === null
            ? Refusal::because($problems, 'officer')
            : response()->json(['data' => ['id' => (int) $row->id]], 201);
    }

    /** @return array<string, list<string>> */
    private static function anAct(): array
    {
        return [
            'operation' => ['required', 'string', 'max:64', 'regex:/^[a-z][a-z0-9_.]*$/'],
            'subject_kind' => ['sometimes', 'nullable', 'string', 'max:40'],
            'subject_id' => ['sometimes', 'nullable', 'integer'],
            'amount' => ['sometimes', 'nullable', 'string', 'max:40'],
            'currency' => ['sometimes', 'nullable', 'string', 'max:3'],
            'due_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'until' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'as_privileged' => ['sometimes', 'boolean'],
            ...array_fill_keys(self::SAID, ['sometimes', 'nullable', 'string', 'max:500']),
        ];
    }

    private static function reader(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
