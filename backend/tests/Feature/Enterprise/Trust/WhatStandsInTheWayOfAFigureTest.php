<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Trust;

use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Jobs\Enterprise\LookForWhatDisagrees;
use App\Models\ConnectRun;
use App\Models\FabricDrift;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksForFigures;
use Tests\Support\EnterpriseWorld;
use Tests\Support\TrustWorld;
use Tests\TestCase;

/** A source that tells its data differently lowers the figures that rest on what changed, says so, and lowers no other. */
final class WhatStandsInTheWayOfAFigureTest extends TestCase
{
    use AsksForFigures;
    use EnterpriseWorld;
    use RefreshDatabase;
    use TrustWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2026-05-28 09:00', 'UTC'));
        $this->openTheTrust();
        $this->sold('store', ['1' => ['2026-05-04', '10', ['tax' => '1']], '2' => ['2026-05-06', '20', ['tax' => '2']], '3' => ['2026-05-08', '30', ['tax' => '3']]]);
    }

    /** The shop tells no tax from the 20th on: 6 are known until then, and what came after is not nothing. */
    #[Test]
    public function a_field_that_vanished_lowers_what_uses_it_and_nothing_else(): void
    {
        $this->theTaxVanishes();
        $tax = $this->figure('store_tax', $this->ours);
        $this->assertSame(['estimated', '6.000'], [$tax->state, $tax->decimal()]);
        $this->assertStringContainsString('has not told “Tax” since 20 May 2026', (string) $tax->basisIn('en'));
        $this->assertStringContainsString('يذكر «الضريبة» منذ 20 مايو 2026', (string) $tax->basisIn('ar'));

        foreach (['store_sales' => '100.000', 'store_order_count' => '4'] as $figure => $value) {
            $other = $this->figure($figure, $this->ours);
            $this->assertSame($value, $other->decimal() ?? (string) $other->value);
            $this->assertStringNotContainsString('Tax', (string) $other->basisIn('en'));
        }
    }

    #[Test]
    public function where_nothing_of_it_is_told_any_more_there_is_no_figure_and_never_a_nought(): void
    {
        $this->theTaxVanishes();
        $tax = $this->figure('store_tax', $this->ours, from: '2026-05-20', to: '2026-05-27');
        $this->assertFalse($tax->isAvailable());
        $this->assertNull($tax->value);
        $this->assertStringContainsString('so this figure is not known', (string) $tax->detail);
        $this->assertStringContainsString('فهذا الرقم غير معروف', (string) $tax->detailAr);
        $this->assertSame('40.000', $this->figure('store_sales', $this->ours, from: '2026-05-20', to: '2026-05-27')->decimal());
        // Before it went, nothing is missing.
        $this->assertStringNotContainsString('Tax', (string) $this->figure('store_tax', $this->ours, to: '2026-05-19')->basisIn('en'));
    }

    #[Test]
    public function a_shop_that_still_tells_it_goes_on_being_counted(): void
    {
        $this->sold('storeTwo', ['1' => ['2026-05-22', '50', ['tax' => '5']]]);
        $this->theTaxVanishes();
        $tax = $this->figure('store_tax', $this->ours, from: '2026-05-20', to: '2026-05-27');
        $this->assertSame(['estimated', '5.000'], [$tax->state, $tax->decimal()]);
    }

    #[Test]
    public function looking_does_not_bring_a_field_back_and_telling_it_again_does(): void
    {
        $this->theTaxVanishes();
        $drift = $this->got('drifts')[0];
        $this->assertSame(['field', '2026-05-20', 'Tax is gone'], [$drift['kind'], $drift['day'], str_contains($drift['says']['text'], '“Tax”') ? 'Tax is gone' : $drift['says']['text']]);
        $this->assertContains('store_tax', $this->namesThem($drift['touches']));
        $this->actingAs($this->insider)->postJson($this->address("drifts/{$drift['id']}/look"), ['why' => 'The shop sent an update last night.'])->assertOk()->assertJsonPath('data.state', FabricDrift::LOOKED);
        $this->postJson($this->address("drifts/{$drift['id']}/look"), ['why' => 'The shop sent an update last night.'])->assertConflict();
        $this->app->forgetScopedInstances();
        $this->assertFalse($this->figure('store_tax', $this->ours, from: '2026-05-20', to: '2026-05-27')->isAvailable());

        $run = $this->reading('store', '2026-05-27');
        $this->sold('store', ['4' => ['2026-05-20', '40', ['tax' => '4', 'seen_at' => '2026-05-27T10:00:00Z']]], $run);
        $this->lookAround();
        $this->assertSame('10.000', $this->figure('store_tax', $this->ours)->decimal());
        $this->assertSame([], $this->got('drifts'));
        // Looked at again and again, the same readings ask nothing twice.
        $this->lookAround();
        $this->assertSame(1, DB::table('fabric_drifts')->count());
    }

    /** A page of February that had the tax says nothing of today, whichever way it is read. */
    #[Test]
    public function older_months_do_not_bring_a_field_back(): void
    {
        $this->theTaxVanishes();

        foreach ([[ConnectRun::PAST, 'f1', '2026-02-01'], [ConnectRun::NEWS, 'f2', '2026-02-02']] as [$lane, $key, $day]) {
            $run = $this->reading('store', '2026-05-21');
            DB::table('connect_runs')->where('id', $run)->update(['lane' => $lane]);
            $this->sold('store', [$key => [$day, '50', ['tax' => '5']]], $run);
            $this->lookAround();
        }

        $this->assertSame(['open'], DB::table('fabric_drifts')->pluck('state')->all());
        $this->assertStringContainsString('has not told “Tax” since 20 May 2026', (string) $this->figure('store_tax', $this->ours)->basisIn('en'));

        // And what older months never told has not vanished.
        $run = $this->reading('store', '2026-05-22', missing: ['reduction']);
        DB::table('connect_runs')->where('id', $run)->update(['lane' => ConnectRun::PAST]);
        $this->lookAround();
        $this->assertSame(1, DB::table('fabric_drifts')->count());
    }

    #[Test]
    public function a_field_that_came_back_and_goes_again_is_asked_about_again(): void
    {
        $this->theTaxVanishes();
        $run = $this->reading('store', '2026-05-22');
        $this->sold('store', ['5' => ['2026-05-22', '10', ['tax' => '1']]], $run);
        $this->lookAround();
        $this->assertSame(['mended'], DB::table('fabric_drifts')->pluck('state')->all());

        $run = $this->reading('store', '2026-05-24', missing: ['tax']);
        $this->sold('store', ['6' => ['2026-05-24', '10']], $run);
        $this->lookAround();
        $this->assertSame([['mended', '2026-05-20'], ['open', '2026-05-24']], DB::table('fabric_drifts')->orderBy('id')->get()->map(static fn (object $one): array => [$one->state, $one->from_day])->all());
    }

    /** A coupon only one order in three had proves nothing by its absence. */
    #[Test]
    public function what_was_rarely_told_has_not_vanished(): void
    {
        $this->sold('store', ['9' => ['2026-05-09', '1', ['coupon' => 'MAY']]]);
        $this->reading('store', '2026-05-20', missing: ['coupon']);
        $this->lookAround();
        $this->assertSame(0, DB::table('fabric_drifts')->count());
    }

    #[Test]
    public function a_state_nobody_has_seen_is_asked_about_and_lifted_once_somebody_looked(): void
    {
        $run = $this->reading('store', '2026-05-20', ['state:on_hold' => 2]);
        $this->sold('store', ['4' => ['2026-05-20', '40']], $run);
        $this->lookAround();
        $drift = $this->got('drifts')[0];
        $this->assertSame('state', $drift['kind']);
        $this->assertStringContainsString('on_hold', $drift['says']['text_ar']);
        $sales = $this->figure('store_sales', $this->ours);
        $this->assertStringContainsString('told a state nobody has seen before', (string) $sales->basisIn('en'));

        $this->actingAs($this->insider)->postJson($this->address("drifts/{$drift['id']}/look"), ['why' => 'It only means that the parcel waits.'])->assertOk();
        $this->app->forgetScopedInstances();
        $this->assertStringNotContainsString('nobody has seen before', (string) $this->figure('store_sales', $this->ours)->basisIn('en'));
    }

    /** Fifty days with 10 orders of 1 each, and one with a single order. */
    #[Test]
    public function a_day_far_from_the_usual_is_asked_about_and_only_that_day_is_lowered(): void
    {
        $this->reading('storeTwo', '2026-05-27');
        $orders = [];

        for ($at = 1; $at <= 50; $at++) {
            $day = CarbonImmutable::parse('2026-05-28')->subDays($at)->toDateString();

            for ($order = 1; $order <= ($day === '2026-05-25' ? 1 : 10 + $at % 3); $order++) {
                $orders[$at.'-'.$order] = [$day, '1'];
            }
        }

        $this->sold('storeTwo', $orders);
        $this->lookAround();
        $found = DB::table('fabric_drifts')->where('kind', 'count')->get(['from_day', 'found'])->all();
        $this->assertCount(1, $found);
        $this->assertSame(['2026-05-25', 1], [$found[0]->from_day, (int) $found[0]->found]);
        $this->assertStringContainsString('far more or far fewer records', (string) $this->figure('store_order_count', $this->ours, from: '2026-05-25', to: '2026-05-25')->basisIn('en'));
        $this->assertStringNotContainsString('far more or', (string) $this->figure('store_order_count', $this->ours, from: '2026-05-20', to: '2026-05-24')->basisIn('en'));
    }

    #[Test]
    public function rows_that_could_not_be_used_are_said_on_the_figure(): void
    {
        DB::table('connect_refused')->insert(['legal_entity_id' => $this->ours->id, 'connect_account_id' => $this->at['store']->connect_account_id, 'connect_source_id' => $this->at['store']->id, 'dataset' => 'orders', 'why' => 'field_missing', 'state' => 'open', 'created_at' => now(), 'updated_at' => now()]);
        $sales = $this->figure('store_sales', $this->ours);
        $this->assertSame(['estimated', '60.000'], [$sales->state, $sales->decimal()]);
        $this->assertStringContainsString('One row of Invented store-1 could not be used', (string) $sales->basisIn('en'));
    }

    #[Test]
    public function a_changed_shape_is_told_once_to_whoever_may_see_it(): void
    {
        $this->theTaxVanishes();
        $this->lookAround();
        $told = DB::table('notifications')->where('type', 'enterprise_source')->pluck('user_id');
        $this->assertSame($told->unique()->count(), $told->count());
        $this->assertContains((int) $this->owner->id, $told->all());
        // The kind of notice is for whoever may connect a source, and these may not.
        $this->assertSame([], array_intersect([(int) $this->insider->id, (int) $this->stranger->id], $told->all()));
    }

    /** What stands in the way in one company is nothing to the reader of another. */
    #[Test]
    public function nobody_sees_what_another_company_waits_for(): void
    {
        $this->theTaxVanishes();
        $drift = (int) DB::table('fabric_drifts')->value('id');
        $this->app->forgetScopedInstances();
        $this->actingAs($this->stranger)->getJson($this->address('drifts'))->assertNotFound();
        $this->assertSame([], $this->actingAs($this->stranger)->getJson($this->address('drifts', $this->theirs))->assertOk()->json('data'));
        $this->postJson($this->address("drifts/{$drift}/look", $this->theirs), ['why' => 'This is of somebody else.'])->assertNotFound();
    }

    #[Test]
    public function the_job_looks_and_does_nothing_where_the_center_is_off(): void
    {
        $this->reading('store', '2026-05-20', missing: ['tax']);
        $this->turnTheEnterprise(false, $this->ours);
        LookForWhatDisagrees::dispatchSync((int) $this->ours->id);
        $this->assertSame(0, DB::table('fabric_drifts')->count());
        $this->turnTheEnterprise(true, $this->ours);
        $this->app->forgetScopedInstances();
        $this->artisan('premier:trust-look')->assertSuccessful();
        $this->assertSame(1, DB::table('fabric_drifts')->count());
    }

    private function theTaxVanishes(): void
    {
        $run = $this->reading('store', '2026-05-20', missing: ['tax']);
        $this->sold('store', ['4' => ['2026-05-20', '40']], $run);
        $this->lookAround();
    }

    /**
     * @param  list<array{en: string, ar: string}>  $names
     * @return list<string>
     */
    private function namesThem(array $names): array
    {
        return array_values(array_filter(array_map(static fn (MetricDefinition $one): ?string => in_array($one->label, array_column($names, 'en'), true) ? $one->id : null, array_values(MetricRegistry::all()))));
    }
}
