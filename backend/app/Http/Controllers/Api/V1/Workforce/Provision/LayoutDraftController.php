<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Provision;

use App\Domain\Workforce\Office\LayoutDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Provision\BeginDraftRequest;
use App\Http\Requests\Workforce\Provision\DropDraftRequest;
use App\Http\Requests\Workforce\Provision\PublishDraftRequest;
use App\Http\Requests\Workforce\Provision\WriteDraftRequest;
use App\Http\Resources\Workforce\LayoutAnswer;
use App\Http\Support\Refusal;
use App\Models\WorkforceLayout;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The draft of whoever asks. Everybody has their own, and nobody reads that of another. */
final class LayoutDraftController extends Controller
{
    use TellsTheHouse;

    public function __construct(private readonly LayoutDesk $desk, private readonly LayoutAnswer $answer) {}

    public function show(Request $request, WorkforceOffice $office): JsonResponse
    {
        $draft = $this->desk->draftOf($office, $request->user());

        return $draft === null ? $this->none() : response()->json(['data' => $this->answer->draft($draft, $office)]);
    }

    public function begin(BeginDraftRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$draft, $problems] = $this->desk->begin($office, $request->validated('from'), $request->user());

        return $draft === null ? $this->refused($problems) : response()->json(['data' => $this->answer->draft($draft, $office)], $draft->wasRecentlyCreated ? 201 : 200);
    }

    public function write(WriteDraftRequest $request, WorkforceOffice $office): JsonResponse
    {
        $draft = $this->desk->draftOf($office, $request->user());

        if ($draft === null) {
            return $this->none();
        }

        $problems = $this->desk->write($draft, $request->array('layout'), $request->integer('lock_version'), $request->user());

        return $problems !== [] ? $this->refused($problems) : response()->json(['data' => $this->answer->draft($draft, $office)]);
    }

    public function drop(DropDraftRequest $request, WorkforceOffice $office): JsonResponse
    {
        $draft = $this->desk->draftOf($office, $request->user());

        return $draft === null ? $this->none() : $this->house($this->desk->drop($draft, $request->integer('lock_version'), $request->user()), $request, $office, $this->answer);
    }

    public function publish(PublishDraftRequest $request, WorkforceOffice $office): JsonResponse
    {
        $draft = $this->desk->draftOf($office, $request->user());

        return $draft === null ? $this->none() : $this->house($this->desk->publish($draft, $request->integer('lock_version'), $request->validated('seen'), $request->validated('note'), $request->user()), $request, $office, $this->answer);
    }

    private function none(): JsonResponse
    {
        return Refusal::notFound(LayoutAnswer::WORDS, 'no_draft');
    }
}
