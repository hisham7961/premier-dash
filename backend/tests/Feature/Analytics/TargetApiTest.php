<?php

declare(strict_types=1);

namespace Tests\Feature\Analytics;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\TargetMetrics;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Unavailable;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\SalesTarget;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Targets: the only business figure this platform writes.
 *
 * Everything else in the product is read-only toward Odoo and read-only toward its own
 * mirror of it. A target is the exception — it is a local management concept Odoo has no
 * field for — and it is now set from a phone as well as from a desk, so what the endpoint
 * accepts and refuses is worth stating in tests rather than in prose.
 *
 * Four things are checked here. That viewing and setting are genuinely separate permissions,
 * so a manager can watch progress without being able to move the goalposts. That a target
 * belongs to its company, and neither reading nor writing crosses between them. That the
 * period is snapped to whole months, quarters and years, so a target entered on the 14th
 * still describes the whole of March in April. And that the two fields which make a target
 * what it is — the figure it measures and the period it covers — cannot be edited into
 * something else afterwards.
 */
final class TargetApiTest extends TestCase
{
    use RefreshDatabase;

    private Company $mine;

    private Company $theirs;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->mine = $first;
        $this->theirs = $second;
    }

    private function viewer(): User
    {
        return $this->userWith([Permissions::TARGETS_VIEW], [$this->mine->id]);
    }

    private function manager(): User
    {
        return $this->userWith(
            [Permissions::TARGETS_VIEW, Permissions::TARGETS_MANAGE],
            [$this->mine->id],
        );
    }

    /** @param array<string, mixed> $overrides */
    private function target(array $overrides = []): SalesTarget
    {
        return SalesTarget::query()->create([
            'company_id' => $this->mine->id,
            'metric' => 'net_invoiced_sales',
            'period_type' => 'month',
            'period_start' => '2026-03-01',
            'period_end' => '2026-03-31',
            'target_amount' => '250000.000',
            'currency_code' => 'KWD',
            'created_by' => null,
            ...$overrides,
        ]);
    }

    /**
     * A target that is set, measured against an achievement that cannot be measured.
     *
     * Nothing has been read from Odoo, so `net_invoiced_sales` is `never_synced` — absent, not
     * nil. The progress payload used to spread its blank over everything derived from the
     * achievement, which told the reader `no_target_set` about a target that is plainly set:
     * not a softer answer but a wrong one, and one that points them at the wrong fix. They
     * would go and set a target that already exists, when what is missing is a synchronisation.
     *
     * The target itself stays available throughout, because it is a local record and is real.
     */
    #[Test]
    public function an_achievement_that_cannot_be_measured_says_so_and_not_that_no_target_is_set(): void
    {
        $this->target();

        $user = $this->userWith([Permissions::TARGETS_VIEW, Permissions::FINANCE_VIEW], [$this->mine->id]);

        $context = MetricContext::from(
            app(CompanyContext::class)->resolve($user, [$this->mine->id]),
            DateRange::of('2026-03-01', '2026-03-31'),
            'KWD',
        );

        $progress = app(TargetMetrics::class)->progress($context);

        self::assertTrue($progress['target']->isAvailable(), 'the target itself is a local record and is real');
        self::assertSame('250000.000', (string) $progress['target']->decimal());

        self::assertFalse($progress['achieved']->isAvailable());
        self::assertSame(Unavailable::NEVER_SYNCED, $progress['achieved']->reason);

        // The three figures derived from the achievement inherit ITS reason, not the blank's.
        foreach (['percent', 'remaining', 'pace'] as $derived) {
            self::assertFalse($progress[$derived]->isAvailable(), $derived);
            self::assertSame(Unavailable::NEVER_SYNCED, $progress[$derived]->reason, $derived);
            self::assertNotSame(Unavailable::NO_TARGET_SET, $progress[$derived]->reason, $derived);
        }
    }

    #[Test]
    public function it_lists_the_vocabulary_a_form_needs_to_fill_itself_in(): void
    {
        $this->target();

        $response = $this->actingAs($this->viewer())->getJson('/api/v1/targets');

        $response->assertOk();

        // The figures and periods a target may be set against, and — this is the part both
        // clients used to guess — the currency codes the store rule will actually accept.
        // Building that list from the companies in scope could offer a code the save then
        // refused, which is a form that fails only once it has been filled in.
        $response->assertJsonPath('meta.metrics', ['confirmed_orders', 'net_invoiced_sales', 'gross_profit']);
        $response->assertJsonPath('meta.period_types', ['month', 'quarter', 'year']);

        $currencies = $response->json('meta.currencies');
        self::assertIsArray($currencies);
        self::assertContains('KWD', $currencies);
        self::assertContains('AED', $currencies);
    }

    #[Test]
    public function it_names_the_scope_of_each_target_rather_than_leaving_it_to_be_inferred(): void
    {
        $this->target();
        $this->target([
            'metric' => 'gross_profit',
            'salesperson_odoo_id' => 44,
            'salesperson_name' => 'Noura',
        ]);

        $rows = $this->actingAs($this->viewer())->getJson('/api/v1/targets')->json('data');

        $scopes = array_column($rows, 'scope');
        sort($scopes);

        self::assertSame(['company', 'salesperson'], $scopes);
    }

    #[Test]
    public function another_companys_target_is_not_in_the_list(): void
    {
        $this->target();
        $this->target(['company_id' => $this->theirs->id, 'currency_code' => 'AED']);

        $rows = $this->actingAs($this->viewer())->getJson('/api/v1/targets')->json('data');

        self::assertCount(1, $rows);
        self::assertSame($this->mine->id, $rows[0]['company_id']);
    }

    #[Test]
    public function viewing_needs_the_view_permission(): void
    {
        $outsider = $this->userWith([], [$this->mine->id]);

        $this->actingAs($outsider)->getJson('/api/v1/targets')->assertForbidden();
    }

    #[Test]
    public function setting_a_target_needs_more_than_permission_to_watch_one(): void
    {
        $this->actingAs($this->viewer())
            ->postJson('/api/v1/targets', [
                'company_id' => $this->mine->id,
                'metric' => 'net_invoiced_sales',
                'period_type' => 'month',
                'period_start' => '2026-03-14',
                'target_amount' => '250000',
                'currency_code' => 'KWD',
            ])
            ->assertForbidden();

        self::assertSame(0, SalesTarget::query()->count());
    }

    #[Test]
    public function a_target_entered_mid_month_still_describes_the_whole_month(): void
    {
        $response = $this->actingAs($this->manager())->postJson('/api/v1/targets', [
            'company_id' => $this->mine->id,
            'metric' => 'net_invoiced_sales',
            'period_type' => 'month',
            'period_start' => '2026-03-14',
            'target_amount' => '250000',
            'currency_code' => 'kwd',
        ]);

        $response->assertCreated();

        $target = SalesTarget::query()->sole();

        self::assertSame('2026-03-01', $target->period_start->toDateString());
        self::assertSame('2026-03-31', $target->period_end->toDateString());
        // Sent lower case by a client that did not know better, stored as the code it is.
        self::assertSame('KWD', $target->currency_code);
    }

    #[Test]
    public function a_quarter_and_a_year_are_snapped_the_same_way(): void
    {
        $manager = $this->manager();

        $this->actingAs($manager)->postJson('/api/v1/targets', [
            'company_id' => $this->mine->id,
            'metric' => 'gross_profit',
            'period_type' => 'quarter',
            'period_start' => '2026-05-20',
            'target_amount' => '90000',
            'currency_code' => 'KWD',
        ])->assertCreated();

        $this->actingAs($manager)->postJson('/api/v1/targets', [
            'company_id' => $this->mine->id,
            'metric' => 'confirmed_orders',
            'period_type' => 'year',
            'period_start' => '2026-05-20',
            'target_amount' => '1200000',
            'currency_code' => 'KWD',
        ])->assertCreated();

        $quarter = SalesTarget::query()->where('period_type', 'quarter')->sole();
        $year = SalesTarget::query()->where('period_type', 'year')->sole();

        self::assertSame(['2026-04-01', '2026-06-30'], [
            $quarter->period_start->toDateString(),
            $quarter->period_end->toDateString(),
        ]);
        self::assertSame(['2026-01-01', '2026-12-31'], [
            $year->period_start->toDateString(),
            $year->period_end->toDateString(),
        ]);
    }

    #[Test]
    public function a_second_target_for_the_same_thing_is_refused_and_says_which_one_to_edit(): void
    {
        $existing = $this->target();

        $response = $this->actingAs($this->manager())->postJson('/api/v1/targets', [
            'company_id' => $this->mine->id,
            'metric' => 'net_invoiced_sales',
            'period_type' => 'month',
            'period_start' => '2026-03-28',
            'target_amount' => '400000',
            'currency_code' => 'KWD',
        ]);

        // Two targets for one company, metric and period would make "percent of target" a
        // question with two answers.
        $response->assertStatus(422);
        $response->assertJsonPath('error', 'target_exists');
        $response->assertJsonPath('existing_id', $existing->id);

        self::assertSame(1, SalesTarget::query()->count());
    }

    #[Test]
    public function a_target_cannot_be_set_for_a_company_out_of_scope(): void
    {
        $this->actingAs($this->manager())
            ->postJson('/api/v1/targets', [
                'company_id' => $this->theirs->id,
                'metric' => 'net_invoiced_sales',
                'period_type' => 'month',
                'period_start' => '2026-03-01',
                'target_amount' => '250000',
                'currency_code' => 'AED',
            ])
            ->assertStatus(422);

        self::assertSame(0, SalesTarget::query()->count());
    }

    #[Test]
    public function the_amount_the_currency_and_the_note_can_be_changed(): void
    {
        $target = $this->target();

        $this->actingAs($this->manager())
            ->patchJson('/api/v1/targets/'.$target->id, [
                'target_amount' => '300000',
                'currency_code' => 'aed',
                'note' => 'Raised after the Q1 review.',
            ])
            ->assertOk();

        $fresh = $target->fresh();

        self::assertSame('300000.000000', $fresh->target_amount);
        self::assertSame('AED', $fresh->currency_code);
        self::assertSame('Raised after the Q1 review.', $fresh->note);

        // The trail is read by the companies of its reader, so the change is filed under the one it was on.
        self::assertSame((int) $this->mine->id, AuditLog::query()->where('action', 'admin.target_updated')->sole()->company_id);
    }

    #[Test]
    public function the_figure_and_the_period_survive_an_attempt_to_edit_them(): void
    {
        $target = $this->target();

        $this->actingAs($this->manager())
            ->patchJson('/api/v1/targets/'.$target->id, [
                'target_amount' => '300000',
                'metric' => 'gross_profit',
                'period_type' => 'year',
                'period_start' => '2026-01-01',
            ])
            ->assertOk();

        $fresh = $target->fresh();

        // Changing either would restate a goal someone has been watching all month, so the
        // request is accepted for the amount and those two fields are simply not read. Both
        // clients' edit forms are shaped to match: they offer the amount, the currency and
        // the note, and nothing else.
        self::assertSame('net_invoiced_sales', $fresh->metric);
        self::assertSame('month', $fresh->period_type);
        self::assertSame('2026-03-01', $fresh->period_start->toDateString());
        self::assertSame('300000.000000', $fresh->target_amount);
    }

    #[Test]
    public function another_companys_target_cannot_be_edited_or_deleted(): void
    {
        $theirs = $this->target(['company_id' => $this->theirs->id, 'currency_code' => 'AED']);
        $manager = $this->manager();

        // In the same words as a target nobody has.
        $this->actingAs($manager)
            ->patchJson('/api/v1/targets/'.$theirs->id, ['target_amount' => '1'])
            ->assertNotFound();

        $this->actingAs($manager)
            ->deleteJson('/api/v1/targets/'.$theirs->id)
            ->assertNotFound();

        self::assertSame('250000.000000', $theirs->fresh()->target_amount);
    }

    #[Test]
    public function deleting_needs_the_manage_permission_and_then_removes_the_target(): void
    {
        $target = $this->target();

        $this->actingAs($this->viewer())
            ->deleteJson('/api/v1/targets/'.$target->id)
            ->assertForbidden();

        self::assertSame(1, SalesTarget::query()->count());

        $this->actingAs($this->manager())
            ->deleteJson('/api/v1/targets/'.$target->id)
            ->assertOk()
            ->assertJsonPath('data.deleted', true);

        self::assertSame(0, SalesTarget::query()->count());
    }

    #[Test]
    public function an_amount_of_zero_or_less_is_refused(): void
    {
        $manager = $this->manager();

        foreach (['0', '-5'] as $amount) {
            $this->actingAs($manager)
                ->postJson('/api/v1/targets', [
                    'company_id' => $this->mine->id,
                    'metric' => 'net_invoiced_sales',
                    'period_type' => 'month',
                    'period_start' => '2026-03-01',
                    'target_amount' => $amount,
                    'currency_code' => 'KWD',
                ])
                ->assertStatus(422)
                ->assertJsonValidationErrors('target_amount');
        }

        self::assertSame(0, SalesTarget::query()->count());
    }

    #[Test]
    public function a_currency_the_platform_does_not_hold_is_refused(): void
    {
        $this->actingAs($this->manager())
            ->postJson('/api/v1/targets', [
                'company_id' => $this->mine->id,
                'metric' => 'net_invoiced_sales',
                'period_type' => 'month',
                'period_start' => '2026-03-01',
                'target_amount' => '250000',
                'currency_code' => 'ZZZ',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('currency_code');
    }
}
