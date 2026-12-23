<?php

declare(strict_types=1);

namespace Tests\Feature\Admin;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Reorder\ReorderPolicy;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Writing the replenishment policy V3 §34 asks to be configurable.
 *
 * The rules that matter here are the ones about *width*: a setting that would mean nothing at the
 * width it is written at is refused rather than stored and ignored. Stored and ignored is the worst
 * answer — an administrator who sets a service level on a supplier rule and sees it saved has been
 * told it will be used.
 */
final class ThresholdPolicyApiTest extends TestCase
{
    use RefreshDatabase;

    private int $connectionId;

    private int $companyId;

    private int $otherCompanyId;

    private int $productId;

    private int $supplierId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connectionId = $connection->id;
        $this->companyId = $first->id;
        $this->otherCompanyId = $second->id;

        $this->productId = Product::query()->create([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 951, 'company_id' => null,
            'name' => 'Insulin pen', 'product_type' => 'consu', 'is_storable' => true,
            'uom_name' => 'Units', 'list_price' => '1.000', 'standard_price' => '0.500',
            'currency_code' => 'KWD', 'active' => true, 'synced_at' => now(),
        ])->id;

        $this->supplierId = DB::table('partners')->insertGetId([
            'odoo_connection_id' => $connection->id, 'odoo_id' => 4401, 'company_id' => $first->id,
            'name' => 'Gulf Medical Supplies', 'is_company' => true, 'is_supplier' => true,
            'supplier_rank' => 3, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    #[Test]
    public function a_rule_may_say_only_how_the_product_is_packaged(): void
    {
        /*
         * Before §34 a rule could say one thing, so a low-stock quantity was simply required. A
         * rule that sets a box size and nothing else must not be made to assert a low-stock level
         * its author never chose — and nought was the column's old default, which is a level a
         * product crosses the day the shelf empties.
         */
        $response = $this->actingAs($this->manager())->postJson($this->url(), [
            'company_id' => $this->companyId,
            'product_id' => $this->productId,
            'order_multiple' => '12',
        ]);

        $response->assertStatus(201);

        $row = DB::table('inventory_thresholds')->find($response->json('data.id'));
        $this->assertNull($row->low_stock_qty);
        $this->assertSame('12.000000', $row->order_multiple);
        $this->assertSame(10, (int) $row->priority);
    }

    #[Test]
    public function a_rule_that_says_nothing_at_all_is_refused(): void
    {
        $this->actingAs($this->manager())
            ->postJson($this->url(), ['company_id' => $this->companyId, 'product_id' => $this->productId])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['low_stock_qty']);
    }

    #[Test]
    public function a_service_level_the_safety_table_does_not_hold_is_refused(): void
    {
        /*
         * The factor a service level implies is read off a table of exact decimals, because the
         * inverse normal has no closed form and this engine holds no floats. A level the table does
         * not hold would be stored and then silently produce no safety stock at all.
         */
        $this->actingAs($this->manager())
            ->postJson($this->url(), [
                'company_id' => $this->companyId, 'low_stock_qty' => '10', 'service_level' => '0.9630',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['service_level']);
    }

    #[Test]
    public function a_supplier_rule_carries_what_that_supplier_constrains(): void
    {
        $response = $this->actingAs($this->manager())->postJson($this->url(), [
            'company_id' => $this->companyId,
            'supplier_id' => $this->supplierId,
            'lead_time_days' => '9.5',
            'minimum_order_qty' => '50',
            'order_multiple' => '10',
            'purchase_budget' => '8000',
        ]);

        $response->assertStatus(201)->assertJsonPath('data.scope', 'supplier');
        $this->assertSame(20, (int) DB::table('inventory_thresholds')->find($response->json('data.id'))->priority);
    }

    #[Test]
    public function a_supplier_rule_carrying_a_product_decision_is_refused_and_says_why(): void
    {
        $response = $this->actingAs($this->manager())->postJson($this->url(), [
            'company_id' => $this->companyId,
            'supplier_id' => $this->supplierId,
            'lead_time_days' => '9.5',
            'service_level' => '0.9900',
            'min_coverage_days' => 14,
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('scoped to a supplier', (string) $response->json('message'));
        $this->assertStringContainsString('service_level', (string) $response->json('message'));
        $this->assertStringContainsString('min_coverage_days', (string) $response->json('message'));
        $this->assertSame(0, DB::table('inventory_thresholds')->count());
    }

    #[Test]
    public function the_width_is_read_from_the_row_the_request_will_leave_behind(): void
    {
        /*
         * A PATCH adding a budget to an existing supplier rule names no scope column, so reading
         * the width from the request alone would let it through — and a PATCH adding a service
         * level to that same rule would be let through for the same reason.
         */
        $rule = $this->rule([
            'company_id' => $this->companyId, 'supplier_id' => $this->supplierId,
            'lead_time_days' => '9.00', 'priority' => 20,
        ]);

        $this->actingAs($this->manager())
            ->patchJson($this->url($rule), ['purchase_budget' => '8000'])
            ->assertStatus(200);

        $this->actingAs($this->manager())
            ->patchJson($this->url($rule), ['service_level' => '0.9900'])
            ->assertStatus(422);

        $this->assertNull(DB::table('inventory_thresholds')->find($rule)->service_level);
        $this->assertSame('8000.000000', DB::table('inventory_thresholds')->find($rule)->purchase_budget);
    }

    #[Test]
    public function a_budget_against_one_product_is_refused(): void
    {
        $response = $this->actingAs($this->manager())->postJson($this->url(), [
            'company_id' => $this->companyId,
            'product_id' => $this->productId,
            'purchase_budget' => '8000',
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('caps a run of orders', (string) $response->json('message'));
    }

    #[Test]
    public function a_budget_naming_no_company_is_refused(): void
    {
        /*
         * A rule naming no company applies to every company the owner holds, and those have no
         * single currency between them. An amount written there would be a figure with no unit.
         */
        $response = $this->actingAs($this->owner())->postJson($this->url(), [
            'company_id' => null,
            'purchase_budget' => '8000',
        ]);

        $response->assertStatus(422);
        $this->assertStringContainsString('own currency', (string) $response->json('message'));
    }

    #[Test]
    public function a_rule_for_every_company_is_set_only_by_the_owner(): void
    {
        // It would say what counts as low in companies the manager was never given, and the manager could
        // neither change it afterwards nor take it away.
        $own = $this->rule(['company_id' => $this->companyId, 'low_stock_qty' => '10']);
        $manager = $this->manager();

        foreach ([[], ['company_id' => null], ['product_id' => $this->productId]] as $width) {
            $this->actingAs($manager)
                ->postJson($this->url(), $width + ['low_stock_qty' => '600'])
                ->assertStatus(422)
                ->assertJsonPath('message', 'A rule that names no company applies to every company, so only the owner can set one. Choose the company this rule is for.');
        }

        $this->actingAs($manager)->patchJson($this->url($own), ['company_id' => null])->assertStatus(422);
        $this->assertSame([$this->companyId], DB::table('inventory_thresholds')->pluck('company_id')->all());

        // One of a company's own they go on changing, and need not name the company again.
        $this->actingAs($manager)->patchJson($this->url($own), ['low_stock_qty' => '20'])->assertOk();

        $owner = $this->userWith([], [$this->companyId], isOwner: true);
        $this->actingAs($owner)
            ->postJson($this->url(), ['low_stock_qty' => '600'])
            ->assertCreated()
            ->assertJsonPath('data.scope', 'all companies');
        $this->actingAs($owner)->patchJson($this->url($own), ['company_id' => null])->assertOk();
        $this->assertSame([null, null], DB::table('inventory_thresholds')->pluck('company_id')->all());
    }

    #[Test]
    public function a_rule_of_a_company_they_were_not_given_is_answered_like_a_number_nobody_has(): void
    {
        $theirs = $this->rule(['company_id' => $this->otherCompanyId, 'low_stock_qty' => '10']);
        $manager = $this->manager();

        foreach (['patchJson', 'deleteJson'] as $act) {
            [$there, $nowhere] = array_map(fn (int $number): array => $this->actingAs($manager)
                ->{$act}($this->url($number), ['low_stock_qty' => '1'])
                ->assertNotFound()
                ->json(), [$theirs, 999999]);

            $this->assertSame($nowhere, $there, "the answer to {$act} tells that another company has a rule");
        }

        $this->assertSame('10.000000', DB::table('inventory_thresholds')->find($theirs)->low_stock_qty);
    }

    #[Test]
    public function a_coverage_ceiling_below_its_floor_is_refused(): void
    {
        $this->actingAs($this->manager())
            ->postJson($this->url(), [
                'company_id' => $this->companyId, 'min_coverage_days' => 30, 'max_coverage_days' => 14,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['max_coverage_days']);
    }

    #[Test]
    public function a_flat_cover_of_days_has_to_say_how_many(): void
    {
        $this->actingAs($this->manager())
            ->postJson($this->url(), [
                'company_id' => $this->companyId,
                'safety_stock_method' => ReorderPolicy::SAFETY_COVERAGE_DAYS,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['safety_stock_days']);

        $this->actingAs($this->manager())
            ->postJson($this->url(), [
                'company_id' => $this->companyId,
                'safety_stock_method' => ReorderPolicy::SAFETY_MEASURED,
            ])
            ->assertStatus(201);
    }

    #[Test]
    public function a_supplier_the_caller_cannot_see_is_refused(): void
    {
        $hidden = DB::table('partners')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 4402,
            'company_id' => $this->otherCompanyId, 'name' => 'Far Trading', 'is_company' => true,
            'is_supplier' => true, 'supplier_rank' => 1, 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->manager())
            ->postJson($this->url(), ['company_id' => $this->companyId, 'supplier_id' => $hidden, 'lead_time_days' => '4'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id']);
    }

    #[Test]
    public function what_another_account_shares_is_refused_like_a_number_that_never_was(): void
    {
        // Shared within one Odoo account is not shared with everybody: that a row names no company says
        // nothing about which account it came from.
        [, , , $far] = $this->seedTwoConnections();
        $theirs = [
            'product_id' => Product::query()->create([
                'odoo_connection_id' => $far->id, 'odoo_id' => 951, 'company_id' => null,
                'name' => 'Far product', 'product_type' => 'consu', 'is_storable' => true,
                'uom_name' => 'Units', 'list_price' => '1.000', 'standard_price' => '0.500',
                'currency_code' => 'SAR', 'active' => true, 'synced_at' => now(),
            ])->id,
            'supplier_id' => DB::table('partners')->insertGetId([
                'odoo_connection_id' => $far->id, 'odoo_id' => 4401, 'company_id' => null,
                'name' => 'Far supplier', 'is_company' => true, 'is_supplier' => true,
                'supplier_rank' => 3, 'active' => true, 'created_at' => now(), 'updated_at' => now(),
            ]),
        ];
        $manager = $this->manager();

        foreach ($theirs as $field => $id) {
            [$there, $nowhere] = array_map(fn (int $number): array => $this->actingAs($manager)
                ->postJson($this->url(), ['company_id' => $this->companyId, $field => $number, 'lead_time_days' => '4'])
                ->assertStatus(422)
                ->assertJsonValidationErrors([$field])
                ->json(), [$id, 999999]);

            $this->assertSame($nowhere, $there, "the answer about {$field} tells whether another account has it");
        }

        $this->assertSame(0, DB::table('inventory_thresholds')->count());
    }

    #[Test]
    public function a_partner_who_is_not_a_supplier_is_refused(): void
    {
        $customer = DB::table('partners')->insertGetId([
            'odoo_connection_id' => $this->connectionId, 'odoo_id' => 4403,
            'company_id' => $this->companyId, 'name' => 'Al Salam Clinic', 'is_company' => true,
            'is_customer' => true, 'is_supplier' => false, 'customer_rank' => 4, 'active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->manager())
            ->postJson($this->url(), ['company_id' => $this->companyId, 'supplier_id' => $customer, 'lead_time_days' => '4'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['supplier_id']);
    }

    #[Test]
    public function the_list_reports_the_policy_and_the_levels_it_resolves_through(): void
    {
        $this->rule([
            'company_id' => $this->companyId, 'supplier_id' => $this->supplierId,
            'lead_time_days' => '9.00', 'minimum_order_qty' => '50.000000', 'priority' => 20,
        ]);

        $response = $this->actingAs($this->manager())->getJson($this->url());

        $response->assertStatus(200)
            ->assertJsonPath('data.0.scope', 'supplier')
            ->assertJsonPath('data.0.supplier', 'Gulf Medical Supplies')
            ->assertJsonPath('data.0.lead_time_days', '9.00')
            ->assertJsonPath('data.0.minimum_order_qty', '50.000000')
            ->assertJsonPath('data.0.low_stock_qty', null)
            ->assertJsonPath('meta.levels', ['product', 'supplier', 'brand', 'company']);

        $this->assertContains('0.9500', $response->json('meta.service_levels'));
        $this->assertSame(ReorderPolicy::SAFETY_METHODS, $response->json('meta.safety_stock_methods'));
        $this->assertStringContainsString('one field at a time', (string) $response->json('meta.precedence'));
    }

    #[Test]
    public function a_change_is_on_the_trail_of_the_company_and_says_nothing_of_what_the_rule_was_for_another(): void
    {
        $id = $this->rule(['company_id' => $this->companyId, 'supplier_id' => $this->supplierId, 'purchase_budget' => '4317.000']);
        $change = function (array $sent) use ($id): AuditLog {
            $this->actingAs($this->owner())->patchJson($this->acrossCompanies($this->url($id)), $sent)->assertOk();

            return AuditLog::query()->where('action', 'admin.threshold_updated')->latest('id')->firstOrFail();
        };

        $own = $change(['purchase_budget' => '5000']);
        $this->assertSame($this->companyId, (int) $own->company_id);
        $this->assertStringContainsString('4317', (string) json_encode($own->changes['purchase_budget']));

        $gone = $change(['company_id' => $this->otherCompanyId, 'purchase_budget' => '6000']);
        $this->assertSame($this->otherCompanyId, (int) $gone->company_id);
        $this->assertEquals(['company_id' => ['from' => $this->companyId, 'to' => $this->otherCompanyId]], $gone->changes);
        $this->assertContains('purchase_budget', $gone->context['fields']);
    }

    #[Test]
    public function writing_a_policy_needs_the_permission_to_manage_thresholds(): void
    {
        $this->actingAs($this->userWith([Permissions::ADMIN_VIEW, Permissions::INVENTORY_VIEW], [$this->companyId]))
            ->postJson($this->url(), [
                'company_id' => $this->companyId, 'product_id' => $this->productId, 'order_multiple' => '12',
            ])
            ->assertStatus(403);

        $this->assertSame(0, DB::table('inventory_thresholds')->count());
    }

    private function manager(): User
    {
        return $this->userWith(
            [Permissions::ADMIN_VIEW, Permissions::INVENTORY_MANAGE_THRESHOLDS, Permissions::INVENTORY_VIEW],
            [$this->companyId],
        );
    }

    private function owner(): User
    {
        return $this->userWithEverything([$this->companyId, $this->otherCompanyId]);
    }

    private function url(?int $id = null): string
    {
        return '/api/v1/admin/thresholds'.($id === null ? '' : '/'.$id);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function rule(array $attributes): int
    {
        return DB::table('inventory_thresholds')->insertGetId(array_merge([
            'expiry_warning_days' => 30,
            'priority' => 100,
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ], $attributes));
    }
}
