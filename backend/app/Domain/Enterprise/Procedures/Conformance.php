<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures;

use App\Domain\Enterprise\Contracts\TellsHowCasesWent;
use App\Models\EnterpriseProcedureVersion;
use Illuminate\Database\Eloquent\Collection;

/** How often a procedure was followed: each case by the version that held on the day it began, for nobody can follow what was written later. */
final readonly class Conformance
{
    /** So many cases of a procedure are looked at, the newest. The page says so where there are more. */
    public const CASES = 5_000;

    /** @param  iterable<TellsHowCasesWent>  $sources */
    public function __construct(private iterable $sources) {}

    /** @return array<string, list<string>> every process that is told of here with its steps */
    public function processes(int $company): array
    {
        $all = [];

        foreach ($this->sources as $one) {
            foreach ($one->processes($company) as $process => $steps) {
                $all[$process] = array_values(array_unique([...$all[$process] ?? [], ...$steps]));
            }
        }

        ksort($all);

        return $all;
    }

    /**
     * @param  Collection<int, EnterpriseProcedureVersion>  $versions  of one procedure, that were agreed
     * @param  array<string, list<string>>  $told  of {@see processes()}
     * @return array{judged: list<array{version: EnterpriseProcedureVersion, followed: Followed}>, before: int, is_all: bool}|null null where nothing can be said: no process, or no step of it that is told of
     */
    public function of(int $company, string $process, Collection $versions, array $told, string $from, string $to): ?array
    {
        $measurable = $versions->filter(static fn (EnterpriseProcedureVersion $one): bool => array_any($one->steps, static fn (array $step): bool => $step['activity'] !== null && in_array($step['activity'], $told[$process] ?? [], true)));

        if ($measurable->isEmpty()) {
            return null;
        }

        $cases = [];

        foreach ($this->sources as $one) {
            array_push($cases, ...$one->cases($company, $process, $from, $to, self::CASES + 1));
        }

        $judged = [];
        $before = 0;

        foreach (array_slice($cases, 0, self::CASES) as $case) {
            $its = $measurable->first(static fn (EnterpriseProcedureVersion $one): bool => $one->standingOn($case->began) === EnterpriseProcedureVersion::IN_FORCE);
            $its === null ? $before++ : $judged[] = ['version' => $its, 'followed' => Followed::judge($its->steps, $told[$process], $case)];
        }

        return ['judged' => $judged, 'before' => $before, 'is_all' => count($cases) <= self::CASES];
    }
}
