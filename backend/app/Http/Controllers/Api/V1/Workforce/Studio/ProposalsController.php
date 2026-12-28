<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Studio;

use App\Domain\Access\Permissions;
use App\Domain\Support\ReadOnce;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Studio\ProposalAnswers;
use App\Domain\Workforce\Studio\Proposals;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Studio\PutAsideRequest;
use App\Http\Requests\Workforce\Studio\RenewRequest;
use App\Http\Resources\Workforce\StudioAnswer;
use App\Models\User;
use App\Models\WorkforceOffice;
use App\Models\WorkforceStaffingProposal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Which staff the office could do with, as it is known at this moment. To take one up is to make the employee, at the address of employees. */
final class ProposalsController extends Controller
{
    use TellsTheStudio;

    public function __construct(private readonly Proposals $proposals, private readonly ProposalAnswers $answers, private readonly StudioAnswer $answer, private readonly OfficeClock $clock) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        return $this->after([], $office, $request->user());
    }

    public function putAside(PutAsideRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->after($this->answers->putAside($office, $request->validated('key'), $request->validated('because'), $request->user()), $office, $request->user());
    }

    public function renew(RenewRequest $request, WorkforceOffice $office): JsonResponse
    {
        return $this->after($this->answers->renew($office, $request->validated('key'), $request->user()), $office, $request->user());
    }

    public function takeBack(Request $request, WorkforceOffice $office, WorkforceStaffingProposal $answer): JsonResponse
    {
        return $this->after($this->answers->takeBack($office, $answer, $request->user()), $office, $request->user());
    }

    /** @param  list<string>  $problems */
    private function after(array $problems, WorkforceOffice $office, User $reader): JsonResponse
    {
        if ($problems !== []) {
            return $this->refused($problems);
        }

        $may = OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_STAFF, $office);
        $aside = $this->answers->aside($office);
        $open = array_values(array_filter($this->proposals->in($office, $reader), static fn (array $one): bool => ! ProposalAnswers::isAside($one, $aside->get($one['key']))));

        ReadOnce::isGoingOn() && StudioAnswer::staff(array_merge(...array_map(static fn (array $one): array => [...$one['deployments'], ...$one['instead']['here']], array_slice($open, 0, Proposals::MOST))));

        return response()->json(['data' => [
            'as_of' => $this->clock->today($office)->toDateString(),
            'proposals' => array_map(fn (array $one): array => $this->answer->proposal($one) + ['may' => $may ? [...([Proposals::APPOINT => ['begin'], Proposals::RENEW => ['renew']][$one['kind']] ?? []), 'put_aside'] : [], 'was_put_aside' => $aside->has($one['key'])], array_slice($open, 0, Proposals::MOST)),
            // Those that weigh less, by number alone.
            'more' => max(0, count($open) - Proposals::MOST),
            'put_aside' => $aside->values()->map(static fn (WorkforceStaffingProposal $one): array => StudioAnswer::aside($one, $may))->all(),
        ]]);
    }
}
