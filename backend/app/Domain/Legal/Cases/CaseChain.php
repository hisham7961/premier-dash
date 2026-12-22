<?php

declare(strict_types=1);

namespace App\Domain\Legal\Cases;

use App\Models\LegalCase;
use App\Models\LegalCaseRisk;
use App\Models\LegalRisk;
use Illuminate\Database\Eloquent\Builder;

/**
 * The whole of a matter in the order it happened, whichever part of it somebody opened: what was
 * found, the penalty it led to, the objection, the appeal.
 *
 * `CaseFile::chainFor()` answers for one case and its neighbours. From an appeal that stops one step
 * short of the penalty it is about, so this follows the links as far as they go.
 *
 * Only cases this reader may see are in it, and a matter too tangled to follow stops at a number.
 */
final class CaseChain
{
    private const MOST = 40;

    /**
     * @return list<array{case: LegalCase, depth: int}|array{risk: LegalRisk, contested: bool}> empty for a case that stands alone
     */
    public function wholeOf(LegalCase $case): array
    {
        $cases = [(int) $case->id => $case];
        $links = [];
        $asked = [];

        while (count($cases) < self::MOST && ($new = array_diff_key($cases, $asked)) !== []) {
            $asked += $new;
            $ids = array_keys($new);

            foreach (LegalCaseRisk::query()->whereIn('legal_case_id', $ids)->orderBy('id')->get() as $link) {
                $links[(int) $link->id] = $link;
            }

            $parents = array_filter(array_map(static fn (LegalCase $one): ?int => $one->contests_case_id === null ? null : (int) $one->contests_case_id, $new));
            $risks = array_unique(array_map(static fn (LegalCaseRisk $link): int => (int) $link->legal_risk_id, $links));

            LegalCase::query()
                ->whereNotIn('id', array_keys($cases))
                ->where(static fn (Builder $about): Builder => $about
                    ->whereIn('id', $parents)
                    ->orWhereIn('contests_case_id', $ids)
                    ->orWhereHas('riskLinks', static fn (Builder $link) => $link->whereIn('legal_risk_id', $risks)))
                ->orderBy('id')
                ->limit(self::MOST - count($cases))
                ->get()
                ->each(static function (LegalCase $one) use (&$cases): void {
                    $cases[(int) $one->id] = $one;
                });
        }

        if (count($cases) === 1 && $links === []) {
            return [];
        }

        return $this->inOrder($cases, $links);
    }

    /**
     * What was found, then what it cost, then each step of the argument about it.
     *
     * @param  array<int, LegalCase>  $cases
     * @param  array<int, LegalCaseRisk>  $links
     * @return list<array<string, mixed>>
     */
    private function inOrder(array $cases, array $links): array
    {
        $contested = [];
        foreach ($links as $link) {
            $contested[(int) $link->legal_risk_id] = ($contested[(int) $link->legal_risk_id] ?? false) || $link->contestsPenalty();
        }

        $steps = [];
        foreach ($cases as $id => $case) {
            $contests = $case->contests_case_id !== null
                || array_filter($links, static fn (LegalCaseRisk $link): bool => (int) $link->legal_case_id === $id && $link->contestsPenalty()) !== [];
            $depth = $contests ? $this->depthOf($case, $cases) : 0;

            $steps[] = [[$contests ? 2 + $depth : 0, $id], ['case' => $case, 'depth' => $depth]];
        }

        foreach (LegalRisk::query()->whereIn('id', array_keys($contested))->orderBy('id')->get() as $risk) {
            $steps[] = [[1, (int) $risk->id], ['risk' => $risk, 'contested' => $contested[(int) $risk->id]]];
        }

        usort($steps, static fn (array $a, array $b): int => $a[0] <=> $b[0]);

        return array_column($steps, 1);
    }

    /**
     * How many contests stand between this case and the first of them.
     *
     * @param  array<int, LegalCase>  $cases
     */
    private function depthOf(LegalCase $case, array $cases): int
    {
        for ($depth = 0; $depth < self::MOST; $depth++) {
            $case = $cases[(int) $case->contests_case_id] ?? null;

            if ($case === null) {
                break;
            }
        }

        return $depth;
    }
}
