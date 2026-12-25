<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Office;

use App\Domain\Workforce\Office\Houses;
use App\Domain\Workforce\Office\PictureWords;
use App\Domain\Workforce\Office\Projection;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Office\WhatChangedRequest;
use App\Http\Resources\Workforce\FigureAnswer;
use App\Http\Support\Refusal;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The office as it is seen: whole, what changed since, one of those who work there, and the houses side by side. It only reads. */
final class PictureController extends Controller
{
    public function __construct(private readonly Projection $projection) {}

    public function now(Request $request, WorkforceOffice $office): JsonResponse
    {
        return $this->told($this->projection->now($office, $request->user()));
    }

    public function after(WhatChangedRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->told($this->projection->after($office, $request->user(), $request->integer('after'), $request->validated('known')));
    }

    public function figure(Request $request, WorkforceOffice $office, string $who, FigureAnswer $answer): JsonResponse
    {
        $told = $answer->whole($who, $office, $request->user());

        return $told === null ? Refusal::notFound(PictureWords::WORDS) : $this->told($told);
    }

    /** The offices this reader may enter, so many at a time, each by its name whichever companies the reader looks at now. That there are others is not said. */
    public function houses(Request $request, OfficeContext $offices, Houses $houses): JsonResponse
    {
        $page = WorkforceOffice::query()->whereKey($offices->ids())->with(['members', 'legalEntity' => static fn ($company) => $company->withoutGlobalScopes()])->orderByRaw("case when kind = 'group' then 0 else 1 end")->orderBy('id')->paginate((int) config('premier.workforce.picture.houses'));

        return response()->json(['data' => $houses->of($page->items(), $request->user()), 'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'as_of' => now()->utc()->toIso8601ZuluString()]]);
    }

    /** @param  array<string, mixed>  $what */
    private function told(array $what): JsonResponse
    {
        // An answer of this moment and of this reader: nothing between here and the page may keep it.
        return response()->json(['data' => $what])->header('Cache-Control', 'no-store, private');
    }
}
