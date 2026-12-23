<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Platform;

use App\Domain\Platform\ErrorCapture;
use App\Domain\Platform\ErrorTriage;
use App\Http\Controllers\Controller;
use App\Models\PlatformErrorEvent;
use App\Models\PlatformErrorGroup;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The error explorer the owner asked for — V4-OPS.
 *
 * Reads this platform's own store, not a provider's API, so it works when monitoring is off, was
 * never configured, or the fault predates it. Faults are grouped, counted, and triaged by a person.
 *
 * ## Why the report route is not behind the explorer's permission
 *
 * A browser or a handset reporting its own crash is an authenticated user telling us their screen
 * broke. They need no permission for that — requiring one would mean the faults that go unreported
 * are exactly the ones hitting people with the least access. It is rate limited instead, because an
 * endpoint that writes a row per call is one a loop can fill a table with.
 *
 * ## What the explorer shows and what it does not
 *
 * The scrubbed title, the counts, the releases, the route, and the trace through this application's
 * own frames. Not the request body, not the query string, not a header — the capturer never kept
 * them, so there is nothing here to withhold. Who hit a fault IS shown to a reader of the explorer,
 * because that is the difference between a mystery and "ask them what they were doing"; it is a
 * different decision from sending the name outside, which has its own switch and its own default.
 */
final class ErrorExplorerController extends Controller
{
    public function __construct(
        private readonly ErrorCapture $capture,
        private readonly ErrorTriage $triage,
    ) {}

    /**
     * The faults, newest first, grouped.
     *
     * Open by default: an explorer that opened on every fault ever recorded would be a list whose
     * first screen is last year.
     */
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate([
            'state' => ['sometimes', 'string', 'in:'.implode(',', [...PlatformErrorGroup::STATES, 'open_ish', 'any'])],
            'surface' => ['sometimes', 'string', 'in:'.implode(',', PlatformErrorGroup::SURFACES)],
            'search' => ['sometimes', 'string', 'max:120'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:200'],
        ]);

        $state = $filters['state'] ?? 'open_ish';

        $groups = PlatformErrorGroup::query()
            ->when($state === 'open_ish', fn ($q) => $q->stillOpen())
            ->when($state !== 'open_ish' && $state !== 'any', fn ($q) => $q->where('state', $state))
            ->when($filters['surface'] ?? null, fn ($q, string $surface) => $q->where('surface', $surface))

            /*
             * Searched against the title and the kind — both already scrubbed. Searching the
             * context would mean searching a jsonb column of traces, which is slow and would let a
             * reader find a fault by a fragment the explorer does not otherwise show.
             */
            ->when($filters['search'] ?? null, fn ($q, string $term) => $q->where(
                fn ($inner) => $inner
                    ->where('title', 'ilike', '%'.$term.'%')
                    ->orWhere('kind', 'ilike', '%'.$term.'%'),
            ))
            ->with('stateChangedBy:id,name')
            ->orderByDesc('last_seen_at')
            ->limit((int) ($filters['limit'] ?? 50))
            ->get();

        return response()->json([
            'data' => $groups->map(fn (PlatformErrorGroup $g): array => $this->present($g))->all(),
            'meta' => [
                'count' => $groups->count(),
                'states' => PlatformErrorGroup::STATES,
                'surfaces' => PlatformErrorGroup::SURFACES,

                /*
                 * The two counts the owner actually asks for, computed over everything rather than
                 * over the page: "is anything broken right now" is not a question about the first
                 * fifty rows.
                 */
                'open_total' => PlatformErrorGroup::query()->stillOpen()->count(),
                'regressed_total' => PlatformErrorGroup::query()
                    ->where('state', PlatformErrorGroup::RESOLVED)
                    ->whereColumn('last_seen_at', '>', 'state_changed_at')
                    ->count(),
                'note' => 'Messages are stored with identifiers, figures, hostnames and names '
                    .'already removed, so a fault reads as a shape rather than as a record.',
                'note_ar' => 'تُخزَّن الرسائل بعد إزالة المعرِّفات والأرقام وأسماء المضيفات '
                    .'والأسماء، فيُقرأ العطل بوصفه نمطاً لا سجلاً.',
            ],
        ]);
    }

    /** One fault, with its most recent occurrences. */
    public function show(int $group): JsonResponse
    {
        /** @var PlatformErrorGroup $row */
        $row = PlatformErrorGroup::query()
            ->with('stateChangedBy:id,name')
            ->findOrFail($group);

        $events = PlatformErrorEvent::query()
            ->where('platform_error_group_id', $row->id)
            ->with(['user:id,name', 'company:id,name'])
            ->orderByDesc('occurred_at')
            ->limit(20)
            ->get();

        return response()->json([
            'data' => [
                ...$this->present($row),
                'occurrences_shown' => $events->count(),
                'events' => $events->map(fn (PlatformErrorEvent $e): array => [
                    'id' => (int) $e->id,
                    'occurred_at' => $e->occurred_at?->toJSON(),
                    'release' => $e->release,
                    'route' => $e->route,
                    'method' => $e->method,
                    'status' => $e->status === null ? null : (int) $e->status,

                    /*
                     * Who hit it, inside the platform. The difference between a mystery and "ask
                     * them what they were doing" — and a different decision from sending the name
                     * outside, which has its own switch.
                     */
                    'user' => $e->user?->name,
                    'company' => $e->company?->name,
                    'trace' => $e->trace(),
                ])->all(),
            ],
        ]);
    }

    /**
     * Move a fault's state.
     *
     * Its own permission, because moving a fault to `ignored` is how a live problem stops appearing
     * on the screen that is meant to show live problems.
     */
    public function triage(Request $request, int $group): JsonResponse
    {
        $input = $request->validate([
            'state' => ['required', 'string', 'in:'.implode(',', PlatformErrorGroup::STATES)],
            'note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ]);

        /** @var PlatformErrorGroup $row */
        $row = PlatformErrorGroup::query()->findOrFail($group);

        [$moved, $problems] = $this->triage->move(
            $row,
            (string) $input['state'],
            $this->user($request),
            $input['note'] ?? null,
        );

        if ($problems !== [] || $moved === null) {
            return response()->json(['error' => 'unprocessable', 'problems' => $problems], 422);
        }

        /** @var PlatformErrorGroup $fresh */
        $fresh = $moved->fresh(['stateChangedBy']);

        return response()->json(['data' => $this->present($fresh)]);
    }

    /**
     * A client reporting its own crash.
     *
     * No permission beyond being signed in: requiring one would mean the faults that go unreported
     * are exactly the ones hitting people with the least access. The payload is treated as
     * untrusted and scrubbed server-side whatever the client did — a report arriving over HTTP is a
     * payload anybody with a token can shape, and a privacy guarantee that depended on a browser
     * would not be one.
     */
    public function report(Request $request): JsonResponse
    {
        $input = $request->validate([
            'surface' => ['required', 'string', 'in:web,mobile'],
            'kind' => ['required', 'string', 'max:300'],
            'message' => ['required', 'string', 'max:2000'],
            'trace' => ['sometimes', 'array', 'max:50'],
            'trace.*' => ['string', 'max:500'],
            'route' => ['sometimes', 'nullable', 'string', 'max:255'],
            'release' => ['sometimes', 'nullable', 'string', 'max:64'],

            /*
             * A small, bounded bag for what the client knows about itself: the platform, the
             * version, the viewport. Scrubbed like everything else, and capped so a client cannot
             * post a megabyte of state into a jsonb column.
             */
            'context' => ['sometimes', 'array', 'max:20'],
        ]);

        $group = $this->capture->fromClient(
            surface: (string) $input['surface'],
            kind: (string) $input['kind'],
            message: (string) $input['message'],
            trace: array_values($input['trace'] ?? []),
            user: $this->user($request),
            release: $input['release'] ?? null,
            route: $input['route'] ?? null,
            context: $input['context'] ?? [],
        );

        /*
         * 202, not 201: the client is told the report was accepted, and nothing about what became
         * of it. A client that learned its fault was the 4,000th occurrence of a known group would
         * be learning about this platform's internals from a crash handler.
         */
        return response()->json(['accepted' => $group !== null], 202);
    }

    /**
     * One group, as a reader sees it.
     *
     * @return array<string, mixed>
     */
    private function present(PlatformErrorGroup $group): array
    {
        return [
            'id' => (int) $group->id,
            'surface' => (string) $group->surface,
            'kind' => (string) $group->kind,
            'title' => (string) $group->title,
            'top_frame' => $group->top_frame,

            'occurrences' => (int) $group->occurrences,
            'affected_users' => (int) $group->affected_users,

            // Forty occurrences by one person and forty by forty people are different problems with
            // the same count, and the second needs somebody tonight.
            'is_widespread' => $group->isWidespread(),

            'first_seen_at' => $group->first_seen_at?->toJSON(),
            'last_seen_at' => $group->last_seen_at?->toJSON(),
            'first_seen_release' => $group->first_seen_release,
            'last_seen_release' => $group->last_seen_release,

            'state' => (string) $group->state,
            'state_note' => $group->state_note,
            'state_changed_at' => $group->state_changed_at?->toJSON(),
            'state_changed_by' => $group->stateChangedBy?->name,

            /*
             * The one derived field the explorer cannot do without: a group marked resolved on
             * Monday and last seen on Thursday is how a known fault goes quiet in the interface
             * while it is still breaking somebody's screen.
             */
            'has_regressed' => $group->hasRegressed(),

            // Whether a provider has a copy, and nothing about the provider itself.
            'forwarded' => $group->forwarded_at !== null,
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
