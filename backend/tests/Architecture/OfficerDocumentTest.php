<?php

declare(strict_types=1);

namespace Tests\Architecture;

use App\Domain\Ai\Agents\AgentRegistry;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Officer\AutonomyCatalogue;
use App\Domain\Legal\Officer\OfficerCycle;
use App\Domain\Legal\Officer\OfficerWords;
use App\Domain\Legal\Officer\Steps\OfficerStep;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KnocksOnDoors;
use Tests\Support\TestsNamedInDocuments;
use Tests\TestCase;

/**
 * What the legal officer does by itself, who says yes to what, and what each address asks for, as the
 * page about it tells it.
 *
 * The page is read by whoever runs the platform, so its tables are compared with the code line by line.
 * Where they part, the failure prints the lines as they have to stand.
 */
final class OfficerDocumentTest extends TestCase
{
    use KnocksOnDoors;
    use TestsNamedInDocuments;

    private const PAGE = 'docs/v4/AI_CLCO_AND_APPROVALS.md';

    /** The addresses the page is about. */
    private const ADDRESSES = '#^api/v1/(legal/(?:officer/|approvals|guardrail|entities/\{entity\}/(?:officer|outward|guardrails|executive-reviews)).*)$#';

    #[Test]
    public function every_operation_of_the_officer_stands_on_the_side_it_is_on(): void
    {
        $this->assertTable('What it does by itself, and what takes a person', self::operations());
    }

    #[Test]
    public function every_step_of_a_run_stands_in_its_order_with_what_it_takes(): void
    {
        $this->assertTable('A run, step by step', self::steps());
    }

    #[Test]
    public function everything_the_assistant_can_look_up_about_the_law_stands_with_what_it_takes(): void
    {
        $this->assertTable('What the assistant can look up', self::lookups());
    }

    #[Test]
    public function everything_that_takes_a_yes_stands_with_who_may_give_it_and_for_how_long(): void
    {
        $this->assertTable('Everything that takes a yes', self::approvals());
    }

    #[Test]
    public function every_address_stands_with_what_it_asks_for(): void
    {
        $this->assertTable('The addresses', self::addresses());
    }

    #[Test]
    public function every_test_and_every_file_the_page_names_is_there(): void
    {
        $this->assertEveryTestIsThere($this->document(self::PAGE), self::PAGE);
        $this->assertEveryFileIsThere(self::PAGE);
    }

    /** @return list<string> */
    public static function operations(): array
    {
        return array_map(static fn (array $one): string => self::line([
            self::code($one['key']),
            $one['label'],
            match (true) {
                $one['never_done_here'] => 'never from here',
                $one['approval_operation'] === null => 'by itself',
                default => 'a person, each time',
            },
            self::codeOrNone($one['approval_operation']),
            self::codeOrNone($one['guarded_operation']),
        ]), AutonomyCatalogue::manifest());
    }

    /** @return list<string> */
    public static function steps(): array
    {
        $lines = [];

        foreach (OfficerCycle::STEPS as $at => $class) {
            /** @var OfficerStep $step */
            $step = app($class);
            $lines[] = self::line([
                (string) ($at + 1),
                OfficerWords::plain('step.'.$step->key(), 'en'),
                self::code($step->operation()),
                self::codeOrNone($step->part()),
                self::codes($step->permissions()),
            ]);
        }

        return $lines;
    }

    /** @return list<string> */
    public static function lookups(): array
    {
        $tools = app(ToolRegistry::class);

        return array_map(
            static fn (string $tool): string => self::line([self::code($tool), self::code((string) $tools->permissionOf($tool))]),
            AgentRegistry::get(AgentRegistry::LEGAL)->tools,
        );
    }

    /** @return list<string> */
    public static function approvals(): array
    {
        // The keys carry dots, so the whole list is read and the entry taken out of it.
        $called = (array) trans('legal.approval_operation', [], 'en');
        $lines = [];

        foreach (ApprovalOperation::catalogue() as $operation => $takes) {
            $lines[] = self::line([
                self::code($operation),
                (string) ($called[$operation] ?? $operation),
                self::codes([$takes['permission'], ...ApprovalOperation::alsoCosts($operation)]),
                match (true) {
                    ! $takes['second_person'] => 'no',
                    $takes['for_the_one_named'] ?? false => 'yes, the one it names',
                    default => 'yes',
                },
                $takes['single_use'] ? 'once' : 'as long as it stands',
                self::holdsFor($takes['ttl_minutes']),
                $takes['qualified_reviewer'] ? 'yes' : 'no',
            ]);
        }

        return $lines;
    }

    /** @return list<string> */
    public static function addresses(): array
    {
        $lines = [];

        foreach (Route::getRoutes() as $route) {
            if (preg_match(self::ADDRESSES, $route->uri(), $found) !== 1) {
                continue;
            }

            $costs = array_map(static fn (array $anyOf): string => implode(' or ', array_map(self::code(...), $anyOf)), self::costsOf($route));

            foreach (array_diff($route->methods(), ['HEAD']) as $verb) {
                $lines[] = self::line([$verb, self::code($found[1]), implode(', ', $costs), in_array('reauth', $route->gatherMiddleware(), true) ? 'yes' : 'no']);
            }
        }

        sort($lines);

        return $lines;
    }

    /** @param  list<string>  $expected */
    private function assertTable(string $heading, array $expected): void
    {
        $said = explode("\n## ", explode("\n## {$heading}\n", $this->document(self::PAGE), 2)[1] ?? '', 2)[0];
        // The two lines that name the columns are not about anything.
        $written = array_slice(array_values(preg_grep('/^\|/', explode("\n", $said)) ?: []), 2);

        self::assertSame(
            ['has to be written' => [], 'is not so' => []],
            ['has to be written' => array_values(array_diff($expected, $written)), 'is not so' => array_values(array_diff($written, $expected))],
            self::PAGE.', "'.$heading.'"',
        );
        self::assertSame($expected, $written, 'The lines are all there and in another order.');
    }

    private static function holdsFor(?int $minutes): string
    {
        return match (true) {
            $minutes === null => 'no end of its own',
            $minutes % 1440 === 0 => ($minutes / 1440).($minutes === 1440 ? ' day' : ' days'),
            default => ($minutes / 60).' hours',
        };
    }

    private static function code(string $word): string
    {
        return '`'.$word.'`';
    }

    private static function codeOrNone(?string $word): string
    {
        return $word === null ? 'none' : self::code($word);
    }

    /** @param  array<string>  $words */
    private static function codes(array $words): string
    {
        return implode(', ', array_map(self::code(...), $words));
    }

    /** @param  list<string>  $cells */
    private static function line(array $cells): string
    {
        return '| '.implode(' | ', $cells).' |';
    }
}
