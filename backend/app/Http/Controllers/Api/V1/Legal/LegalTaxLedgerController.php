<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Tax\TaxLedger;
use App\Http\Controllers\Controller;
use App\Models\Approval;
use App\Models\Currency;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the three tax registers' controllers share: the shapes in and the answers out.
 *
 * Provisions, credits and period results are one lifecycle in {@see TaxLedger}, so what may be sent
 * to one and what comes back is said once. Each register keeps its own controller and its own
 * routes, because the row a route binds has to be that register's.
 *
 * ## Three authorities, because three different things are being done
 *
 * Reading costs `legal.view_financial_exposure`, which is what `TaxPosition` charges for
 * `tax_estimated`. Each of these is the same kind of disclosure — a figure this business has put
 * against an unsettled liability — so it costs the same thing rather than a new grant nobody has
 * assigned to anybody.
 *
 * Proposing costs `legal.manage_obligations`. A proposal carries nothing until it is approved.
 *
 * Deciding costs `legal.approve_actions`, the permission {@see ApprovalOperation} names for each of
 * the three operations. The two are different grants so that a business *can* give them to different
 * people. Nothing here requires it to: somebody holding both may approve what they proposed, which
 * is the choice the catalogue records and the reason a single-owner business can keep its own books.
 *
 * ## A write answers with the row it wrote and nothing else
 *
 * The grant to propose is not the grant to read. A proposal that answered with the register would
 * hand every figure on it to somebody the read route turns away.
 *
 * ## Approving is two calls
 *
 * Ask for the approval, then spend it. The gate is the only writer of `approvals` and the only
 * thing that leaves an audit row, and an endpoint that requested and consumed in one breath would
 * be an approval nobody could have refused.
 */
abstract class LegalTaxLedgerController extends Controller
{
    /** The widest figure `numeric(20,6)` holds. Past it the database answers with an error. */
    private const WIDEST = '99999999999999.999999';

    /** The sentence that opens a refusal from this register. */
    abstract protected function refusal(): string;

    /**
     * The taxes this register accepts.
     *
     * @return list<string>
     */
    abstract protected function taxes(): array;

    /**
     * What a proposal and a revision both have to say: the figure and what supports it.
     *
     * @return array<string, list<mixed>>
     */
    abstract protected function claimRules(): array;

    /** @return array<string, mixed> */
    protected function proposal(Request $request): array
    {
        return $request->validate([
            'jurisdiction_id' => ['required', 'integer', 'exists:jurisdictions,id'],
            'tax_type' => ['required', 'string', 'in:'.implode(',', $this->taxes())],
            'period_from' => ['required', 'date_format:Y-m-d'],
            'period_to' => ['required', 'date_format:Y-m-d', 'after_or_equal:period_from'],
            ...$this->claimRules(),
        ]);
    }

    /**
     * A revision answers the same question as the entry it revises, so it need not repeat it.
     *
     * The four that make up the question are let through rather than dropped. One that differs from
     * the original's is refused by name in the engine, where a client that sent a new period
     * learns it was not used instead of believing it was.
     *
     * @return array<string, mixed>
     */
    protected function revision(Request $request): array
    {
        return $request->validate([
            'jurisdiction_id' => ['sometimes', 'integer'],
            'tax_type' => ['sometimes', 'string'],
            'period_from' => ['sometimes', 'date_format:Y-m-d'],
            'period_to' => ['sometimes', 'date_format:Y-m-d'],
            ...$this->claimRules(),
        ]);
    }

    /**
     * A figure this register can store, exactly.
     *
     * Six places and fourteen digits, because that is what the column holds: a seventh place would
     * be rounded away without anybody being told, and a fifteenth digit is a 500.
     *
     * @return list<string>
     */
    protected function figureRules(bool $signed = false): array
    {
        return ['required', 'decimal:0,6', 'min:'.($signed ? '-'.self::WIDEST : '0'), 'max:'.self::WIDEST];
    }

    /** @return list<mixed> */
    protected function currencyRules(): array
    {
        return ['required', ...Currency::codeRules()];
    }

    /**
     * The sentence a figure rests on.
     *
     * With a floor and no default. Nothing else on these rows says where the number came from, so a
     * blank or templated basis would let one into the accounts with nothing behind it. The engine
     * holds the same floor, so a caller that is not this route meets it too.
     *
     * @return list<string>
     */
    protected function basisRules(): array
    {
        return ['required', 'string', 'min:12', 'max:4000'];
    }

    protected function approvalId(Request $request): int
    {
        return (int) $request->validate(['approval_id' => ['required', 'integer']])['approval_id'];
    }

    /** Why a carried figure should come off, as it will be shown to whoever decides. */
    protected function reason(Request $request): string
    {
        return (string) $request->validate(['reason' => ['required', 'string', 'min:12', 'max:2000']])['reason'];
    }

    protected function note(Request $request): string
    {
        return (string) $request->validate(['note' => ['required', 'string', 'min:12', 'max:2000']])['note'];
    }

    /**
     * The row that was written, by its id and where it now stands.
     *
     * @param  array{0: ?Model, 1: list<string>}  $answer
     */
    protected function written(array $answer, int $status): JsonResponse
    {
        [$entry, $problems] = $answer;

        if ($entry === null) {
            return $this->refused($problems);
        }

        return response()->json([
            'data' => ['id' => (int) $entry->getKey(), 'status' => (string) $entry->getAttribute('status')],
        ], $status);
    }

    /** @param  array{0: ?Approval, 1: list<string>}  $answer */
    protected function requested(array $answer, int $status): JsonResponse
    {
        [$approval, $problems] = $answer;

        if ($approval === null) {
            return $this->refused($problems);
        }

        return response()->json(['data' => ['approval_id' => (int) $approval->id]], $status);
    }

    /** @param  list<string>  $problems */
    private function refused(array $problems): JsonResponse
    {
        return response()->json(['message' => $this->refusal(), 'problems' => $problems], 422);
    }
}
