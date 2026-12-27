<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Tower\Views;

use App\Domain\Enterprise\Connecting\ConnectedSystem;
use App\Domain\Enterprise\Contracts\TellsOfEmployees;
use App\Domain\Enterprise\Tower\Alerts;
use App\Domain\Enterprise\Tower\AlertsTold;
use App\Domain\Enterprise\Tower\Priority;
use App\Domain\Enterprise\Tower\SystemsNow;
use App\Domain\Enterprise\Tower\TowerMoved;
use App\Domain\Enterprise\Tower\Waits;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Contracts\Severity;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * The first page of the center: what has to be looked at today, what waits for a yes, how the sources do and what
 * the employees look into. Each part is a few lines that lead to where the rest is. How the areas do stands beside it in
 * `AreasView`: it asks for figures over days, which takes its time, and nobody waits for it to see what is urgent.
 */
final class TodayView implements View
{
    use OfTower;

    public const KEY = 'tower.today';

    /** So many of each are told here. The rest is one step away. */
    private const NOW = 7;

    private const OTHERS = 4;

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'tower', self::say('today.title'), self::say('today.about'), permissions: [], asks: ['D09.01', 'D09.02', 'D09.04', 'D09.08', 'S12.1.1'],
            datasets: [...TowerMoved::DATASETS], isOfDays: false,
        );
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $told = app(Alerts::class)->of($ask->reader, $ask->companies);
        $standing = $told->standing();

        return Building::for($ask)
            ->block('now', self::say('blocks.now'), static fn (): Table|Sentences => self::now($ask, $told, $companies))
            ->block('waits', self::say('blocks.waits'), static fn (): ?Table => self::waits($ask, $companies))
            ->block('sources', self::say('blocks.sources'), static fn (): Sentences => self::sources($ask))
            ->block('employees', self::say('blocks.employees'), static fn (): ?Table => self::employees($ask, $companies))
            ->answer(self::asked($ask), [...self::onlyBooks($ask), ...self::gapsOf($told), ...count($standing) > self::NOW ? [self::say('today.more', ['n' => count($standing) - self::NOW])] : []], self::say('today.method'), now()->toImmutable());
    }

    /** @param  array<int, LegalEntity>  $companies */
    private static function now(Ask $ask, AlertsTold $told, array $companies): Table|Sentences
    {
        $standing = $told->standing();

        if ($standing === []) {
            // Nothing found is no good news where somebody did not answer.
            return new Sentences('now', self::say('blocks.now'), [['said' => self::say($told->isWhole() ? 'today.nothing' : 'today.nothing_told'), 'tone' => $told->isWhole() ? Block::GOOD : Block::UNKNOWN, 'link' => null]]);
        }

        // The critical ones are not cut off at seven: as many as a page holds are told here.
        $critical = self::many($standing, Severity::CRITICAL);
        $first = array_slice(app(Priority::class)->of($standing, $ask->reader), 0, max(self::NOW, min($critical, 25)));

        return self::whole('now', [
            self::column('what', isMain: true), self::column('severity', Column::STATE, true), self::ofWhom($ask), self::column('why'), self::column('sure'), self::column('since', Column::DAY), self::column('areas'), self::column('who'), self::column('from'),
        ], self::alertRows($first, $companies), self::say('today.of_all', ['n' => count($first), 'all' => count($standing)])) ?? new Sentences('now', self::say('blocks.now'), []);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private static function waits(Ask $ask, array $companies): ?Table
    {
        $all = array_values(array_filter(app(Waits::class)->of($companies, $ask->reader)['list'], static fn (array $one): bool => $one['theirs']));

        return self::whole('waits', [self::column('request', isMain: true), self::column('severity', Column::STATE), self::ofWhom($ask), self::column('since', Column::DAY, true), self::column('due', Column::DAY)],
            array_map(static fn (array $one): array => self::row($one['key'], ['request' => $one['title'], 'severity' => self::severity($one['severity']), 'company' => self::whose($companies[$one['company']]), 'since' => $one['since'], 'due' => $one['due']], $one['link']), array_slice($all, 0, self::OTHERS)),
            self::say('today.of_all', ['n' => min(self::OTHERS, count($all)), 'all' => count($all)]));
    }

    private static function sources(Ask $ask): Sentences
    {
        $all = array_filter(app(SystemsNow::class)->of($ask->companies), static fn (ConnectedSystem $one): bool => ! in_array($one->state, [ConnectedSystem::ENDED, ConnectedSystem::NOT_HERE], true));
        $bad = count(array_filter($all, static fn (ConnectedSystem $one): bool => $one->needsSomebody()));
        $well = count(array_filter($all, static fn (ConnectedSystem $one): bool => $one->isWell()));

        return new Sentences('sources', self::say('blocks.sources'), [[
            'said' => self::say($all === [] ? 'sources.none' : ($bad === 0 ? 'sources.well' : 'sources.bad'), ['all' => count($all), 'well' => $well, 'bad' => $bad]), 'tone' => $all === [] ? Block::UNKNOWN : ($bad === 0 ? ($well === count($all) ? Block::GOOD : Block::UNKNOWN) : Block::WATCH),
            'link' => '/enterprise/integrations?entity='.$ask->companies[0],
        ]]);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private static function employees(Ask $ask, array $companies): ?Table
    {
        [$rows, $running, $waiting] = [[], 0, 0];

        foreach (self::employeesOf($ask->reader, $ask->companies, self::OTHERS) as $id => $told) {
            [$running, $waiting] = [$running + $told['running'], $waiting + $told['waits_for_a_person']];

            foreach ($told['on'] as $one) {
                $rows[] = self::row('order-'.$one['id'], ['work' => $one['title'], 'employee' => $one['who'], 'company' => self::whose($companies[$id]), 'stage' => $one['stage_said'], 'since' => substr($one['since'], 0, 10)], $one['link']);
            }
        }

        return self::whole('employees', [self::column('work', isMain: true), self::column('employee', isMain: true), self::ofWhom($ask), self::column('stage'), self::column('since', Column::DAY)], array_slice($rows, 0, self::OTHERS), self::say('today.employees_say', ['n' => $running, 'waiting' => $waiting]));
    }

    /**
     * Whoever answers for the employees. Where nobody does, there is no such part.
     *
     * @param  non-empty-list<int>  $companies
     * @return array<int, array<string, mixed>>
     */
    public static function employeesOf(User $reader, array $companies, int $most): array
    {
        return array_replace([], ...array_map(static fn (TellsOfEmployees $one): array => $one->of($reader, $companies, $most), [...app()->tagged(TellsOfEmployees::class)]));
    }
}
