<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\Permissions;
use App\Domain\Research\Search\AdapterDesk;
use App\Domain\Research\Search\SearchService;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Contracts\SkillCatalogue;
use App\Domain\Workforce\Contracts\SkillDesk;
use App\Domain\Workforce\Governance\Verdict;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillDefinition;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\SkillResult;
use App\Models\ResearchAdapter;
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

    /** A search service that takes money for each search. It is invented and never called. */
    private function aSearchWithAPrice(string $price = '0.005'): void
    {
        app(AdapterDesk::class)->change(ResearchAdapter::SERVICE, ['is_on' => true, 'service' => SearchService::BRAVE, 'secret' => 'invented', 'price' => $price], $this->owner);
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

    /**
     * May 2026 in each of these books, read from Odoo to the last record: an invoice of the amount, an entry of the
     * same amount as income, and 40 of rent paid from the bank. So the profit is twice the amount less 40, and the bank stands at -40.
     *
     * @param  array<string, string>  $amounts  by the books
     */
    private function aMonthOfBooks(array $amounts = ['ours' => '1000.500', 'gulf' => '100.000', 'riyadh' => '200.000']): void
    {
        foreach ($amounts as $which => $amount) {
            $books = $this->mirror($which)->readEverything()->read('shipments', 'subscription_plans');
            $buyer = $books->partner('Buyer of '.$which);
            $books->invoice('S/1', '2026-05-04', ['untaxed' => $amount, 'partner' => $buyer]);
            $books->entry('E/1', '2026-05-05', [[$books->account('asset_receivable', 'Debtors'), $amount, '0'], [$books->account('income', 'Sales'), '0', $amount]]);
            $books->entry('E/2', '2026-05-06', [[$books->account('expense', 'Rent'), '40.000', '0'], [$books->account('asset_cash', 'Bank'), '0', '40.000']]);
            $this->sell($which, 'Soap of '.$which, $amount, $buyer);
        }
    }

    /** @return array<string, string|null> the amounts by key; null where one is not known */
    private static function amounts(SkillResult $result): array
    {
        return array_column(array_map(static fn (Figure $one): array => [$one->key, $one->value], $result->figures), 1, 0);
    }

    /** The insider as the database knows them has these rights no longer. Whoever was read before is not told. */
    private function takeAway(string ...$rights): void
    {
        $ids = DB::table('permissions')->whereIn('key', $rights)->pluck('id');
        DB::table('permission_user')->where('user_id', $this->insider->id)->whereIn('permission_id', $ids)->delete();
        DB::table('permission_role')->whereIn('permission_id', $ids)->delete();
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
            'figure_traced' => ['figure' => 'store_sales'] + $days, 'change_tried' => ['question' => 'commerce'] + $days,
            'financial_analysis' => $days, 'financial_reports' => ['report' => 'financial_summary'] + $days, 'expense_analysis' => $days, 'tax_facts' => $days, 'profitability' => $days, 'receivables_review' => $days,
            'what_if' => ['assumptions' => [['lever' => 'selling_price', 'change_percent' => '5']], 'range' => 'last_year'], 'product_analysis' => $days, 'abc_classes' => ['range' => 'last_month'], 'demand_forecast' => ['metric' => 'revenue'],
            'supplier_performance' => $days, 'commerce' => $days, 'customer_analysis' => $days, 'subscriptions' => ['view' => 'movement', 'range' => 'last_year'],
            'legal_research' => ['place' => 'KW', 'topic' => 'corporate_tax'], 'rule_lookup' => ['place' => 'KW', 'as_of' => '2026-05-31'], 'product_rules' => ['place' => 'KW', 'as_of' => '2026-05-31', 'about' => 'product_requirement'],
            'tax_position' => $days, 'contract_review' => ['document_id' => 1], 'filing_papers' => ['purpose' => 'audit'] + $days,
            'public_research' => ['kind' => 'market', 'words' => ['handmade soap']], 'product_and_price_research' => ['kind' => 'product', 'words' => ['handmade soap']],
            'opportunity_draft' => ['type' => 'product', 'title' => 'Soap for hotels', 'because' => 'Hotels asked for it'],
            'plan_draft' => ['question' => 'Sell a tenth more', 'metric' => 'invoiced_revenue', 'over' => 'quarter', 'how' => 'percent', 'by' => '10', 'until' => now()->addMonthsNoOverflow(6)->endOfQuarter()->toDateString()],
            'decision_draft' => ['question' => 'Should we open a shop?', 'kind' => 'investment', 'why' => 'It was asked for'],
            'find_evidence' => ['words' => 'soap'], 'read_scan' => ['document_id' => 1], 'report_file' => ['report' => 'sales_by_product'] + $days,
            'open_task' => ['title' => 'Count the soap'], 'schedule_work' => ['what' => 'Count the soap', 'every' => 'week'], 'message_a_colleague' => ['to' => 1, 'words' => 'Good morning'], 'notify' => ['words' => 'Good morning'],
            'ask_for_a_meeting' => ['about' => 'Soap', 'why' => 'To choose a supplier'], 'ask_approval' => ['what' => 'Order more soap'], 'review_work' => ['work' => 1], 'listen' => ['recording' => 1], 'speak' => ['words' => 'Good morning'],
        ][$skill] ?? [];
    }
}
