<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Enterprise\Contracts\CaseWent;
use App\Domain\Enterprise\Contracts\TellsHowCasesWent;
use Illuminate\Support\Facades\DB;

/** The cases a source told of step by step, as they stand in the dataset `case_events`. */
final class CasesTold implements TellsHowCasesWent
{
    private const STEPS_OF_ONE = 500;

    public function processes(int $company): array
    {
        $its = [];

        foreach (DB::table('fabric_case_events')->where('legal_entity_id', $company)->whereNull('gone_at')->where('on_day', '>=', now()->subYear()->toDateString())->distinct()->orderBy('process')->orderBy('activity')->limit(1_000)->get(['process', 'activity']) as $one) {
            $its[$one->process][] = $one->activity;
        }

        return $its;
    }

    public function cases(int $company, string $process, string $from, string $to, int $most): array
    {
        $of = static fn () => DB::table('fabric_case_events')->where('legal_entity_id', $company)->where('process', $process)->whereNull('gone_at');
        $keys = $of()->whereBetween('on_day', [$from, $to])->groupBy('connect_source_id', 'case_key')->orderByRaw('max(at) desc')->orderBy('case_key')->limit($most)->get(['connect_source_id', 'case_key']);
        $cases = [];

        foreach ($keys->groupBy('connect_source_id') as $source => $its) {
            // Two sources may count from one: a case is one inside its source.
            foreach ($its->chunk(1_000) as $some) {
                foreach ($of()->where('connect_source_id', $source)->whereIn('case_key', $some->pluck('case_key'))->orderBy('at')->orderBy('id')->get(['case_key', 'activity', 'at', 'on_day', 'is_end']) as $step) {
                    $cases[$source.'|'.$step->case_key][] = $step;
                }
            }
        }

        $told = [];

        foreach ($keys as $one) {
            $steps = array_slice($cases[$one->connect_source_id.'|'.$one->case_key], 0, self::STEPS_OF_ONE);
            $told[] = new CaseWent($one->case_key, $steps[0]->on_day, array_any($cases[$one->connect_source_id.'|'.$one->case_key], static fn (object $step): bool => (bool) $step->is_end), array_map(static fn (object $step): array => ['activity' => $step->activity, 'at' => $step->at], $steps));
        }

        return $told;
    }
}
