<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Notifications\NoticeAccess;
use App\Domain\Notifications\NoticeEscalation;
use App\Domain\Notifications\NotificationTypes;
use App\Http\Controllers\Controller;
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

        $locale = app()->getLocale();
        $rows = collect($notifications->items());
        $companiesFor = LegalEntityContext::companiesFor(
            $rows->pluck('legal_entity_id')->filter()->map(intval(...))->unique()->values()->all(),
            $allowed,
        );

        return response()->json([
            'data' => $rows->map(fn (Notification $n): array => [
                'id' => $n->id,
                'type' => $n->type,
                'severity' => $n->severity,
                'title' => $locale === 'ar' ? ($n->title_ar ?? $n->title) : $n->title,
                'body' => $locale === 'ar' ? ($n->body_ar ?? $n->body) : $n->body,
                'title_en' => $n->title,
                'title_ar' => $n->title_ar,
                'body_en' => $n->body,
                'body_ar' => $n->body_ar,
                'data' => $n->data,
                'deep_link' => $n->deep_link,
                'company_id' => $n->company_id,
                'legal_entity_id' => $n->legal_entity_id,
                // One of these has to be selected for the page it opens to show what it is about.
                'companies' => $n->legal_entity_id === null
                    ? array_values(array_filter([$n->company_id]))
                    : ($companiesFor[$n->legal_entity_id] ?? []),
                'level' => $n->level,
                // A notice somebody has to take on, and has not yet. Reading it is not answering it.
                'needs_answer' => $n->acknowledged_at === null
                    && NotificationTypes::escalatesTo((string) $n->type) !== null,
                'acknowledged_at' => $n->acknowledged_at?->toIso8601String(),
                'acknowledged_by' => $n->acknowledger?->name,
                'read_at' => $n->read_at?->toIso8601String(),
                'created_at' => $n->created_at?->toIso8601String(),
            ])->all(),
            'meta' => [
                'total' => $notifications->total(),
                // The same scope as the list. A badge counting rows the list will not show
                // is both a disclosure and a lie: it says three are waiting and shows none.
                'unread' => (clone $readable)->whereNull('read_at')->count(),
                'per_page' => $notifications->perPage(),
                'current_page' => $notifications->currentPage(),
                'last_page' => $notifications->lastPage(),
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
