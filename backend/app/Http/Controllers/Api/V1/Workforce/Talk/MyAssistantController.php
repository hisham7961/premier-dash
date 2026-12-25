<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Talk;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Workforce\Orders\OrderList;
use App\Domain\Workforce\Talk\AssistantDesk;
use App\Domain\Workforce\Talk\MessageList;
use App\Domain\Workforce\Talk\TalkWords;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Talk\AllowAssistantRequest;
use App\Http\Support\TalkRefusal;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The assistant of whoever asks, and of nobody else: whether there is one, what it may read, and what waits for its person. */
final class MyAssistantController extends Controller
{
    public function __construct(private readonly AssistantDesk $desk, private readonly MessageList $messages) {}

    public function show(Request $request, WorkforceOffice $office): JsonResponse
    {
        return $this->told($request, $office, AssistantDesk::of($request->user(), $office));
    }

    /** 201 where one was asked for now, 200 where there is one. It works once it was tested and approved like any employee. */
    public function store(Request $request, WorkforceOffice $office): JsonResponse
    {
        [$assistant, $problems, $isNew] = $this->desk->ask($request->user(), $office);

        return $assistant === null ? TalkRefusal::because($problems) : $this->told($request, $office, $assistant, $isNew ? 201 : 200);
    }

    public function allow(AllowAssistantRequest $request, WorkforceOffice $office): JsonResponse
    {
        $assistant = AssistantDesk::of($request->user(), $office);

        if ($assistant === null) {
            abort(404);
        }

        $problems = $this->desk->allow($assistant, $office, $request->user(), $request->validated('permissions'));

        return $problems === [] ? $this->told($request, $office, AssistantDesk::of($request->user(), $office)) : TalkRefusal::because($problems);
    }

    private function told(Request $request, WorkforceOffice $office, ?WorkforceDeployment $assistant, int $status = 200): JsonResponse
    {
        $person = $request->user();
        $waits = array_map(static fn ($orders): int => $orders->where('workforce_orders.office_id', $office->id)->count(), OrderList::waitingFor($person));

        return response()->json(['data' => [
            'assistant' => $assistant === null ? null : Who::employee($assistant), 'may_ask_for_one' => $assistant === null,
            'is_ready' => $assistant?->isSetToWork() === true, 'context' => $assistant?->isSetToWork() === true ? ['kind' => AskedAbout::ASSISTANT, 'id' => (string) $assistant->id] : null,
            'offered' => $assistant === null ? [] : array_map(static fn (array $one): array => $one + ['name' => Permissions::catalogue()[$one['permission']][1], 'name_ar' => Permissions::catalogue()[$one['permission']][2]], AssistantDesk::offered($assistant, $person)), 'allowed_at' => $assistant?->person_allowed_at?->toIso8601ZuluString(),
            // What it can and cannot do in words, as it stands today.
            'speaks_freely' => AiGateway::enabled() && AiGateway::probePassed(), 'limits' => [TalkWords::say('assistant.approves_nothing'), TalkWords::say('assistant.writes_to_nobody'), TalkWords::say('assistant.is_yours'), TalkWords::say('assistant.no_voice')],
            'waits' => $waits, 'messages' => $this->messages->counts($office, $person),
            'meetings' => WorkforceMeeting::query()->where('office_id', $office->id)->whereIn('state', [WorkforceMeeting::PLANNED, WorkforceMeeting::OPEN])->whereHas('people', static fn ($its) => $its->where('user_id', $person->id))->count(),
        ]], $status);
    }
}
