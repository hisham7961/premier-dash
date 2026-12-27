<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Operations\Look;
use App\Domain\Enterprise\Operations\Measures;
use App\Domain\Enterprise\Operations\WhatStandsOut;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;

/** How the work runs: each process with what went through it, how long that takes, what was in time and what was done again. */
final readonly class TodayView implements View
{
    use OfWork;

    public const KEY = 'operations.today';

    public function __construct(private WhatStandsOut $standsOut) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('today.title'), self::say('today.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.01', 'S11.1.1', 'S11.1.2'], self::RESTS);
    }

    public function answer(Ask $ask): Answer
    {
        $looks = self::looks($ask);

        return Building::for($ask)
            ->block('look_at', self::say('blocks.look_at'), fn (): ?Sentences => self::lookAt(array_merge(...array_values(array_map(fn ($one): array => $this->standsOut->in($one, $ask->days, $ask->reader), self::companies($ask))))))
            ->block('processes', self::say('blocks.processes'), static fn (): ?Table => self::processes($ask, $looks))
            ->block('further', self::say('blocks.further'), static fn (): Leads => self::further($ask))
            ->answer(self::coverage($ask), self::gaps($ask, $looks), self::say('today.method'));
    }

    /** @param  array<int, array<string, Look>>  $looks */
    private static function processes(Ask $ask, array $looks): ?Table
    {
        [$rows, $companies] = [[], self::companies($ask)];

        foreach ($looks as $id => $some) {
            foreach ($some as $process => $look) {
                $of = static fn (callable $which): Metric => self::figure($look, $which);
                $rows[] = self::row("{$id}|{$process}", [
                    'process' => self::name($look), 'company' => self::whose($companies[$id]),
                    'cases' => $of(static fn (Look $one): Metric => self::count($one->mined->cases())), 'open' => $of(static fn (Look $one): Metric => self::count($one->mined->cases('open'))),
                    'usual' => $of(static fn (Look $one): Metric => $one->mined->usual()), 'mostly' => $of(static fn (Look $one): Metric => $one->mined->mostlyUnder()),
                    'in_time' => $of(static fn (Look $one): Metric => $one->mined->inTime()), 'done_again' => $of(static fn (Look $one): Metric => $one->mined->doneAgain()),
                    'cost_each' => Measures::of(Measures::COST_EACH, $look, $ask->days),
                ], self::view('process', $id, ['process' => $process]));
            }
        }

        return $rows === [] ? null : self::table($ask, 'processes', [
            self::column('process', isMain: true), self::ofWhom($ask), self::figures('cases', true), self::figures('open'), self::figures('usual', true), self::figures('mostly'), self::figures('in_time'), self::figures('done_again'), self::figures('cost_each'),
        ], $rows, self::say('today.processes_says'));
    }

    private static function further(Ask $ask): Leads
    {
        return new Leads('further', self::say('blocks.further'), array_map(static fn (string $one): array => ['key' => $one, 'title' => self::say($one.'.title'), 'says' => self::say($one.'.about'), 'link' => self::view($one, $ask->companies[0])], ['holdups', 'targets', 'score', 'unused', 'recurring', 'twice', 'capacity', 'beside']));
    }
}
