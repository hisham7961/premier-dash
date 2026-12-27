<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Operations\Look;
use App\Domain\Enterprise\Operations\Measures;
use App\Domain\Enterprise\Operations\OperationalScore;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Beside;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;

/**
 * Companies of one kind beside each other in a process both have, each with how sure its number is. It names no winner:
 * the same name of a process does not make it the same work.
 */
final readonly class BesideView implements View
{
    use OfWork;

    public const KEY = 'operations.beside';

    public function __construct(private OperationalScore $score) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('beside.title'), self::say('beside.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.09', 'S11.1.5'], self::RESTS);
    }

    public function answer(Ask $ask): Answer
    {
        $looks = self::looks($ask);
        $companies = self::companies($ask);
        $kinds = array_map($this->score->modelOf(...), $companies);
        $building = Building::for($ask);
        $alone = [];

        foreach (array_unique(array_filter($kinds)) as $kind) {
            $alike = array_filter($companies, static fn (int $id): bool => $kinds[$id] === $kind, ARRAY_FILTER_USE_KEY);

            if (count($alike) < 2) {
                array_push($alone, ...array_values($alike));

                continue;
            }

            foreach (self::shared($looks, array_keys($alike)) as $process) {
                $building->block('beside-'.$kind.'-'.$process, self::say('beside.of', ['process' => app(Processes::class)->named($process), 'kind' => self::say('score.names.'.substr($kind, strlen('operations.')))]), static fn (): Beside => self::beside($ask, $process, $alike, $looks));
            }
        }

        $untold = array_filter($companies, static fn (int $id): bool => $kinds[$id] === null, ARRAY_FILTER_USE_KEY);

        return $building->block('left_out', self::say('blocks.not_beside'), static fn (): ?Sentences => self::leftOut($companies, $alone, $untold))
            ->answer(self::coverage($ask), self::gaps($ask, $looks), self::say('beside.method'));
    }

    /**
     * The processes at least two of these companies have.
     *
     * @param  array<int, array<string, Look>>  $looks
     * @param  list<int>  $alike
     * @return list<string>
     */
    private static function shared(array $looks, array $alike): array
    {
        $many = array_count_values(array_merge(...array_map(static fn (int $id): array => array_keys($looks[$id]), $alike)));

        return array_map(strval(...), array_keys(array_filter($many, static fn (int $one): bool => $one > 1)));
    }

    private static function beside(Ask $ask, string $process, array $alike, array $looks): Beside
    {
        $with = array_filter($alike, static fn (int $id): bool => isset($looks[$id][$process]), ARRAY_FILTER_USE_KEY);
        $question = static fn (string $key, callable $which): array => ['key' => $key, 'title' => self::say('columns.'.$key), 'better' => null, 'values' => array_combine(array_map(static fn (int $id): string => 'company-'.$id, array_keys($with)), array_map(static fn (int $id): Metric => $which($looks[$id][$process]), array_keys($with)))];

        return new Beside('beside-'.$process, app(Processes::class)->named($process), array_values(array_map(static fn (int $id): array => ['key' => 'company-'.$id, 'title' => self::whose($with[$id]), 'link' => self::view('process', $id, ['process' => $process])], array_keys($with))), [
            $question('cases', static fn (Look $one): Metric => self::figure($one, static fn (Look $its): Metric => self::count($its->mined->cases()))),
            ...array_map(static fn (string $one): array => $question($one, static fn (Look $look): Metric => Measures::of($one, $look, $ask->days)), [Measures::HOURS, Measures::IN_TIME, Measures::DONE_AGAIN, Measures::COST_EACH]),
        ], self::say('beside.says'));
    }

    private static function leftOut(array $companies, array $alone, array $untold): ?Sentences
    {
        $said = match (true) {
            count($companies) < 2 => [self::say('beside.one_only')],
            default => [...array_map(static fn ($one): mixed => self::say('beside.another_kind', ['company' => self::whose($one)]), $alone), ...array_values(array_map(static fn ($one): mixed => self::say('beside.kind_untold', ['company' => self::whose($one)]), $untold))],
        };

        return $said === [] ? null : new Sentences('left_out', self::say('blocks.not_beside'), array_map(static fn ($one): array => ['said' => $one, 'tone' => null, 'link' => null], $said));
    }
}
