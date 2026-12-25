<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Orders\WhoIsMeant;
use App\Domain\Workforce\Talk\GoingOn;
use App\Domain\Workforce\Talk\MeetingDesk;
use App\Domain\Workforce\Talk\MeetingDraft;
use App\Domain\Workforce\Talk\MeetingRights;
use App\Domain\Workforce\Talk\Minutes;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Talk\CallMeetingRequest;
use App\Http\Requests\Workforce\Talk\ListMeetingsRequest;
use App\Http\Requests\Workforce\Talk\MeetingActRequest;
use App\Http\Requests\Workforce\Talk\MessageRules;
use App\Http\Requests\Workforce\Talk\PutItemRequest;
use App\Http\Support\TalkRefusal;
use App\Models\User;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceMeetingItem;
use App\Models\WorkforceOffice;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The meetings of an office: which there are, which run now, one of them with its minutes, and every act on it. */
final class MeetingsController extends Controller
{
    public function __construct(private readonly MeetingDesk $desk) {}

    public function index(ListMeetingsRequest $request, WorkforceOffice $office): JsonResponse
    {
        $by = $request->validated();
        $state = $by['state'] ?? null;
        $page = MeetingRights::openTo($request->user())->where('office_id', $office->id)
            ->when($state !== null, static fn ($some) => $some->whereIn('state', match ($state) {
                'coming' => [WorkforceMeeting::ASKED, WorkforceMeeting::PLANNED, WorkforceMeeting::OPEN],
                'past' => [WorkforceMeeting::ENDED, WorkforceMeeting::CALLED_OFF, WorkforceMeeting::DECLINED],
                default => [$state],
            }))
            ->when(isset($by['order']), static fn ($some) => $some->where('order_id', $by['order']))
            ->when(($by['words'] ?? '') !== '', static fn ($some) => $some->where('subject', 'ilike', '%'.addcslashes((string) $by['words'], '\\%_').'%'))
            ->with(['caller:id,name', 'askedBy.employee', 'askedBy.department'])->withCount(['people as persons' => static fn ($its) => $its->whereNotNull('user_id'), 'people as employees' => static fn ($its) => $its->whereNotNull('deployment_id')])
            ->orderByRaw("case state when 'open' then 0 when 'asked' then 1 when 'planned' then 2 else 3 end")->orderByRaw("case when state = 'planned' then starts_at end asc nulls last")->orderByDesc('id')
            ->paginate(min(100, (int) ($by['per_page'] ?? 25)));

        return response()->json([
            'data' => array_map(static fn (WorkforceMeeting $one): array => self::line($one) + ['persons' => (int) $one->persons, 'employees' => (int) $one->employees], $page->items()),
            'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'pages' => $page->lastPage(), 'may' => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_ASSIGN, $office) ? ['call'] : []],
        ]);
    }

    /** Which run in this moment, in which room and with whom. Of one that is not theirs a reader learns no more than that. */
    public function now(Request $request, WorkforceOffice $office): JsonResponse
    {
        $open = MeetingRights::openTo($request->user())->where('office_id', $office->id)->where('state', WorkforceMeeting::OPEN)->pluck('subject', 'id');

        return response()->json(['data' => array_map(static fn (array $one): array => $one + ['subject' => $open[$one['meeting']] ?? null, 'is_yours_to_open' => isset($open[$one['meeting']])], GoingOn::in($office))]);
    }

    public function show(Request $request, WorkforceOffice $office, int $meeting): JsonResponse
    {
        return $this->told($this->found($office, $meeting, $request->user()), $office, $request->user());
    }

    /** 201 where it is new, 200 where the same click was heard already. */
    public function store(CallMeetingRequest $request, WorkforceOffice $office): JsonResponse
    {
        $said = $request->validated();
        [$meeting, $problems] = $this->desk->call(new MeetingDraft(
            $said['subject'], $said['aim'], $said['kind'] ?? 'work', $said['agenda'] ?? [], array_map(intval(...), $said['people'] ?? []), CallMeetingRequest::employees($said['employees'] ?? []), MessageRules::read($said['evidence'] ?? []),
            isset($said['about']) ? [$said['about']['kind'], (int) $said['about']['id']] : null, array_map(intval(...), $said['limits'] ?? []), self::moment($said['starts_at'] ?? null), (bool) ($said['keeps_words'] ?? false), $said['key'] ?? null,
        ), ActingFor::person($request->user(), $office));

        return $meeting === null ? TalkRefusal::because($problems) : $this->told($meeting, $office, $request->user(), $meeting->wasRecentlyCreated ? 201 : 200);
    }

    public function act(MeetingActRequest $request, WorkforceOffice $office, int $meeting, string $act): JsonResponse
    {
        $one = $this->found($office, $meeting, $request->user());
        $said = $request->validated();
        $by = $request->user();
        $seen = (int) ($said['seen'] ?? -1);
        $why = trim((string) ($said['why'] ?? ''));
        $at = self::moment($said['starts_at'] ?? null);

        $problems = match (true) {
            in_array($act, ['agree', 'decline', 'open', 'move', 'call-off'], true) && $seen < 0 => ['say_what_you_saw'],
            in_array($act, ['decline', 'call-off'], true) && $why === '' => ['say_why'],
            default => match ($act) {
                'agree' => $this->desk->agree($one, $by, $at, $seen),
                'decline' => $this->desk->decline($one, $by, $why, $seen),
                'open' => $this->desk->open($one, $by, $seen),
                'move' => $at === null ? ['say_when'] : $this->desk->move($one, $by, $at, $seen),
                'join' => $this->desk->join($one, $by, (bool) ($said['agrees_to_keep'] ?? false)),
                'leave' => $this->desk->leave($one, $by),
                'invite' => $this->desk->invite($one, $by, array_map(intval(...), $said['people'] ?? []), CallMeetingRequest::employees($said['employees'] ?? [])),
                'end' => $this->desk->end($one, $by),
                'call-off' => $this->desk->callOff($one, $by, $why, $seen),
                default => $this->desk->confirm($one, $by, (string) ($said['digest'] ?? '')),
            },
        };

        return $problems === [] ? $this->told($this->found($office, $meeting, $by), $office, $by) : TalkRefusal::because($problems);
    }

    public function put(PutItemRequest $request, WorkforceOffice $office, int $meeting): JsonResponse
    {
        $one = $this->found($office, $meeting, $request->user());
        $said = $request->validated();
        $to = WhoIsMeant::by($said['to'] ?? null, $office);

        if (isset($said['to']) && $to === null) {
            return TalkRefusal::because(['receiver_not_found']);
        }

        [$put, $problems] = $this->desk->put($one, $request->user(), ['to' => $to, 'refs' => MessageRules::read($said['refs'] ?? [])] + $said);

        return $put === null ? TalkRefusal::because($problems) : $this->told($one, $office, $request->user(), 201);
    }

    public function item(MeetingActRequest $request, WorkforceOffice $office, int $meeting, int $item, string $act): JsonResponse
    {
        $one = $this->found($office, $meeting, $request->user());
        $held = WorkforceMeetingItem::query()->where('meeting_id', $one->id)->findOrFail($item);
        $said = $request->validated();
        $problems = match ($act) {
            'decide' => isset($said['yes'], $said['seen']) ? $this->desk->decide($one, $held, (bool) $said['yes'], $request->user(), $said['note'] ?? null, (int) $said['seen']) : ['say_what_you_saw'],
            'give' => $this->desk->give($one, $held, $request->user())[1],
            default => $this->desk->takeBack($one, $held, $request->user()),
        };

        return $problems === [] ? $this->told($one, $office, $request->user()) : TalkRefusal::because($problems);
    }

    private function found(WorkforceOffice $office, int $meeting, User $reader): WorkforceMeeting
    {
        return MeetingRights::openTo($reader)->where('office_id', $office->id)->with(['caller:id,name', 'askedBy.employee', 'askedBy.department'])->findOrFail($meeting);
    }

    private function told(WorkforceMeeting $meeting, WorkforceOffice $office, User $reader, int $status = 200): JsonResponse
    {
        $meeting->refresh()->loadMissing(['caller:id,name', 'askedBy.employee', 'askedBy.department']);
        $minutes = Minutes::of($meeting, $reader);

        return response()->json(['data' => self::line($meeting) + [
            'aim' => $meeting->aim, 'agenda' => $meeting->agenda, 'why' => $meeting->why, 'limits' => (object) $meeting->limits, 'keeps_words' => $meeting->keeps_words, 'about' => ['order' => $meeting->order_id, 'project' => $meeting->project_id, 'department' => $meeting->department_id],
            'seen' => $meeting->lock_version, 'may' => MeetingRights::of($meeting, $reader, $office)->acts(), 'minutes' => $minutes, 'in_short' => $meeting->state === WorkforceMeeting::ENDED ? Minutes::inShort($meeting, $minutes, $reader) : null,
        ]], $status);
    }

    /** @return array<string, mixed> */
    private static function line(WorkforceMeeting $one): array
    {
        return [
            'id' => (int) $one->id, 'subject' => $one->subject, 'kind' => $one->kind, 'state' => $one->state, 'outcome' => $one->outcome, 'room' => $one->room, 'called_by' => Who::person($one->caller), 'asked_by' => Who::employee($one->askedBy),
            'starts_at' => $one->starts_at?->toIso8601ZuluString(), 'opened_at' => $one->opened_at?->toIso8601ZuluString(), 'ended_at' => $one->ended_at?->toIso8601ZuluString(), 'to' => MeetingRights::page($one),
        ];
    }

    private static function moment(?string $at): ?CarbonImmutable
    {
        return $at === null ? null : CarbonImmutable::parse($at)->utc();
    }
}
