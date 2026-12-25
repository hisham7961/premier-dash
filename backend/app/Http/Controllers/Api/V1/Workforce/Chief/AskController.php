<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Chief;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Planner;
use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Staff\DepartmentDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Chief\AskRequest;
use App\Http\Support\WorkforcePlanView;
use App\Http\Support\WorkforceProjectView;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** What a plan for a request would look like, before anything is kept, and the ways of working there are. */
final class AskController extends Controller
{
    public function playbooks(Request $request, WorkforceOffice $office, Playbooks $playbooks, DepartmentDesk $desk): JsonResponse
    {
        return response()->json(['data' => WorkforcePlanView::playbooks($playbooks->all(), $desk->activities($office)), 'meta' => ['may' => WorkforceProjectView::mayAsk($office, $request->user())]]);
    }

    public function plan(AskRequest $request, WorkforceOffice $office, Planner $planner): JsonResponse
    {
        return response()->json(['data' => WorkforcePlanView::draft($planner->for($request->validated('request'), ActingFor::person($request->user(), $office), $request->said()), $office)]);
    }
}
