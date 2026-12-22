<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxReconciliation;
use App\Domain\Reporting\Statements\LiquidityJournals;
use App\Domain\Reporting\Statements\RecordedTax;
use App\Http\Controllers\Controller;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The figures an accountant reads against the ledger before signing a period.
 *
 * Composed here because the books are read by one module and the rules by another. Neither answer
 * is stored: a signed copy of both is kept with the approval, and this is how they stand now.
 */
class ClosingFiguresController extends Controller
{
    /** What each bank and cash journal holds in the ledger, and what nothing has been matched to. */
    public function bankAndCash(Request $request, ClosingPeriod $period, LiquidityJournals $liquidity): JsonResponse
    {
        [$company, $from, $to] = $this->bookOf($period);

        if (! $this->user($request)->hasPermission(Permissions::FINANCE_VIEW_BANK_BALANCES)) {
            return response()->json(['data' => [
                'state' => 'unavailable',
                'reason_code' => Unavailable::NOT_PERMITTED,
                'reason' => 'Bank and cash balances are shown to people who may see bank balances.',
                'reason_ar' => 'تظهر أرصدة البنوك والنقد لمن يملك صلاحية عرض الأرصدة البنكية.',
                'currency' => null,
                'journals' => [],
                'what_this_is' => null,
            ]]);
        }

        return response()->json(['data' => $liquidity->of($company, $from, $to)]);
    }

    /** The tax these books recorded beside the tax the approved rules work out to. */
    public function tax(
        Request $request,
        ClosingPeriod $period,
        RecordedTax $recorded,
        TaxReconciliation $reconciliation,
    ): JsonResponse {
        [$company, $from, $to] = $this->bookOf($period);

        return response()->json(['data' => $reconciliation->of(
            $company,
            $from,
            $to,
            $recorded->of($company, $from, $to),
            TaxDisclosure::visibleTo($this->user($request)),
        )]);
    }

    /** @return array{0: Company, 1: string, 2: string} */
    private function bookOf(ClosingPeriod $period): array
    {
        return [
            Company::query()->findOrFail($period->company_id),
            (string) $period->period_start?->toDateString(),
            (string) $period->period_end?->toDateString(),
        ];
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
