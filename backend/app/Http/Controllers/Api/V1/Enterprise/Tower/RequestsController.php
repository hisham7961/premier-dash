<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Tower;

use App\Domain\Enterprise\Center\EnterpriseScope;
use App\Domain\Enterprise\Tower\RequestsOfTheCenter;
use App\Http\Controllers\Api\V1\Legal\LegalApprovalController;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Http\Support\WaitingChanges;
use App\Models\Approval;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A request of the center, read and answered where whoever is asked can open it. It is the same request as on the page of
 * all requests, which is part of the legal center, and the same gate decides it.
 */
final class RequestsController extends Controller
{
    public function __construct(private readonly LegalApprovalController $approvals, private readonly RequestsOfTheCenter $requests, private readonly WaitingChanges $waiting) {}

    /** The request as it is read everywhere, and beside it, while it waits, the line that stands on a page. */
    public function show(Request $request, int $entity, int $approval): JsonResponse
    {
        return $this->on($request, $approval, function (Approval $asked) use ($request): JsonResponse {
            $answer = $this->approvals->show($request, $asked);
            $told = $answer->getData();
            $told->waiting = $asked->isPending() ? $this->waiting->of([$asked], $request->user()) : [];

            return $answer->setData($told);
        });
    }

    public function approve(Request $request, int $entity, int $approval): JsonResponse
    {
        return $this->on($request, $approval, fn (Approval $asked): JsonResponse => $this->approvals->approve($request, $asked));
    }

    public function reject(Request $request, int $entity, int $approval): JsonResponse
    {
        return $this->on($request, $approval, fn (Approval $asked): JsonResponse => $this->approvals->reject($request, $asked));
    }

    public function withdraw(Request $request, int $entity, int $approval): JsonResponse
    {
        return $this->on($request, $approval, fn (Approval $asked): JsonResponse => $this->approvals->withdraw($request, $asked));
    }

    /** @param  Closure(Approval): JsonResponse  $answer */
    private function on(Request $request, int $id, Closure $answer): JsonResponse
    {
        $asked = $this->requests->one($id, app(EnterpriseScope::class)->company(), $request->user());

        if ($asked === null) {
            return Refusal::notFound('enterprise_tower', 'problems.no_such_request');
        }

        // A refusal is put in the words of what was being decided, which it reads from the address.
        $request->route()?->setParameter('approval', $asked);

        return $answer($asked);
    }
}
