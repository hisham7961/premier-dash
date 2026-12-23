<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Consolidation\Matching\Documents;
use App\Domain\Consolidation\Matching\MatchDesk;
use App\Domain\Consolidation\Matching\WithEachOther;
use App\Domain\Money\Money;
use App\Models\ConsolidationMatch;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * Two documents beside each other, with what each says and what they differ by.
 *
 * What the mirror holds of them now, not what it held when somebody verified them: a pair whose
 * documents changed since says so, and so does one whose contacts are known better by now. Whoever
 * verifies it sends back the digest of the two as they are shown here.
 */
final readonly class MatchView
{
    public const WITH = ['proposer:id,name,deleted_at', 'decider:id,name,deleted_at'];

    public function __construct(private Documents $documents, private WithEachOther $with) {}

    /**
     * @param  Collection<int, ConsolidationMatch>  $matches  of one group
     * @return list<array<string, mixed>>
     */
    public function all(Collection $matches): array
    {
        $companies = CompaniesNamed::of([...$matches->pluck('seller_company_id'), ...$matches->pluck('buyer_company_id')]);
        $documents = $this->documents->byId([...$matches->pluck('seller_invoice_id'), ...$matches->pluck('buyer_invoice_id')], array_keys($companies));

        $pairs = $matches->mapWithKeys(static fn (ConsolidationMatch $match): array => [
            (int) $match->id => ['sold' => $documents[(int) $match->seller_invoice_id] ?? null, 'bought' => $documents[(int) $match->buyer_invoice_id] ?? null],
        ])->all();
        $whole = array_filter($pairs, static fn (array $pair): bool => $pair['sold'] !== null && $pair['bought'] !== null);
        $with = $whole === [] ? [] : array_combine(array_keys($whole), $this->with->of((int) $matches->first()->consolidation_group_id, array_values($whole)));

        return $matches->map(static function (ConsolidationMatch $match) use ($companies, $pairs, $with): array {
            ['sold' => $sold, 'bought' => $bought] = $pairs[(int) $match->id];
            ['problem' => $problem, 'remark' => $remark] = $with[(int) $match->id] ?? ['problem' => null, 'remark' => null];
            $digest = $sold === null || $bought === null ? null : Documents::digestOf($sold, $bought);
            $isVerified = $match->state === ConsolidationMatch::VERIFIED;
            $changed = $isVerified && ($digest === null || ! hash_equals((string) $match->documents_digest, $digest));

            return [
                'id' => (int) $match->id,
                'state' => GroupWords::one('match_state', $match->state),
                'basis' => GroupWords::one('match_basis', $match->basis),
                'remarks' => GroupWords::all('match_remark', array_values(array_filter([
                    ...array_diff($match->remarks ?? [], MatchDesk::ABOUT_CONTACTS), $problem ?? $remark, $changed ? 'changed_since' : null,
                ]))),
                'counts' => $isVerified && ! $changed && $problem !== WithEachOther::SOMEBODY_ELSE,
                // What verifying it sends back, and whether it takes a note.
                'digest' => $digest,
                'needs_note' => ! $isVerified && $remark !== null,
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
