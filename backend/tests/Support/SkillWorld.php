<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use Illuminate\Support\Facades\DB;

/** The offices, with every skill reviewed and an office whose governance lets every act be asked for. */
trait SkillWorld
{
    use WorkforceWorld;

    /** Every right but those that change something nobody here has to change. @return list<string> */
    private static function everyRight(): array
    {
        return array_values(array_diff(Permissions::all(), [Permissions::WORKFORCE_ADMINISTER, Permissions::STRATEGY_ADMINISTER, Permissions::ADMIN_MANAGE_USERS]));
    }

    /** @param  list<string>|null  $permissions  what the insider holds, everything where nothing is said */
    private function openTheSkills(?array $permissions = null): void
    {
        // What the offices give everybody already is not asked for twice.
        $this->openTheOffices(array_values(array_diff($permissions ?? self::everyRight(), [Permissions::STRATEGY_VIEW, Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_VIEW_GROUP, Permissions::REPORTS_VIEW_COMBINED])));
        $this->letEveryActBeAsked();

        $versions = array_map(static fn (Skill $one): int => $one->definition()->version, app(SkillCatalogue::class)->all());
        $this->assertSame([], app(SkillRegister::class)->review($versions, 'Invented', $this->owner));
    }

    /** What `gov` answers is its own to test. Here it says yes, or what a test wants it to say. */
    private function letEveryActBeAsked(?Verdict $says = null): void
    {
        $this->app->bind(Capabilities::class, static fn (): Capabilities => new class($says ?? Verdict::allowed()) implements Capabilities
        {
            public function __construct(private readonly Verdict $says) {}

            public function of(ActingFor $acting, string $act, ?SkillDefinition $skill = null): Verdict
            {
                return $this->says;
            }
        });
    }

    /**
     * An employee whose terms name these skills in their version of today, and every right one of them may use.
     *
     * @param  list<string>  $skills
     * @param  list<string>|null  $permissions
     */
    private function employeeWith(WorkforceOffice $office, array $skills, ?array $permissions = null): WorkforceDeployment
    {
        $all = app(SkillCatalogue::class)->all();

        return $this->employ($office, ['skills' => array_map(static fn (string $key): array => ['key' => $key, 'version' => $all[$key]->definition()->version], $skills), 'permissions' => $permissions ?? self::everyRight()]);
    }

    /** An order of one product in the books of a company, the product known to it by name. */
    private function sell(string $which, string $product, string $amount, ?int $partner = null): void
    {
        $books = $this->mirror($which);
        $number = $books->product($product);
        $order = $books->order('O/'.$number, '2026-05-04', [['product' => $number, 'ordered' => '2', 'subtotal' => $amount]], $partner === null ? [] : ['partner' => $partner]);
        DB::table('sales_order_items')->where('sales_order_id', $order->id)->update(['product_id' => DB::table('products')->where('odoo_connection_id', $books->company->odoo_connection_id)->where('odoo_id', $number)->value('id')]);
    }

    /** @param  array<string, mixed>  $input */
    private function use(WorkforceOffice $office, string $skill, array $input = [], ?User $by = null, ?WorkforceDeployment $employee = null): SkillResult
    {
        $by ??= $this->insider;

        return app(SkillDesk::class)->use($employee === null ? ActingFor::person($by, $office) : ActingFor::employee($employee, $by, $office, $this->pastTheDoors(static fn (): array => WorkforceDeployment::query()->with('version')->findOrFail($employee->id)->version->terms['permissions'] ?? [])), $skill, $input);
    }

    private function useAs(WorkforceDeployment $employee, WorkforceOffice $office, string $skill, array $input = [], ?User $by = null): SkillResult
    {
        return $this->use($office, $skill, $input, $by, $employee);
    }

    /** Something every skill can work with, so that all of them can be asked. @return array<string, mixed> */
    private static function somethingFor(string $skill): array
    {
        $days = ['from' => '2026-05-01', 'to' => '2026-05-31'];

        return [
            'financial_analysis' => $days, 'financial_reports' => ['report' => 'financial_summary'] + $days, 'expense_analysis' => $days, 'tax_facts' => $days, 'profitability' => $days, 'receivables_review' => $days,
            'what_if' => ['assumptions' => [['lever' => 'selling_price', 'change_percent' => '5']], 'range' => 'last_year'], 'product_analysis' => $days, 'abc_classes' => ['range' => 'last_year'], 'demand_forecast' => ['metric' => 'revenue'],
            'supplier_performance' => $days, 'commerce' => $days, 'customer_analysis' => $days, 'subscriptions' => ['view' => 'movement', 'range' => 'last_year'],
            'legal_research' => ['place' => 'KW', 'topic' => 'corporate_tax'], 'rule_lookup' => ['place' => 'KW', 'as_of' => '2026-05-31'], 'product_rules' => ['place' => 'KW', 'as_of' => '2026-05-31', 'about' => 'product_requirement'],
            'tax_position' => $days, 'contract_review' => ['document_id' => 1], 'filing_papers' => ['purpose' => 'audit'] + $days,
            'public_research' => ['kind' => 'market', 'words' => ['handmade soap']], 'product_and_price_research' => ['kind' => 'product', 'words' => ['handmade soap']],
            'opportunity_draft' => ['type' => 'product', 'title' => 'Soap for hotels', 'because' => 'Hotels asked for it'],
            'plan_draft' => ['question' => 'Sell a tenth more', 'metric' => 'invoiced_revenue', 'over' => 'quarter', 'how' => 'percent', 'by' => '10', 'until' => '2027-03-31'],
            'decision_draft' => ['question' => 'Should we open a shop?', 'kind' => 'investment', 'why' => 'It was asked for'],
            'find_evidence' => ['words' => 'soap'], 'read_scan' => ['document_id' => 1], 'report_file' => ['report' => 'sales_by_product'] + $days,
            'open_task' => ['title' => 'Count the soap'], 'schedule_work' => ['what' => 'Count the soap', 'every' => 'week'], 'message_a_colleague' => ['to' => 1, 'words' => 'Good morning'], 'notify' => ['words' => 'Good morning'],
            'ask_approval' => ['what' => 'Order more soap'], 'review_work' => ['work' => 1], 'listen' => ['recording' => 1], 'speak' => ['words' => 'Good morning'],
        ][$skill] ?? [];
    }
}
