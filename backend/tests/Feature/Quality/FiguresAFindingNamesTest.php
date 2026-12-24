<?php

declare(strict_types=1);

namespace Tests\Feature\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\FigureNames;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Quality\Checks\MissingModels;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Reconciliation\FinancialMeasure;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Tests\TestCase;

/**
 * The figures a finding of the data quality page spoils: each is one the product shows, and stands there
 * by its name in the reader's language.
 */
final class FiguresAFindingNamesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function every_figure_a_check_names_is_on_record_and_has_a_name_in_both_languages(): void
    {
        $named = $this->everyFigureNamed();
        $this->assertContains('revenue', $named);
        $this->assertGreaterThan(40, count($named));

        foreach ($named as $id) {
            $this->assertTrue(MetricRegistry::has($id), "Nothing here is called '{$id}'.");
            $name = FigureNames::of($id);
            $this->assertMatchesRegularExpression('/^[A-Z][a-z]/', $name['en'], $id);
            $this->assertMatchesRegularExpression('/^\p{Arabic}/u', $name['ar'], $id);
            $this->assertStringNotContainsString('_', $name['en'].$name['ar'], $id);
        }
    }

    #[Test]
    public function confirmed_orders_and_invoiced_sales_are_two_figures_with_two_names(): void
    {
        $this->assertSame(['en' => 'Revenue (orders)', 'ar' => 'الإيراد (حسب أوامر البيع)'], FigureNames::of('revenue'));
        $this->assertSame(['en' => 'Invoiced revenue', 'ar' => 'الإيراد المفوتر'], FigureNames::of('invoiced_revenue'));

        // Each is what the comparison with Odoo adds up: orders for the one, invoices for the other.
        $measures = FinancialMeasure::all();
        $this->assertSame(['sales_orders', true], [$measures['sales_total']['local_table'], in_array('revenue', $measures['sales_total']['metrics'], true)]);
        $this->assertSame(['invoices', true], [$measures['invoiced_revenue']['local_table'], in_array('invoiced_revenue', $measures['invoiced_revenue']['metrics'], true)]);
    }

    #[Test]
    public function what_a_kept_finding_names_is_read_by_its_name_and_an_id_nobody_knows_is_left_out(): void
    {
        $this->assertSame(
            [
                ['key' => 'revenue', 'name' => 'Revenue (orders)', 'name_ar' => 'الإيراد (حسب أوامر البيع)'],
                ['key' => 'purchase_total', 'name' => MetricRegistry::get('purchase_total')->label, 'name_ar' => MetricRegistry::get('purchase_total')->labelAr],
            ],
            FigureNames::listed(['revenue', 'a_figure_of_long_ago', 'purchase_total', 'revenue']),
        );
    }

    #[Test]
    public function the_page_is_given_the_names_whatever_the_business_of_the_companies(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $reader = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_VIEW_SYNC_HEALTH], [$company->id]);

        $report = $this->actingAs($reader)->getJson('/api/v1/admin/data-quality')->assertOk()->json('data');
        $all = [...$report['confirmed'], ...$report['warnings'], ...$report['unknowns'], ...$report['healthy']];
        $spoiling = array_filter($all, static fn (array $one): bool => $one['affected_metrics'] !== []);
        $this->assertNotSame([], $spoiling);

        foreach ($spoiling as $finding) {
            $this->assertSame(array_values(array_unique($finding['affected_metrics'])), array_column($finding['affected_figures'], 'key'), $finding['check']);
        }

        $orders = collect($spoiling)->first(static fn (array $one): bool => in_array('revenue', $one['affected_metrics'], true));
        $this->assertContains('الإيراد (حسب أوامر البيع)', array_column($orders['affected_figures'], 'name_ar'));
    }

    /** @return list<string> */
    private function everyFigureNamed(): array
    {
        $named = [];

        foreach (QualityRegistry::checks() as $check) {
            $named = [...$named, ...$check->affectedMetrics()];
        }

        foreach (FinancialMeasure::all() as $measure) {
            $named = [...$named, ...$measure['metrics']];
        }

        // A model Odoo does not give takes figures of its own with it.
        foreach ((new ReflectionClass(MissingModels::class))->getConstants() as $held) {
            if (is_array($held)) {
                foreach (array_filter($held, is_array(...)) as $ids) {
                    $named = [...$named, ...array_values(array_filter($ids, is_string(...)))];
                }
            }
        }

        return array_values(array_unique($named));
    }
}
