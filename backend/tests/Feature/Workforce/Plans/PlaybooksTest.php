<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Plans\PlanCheck;
use App\Domain\Workforce\Plans\Team;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\PlanDraft;
use App\Domain\Workforce\Work\PlanStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\ProjectsInAnOffice;
use Tests\TestCase;

/** Every playbook is real: its steps name roles and kinds of work that exist, and it is honest about whoever is missing. */
final class PlaybooksTest extends TestCase
{
    use ProjectsInAnOffice;
    use RefreshDatabase;

    /** What is said to each playbook beside its name. */
    private const KNOWN = ['subject' => 'Hair care', 'country' => 'KW', 'countries' => ['EG'], 'document' => 12, 'fields' => ['terms' => ['document_id' => 12]]];

    /** @return iterable<string, array{0: string}> */
    public static function playbooks(): iterable
    {
        foreach (array_keys(require __DIR__.'/../../../../resources/workforce/playbooks.php') as $key) {
            yield $key => [$key];
        }
    }

    public function test_every_step_names_a_role_that_exists_and_work_that_role_was_made_for(): void
    {
        $all = app(Playbooks::class)->all();
        self::assertCount(17, $all);

        foreach ($all as $book) {
            self::assertSame([], app(PlanCheck::class)->problems($book->steps), $book->key);
            self::assertTrue(array_any($book->steps, static fn (PlanStep $one): bool => ! $one->mayBeMissing), $book->key.' has nothing it needs');

            foreach ($book->steps as $step) {
                $role = TemplateCatalogue::get($step->role);
                $method = Methods::all()[$step->method] ?? null;
                self::assertNotNull($role, "{$book->key}.{$step->key}: no role {$step->role}");
                self::assertNotNull($method, "{$book->key}.{$step->key}: no work {$step->method}");
                self::assertTrue($method->isFor(array_column($role->terms()['skills'], 'key')), "{$book->key}.{$step->key}: {$step->role} has not the skills of {$step->method}");
            }
        }
    }

    #[DataProvider('playbooks')]
    public function test_it_gives_each_step_to_its_role_and_says_who_is_missing_in_an_empty_office_a_half_full_one_and_a_full_one(string $key): void
    {
        $this->openTheProjects();
        $steps = app(Playbooks::class)->get($key)->steps;
        $asked = fn (): PlanDraft => $this->planned('Please do this', ['playbook' => $key] + self::KNOWN);

        // Nobody there: there is no plan to say yes to.
        $draft = $asked();
        self::assertSame([false, ['nobody_joins_the_parts', 'nobody_for_a_step_it_needs', 'nobody_for_any_step']], [$draft->canBegin(), $draft->problems]);
        self::assertSame([null], array_values(array_unique(array_map(static fn (PlanStep $one): ?int => $one->deployment, $draft->steps))));

        // Those it cannot do without: the others are named, and get nothing.
        $needed = array_values(array_unique(array_map(static fn (PlanStep $one): string => $one->role, array_filter($steps, static fn (PlanStep $one): bool => ! $one->mayBeMissing))));
        $this->hire(['chief_of_staff', ...$needed]);
        $draft = $asked();
        $gone = self::keys(array_filter($steps, static fn (PlanStep $one): bool => ! in_array($one->role, $needed, true)));
        self::assertSame([], $draft->problems);
        self::assertEqualsCanonicalizing($gone, array_column($draft->missing, 'step'));

        foreach ($draft->steps as $step) {
            self::assertSame(in_array($step->key, $gone, true) ? [null, Team::NOBODY] : [(int) $this->team[$step->role]->id, null], [$step->deployment, $step->why]);
        }

        // Everybody there: each step has its own role.
        $this->hire(array_values(array_diff($this->rolesOf($key), ['chief_of_staff'], $needed)));
        $draft = $asked();
        self::assertSame([[], [], [], count($steps)], [$draft->problems, $draft->questions, $draft->missing, count($draft->steps)]);

        foreach ($draft->steps as $step) {
            self::assertSame((int) $this->team[$step->role]->id, $step->deployment);
        }
    }

    public function test_the_name_of_each_finds_it_in_both_languages(): void
    {
        $this->openTheProjects();

        foreach (app(Playbooks::class)->all() as $key => $book) {
            self::assertSame([$key, $key], [$this->planned($book->names['en'], self::KNOWN)->understood['playbook'], $this->planned($book->names['ar'], self::KNOWN)->understood['playbook']]);
        }
    }

    public function test_whoever_could_do_it_instead_is_named_and_takes_it_only_when_somebody_says_so(): void
    {
        $this->openTheProjects();
        $this->hire(['chief_of_staff', 'financial_analyst', 'cfo']);

        $draft = $this->planned('Monthly review of finance', ['without' => ['expenses', 'owed', 'checks']]);
        self::assertSame([['step' => 'cash', 'role' => 'cash_flow_analyst', 'needed' => false, 'why' => Team::NOBODY, 'instead' => [(int) $this->team['cfo']->id]]], $draft->missing);

        $draft = $this->planned('Monthly review of finance', ['without' => ['expenses', 'owed', 'checks'], 'take_instead' => true]);
        self::assertSame([[], (int) $this->team['cfo']->id], [$draft->missing, $draft->step('cash')->deployment]);
    }

    /** @param  array<array-key, PlanStep>  $steps  @return list<string> */
    private static function keys(array $steps): array
    {
        return array_values(array_map(static fn (PlanStep $one): string => $one->key, $steps));
    }
}
