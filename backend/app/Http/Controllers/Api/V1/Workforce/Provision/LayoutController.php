<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Provision;

use App\Domain\Workforce\Office\LayoutDesk;
use App\Domain\Workforce\Office\LayoutDiff;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Provision\CharacterRequest;
use App\Http\Requests\Workforce\Provision\CompareRequest;
use App\Http\Requests\Workforce\Provision\ExchangeRequest;
use App\Http\Requests\Workforce\Provision\GoBackRequest;
use App\Http\Requests\Workforce\Provision\ModeRequest;
use App\Http\Requests\Workforce\Provision\SeatRequest;
use App\Http\Resources\Workforce\LayoutAnswer;
use App\Http\Support\Refusal;
use App\Models\WorkforceLayout;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The house of one office: how it stands, who sits where, its versions, and what goes on by itself. */
final class LayoutController extends Controller
{
    use TellsTheHouse;

    public function __construct(private readonly LayoutDesk $desk, private readonly LayoutAnswer $answer) {}

    public function show(Request $request, WorkforceOffice $office): JsonResponse
    {
        return response()->json(['data' => $this->answer->whole($office, $request->user())]);
    }

    public function choices(WorkforceOffice $office): JsonResponse
    {
        return response()->json(['data' => LayoutAnswer::choices()]);
    }

    public function versions(WorkforceOffice $office): JsonResponse
    {
        $page = WorkforceLayout::query()->where('office_id', $office->id)->whereNotNull('number')->with('maker')->orderByDesc('number')->paginate(20);

        return response()->json(['data' => $page->getCollection()->map(LayoutAnswer::version(...))->all(), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total()]]);
    }

    public function version(WorkforceOffice $office, int $number): JsonResponse
    {
        $version = $this->desk->version($office, $number);

        return $version === null ? Refusal::notFound(LayoutAnswer::WORDS) : response()->json(['data' => $this->answer->before($version, $office)]);
    }

    public function compare(CompareRequest $request, WorkforceOffice $office): JsonResponse
    {
        $from = $this->desk->version($office, $request->integer('from'));
        $to = $this->desk->version($office, $request->integer('to'));

        if ($from === null || $to === null) {
            return Refusal::notFound(LayoutAnswer::WORDS);
        }

        return response()->json(['data' => ['from' => $this->answer->before($from, $office), 'to' => $this->answer->before($to, $office)] + LayoutDiff::between($from->body, $to->body)]);
    }

    public function goBack(GoBackRequest $request, WorkforceOffice $office, int $number): JsonResponse
    {
        return $this->desk->version($office, $number) === null
            ? Refusal::notFound(LayoutAnswer::WORDS)
            : $this->house($this->desk->goBack($office, $number, $request->integer('seen'), $request->validated('note'), $request->user()), $request, $office, $this->answer);
    }

    public function keep(ModeRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->house($this->desk->keep($office, $request->validated('scope'), $request->validated('id'), $request->boolean('by_hand'), $request->integer('seen'), $request->user()), $request, $office, $this->answer);
    }

    public function character(CharacterRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->house($this->desk->build($office, $request->safe()->only(['stone', 'wood', 'accent']), $request->integer('seen'), $request->user()), $request, $office, $this->answer);
    }

    public function seat(SeatRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->house($this->desk->seat($office, $request->validated('who'), $request->validated('seat'), $request->user()), $request, $office, $this->answer);
    }

    public function exchange(ExchangeRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->house($this->desk->exchange($office, $request->validated('who'), $request->validated('with'), $request->user()), $request, $office, $this->answer);
    }
}
