<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Matching\Documents;
use App\Domain\Consolidation\Matching\KnownPartners;
use App\Models\ConsolidationMatch;
use App\Models\Scopes\ConsolidationScope;

/**
 * The dealings between the companies of one report: which are verified and still hold, and how many
 * documents of each company are still in the figures though the other side is in them too.
 */
final readonly class IntercompanyDealings
{
    public function __construct(private Documents $documents, private KnownPartners $partners) {}

    /**
     * @param  list<int>  $companyIds  the companies in the lines of the report
     * @return array{standing: list<array{match: ConsolidationMatch, sold: array<string, mixed>, bought: array<string, mixed>}>, companies: array<int, array{verified: int, waiting: int, changed: int, left_in: int}>}
     */
    public function among(int $groupId, array $companyIds, string $from, string $to): array
    {
        $matches = ConsolidationMatch::query()->withoutGlobalScope(ConsolidationScope::class)
            ->where('consolidation_group_id', $groupId)
            ->whereIn('seller_company_id', $companyIds)->whereIn('buyer_company_id', $companyIds)
            ->orderBy('id')->get()->groupBy('state');
        $verified = $matches->get(ConsolidationMatch::VERIFIED, collect());
        $waiting = $matches->get(ConsolidationMatch::CANDIDATE, collect());
        $documents = [];

        foreach ($verified->concat($waiting)->chunk(500) as $some) {
            $documents += $this->documents->byId([...$some->pluck('seller_invoice_id'), ...$some->pluck('buyer_invoice_id')], $companyIds);
        }

        [$standing, $changed] = Eliminations::standing($verified, $documents);
        // Nothing dated after the last day is in the figures, so nothing of it is taken out of them.
        $standing = array_values(array_filter($standing, static fn (array $one): bool => $one['sold']['on'] <= $to || $one['bought']['on'] <= $to));
        $counts = array_fill_keys($companyIds, ['verified' => 0, 'waiting' => 0, 'changed' => 0, 'left_in' => 0]);
        $settled = $open = [];

        foreach ($standing as $one) {
            foreach (['sold', 'bought'] as $side) {
                $settled[$one[$side]['id']] = true;
                $counts[$one[$side]['company']]['verified'] += self::within($one[$side], $from, $to) ? 1 : 0;
            }
        }

        foreach (['waiting' => $waiting, 'changed' => $changed] as $why => $some) {
            foreach ($some as $match) {
                foreach ([[$match->seller_company_id, $match->seller_invoice_id], [$match->buyer_company_id, $match->buyer_invoice_id]] as [$company, $id]) {
                    $document = $documents[(int) $id] ?? null;

                    if ($document !== null && self::within($document, $from, $to) && ! isset($settled[(int) $id])) {
                        $counts[(int) $company][$why]++;
                        $open[(int) $company][(int) $id] = true;
                    }
                }
            }
        }

        foreach ($this->partners->among($companyIds) as $company => $known) {
            foreach ($this->documents->inside($company, $known, [...Documents::SOLD, ...Documents::BOUGHT], $from, $to) as $document) {
                if (Documents::isPosted($document) && ! isset($settled[$document['id']])) {
                    $open[$company][$document['id']] = true;
                }
            }

            $counts[$company]['left_in'] = count($open[$company] ?? []);
        }

        return ['standing' => $standing, 'companies' => $counts];
    }

    /** @param  array<string, mixed>  $document */
    private static function within(array $document, string $from, string $to): bool
    {
        return Documents::isPosted($document) && $document['on'] >= $from && $document['on'] <= $to;
    }
}
