<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Http\Controllers\Api\V1\Legal\LegalApprovalController;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\Approval;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * A change of a company's tax settings that waits, decided on the page it was asked on.
 *
 * It is the same request as on the approvals page, and the same gate decides it. That page is part of the
 * compliance centre and shows the companies in view. This one is reached by whoever works with tax and has
 * nothing to do in the centre, for any company they hold.
 */
final class TaxChangeController extends Controller
{
    public function __construct(
        private readonly LegalApprovalController $approvals,
        private readonly ReadableBooks $books,
    ) {}

    public function show(Request $request, int $approval): JsonResponse
    {
        return $this->on($request, $approval, fn (Approval $asked): JsonResponse => $this->approvals->show($request, $asked));
    }

    public function approve(Request $request, int $approval): JsonResponse
    {
        return $this->on($request, $approval, fn (Approval $asked): JsonResponse => $this->approvals->approve($request, $asked));
    }

    public function reject(Request $request, int $approval): JsonResponse
    {
        return $this->on($request, $approval, fn (Approval $asked): JsonResponse => $this->approvals->reject($request, $asked));
    }

    public function withdraw(Request $request, int $approval): JsonResponse
    {
        return $this->on($request, $approval, fn (Approval $asked): JsonResponse => $this->approvals->withdraw($request, $asked));
    }

    /** @param  Closure(Approval): JsonResponse  $answer */
    private function on(Request $request, int $id, Closure $answer): JsonResponse
    {
        return $this->books->opened(null, static function () use ($request, $id, $answer): JsonResponse {
            $asked = self::one($id);

            if ($asked === null) {
                return Refusal::notFound('company_tax');
            }

            // A refusal is put in the words of what was being decided, which it reads from the address.
            $request->route()?->setParameter('approval', $asked);

            return $answer($asked);
        });
    }

    /** One such request, within the companies that are open. */
    public static function one(int $id): ?Approval
    {
        return Approval::query()->forOperation(ApprovalOperation::TAX_SETTINGS_CHANGE)->find($id);
    }
}
