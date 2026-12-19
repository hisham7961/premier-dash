<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\KpiDefinitions;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The page that explains where every number came from.
 *
 * It is the page an owner opens when a figure looks wrong, so two things have to hold. It
 * must be readable in the language they signed in with — this catalogue was half-translated
 * for a while, with Arabic headings over English explanations — and it must describe only
 * the figures their role actually shows them, or the help text becomes a list of the numbers
 * they are not allowed to see.
 */
final class KpiDefinitionTest extends TestCase
{
    use RefreshDatabase;

    /** Every field that carries prose, and the Arabic that has to sit beside it. */
    private const PROSE = ['name', 'source', 'formula', 'date_basis', 'currency', 'unavailable_when'];

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        $this->seedCompanies();
    }

    #[Test]
    public function every_figure_is_explained_in_both_languages(): void
    {
        foreach (KpiDefinitions::all() as $key => $definition) {
            foreach (self::PROSE as $field) {
                $this->assertArrayHasKey($field.'_ar', $definition, "{$key}.{$field} has no Arabic");
                $this->assertNotSame('', trim((string) $definition[$field.'_ar']), "{$key}.{$field}_ar is blank");
                $this->assertMatchesRegularExpression(
                    '/\p{Arabic}/u',
                    $definition[$field.'_ar'],
                    "{$key}.{$field}_ar is not written in Arabic",
                );
            }

            // A caution is optional, but it is either given in both languages or in neither.
            $this->assertSame(
                $definition['caution'] === null,
                $definition['caution_ar'] === null,
                "{$key} has a caution in one language only",
            );

            if ($definition['caution'] !== null) {
                $this->assertMatchesRegularExpression('/\p{Arabic}/u', $definition['caution_ar']);
            }
        }
    }

    #[Test]
    public function a_reader_is_only_told_about_the_figures_their_role_shows_them(): void
    {
        $salesOnly = $this->userWith([Permissions::SALES_VIEW]);

        $definitions = $this->actingAs($salesOnly)->getJson('/api/v1/kpis/definitions')
            ->assertOk()
            ->json('data');

        $this->assertArrayHasKey('confirmed_orders', $definitions);
        $this->assertArrayHasKey('order_count', $definitions);

        // Nothing financial, and nothing from a surface this role cannot open.
        foreach (['net_profit', 'cost_of_sales', 'receivables', 'cash_position', 'stock_value', 'new_vs_returning'] as $hidden) {
            $this->assertArrayNotHasKey($hidden, $definitions, "{$hidden} was described to a sales-only reader");
        }
    }

    #[Test]
    public function the_owner_is_given_every_definition_in_the_envelope_the_page_reads(): void
    {
        $response = $this->actingAs($this->userWith([], isOwner: true))
            ->getJson('/api/v1/kpis/definitions')
            ->assertOk();

        $this->assertCount(count(KpiDefinitions::all()), $response->json('data'));

        $response->assertJsonStructure([
            'data' => ['confirmed_orders' => ['name', 'name_ar', 'source', 'source_ar', 'formula', 'formula_ar']],
            'meta' => ['count', 'reporting_currency', 'timezone', 'note', 'note_ar'],
        ]);
    }

    /**
     * The working-capital formulas name the residual, because that is what the figures are.
     *
     * All three were written for the account-balance implementation and were not rewritten when
     * the measure became the residual as of the date. The balance form was not a different style
     * of the same answer, it was rejected for being wrong: a payment posts its own credit line to
     * the same account carrying the payment's date, so the balance filed the invoice under how
     * overdue the invoice was and the payment under how overdue the payment was — two wrong buckets
     * whose errors happened to cancel in the total. The owner reads these sentences behind the
     * information icon and sizes a collections decision on them.
     */
    #[Test]
    public function the_working_capital_formulas_name_the_residual(): void
    {
        $definitions = KpiDefinitions::all();

        foreach (['receivables', 'payables', 'receivables_ageing'] as $id) {
            $formula = $definitions[$id]['formula'];

            self::assertMatchesRegularExpression(
                '/residual|reconciled/i',
                $formula,
                "{$id} does not say that the figure is the residual",
            );
            self::assertStringNotContainsString('balance of the receivable accounts', $formula);
            self::assertStringNotContainsString('balance of the payable accounts', $formula);

            // The Arabic says the same thing, or the Arabic reader is told something else.
            self::assertMatchesRegularExpression(
                '/المتبقي|سُوِّي|سوي/u',
                $definitions[$id]['formula_ar'],
                "{$id} does not say in Arabic that the figure is the residual",
            );
        }
    }

    /**
     * The dictionary and the specification describe the same measure.
     *
     * Two documents the owner can read disagreed about cash position — the specification said the
     * closing rate, the dictionary said each entry's date — and the code followed the dictionary.
     * This is the drift guard for that class of defect.
     */
    #[Test]
    public function the_dictionary_and_the_specification_agree_about_the_working_capital_measures(): void
    {
        $specification = (string) file_get_contents(__DIR__.'/../../../../docs/KPI_DEFINITIONS.md');

        // The specification states the receivable measure as a residual too.
        self::assertMatchesRegularExpression('/residual/i', $specification);

        foreach (['receivables', 'payables'] as $id) {
            self::assertMatchesRegularExpression(
                '/residual|reconciled/i',
                KpiDefinitions::all()[$id]['formula'],
                "{$id} disagrees with the specification about what it measures",
            );
        }
    }
}
