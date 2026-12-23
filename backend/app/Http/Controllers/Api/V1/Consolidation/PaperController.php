<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Consolidation;

use App\Domain\Approvals\ApprovalGate;
use App\Domain\Consolidation\Papers\PaperDesk;
use App\Domain\Consolidation\Papers\Papers;
use App\Http\Support\BothDigests;
use App\Http\Support\Consolidation\PaperView;
use App\Models\ConsolidationGroup;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Putting up, taking back, dropping and deciding what a group rests on: its structure, its policy, its
 * accounts and its entries.
 *
 * One way for the four of them. A decision goes through the approval gate every other one goes
 * through, with the digest of what was read, and it takes somebody other than whoever wrote it.
 */
final class PaperController extends ConsolidationController
{
    private const NOTE = ['note' => ['sometimes', 'nullable', 'string', 'max:2000']];

    /** The approval carries what was asked, so whoever decides sends back what they were shown. */
    private const SEEN = ['seen_digest' => ['required', 'string', 'size:64']];

    public function __construct(
        private readonly Papers $papers,
        private readonly PaperDesk $desk,
        private readonly ApprovalGate $gate,
        private readonly PaperView $view,
    ) {}

    public function putUp(Request $request, ConsolidationGroup $group, int $paper, string $kind): JsonResponse
    {
        $asked = $request->validate(self::NOTE);

        return $this->done($request, $group, $paper, $kind, fn (Model $one): array => $this->desk->putUp($one, self::reader($request), $asked['note'] ?? null));
    }

    /** Back to a draft, to be changed. */
    public function takeBack(Request $request, ConsolidationGroup $group, int $paper, string $kind): JsonResponse
    {
        $asked = $request->validate(self::NOTE);

        return $this->done($request, $group, $paper, $kind, fn (Model $one): array => $one->approval_id === null
            ? [null, ['nothing_to_take_back']]
            : $this->gate->withdraw((int) $one->approval_id, self::reader($request), $asked['note'] ?? null));
    }

    public function drop(Request $request, ConsolidationGroup $group, int $paper, string $kind): JsonResponse
    {
        return $this->done($request, $group, $paper, $kind, fn (Model $one): array => $this->desk->drop($one, self::reader($request)));
    }

    public function approve(Request $request, ConsolidationGroup $group, int $paper, string $kind): JsonResponse
    {
        $asked = $request->validate(self::SEEN + self::NOTE);

        return $this->done($request, $group, $paper, $kind, fn (Model $one): array => ! $one->isWaiting()
            ? [null, ['not_pending']]
            : $this->gate->approve((int) $one->approval_id, self::reader($request), $asked['seen_digest'], $asked['note'] ?? null));
    }

    /** Whoever gets it back is owed the reason. */
    public function refuse(Request $request, ConsolidationGroup $group, int $paper, string $kind): JsonResponse
    {
        $asked = $request->validate(self::SEEN + ['note' => ['required', 'string', 'max:2000']]);

        return $this->done($request, $group, $paper, $kind, fn (Model $one): array => ! $one->isWaiting()
            ? [null, ['not_pending']]
            : $this->gate->reject((int) $one->approval_id, self::reader($request), $asked['seen_digest'], $asked['note']));
    }

    /** @param  callable(Model): array{0: mixed, 1: list<string>}  $do */
    private function done(Request $request, ConsolidationGroup $group, int $paper, string $kind, callable $do): JsonResponse
    {
        $one = $this->papers->called($kind)->model()::query()->where('consolidation_group_id', $group->id)->with('approval')->findOrFail($paper);
        [$result, $problems] = $do($one);

        if ($result === null) {
            return BothDigests::beside(self::refused($problems), $request->input('seen_digest'), $one->approval?->payload_digest);
        }

        return response()->json(['data' => $this->view->whole($one->fresh(PaperView::everythingOf($one)), self::reader($request))]);
    }
}
