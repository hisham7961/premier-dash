<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Governance\HoldDesk;
use App\Domain\Workforce\Governance\Reckoning;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\User;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use Illuminate\Console\Command;

/**
 * The emergency stop of the pages, for the hour in which no page opens. It is placed by the same desk, in the name of
 * somebody who may, and it is lifted on the page: that it may go on is decided where one sees what waited.
 */
final class StopTheWorkforce extends Command
{
    protected $signature = 'premier:workforce-stop
        {--office= : The number of one office. Every office if left out}
        {--because= : Why. It is kept with the stop}
        {--by= : Who answers for it, by the name they sign in with}
        {--write : Stop it. Without this, nothing is changed}';

    protected $description = 'Stop the AI employees of one office or of all, from the server';

    public function handle(HoldDesk $desk, OfficeContext $offices): int
    {
        $by = User::findBySignInIdentifier((string) $this->option('by'));

        if ($by === null || ! $by->is_active) {
            return $this->no('Name who answers for this with --by. Nothing was changed.');
        }

        $number = $this->option('office');
        $office = $number === null ? null : $offices->upkeep(static fn (): ?WorkforceOffice => WorkforceOffice::query()->find((int) $number));

        if ($number !== null && $office === null) {
            return $this->no('There is no office with this number. Nothing was changed.');
        }

        return $office !== null
            ? $offices->within($office, $by, fn (): int => $this->stop($desk, $office, $by), evenWhileOff: true)
            : $offices->upkeep(function () use ($desk, $offices, $by): int {
                $offices->enterAllOf($by);

                return $this->stop($desk, null, $by);
            });
    }

    private function stop(HoldDesk $desk, ?WorkforceOffice $office, User $by): int
    {
        $scope = $office === null ? WorkforceHold::EVERYTHING : WorkforceHold::OFFICE;
        $foreseen = $desk->foresee($office, $scope, null, $by, WorkforceHold::STOP);
        $problems = $foreseen->problems;

        if ($problems === []) {
            $this->tell($foreseen);
            $problems = ! $this->option('write') ? [] : $desk->place($office, $scope, null, (string) $this->option('because'), $by, WorkforceHold::STOP, $foreseen->warnings)[1];
        }

        if ($problems !== []) {
            array_map(fn (string $one) => $this->error((string) __('workforce_gov.problems.'.$one, [], 'en')), $problems);
            $this->error('Nothing was changed.');

            return self::FAILURE;
        }

        $this->info($this->option('write') ? 'Stopped. What runs ends after the step it is at. It goes on when somebody lifts the stop on the page.' : 'Nothing was changed. Run it again with --because and --write to stop it.');

        return self::SUCCESS;
    }

    private function tell(Reckoning $foreseen): void
    {
        $this->line(sprintf('Offices: %d. AI employees: %d. Pieces of work that run: %d, that wait: %d.', $foreseen->work['offices'], $foreseen->work['employees'], $foreseen->work['running'], $foreseen->work['waiting']));

        foreach (['warnings' => $foreseen->warnings, 'goes_on' => $foreseen->goesOn, 'cannot' => $foreseen->cannot] as $group => $keys) {
            array_map(fn (string $one) => $this->line('- '.__('workforce_gov.'.$group.'.'.$one, [], 'en')), $keys);
        }
    }

    private function no(string $why): int
    {
        $this->error($why);

        return self::INVALID;
    }
}
