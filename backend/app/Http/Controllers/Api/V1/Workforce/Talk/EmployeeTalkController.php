<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Talk;

use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Workforce\Talk\TalkWords;
use App\Domain\Workforce\Talk\WhatItDoes;
use App\Domain\Workforce\Talk\WithAnEmployee;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Talk\AskForWorkRequest;
use App\Http\Support\TalkRefusal;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What a page beside the talk with an employee shows, and the question that becomes work. The talk itself is the one conversation. */
final class EmployeeTalkController extends Controller
{
    public function __construct(private readonly WhatItDoes $work, private readonly WithAnEmployee $talk) {}

    public function show(Request $request, WorkforceOffice $office, int $deployment): JsonResponse
    {
        [$one, $reader] = [$this->found($request, $office, $deployment), $request->user()];
        $cost = $this->work->cost($one, $office, $reader);
        $why = $this->talk->whyNotToBeAsked($one, $office, $reader);

        return response()->json(['data' => [
            'who' => Who::employee($one), 'context' => ['kind' => $one->isPersonal() ? AskedAbout::ASSISTANT : AskedAbout::EMPLOYEE, 'id' => (string) $one->id],
            'doing' => $this->work->doing($one, $reader), 'held_up' => $this->work->heldUp($one, $reader), 'done' => $this->work->done($one, $reader),
            // Parts of which there is more than this reader may be told of.
            'has_more' => array_keys(array_filter(['doing' => $this->work->hasMore($one, $reader, WhatItDoes::atWork(...)), 'held_up' => $this->work->hasMore($one, $reader, WhatItDoes::stuck(...)), 'done' => $this->work->hasMore($one, $reader, WhatItDoes::finished(...))])),
            'cost' => $cost === null ? null : ['actual' => $cost->actual, 'estimated' => $cost->estimated, 'unknown' => $cost->unknown],
            'may' => $why === null ? ['give_work'] : [], 'why_not' => $why === null ? null : TalkWords::both($why),
        ]]);
    }

    public function give(AskForWorkRequest $request, WorkforceOffice $office, int $deployment): JsonResponse
    {
        $one = $this->found($request, $office, $deployment);
        $said = $request->validated();
        $why = $this->talk->whyNotToBeAsked($one, $office, $request->user());

        if ($why !== null) {
            return TalkRefusal::because([$why]);
        }

        // One offer is one piece of work, however often it is pressed.
        $key = isset($said['offered_in']) ? 'turn:'.$said['offered_in'].':'.hash('sha256', $said['question']) : (isset($said['key']) ? 'key:'.$said['key'] : null);
        $given = $this->talk->give($one, $office, $request->user(), $said['question'], $said['due_on'] ?? null, $key);

        if ($given->order === null) {
            return TalkRefusal::because($given->problems);
        }

        $order = WorkforceOrder::query()->with(['task' => static fn ($task) => $task->withoutGlobalScopes()])->findOrFail($given->order->id);

        return response()->json(['data' => WhatItDoes::lines(collect([$order]), $request->user())[0]], $given->created ? 201 : 200);
    }

    private function found(Request $request, WorkforceOffice $office, int $deployment): WorkforceDeployment
    {
        return WorkforceDeployment::query()->seenBy($request->user())->with(['employee', 'department', 'version'])->where('office_id', $office->id)->findOrFail($deployment);
    }
}
