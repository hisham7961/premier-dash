<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Provision;

use App\Domain\Workforce\Office\RoomSetDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Provision\CopyRoomSetRequest;
use App\Http\Requests\Workforce\Provision\KeepRoomSetRequest;
use App\Http\Requests\Workforce\Provision\RenameRoomSetRequest;
use App\Http\Resources\Workforce\LayoutAnswer;
use App\Models\WorkforceOffice;
use App\Models\WorkforceRoomSet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Rooms an office keeps to use them again. */
final class RoomSetsController extends Controller
{
    use TellsTheHouse;

    public function __construct(private readonly RoomSetDesk $desk) {}

    public function index(WorkforceOffice $office): JsonResponse
    {
        return $this->all($office);
    }

    public function store(KeepRoomSetRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$set, $problems] = $this->desk->keep($office, $request->validated('room'), $request->names(), $request->user());

        return $set === null ? $this->refused($problems) : response()->json(['data' => LayoutAnswer::roomSet($set)], 201);
    }

    public function update(RenameRoomSetRequest $request, WorkforceOffice $office, WorkforceRoomSet $set): JsonResponse
    {
        $problems = $this->desk->rename($set, $request->names(), $request->user());

        return $problems === [] ? response()->json(['data' => LayoutAnswer::roomSet($set)]) : $this->refused($problems);
    }

    public function destroy(Request $request, WorkforceOffice $office, WorkforceRoomSet $set): JsonResponse
    {
        $problems = $this->desk->remove($set, $request->user());

        return $problems === [] ? $this->all($office) : $this->refused($problems);
    }

    /** For another office. The answer is the copy, which is read there. */
    public function copy(CopyRoomSetRequest $request, WorkforceOffice $office, WorkforceRoomSet $set): JsonResponse
    {
        [$copy, $problems] = $this->desk->copy($set, $request->integer('office_id'), $request->names(), $request->user());

        return $copy === null ? $this->refused($problems) : response()->json(['data' => ['id' => (int) $copy->id, 'office_id' => (int) $copy->office_id, 'name' => $copy->name_en, 'name_ar' => $copy->name_ar]], 201);
    }

    private function all(WorkforceOffice $office): JsonResponse
    {
        return response()->json(['data' => WorkforceRoomSet::query()->where('office_id', $office->id)->whereNull('archived_at')->with('maker')->orderBy('id')->get()->map(LayoutAnswer::roomSet(...))->all()]);
    }
}
