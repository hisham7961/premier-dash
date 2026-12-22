<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives;

use App\Models\LegalExecutiveRun;
use App\Models\LegalExecutiveStep;

/**
 * What a review comes to, from what its steps say and from nothing else.
 *
 * One doubt anywhere and it is not known, however much was found beside it: a check that failed, a law
 * that is not on file, a figure nobody could read, an executive who did not finish. There is no fourth
 * answer, so nothing here can say that an entity complies.
 */
final class Conclusion
{
    /**
     * @param  iterable<LegalExecutiveStep>  $steps  in their order
     * @param  list<string>  $planned  the steps there should be
     * @return array{conclusion: string, because: list<array<string, mixed>>, open: list<array<string, mixed>>}
     */
    public static function of(iterable $steps, array $planned): array
    {
        $because = [];
        $open = [];
        $through = [];

        foreach ($steps as $step) {
            if ($step->state !== LegalExecutiveStep::DONE) {
                continue;
            }

            $through[] = $step->step;

            foreach ($step->doubts as $doubt) {
                $because[$doubt['code']] ??= ['step' => $step->step, ...$doubt];
            }

            foreach ($step->open as $code => $count) {
                $open[] = ['step' => $step->step, 'code' => (string) $code, 'count' => (int) $count];
            }
        }

        foreach (array_diff($planned, $through) as $missing) {
            $because['step:'.$missing] = ['step' => $missing, 'code' => 'step_not_done', 'with' => []];
        }

        return [
            'conclusion' => match (true) {
                $because !== [] => LegalExecutiveRun::UNKNOWN,
                $open !== [] => LegalExecutiveRun::ACTION_NEEDED,
                default => LegalExecutiveRun::NOTHING_FOUND,
            },
            'because' => array_values($because),
            'open' => $open,
        ];
    }
}
