<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Skills;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk as Desk;
use App\Domain\Workforce\Costs\KeptResults;
use App\Domain\Workforce\Skills\Ability;
use App\Domain\Workforce\Skills\ContractCheck;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillDesk;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\Ways\AsksATool;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

final class SkillLibraryTest extends TestCase
{
    use RefreshDatabase;

    /** Where the version of every skill stands with what it did when it got that number. */
    private const WRITTEN_DOWN = 'resources/workforce/skills.json';

    #[Test]
    public function every_skill_holds_to_its_contract(): void
    {
        $this->assertInstanceOf(SkillLibrary::class, app(SkillCatalogue::class));
        // What was paid for is kept in front of the desk, and the desk itself stands behind it.
        $this->assertInstanceOf(KeptResults::class, app(Desk::class));
        $this->assertInstanceOf(SkillDesk::class, (fn (): Desk => $this->desk)->call(app(Desk::class)));
        $all = app(SkillCatalogue::class)->all();
        $this->assertGreaterThanOrEqual(50, count($all));

        foreach ($all as $key => $skill) {
            $this->assertSame($key, $skill->definition()->key);
            $this->assertSame([], app(ContractCheck::class)->of($skill), $key);
        }
    }

    /**
     * What a skill does is reviewed under its number. Whoever changes a definition gives it the next number and writes
     * the new line down here; the words it is called by are free.
     */
    #[Test]
    public function a_skill_that_does_something_else_has_another_version(): void
    {
        $now = array_map(static fn (Skill $one): array => ['version' => $one->definition()->version, 'digest' => SkillRegister::digest($one)], app(SkillCatalogue::class)->all());
        ksort($now);
        $kept = json_decode((string) file_get_contents(base_path(self::WRITTEN_DOWN)), true);

        foreach ($now as $key => $one) {
            if (($kept[$key]['digest'] ?? null) !== $one['digest']) {
                $this->assertGreaterThan($kept[$key]['version'] ?? 0, $one['version'], "{$key} does something else under the same number. ".json_encode([$key => $one]));
            }
        }

        $this->assertSame($kept, $now, 'Write the new versions down in '.self::WRITTEN_DOWN);
    }

    #[Test]
    public function no_skill_takes_an_address_a_command_or_a_scope_and_none_acts_outside(): void
    {
        foreach (app(SkillLibrary::class)->all() as $key => $skill) {
            $takes = array_keys($skill->definition()->input['properties']);
            $this->assertSame([], array_intersect($takes, ['url', 'address', 'sql', 'query', 'command', 'method', 'model', 'tool', 'office', 'user', 'permissions', 'token', 'path', 'host']), $key);
            $this->assertFalse($skill->definition()->input['additionalProperties'], $key);
            $this->assertNotContains($skill->act, ['pay', 'order', 'file', 'sign', 'publish'], $key);

            foreach ($skill->ways as $way) {
                // Strategy and law draft by offering; the one tool that writes nothing is all a skill reaches.
                $way instanceof AsksATool && $this->assertNotContains($way->tool(), ['strategy_draft', 'read_attachment'], $key);
            }

            // Only the public search leaves the house, and it says so.
            $this->assertSame($skill->definition()->reach === 'public', $skill->definition()->cost === 'research', $key);
        }
    }

    #[Test]
    public function every_field_of_work_that_was_asked_for_is_there(): void
    {
        $shelves = [];

        foreach (app(SkillLibrary::class)->all() as $key => $skill) {
            $shelves[app(SkillLibrary::class)->shelfOf($key)][] = $key;
        }

        $this->assertEmpty(array_diff(['financial_analysis', 'financial_reports', 'expense_analysis', 'tax_facts', 'cash_forecast', 'profitability', 'receivables_review', 'what_if'], $shelves['finance']));
        $this->assertEmpty(array_diff(['product_analysis', 'abc_classes', 'demand_forecast', 'stock_and_reorder', 'supplier_performance', 'commerce', 'customer_analysis', 'subscriptions'], $shelves['trade']));
        $this->assertEmpty(array_diff(['legal_research', 'rule_lookup', 'compliance_review', 'product_rules', 'legal_risks', 'contract_review', 'contract_draft', 'filing_papers'], $shelves['law']));
        $this->assertEmpty(array_diff(['market_research', 'public_research', 'rivals_and_prices', 'website_review', 'social_channels', 'reputation', 'opportunity_analysis', 'plan_draft', 'decision_analysis', 'group_portfolio'], $shelves['strategy']));
        $this->assertEmpty(array_diff(['odoo_coverage', 'data_quality', 'model_benchmark', 'find_evidence', 'read_document', 'read_scan', 'report_file', 'schedule_work', 'message_a_colleague', 'notify', 'ask_approval', 'review_work', 'listen', 'speak'], $shelves['work']));
    }

    #[Test]
    public function the_check_finds_what_a_skill_may_not_be(): void
    {
        $good = app(SkillLibrary::class)->get('financial_analysis');
        $is = $good->definition();
        $with = static fn (array $other): Skill => new Ability(new SkillDefinition(...[...get_object_vars($is), ...$other]), $good->act, $good->ways, $good->opens, $good->instead);
        $this->assertSame([], app(ContractCheck::class)->of($with([])));

        foreach ([
            'has_no_name' => ['names' => ['en' => 'Only here', 'ar' => '']], 'takes_what_it_does_not_name' => ['input' => ['type' => 'object', 'properties' => []]],
            'takes_the_scope_from_outside' => ['input' => ['type' => 'object', 'properties' => ['office_id' => ['type' => 'integer']], 'additionalProperties' => false]],
            'does_not_know_its_data' => ['data' => 'secret'], 'leaves_something_unseen' => ['effect' => 'draft', 'review' => 'none'], 'its_need_is_not_known' => ['needs' => ['a_miracle']],
            'its_cost_is_not_known' => ['cost' => 'research'],
        ] as $found => $other) {
            $this->assertContains($found, app(ContractCheck::class)->of($with($other)), $found);
        }

        $asks = new Ability($is, 'read_figures', [new AsksATool('legal_law', AsksATool::OFFICE), new AsksATool('drop_tables', AsksATool::OFFICE)], [], ['nobody']);
        $this->assertEqualsCanonicalizing(['its_tool_needs_more_rights', 'its_tool_is_not_there', 'its_alternative_is_not_there'], app(ContractCheck::class)->of($asks));
        $this->assertNotContains(Permissions::LEGAL_VIEW, $asks->mayUse());
    }
}
