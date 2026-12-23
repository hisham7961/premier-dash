<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Legal\Obligations\ObligationDesk;
use App\Domain\Notifications\NoticeAccess;
use App\Domain\Notifications\NoticeEscalation;
use App\Domain\Notifications\NotificationTypes;
use App\Http\Controllers\Controller;
use App\Http\Support\NoticeRows;
use App\Http\Support\WaitingAlertsView;
use App\Models\LegalObligationEscalation;
use App\Models\Notification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * A person's own notifications. Nobody reads anyone else's.
 *
 * And not every one of their own, either: a notification carries a figure and often a
 * counterparty's name, so it is re-authorised against the permissions, the companies and the
 * legal entities the reader holds **now**, not the ones they held when it was delivered. See
 * {@see NoticeAccess}.
 */
final class NotificationController extends Controller
{
    public function __construct(
        private readonly CompanyContext $companies,
        private readonly AuditLogger $audit,
        private readonly LegalEntityContext $entities,
        private readonly ObligationDesk $desk,
        private readonly WaitingAlertsView $waiting,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            'unread_only' => ['sometimes', 'boolean'],
            'type' => ['sometimes', Rule::in(NotificationTypes::keys())],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);

        // Every company this reader holds, not the one selected on screen: an inbox is the
        // person's own and a notification about another company should not disappear because
        // the dashboard is currently looking elsewhere. `grantedIds()` answers that question
        // without re-resolving, which matters because resolve() would widen the request-scoped
        // scope for everything that runs after this controller.
        $allowed = $this->companies->grantedIds();

        $readable = NoticeAccess::readableBy($request->user(), $allowed);

        $notifications = (clone $readable)
            ->with('acknowledger:id,name')
            ->when($request->boolean('unread_only'), fn ($q) => $q->whereNull('read_at'))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->string('type')->value()))
            ->orderByDesc('id')
            ->paginate(perPage: $request->integer('per_page', 30));

        return response()->json([
            'data' => NoticeRows::of(collect($notifications->items()), $allowed),
            'meta' => [
                'total' => $notifications->total(),
                // The same scope as the list. A badge counting rows the list will not show
                // is both a disclosure and a lie: it says three are waiting and shows none.
                'unread' => (clone $readable)->whereNull('read_at')->count(),
                'per_page' => $notifications->perPage(),
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
                // What this reader is not told yet, so that silence is not taken for quiet.
                'waiting' => $this->waiting->for($request->user(), $allowed),
            ],
        ]);
    }

    public function markRead(Request $request): JsonResponse
    {
        $data = $request->validate([
            'ids' => ['sometimes', 'array', 'max:500'],
            'ids.*' => ['integer'],
            'all' => ['sometimes', 'boolean'],
        ]);

        // Scoped like the list, so "mark all read" clears what the reader can see and the
        // count it returns matches what disappeared.
        $query = NoticeAccess::readableBy($request->user(), $this->companies->grantedIds())
            ->whereNull('read_at');

        if (($data['all'] ?? false) !== true) {
            if (($data['ids'] ?? []) === []) {
                return response()->json([
                    'errors' => ['ids' => ['Give the notifications to mark, or set "all" to true.']],
                ], 422);
            }

            $query->whereIn('id', $data['ids']);
        }

        $count = $query->update(['read_at' => CarbonImmutable::now()]);

        return response()->json(['data' => ['marked_read' => $count]]);
    }

    /**
     * Take a notice on.
     *
     * It answers the event for everybody who was told, not only for the person who pressed: the
     * question an escalation asks is whether anybody has this, and three colleagues each pressing
     * the same button would be three answers to one question. Who it was, and when, stays on every
     * copy and in the audit trail.
     */
    public function acknowledge(Request $request, int $notification): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        /** @var Notification $notice */
        $notice = NoticeAccess::readableBy($user, $this->companies->grantedIds())
            ->whereKey($notification)
            ->firstOrFail();

        if (NotificationTypes::escalatesTo((string) $notice->type) === null) {
            return response()->json([
                'error' => 'nothing_to_answer',
                'message' => __('monitoring.notice_needs_no_answer', [], 'en'),
                'message_ar' => __('monitoring.notice_needs_no_answer', [], 'ar'),
            ], 422);
        }

        $event = Str::before((string) $notice->dedupe_key, NoticeEscalation::SUFFIX);
        $now = CarbonImmutable::now();

        $same = Notification::query()->where(static fn ($q) => $q
            ->whereIn('dedupe_key', [$event, $event.NoticeEscalation::SUFFIX])
            // The earlier reminders of the same matter. A later one asks whether it was taken on.
            ->when($notice->matter !== null, static fn ($q) => $q->orWhere('matter', $notice->matter)));

        $answered = (clone $same)->whereNull('acknowledged_at')
            ->update(['acknowledged_at' => $now, 'acknowledged_by' => $user->id]);

        if ($notice->read_at === null) {
            $notice->forceFill(['read_at' => $now])->save();
        }

        if ($answered > 0) {
            $this->audit->log(
                'legal.notice_acknowledged',
                context: [
                    'type' => $notice->type,
                    'event' => $event,
                    'level' => $notice->level,
                    'legal_entity_id' => $notice->legal_entity_id,
                ],
                actor: $user,
                companyId: $notice->company_id,
            );
        }

        $this->answerTheRequest($notice, $user);
        $notice->refresh()->load('acknowledger:id,name');

        return response()->json(['data' => [
            'id' => $notice->id,
            'acknowledged_at' => $notice->acknowledged_at?->toIso8601String(),
            'acknowledged_by' => $notice->acknowledger?->name,
            'already_answered' => $answered === 0,
            // Which of this person's own notices it answers, for a list that already shows them.
            'notices' => $same->where('user_id', $user->id)->orderBy('id')->pluck('id')->all(),
        ]]);
    }

    /**
     * Whoever was asked to step in on a duty, and takes the notice of it on, has answered the request.
     *
     * Only they can. Anybody else who takes it on says that they have the matter, and the request goes on
     * waiting for the person it was put to.
     */
    private function answerTheRequest(Notification $notice, User $user): void
    {
        $asked = (int) ($notice->data['escalation_id'] ?? 0);

        if ($asked === 0 || $notice->legal_entity_id === null) {
            return;
        }

        // The notice is this reader's and so is its entity, which need not be the one they are looking at.
        $this->entities->resolve($user, [(int) $notice->legal_entity_id]);
        $request = LegalObligationEscalation::query()->find($asked);

        if ($request instanceof LegalObligationEscalation && (int) $request->raised_to === (int) $user->id) {
            $this->desk->answer($request, $user);
        }
    }

    /**
     * Delete one.
     *
     * Ownership only, deliberately. Deleting discloses nothing that reading would — the row
     * goes and the response is a boolean — and a reader whose access narrowed should still be
     * able to clear a stale item out of their own feed rather than carry it for ever behind a
     * filter.
     */
    public function destroy(Request $request, Notification $notification): JsonResponse
    {
        abort_unless($notification->user_id === $request->user()->id, 404);

        $notification->delete();

        return response()->json(['data' => ['deleted' => true]]);
    }
}
