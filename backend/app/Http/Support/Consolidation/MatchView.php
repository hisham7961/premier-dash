<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Consolidation\Matching\Documents;
use App\Domain\Money\Money;
use App\Models\ConsolidationMatch;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Two documents beside each other, with what each says and what they differ by.
 *
 * What the mirror holds of them now, not what it held when somebody verified them: a pair whose
 * documents changed since says so.
 */
final readonly class MatchView
{
    public const WITH = ['proposer:id,name,deleted_at', 'decider:id,name,deleted_at'];

    public function __construct(private Documents $documents) {}

    /**
     * @param  Collection<int, ConsolidationMatch>  $matches
     * @return list<array<string, mixed>>
     */
    public function all(Collection $matches): array
    {
        $companies = CompaniesNamed::of([...$matches->pluck('seller_company_id'), ...$matches->pluck('buyer_company_id')]);
        $documents = $this->documents->byId([...$matches->pluck('seller_invoice_id'), ...$matches->pluck('buyer_invoice_id')], array_keys($companies));

        return $matches->map(static function (ConsolidationMatch $match) use ($companies, $documents): array {
            $sold = $documents[(int) $match->seller_invoice_id] ?? null;
            $bought = $documents[(int) $match->buyer_invoice_id] ?? null;
            $changed = $match->state === ConsolidationMatch::VERIFIED && ($sold === null || $bought === null || ! hash_equals((string) $match->documents_digest, Documents::digestOf($sold, $bought)));

            return [
                'id' => (int) $match->id,
                'state' => GroupWords::one('match_state', $match->state),
                'basis' => GroupWords::one('match_basis', $match->basis),
                'remarks' => GroupWords::all('match_remark', [...$match->remarks ?? [], ...$changed ? ['changed_since'] : []]),
                'counts' => $match->state === ConsolidationMatch::VERIFIED && ! $changed,
                'sold' => self::document($sold, $companies),
                'bought' => self::document($bought, $companies),
                'difference' => self::difference($sold, $bought),
                'proposed_by' => $match->proposer?->name,
                'decided_by' => $match->decider?->name,
                'decided_at' => $match->decided_at?->toIso8601String(),
                'decision_note' => $match->decision_note,
            ];
        })->values()->all();
    }

    /**
     * @param  array<string, mixed>|null  $one
     * @param  array<int, array<string, mixed>>  $companies
     * @return array<string, mixed>|null
     */
    public static function document(?array $one, array $companies): ?array
    {
        if ($one === null) {
            return null;
        }

        $amount = static fn (string $amount): Metric => Metric::ok(Money::of($amount, $one['currency']));

        return [
            'id' => $one['id'],
            'company' => $companies[$one['company']] ?? null,
            'kind' => GroupWords::one('document', $one['type']),
            'name' => $one['name'],
            'reference' => $one['reference'],
            'partner' => $one['partner'],
            'on' => $one['on'],
            'is_posted' => Documents::isPosted($one),
            'untaxed' => $amount($one['untaxed']),
            'tax' => $amount($one['tax']),
            'total' => $amount($one['total']),
        ];
    }

    /**
     * What the invoice is for and the bill is not, before tax, which each side keeps for itself.
     *
     * Two currencies have no difference until each is taken at a rate, and that is the report's to do.
     *
     * @param  array<string, mixed>|null  $sold
     * @param  array<string, mixed>|null  $bought
     */
    private static function difference(?array $sold, ?array $bought): ?Metric
    {
        if ($sold === null || $bought === null || $sold['currency'] !== $bought['currency']) {
            return null;
        }

        return Metric::ok(Money::of(BigDecimal::of($sold['untaxed'])->minus($bought['untaxed']), $sold['currency']));
    }
}
