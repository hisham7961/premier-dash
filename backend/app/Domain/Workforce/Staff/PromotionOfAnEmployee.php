<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Staff;

use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use Illuminate\Support\Facades\DB;

/**
 * An employee gets another title, leads its department, or is to have another level. Title and lead hold at once. A
 * level is what it may do by itself, so it is written as the draft of a new version, which is tested and approved
 * like any other: nobody has it by being promoted.
 */
final readonly class PromotionOfAnEmployee
{
    public function __construct(private StaffDesk $desk, private DepartmentDesk $departments) {}

    /**
     * @param  WorkforceDeployment  $deployment  as whoever decides saw it
     * @param  array{title_en?: string|null, title_ar?: string|null, leads?: bool, level?: int|null}  $to
     * @return array{0: WorkforceDeploymentVersion|null, 1: list<string>} the draft with the level, where one was asked for
     */
    public function give(WorkforceDeployment $deployment, array $to, ?string $reason, User $by): array
    {
        $draft = null;

        try {
            DB::transaction(function () use ($deployment, $to, $reason, $by, &$draft): void {
                $draft = $this->done($deployment, $to, $reason, $by);
            });
        } catch (NothingDone $stopped) {
            return [null, $stopped->problems];
        }

        return [$draft, []];
    }

    /**
     * What it would change, found out by doing it and taking it back.
     *
     * @param  array{title_en?: string|null, title_ar?: string|null, leads?: bool, level?: int|null}  $to
     */
    public function wouldChange(WorkforceDeployment $deployment, array $to, User $by): Foreseen
    {
        $row = clone $deployment;
        [$problems, $before, $after] = [[], [], []];

        try {
            DB::transaction(function () use ($row, $to, $by, &$before, &$after): void {
                $before = $this->desk->picture($row) + ['next_level' => null];
                $draft = $this->done($row, $to, null, $by);
                $after = $this->desk->picture($row) + ['next_level' => $draft?->terms['level'] ?? null];

                throw new OnlyForeseen;
            });
        } catch (NothingDone $stopped) {
            $problems = $stopped->problems;
        } catch (OnlyForeseen) {
            // It never happened.
        }

        $changed = $problems !== [] ? [] : array_values(array_filter(array_keys($before), static fn (string $what): bool => $before[$what] !== $after[$what]));

        return new Foreseen($problems, array_map(static fn (string $what): array => ['what' => $what, 'from' => $before[$what], 'to' => $after[$what]], $changed), $this->desk->openOrders($deployment)->count());
    }

    /** @param  array{title_en?: string|null, title_ar?: string|null, leads?: bool, level?: int|null}  $to */
    private function done(WorkforceDeployment $row, array $to, ?string $reason, User $by): ?WorkforceDeploymentVersion
    {
        $stop = static fn (array $problems) => $problems === [] ? null : throw new NothingDone($problems);
        $titles = array_filter(array_intersect_key($to, ['title_en' => true, 'title_ar' => true]), static fn (mixed $one, string $key): bool => ! in_array(trim((string) $one), ['', (string) $row->employee->getAttribute($key)], true), ARRAY_FILTER_USE_BOTH);
        $level = $to['level'] ?? null;
        $department = $row->department;
        $leads = ($to['leads'] ?? false) && ($department === null || (int) $department->lead_deployment_id !== (int) $row->id);
        // Said once, with the first of what it changes: each of the three is told in the history.
        $why = static function () use (&$reason): ?string {
            [$said, $reason] = [$reason, null];

            return $said;
        };

        if ($titles === [] && ! $leads && ($level === null || $level === $row->level)) {
            $stop(['say_what_changes']);
        }

        if ($titles !== []) {
            $stop($this->desk->rename($row, $titles, null, $by, $why()));
        }

        if ($leads && $department === null) {
            $stop(['name_the_department']);
        }

        if ($leads) {
            $stop($this->departments->change($department, ['lead_deployment_id' => (int) $row->id], $by, $why()));
        }

        if ($level === null || $level === $row->level) {
            return null;
        }

        [$draft, $problems] = $this->desk->newVersion($row, ['level' => $level], $by, $why());
        $stop($problems);

        return $draft;
    }
}
