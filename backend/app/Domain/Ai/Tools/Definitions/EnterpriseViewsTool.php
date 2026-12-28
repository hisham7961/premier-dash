<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools\Definitions;

use App\Domain\Ai\Tools\Enterprise\EnterpriseGround;
use App\Domain\Ai\Tools\Enterprise\EnterpriseLines;
use App\Domain\Ai\Tools\Enterprise\EnterpriseTool;
use App\Domain\Ai\Tools\ToolRefused;
use App\Domain\Enterprise\Tower\Raised\OfTheNotices;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Asked\Question;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Strategy\Center\InTurn;
use App\Models\LegalEntity;
use App\Models\User;

/** Which views of the center there are for a reader, and one of them with its figures, tables and coverage. */
final class EnterpriseViewsTool extends EnterpriseTool
{
    /** Records a view can be about. Each is judged by the view: one of another company is no choice. */
    private const RECORDS = ['product', 'customer', 'order', 'payment', 'campaign', 'supplier', 'project', 'place'];

    public function __construct(EnterpriseGround $ground, InTurn $inTurn, private readonly Views $views)
    {
        parent::__construct($ground, $inTurn);
    }

    public function key(): string
    {
        return 'enterprise_views';
    }

    public function purpose(): string
    {
        return 'The pages of the connectivity center of one company: selling, marketing, money, supply, technology and operations out of the connected systems. Without a view it lists those the reader may open. With one it gives its figures, tables and findings, which sources they rest on and what is missing. A figure that is missing is not nought.';
    }

    /** @return list<string> */
    public function opens(array $arguments): array
    {
        $view = $this->views->all()[$arguments['view'] ?? ''] ?? null;

        if ($view === null) {
            return parent::opens($arguments);
        }

        // The tower tells what was sent to its reader, and each kind of notice is opened by a right of its own.
        return array_values(array_unique([...Views::permissionsOf($view->definition()), ...($view->definition()->area === 'tower' ? OfTheNotices::openedBy() : []), ...parent::opens($arguments)]));
    }

    protected function takes(): array
    {
        return [
            'view' => ['type' => 'string', 'description' => 'The key of a view, as the list gives it.'],
            'area' => ['type' => 'string', 'description' => 'Only the views of this area, for the list.'],
            'blocks' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Only these parts of the view, by their keys.'],
            ...self::days(),
            'against' => ['type' => 'string', 'enum' => Question::AGAINST, 'description' => 'What to compare with.'],
            'currency' => ['type' => 'string', 'description' => 'One currency for all amounts, as a code of three letters.'],
            'search' => ['type' => 'string', 'description' => 'Part of a name or a number, for a view that can be searched.'],
            ...array_map(static fn (string $one): array => ['type' => 'integer', 'description' => "The number of one {$one}, as the center gives it."], array_combine(self::RECORDS, self::RECORDS)),
        ];
    }

    protected function read(LegalEntity $company, User $reader, EnterpriseLines $lines, array $arguments): ?array
    {
        $key = (string) ($arguments['view'] ?? '');

        if ($key === '') {
            $offered = $this->views->offered($reader, [(int) $company->id], isset($arguments['area']) ? (string) $arguments['area'] : null);
            $lines->table('views', EnterpriseLines::word('titles.views'), ['view' => EnterpriseLines::word('columns.view'), 'name' => EnterpriseLines::word('columns.name'), 'about' => EnterpriseLines::word('columns.about')],
                array_map(static fn (array $one): array => ['view' => ['code' => $one['view']->key], 'name' => $one['view']->title, 'about' => $one['view']->about], $offered));

            return null;
        }

        $view = ($this->views->all()[$key] ?? throw ToolRefused::badArguments('there is no such view.'))->definition();
        $only = is_array($arguments['blocks'] ?? null) ? array_values(array_filter($arguments['blocks'], is_string(...))) : null;
        $asked = array_diff_key($arguments, ['view' => true, 'area' => true, 'blocks' => true]);
        // What stands on one day is asked without days, whatever the days of the work are.
        $view->isOfDays || $asked = array_diff_key($asked, ['range' => true, 'start' => true, 'end' => true, 'against' => true]);

        $ask = $this->views->ask($key, $reader, [(int) $company->id], ['size' => EnterpriseLines::MOST_ROWS] + $asked);
        $answer = $this->views->of($ask, $key);
        // What is not there is not empty. Where the whole page says nothing, its state says why.
        $parts = array_values(array_unique([...array_map(static fn (Block $one): string => $one->key, $answer->blocks), ...array_filter(array_keys([...$answer->withheld, ...$answer->gaps]), is_string(...))]));
        in_array($answer->state, Answer::SAYS_NOTHING, true) || array_diff($only ?? [], $parts) === [] || throw ToolRefused::badArguments('this page has no such part now. Its parts are: '.implode(', ', $parts).'.');
        $lines->answer($answer, $key.' '.$view->version, $only);

        return $view->isOfDays ? ['start' => $ask->days->startDate(), 'end' => $ask->days->endDate()] : null;
    }
}
