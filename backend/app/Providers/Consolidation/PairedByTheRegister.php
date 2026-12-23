<?php

declare(strict_types=1);

namespace App\Providers\Consolidation;

use App\Domain\Consolidation\Ports\PairsDocuments;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\IntercompanyMatching;
use App\Domain\Legal\CrossBorder\RelatedDealings;
use Illuminate\Support\Facades\DB;

/**
 * Which document of one company is a document of another's, by the rules of the intercompany register.
 *
 * Here because it joins two modules that may not import each other. What somebody already linked on the
 * register comes first and says so. It is still a proposal here: being one dealing for the register is
 * not the same as being taken out of a consolidation.
 */
final class PairedByTheRegister implements PairsDocuments
{
    private const STATES = ['posted' => RelatedDealings::POSTED, 'cancel' => RelatedDealings::CANCELLED];

    public function pairs(array $sold, array $bought, string $from, string $to): array
    {
        $found = IntercompanyMatching::of(self::rows($sold), self::rows($bought), self::linked($sold, $bought), $from, $to);

        return array_values(array_map(
            static fn (array $pair): array => ['sold' => $pair['ours']['id'], 'bought' => $pair['theirs']['id'], 'basis' => (string) $pair['basis'], 'remarks' => $pair['why']],
            array_filter($found, static fn (array $pair): bool => $pair['ours'] !== null && $pair['theirs'] !== null),
        ));
    }

    /**
     * @param  list<array<string, mixed>>  $documents
     * @return list<array<string, mixed>>
     */
    private static function rows(array $documents): array
    {
        return array_map(static fn (array $one): array => ['key' => self::key($one['id']), 'state' => self::STATES[$one['state']] ?? RelatedDealings::DRAFT] + $one, $documents);
    }

    /**
     * What a person linked on the register, whichever of the two companies they stood in.
     *
     * @param  list<array<string, mixed>>  $sold
     * @param  list<array<string, mixed>>  $bought
     * @return list<array{0: string, 1: string, 2: int}>
     */
    private static function linked(array $sold, array $bought): array
    {
        [$ours, $theirs] = [array_column($sold, 'id'), array_column($bought, 'id')];
        $links = [];

        foreach ([['invoice_id', 'counterparty_invoice_id'], ['counterparty_invoice_id', 'invoice_id']] as [$here, $there]) {
            // Under a relation that stands today. What was linked under one that was taken back went with it.
            $said = DB::table('intercompany_links as l')
                ->join('intercompany_relationships as r', 'r.id', '=', 'l.intercompany_relationship_id')
                ->where('r.state', CrossBorderVocabulary::RELATIONSHIP_IN_FORCE)
                ->whereIn('l.'.$here, $ours)->whereIn('l.'.$there, $theirs)
                ->orderBy('l.id')
                ->get(['l.id', 'l.'.$here, 'l.'.$there]);

            foreach ($said as $link) {
                $links[] = [self::key((int) $link->{$here}), self::key((int) $link->{$there}), (int) $link->id];
            }
        }

        return $links;
    }

    private static function key(int $document): string
    {
        return 'document:'.$document;
    }
}
