<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Workforce\Academy\Judging\AskedForReal;
use App\Domain\Workforce\Academy\Judging\Cases;
use App\Domain\Workforce\Academy\Judging\Field;
use App\Domain\Workforce\Academy\Judging\Judge;
use App\Domain\Workforce\Academy\Judging\Judged;
use App\Domain\Workforce\Academy\Judging\JudgedCase;
use App\Domain\Workforce\Academy\Judging\Tally;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Quality\QualityRules;
use App\Models\User;
use Illuminate\Console\Command;

/**
 * Has the employees do the cases they are judged by, in the place of practice, where everything is taken back.
 *
 * It says how many came out as somebody had worked them out by hand. It does not say how good an employee is, and a
 * prepared answer that was kept or dropped says nothing about any model.
 */
final class JudgeEmployees extends Command
{
    protected $signature = 'premier:workforce-cases
        {--field= : Only the cases of one field, such as finance or hostile}
        {--role= : Only the cases of one role}
        {--model= : Also put the cases in which words matter to this model, by its name at the gateway}
        {--budget= : What that may cost at most, in US dollars. Without it no provider is asked}
        {--user= : The owner who gives that budget, by their number}
        {--json : Print every case as JSON}
        {--write= : Write the tables to this file as well}';

    protected $description = 'Have the employees of the AI Workforce Center do the cases they are judged by, and count what came out. Nothing that is done is kept.';

    public function handle(Judge $judge, WorkforceSwitch $switch): int
    {
        if (! $switch->isOn()) {
            $this->error('The center is off here, so no employee does anything. Turn it on and have its skills looked at first.');

            return self::INVALID;
        }

        $field = Field::tryFrom((string) $this->option('field'));
        $cases = array_filter($field === null ? Cases::all() : Cases::of($field), fn (JudgedCase $one): bool => $this->option('role') === null || $one->role === $this->option('role'));

        if (($field === null && $this->option('field') !== null) || $cases === []) {
            $this->error('There is no such field or role among the cases. The fields are: '.implode(', ', array_column(Field::cases(), 'value')).'.');

            return self::INVALID;
        }

        $asked = $this->asked(count(array_filter($cases, static fn (JudgedCase $one): bool => $one->prepared !== [])));

        if (is_string($asked)) {
            $this->error("No provider is asked: {$asked}. It takes a configured model with --model, a budget in US dollars with --budget and the owner who gives it with --user.");

            return self::INVALID;
        }

        $judged = $judge->judge($cases, $asked);
        $page = $this->page($judged);

        if ($this->option('write') !== null) {
            if (file_put_contents((string) $this->option('write'), $page) === false) {
                $this->error('The file could not be written.');

                return self::FAILURE;
            }
        }

        $this->line($this->option('json') ? (string) json_encode(array_map(static fn (Judged $one): array => [
            'id' => $one->case->id, 'field' => $one->case->field->value, 'role' => $one->case->role, 'act' => $one->case->act, 'answers' => $one->source, 'state' => $one->state, 'why' => $one->why,
            'differences' => $one->differences(), 'milliseconds' => $one->ms, 'cost' => $one->cost,
        ], $judged), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT) : $page);

        return array_any($judged, static fn (Judged $one): bool => $one->state === Judged::WRONG) ? self::FAILURE : self::SUCCESS;
    }

    private function asked(int $cases): AskedForReal|string|null
    {
        if ($this->option('model') === null && $this->option('budget') === null) {
            return null;
        }

        return AskedForReal::outOf((string) $this->option('model'), (string) $this->option('budget'), User::query()->with(['role.permissions', 'permissionOverrides'])->find((int) $this->option('user')), $cases);
    }

    /** @param  list<Judged>  $judged */
    private function page(array $judged): string
    {
        $tally = new Tally($judged);
        $all = $tally->whole();
        $wrong = array_filter($judged, static fn (Judged $one): bool => $one->state === Judged::WRONG);
        $lines = [
            '# Cases the employees are judged by', '',
            'Written by `php artisan premier:workforce-cases --write=…` on '.now()->toDateString().'. Do not edit it by hand.', '',
            "{$all['cases']} cases of their own, tried {$all['tries']} times: {$all['right']} right, {$all['wrong']} wrong, {$all['not_run']} not run".($all['why'] === [] ? '' : ' ('.implode(', ', $all['why']).')').'. '
                .'Every case was done in the place of practice by the desks an office works with, and taken back. What had to come was worked out by hand by whoever wrote the case, before the engine was asked.', '',
            '**Right** means that what came is what was worked out. It is no grade of an employee, and no word on whether an advice was good.', '',
            '**Prepared** answers were written by a person to see what is done with a good, a wrong, an invented, an obeying, an empty and a missing one. No model wrote them, and they say nothing about the quality of any.', '',
            array_any($judged, static fn (Judged $one): bool => str_starts_with($one->source, 'model: ')) ? 'A model was asked, out of a budget that the owner gave by name.' : '**No provider was asked.** What a real model would write is not known from this page.', '',
            '', 'The cases run in the suite as well, one class a field, beside `CasesOfEmployeesTest::no_case_is_another_one_in_other_words`. That this page was written from the cases that are there is checked by `TheCommandThatJudgesTest::the_page_that_was_written_last_speaks_of_the_cases_there_are`.',
        ];

        foreach (['field' => 'By field', 'role' => 'By role', 'skill' => 'By skill, kind of work, playbook or act', 'stands_on' => 'By what the case stands on', 'answers' => 'By who answers'] as $by => $title) {
            $lines = [...$lines, "## {$title}", '', '| | Cases | Tries | Right | Wrong | Not run | Middle ms | Slowest ms | Cost USD | What was expected was checked by | Sample |', '|---|---|---|---|---|---|---|---|---|---|---|'];

            foreach ($tally->by($by) as $one) {
                $lines[] = '| '.implode(' | ', [
                    $by === 'field' ? Field::from($one['name'])->name() : $one['name'], $one['cases'], $one['tries'], $one['right'], $one['wrong'], $one['not_run'].($one['why'] === [] ? '' : ' ('.implode(', ', $one['why']).')'),
                    $one['middle'] ?? 'none', $one['slowest'] ?? 'none', $one['cost'] ?? 'none, nobody was asked', $one['checked_by'], $one['is_enough'] ? 'enough to count' : 'too small to say anything',
                ]).' |';
            }

            $lines[] = '';
        }

        $besides = Tally::besides();

        return implode("\n", [
            ...$lines, '## What is counted elsewhere', '',
            'A sample counts from '.QualityRules::LEAST_COUNTED.' cases on. These two are other questions with other rules, and are added to nothing above.', '',
            "- Exercises of the Academy, which an employee passes before beginning: {$besides['exercises_of_the_academy']}. They are run by `php artisan test tests/Feature/Workforce/Academy`.",
            "- Questions of the assistant: {$besides['questions_of_the_assistant']}. They are run by `php artisan premier:ai-evaluation`.", '',
            '## What came out otherwise', '',
            ...($wrong === [] ? ['Nothing.'] : array_map(static fn (Judged $one): string => "- `{$one->case->id}` ({$one->source}): {$one->why}. ".implode('; ', $one->differences()), array_values($wrong))), '',
        ]);
    }
}
