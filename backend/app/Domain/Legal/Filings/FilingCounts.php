<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\Jurisdiction;
use App\Models\LegalFiling;
use Illuminate\Database\Eloquent\Builder;

/**
 * How many filings each company has, and how many of them are still to be handed in.
 *
 * A number of filings and never an amount, so companies whose books lie in different accounts may
 * stand beside each other here.
 */
final class FilingCounts
{
    /**
     * @param  list<int>  $entityIds
     * @param  int|null  $place  only what is filed there or in a part of it
     * @return array<int, array{total: int, to_hand_in: int}> every company that was asked about, those with none as well
     */
    public static function ofEach(array $entityIds, ?int $place = null): array
    {
        $rows = LegalFiling::query()
            ->whereIn('legal_entity_id', $entityIds)
            ->when($place !== null, static fn (Builder $filings): Builder => $filings->whereHas(
                'obligation', static fn (Builder $duty): Builder => $duty->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $place)),
            ))
            ->toBase()
            ->selectRaw('legal_entity_id, count(*) as total, count(*) filter (where status not in ('.implode(', ', array_fill(0, count(LegalFiling::FILED), '?')).')) as to_hand_in', LegalFiling::FILED)
            ->groupBy('legal_entity_id')
            ->get()
            ->keyBy('legal_entity_id');
        $each = [];

        foreach ($entityIds as $id) {
            $each[$id] = ['total' => (int) ($rows->get($id)->total ?? 0), 'to_hand_in' => (int) ($rows->get($id)->to_hand_in ?? 0)];
        }

        return $each;
    }
}
