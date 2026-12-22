<?php

declare(strict_types=1);

namespace App\Domain\Legal\Expansion;

use App\Domain\Legal\Modules\Records\Places;
use App\Models\ExpansionFact;

/**
 * What selling into the study's own markets requires — V4 §19 R19.14.
 *
 * *"Compute the import/export and domestic/international-sales dimensions against the study's
 * declared target markets, so a jurisdiction's result changes when the markets change, and name the
 * market that triggers each requirement."*
 *
 * Both clauses matter, and the second is the one that makes the first useful. A cell that listed
 * every trade requirement a jurisdiction has would be the same list for every study, and a reader
 * comparing two places would be comparing two complete legal systems rather than two answers to
 * their own question. So the requirements are filtered to the markets this study declares — and each
 * surviving one NAMES the market that triggered it, because "a certificate of origin is required"
 * is actionable only once you know which destination requires it.
 *
 * ## A requirement with no market applies to all of them
 *
 * Most trade requirements are about the jurisdiction rather than the destination: an import licence
 * is needed to import at all. Those carry no market and are kept whatever the study declares — a
 * filter that dropped them would publish a comparison in which a jurisdiction requiring an import
 * licence appeared to require nothing.
 *
 * ## And an unmatched requirement is not deleted; it is set aside and counted
 *
 * A requirement naming a market the study does not target is not relevant to this question, but it
 * is relevant to the owner's next question. It is counted in `set_aside` with the markets it names,
 * so a reader widening their markets can see there is more to read rather than discovering it by
 * changing the study and watching the cell grow.
 */
final class MarketRequirements
{
    /** The dimensions whose content is filtered by the study's declared markets. */
    public const MARKET_DEPENDENT = [
        ExpansionDimension::IMPORT_EXPORT,
        ExpansionDimension::DOMESTIC_AND_INTERNATIONAL_SALES,
    ];

    /**
     * Narrow one trade cell to the study's own markets.
     *
     * @return array{requirements: list<array<string, mixed>>, set_aside: int, set_aside_markets: list<string>, set_aside_named: list<array{code: string, name: string, name_ar: string}>, markets: list<string>}|null
     */
    public function for(string $dimension, ?ExpansionFact $fact, ExpansionProfile $profile): ?array
    {
        if (! in_array($dimension, self::MARKET_DEPENDENT, true)) {
            return null;
        }

        if (! $fact instanceof ExpansionFact) {
            return [
                'requirements' => [],
                'set_aside' => 0,
                'set_aside_markets' => [],
                'set_aside_named' => [],
                'markets' => $profile->targetMarkets,
            ];
        }

        $kept = [];
        $setAside = 0;
        $setAsideMarkets = [];

        foreach ($this->requirementsOf($fact) as $requirement) {
            $markets = $requirement['markets'];

            if ($markets === []) {
                /*
                 * About the jurisdiction rather than the destination — an import licence is needed
                 * to import at all. Kept whatever the study declares: a filter that dropped these
                 * would publish a comparison in which a jurisdiction requiring an import licence
                 * appeared to require nothing.
                 */
                $kept[] = [...$requirement, 'triggered_by' => null, 'triggered_by_named' => [], 'applies_to_all_markets' => true];

                continue;
            }

            $triggered = array_values(array_intersect($markets, $profile->targetMarkets));

            if ($triggered === []) {
                // Not relevant to this question, but relevant to the owner's next one. Counted with
                // the markets it names, so widening the markets is an informed decision rather than
                // a discovery.
                $setAside++;
                $setAsideMarkets = array_values(array_unique([...$setAsideMarkets, ...$markets]));

                continue;
            }

            $kept[] = [
                ...$requirement,
                'triggered_by' => $triggered,
                'triggered_by_named' => array_map(Places::named(...), $triggered),
                'applies_to_all_markets' => false,
            ];
        }

        sort($setAsideMarkets);

        return [
            'requirements' => $kept,
            'set_aside' => $setAside,
            'set_aside_markets' => $setAsideMarkets,
            'set_aside_named' => array_map(Places::named(...), $setAsideMarkets),

            // The markets this answer was computed against, published so a reader can see that the
            // cell changes when they change — which is R19.14's whole point.
            'markets' => $profile->targetMarkets,
        ];
    }

    /**
     * The requirements a trade cell holds, as a list.
     *
     * Read out of `applicability.requirements`, where each entry is a statement in both languages
     * and the markets it concerns. A malformed entry is skipped rather than guessed at: a trade
     * requirement nobody can read is one a reader must not be shown half of.
     *
     * @return list<array{statement: string, statement_ar: string, markets: list<string>}>
     */
    private function requirementsOf(ExpansionFact $fact): array
    {
        $raw = $fact->conditions()['requirements'] ?? [];

        if (! is_array($raw)) {
            return [];
        }

        $out = [];

        foreach ($raw as $entry) {
            if (! is_array($entry) || ! is_string($entry['statement'] ?? null)) {
                continue;
            }

            $markets = [];

            foreach (is_array($entry['markets'] ?? null) ? $entry['markets'] : [] as $market) {
                if (is_string($market) && trim($market) !== '') {
                    $markets[] = mb_strtoupper(trim($market));
                }
            }

            $out[] = [
                'statement' => $entry['statement'],
                'statement_ar' => is_string($entry['statement_ar'] ?? null) ? $entry['statement_ar'] : '',
                'markets' => array_values(array_unique($markets)),
            ];
        }

        return $out;
    }
}
