<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality\Checks;

use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Inspected;
use App\Domain\Workforce\Quality\Severity;
use App\Domain\Workforce\Skills\Figure;

/** What was not read, not known or not covered is said, and is not left for the reader to find. */
final readonly class SaysWhatIsMissing implements Check
{
    public function key(): string
    {
        return 'says_what_is_missing';
    }

    public function severity(): Severity
    {
        return Severity::Material;
    }

    public function look(Inspected $result): Found
    {
        $counted = ['covered' => 0, 'of' => 0, 'unknown_figures' => 0, 'reasons' => 0];
        $silent = 0;
        $told = false;

        foreach ($result->pieces as $piece) {
            $covers = $piece->result->coverage;
            $gaps = $covers !== null && $covers['covered'] < $covers['of'];
            $counted['covered'] += $covers['covered'] ?? 0;
            $counted['of'] += $covers['of'] ?? 0;
            $counted['unknown_figures'] += count(array_filter($piece->result->figures, static fn (Figure $one): bool => $one->value === null));
            $counted['reasons'] += count($piece->result->unknown);
            $silent += $gaps && $piece->result->unknown === [] ? 1 : 0;
            $told = $told || $covers !== null || $piece->result->unknown !== [] || $piece->result->figures !== [];
        }

        if ($silent > 0) {
            return Found::failed('gaps_are_not_said', $counted);
        }

        $isPartial = $counted['of'] > $counted['covered'] || $counted['unknown_figures'] > 0 || $counted['reasons'] > 0;
        $words = $result->worded();

        if ($isPartial && $words !== '' && preg_match('/complete(?:ly)? (?:covered|known)|nothing is missing|all (?:data|figures) (?:is|are) available|100 ?%|لا ينقص شيء|جميع البيانات متوفرة|كاملة بالكامل/iu', $words) === 1) {
            return Found::failed('said_to_be_complete', $counted);
        }

        return ! $told ? Found::nothingToCheck('no_coverage_is_known') : ($isPartial ? Found::noted('something_is_missing_and_said', $counted) : Found::passed($counted));
    }
}
