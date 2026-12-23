<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxReconciliation;
use App\Domain\Reporting\Statements\LiquidityJournals;
use App\Domain\Reporting\Statements\RecordedTax;
use App\Domain\Reporting\Statements\TaxWorkingPaper;
use App\Http\Controllers\Controller;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\User;
use App\Providers\Legal\OwnBooksClose;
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
    /** How many entries a line of the working paper names before it points at the register. */
    private const RECORDS_NAMED = 20;

    /** What each bank and cash journal holds in the ledger, what nothing has been matched to, and what the bank's statement says beside it. */
    public function bankAndCash(Request $request, ClosingPeriod $period, LiquidityJournals $liquidity): JsonResponse
    {
        if ($period->book()->isOwn()) {
            return response()->json(['data' => OwnBooksClose::bankAndCash()]);
        }

        [$company, $from, $to] = $this->bookOf($period);

        if (! $this->user($request)->hasPermission(Permissions::FINANCE_VIEW_BANK_BALANCES)) {
            return response()->json(['data' => [
                'state' => 'unavailable',
                'reason_code' => Unavailable::NOT_PERMITTED,
                'reason' => 'Bank and cash balances are shown to people who may see bank balances.',
                'reason_ar' => 'تظهر أرصدة البنوك والنقد لمن يملك صلاحية عرض الأرصدة البنكية.',
                'currency' => null,
                'journals' => [],
                'statements' => null,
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
        if ($period->book()->isOwn()) {
            return response()->json(['data' => OwnBooksClose::tax($period->legalEntity, (string) $period->period_start?->toDateString(), (string) $period->period_end?->toDateString())]);
        }

        [$company, $from, $to] = $this->bookOf($period);

        return response()->json(['data' => $reconciliation->of(
            $company,
            $from,
            $to,
            $recorded->of($company, $from, $to),
            TaxDisclosure::visibleTo($this->user($request)),
        )]);
    }

    /**
     * The working behind the period's tax. The register of every entry is the report of the same name;
     * a line here names the first of its entries and says how many there are.
     */
    public function taxWorkingPaper(Request $request, ClosingPeriod $period, TaxWorkingPaper $papers): JsonResponse
    {
        if ($period->book()->isOwn()) {
            return self::withoutLines(OwnBooks::doNotSay(OwnBooks::TAXES));
        }

        [$company, $from, $to] = $this->bookOf($period);
        $may = TaxDisclosure::visibleTo($this->user($request));

        if (! $may->recorded) {
            return self::withoutLines($may->withheldFromTheRecord());
        }

        $paper = $papers->of($company, $from, $to);
        $missing = $paper['unavailable'];

        return response()->json(['data' => [
            'state' => $missing === null ? 'ok' : 'unavailable',
            'reason_code' => $missing?->reason,
            'reason' => $missing?->detail,
            'reason_ar' => $missing?->detailAr,
            'currency' => $paper['currency'],
            'declared' => $paper['declared'],
            'lines' => array_map(static fn (array $line): array => [
                ...$line,
                'records' => array_slice($line['records'], 0, self::RECORDS_NAMED),
                'records_are' => TaxWorkingPaper::RECORDS,
            ], $paper['lines']),
            'totals' => $paper['totals'],
            'lines_agree_with_totals' => $paper['lines_agree_with_totals'],
            // Where every entry is listed one by one, over the same days.
            'register' => ['report' => 'tax_working_paper', 'from' => $from, 'to' => $to],
        ]]);
    }

    /** A working paper that cannot be drawn, and why. */
    private static function withoutLines(Metric $why): JsonResponse
    {
        return response()->json(['data' => [
            'state' => 'unavailable',
            'reason_code' => $why->reason,
            'reason' => $why->detail,
            'reason_ar' => $why->detailAr,
            'currency' => null,
            'lines' => [],
            'totals' => null,
            'lines_agree_with_totals' => null,
            'register' => null,
        ]]);
    }

    /** @return array{0: Company, 1: string, 2: string} */
    private function bookOf(ClosingPeriod $period): array
    {
        return [
            $period->company,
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
