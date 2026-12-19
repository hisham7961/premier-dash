<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\SalesOrder;
use App\Models\User;
use App\Models\UserPreference;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What stores a company selection, and what only answers with one.
 *
 * **The owner took this decision on 2026-12-19, and these expectations moved with it.** What
 * this file used to pin was the shipped behaviour: `ResolveCompanyContext` treated the mere
 * presence of a `companies` parameter as an explicit choice and wrote it down, so
 * `an_explicit_choice_is_remembered` asserted that one ordinary GET of
 * `/analytics/metrics?companies=<second>` left `{"company_ids": [second]}` in
 * `user_preferences`, and `changing_the_choice_is_still_written` asserted that a second GET
 * naming a different company replaced it. Both clients attach `companies` to every scoped read
 * once the reader has any selection, so a second tab, a deep link or a background poll
 * relocated the reader's other surfaces mid-session and a record list they were reading became
 * a 404 with no act of theirs — finding
 * `a-read-request-rewrites-the-readers-default-company-scope`, P2, CONFIRMED, held open for
 * the owner because it changes a screen rather than fixing a defect.
 *
 * The owner's answer: a company selection is stored only by a request that means to store one.
 * Choosing a company is an act of theirs, not a side effect of a read. So the read cases below
 * now assert that a read answers for the companies it names and stores NOTHING, and the
 * storing is done by `PUT /api/v1/companies/selection` — the one writer of `scope.companies`.
 * §7's rule is unchanged and is still the only reason the row exists: a silent request lands
 * on the company the reader last chose.
 *
 * ## The measurement that must not be undone
 *
 * The finding's cost limb is half wrong, and this file is what says so.
 * `ScopeSelection::remember()` calls `updateOrCreate`, which reads the row and then saves a
 * model with no dirty attributes: that issues no UPDATE. Five repeated requests naming the same
 * company produce five SELECTs and **no writes**. Guarding the call with a comparison against
 * the stored value would replace one SELECT with another and buy nothing, which is why it is
 * not guarded — and why nobody reading "a GET costs an extra SELECT plus an upsert" should add
 * the guard on the strength of the sentence. The problem was the behaviour, not the write, and
 * the decision above is about the behaviour. The measurement is kept here, moved onto the
 * endpoint, because that is now the only place `remember()` is reached from.
 */
final class ScopeStickinessTest extends TestCase
{
    use RefreshDatabase;

    private const SWITCH = '/api/v1/companies/selection';

    private OdooConnection $connection;

    private Company $firstCompany;

    private int $first;

    private int $second;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();
        $this->connection = $connection;
        $this->firstCompany = $first;
        $this->first = $first->id;
        $this->second = $second->id;
    }

    private function reader(): User
    {
        return $this->userWith(
            [Permissions::DASHBOARD_VIEW, Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->first, $this->second],
        );
    }

    private function storedRow(int $userId): ?UserPreference
    {
        return UserPreference::query()
            ->where('user_id', $userId)
            ->where('key', ScopeSelection::PREFERENCE_KEY)
            ->first();
    }

    /** @return list<int> */
    private function storedIds(int $userId): array
    {
        $value = $this->storedRow($userId)?->value['company_ids'] ?? [];

        return is_array($value) ? array_values(array_map('intval', $value)) : [];
    }

    // ── A read answers; it does not choose ────────────────────────────────────────────────

    /**
     * A read naming a company is answered for that company and stores nothing.
     *
     * This asserted the opposite until the decision: the stored row held `[second]` after this
     * single GET. Both halves are checked, because "stores nothing" would also be true of a
     * request that was refused — the scope the answer was computed under is published in
     * `meta.companies`, and it is the company that was asked for.
     */
    #[Test]
    public function a_read_naming_a_company_answers_for_it_and_stores_nothing(): void
    {
        $user = $this->reader();

        self::assertNull($this->storedRow($user->id));

        $response = $this->actingAs($user)
            ->getJson('/api/v1/orders?companies='.$this->second)
            ->assertOk();

        self::assertSame([$this->second], $response->json('meta.company_scope'));
        self::assertNull(
            $this->storedRow($user->id),
            'a read named a company and the middleware wrote it down as a choice',
        );
    }

    /** A silent request writes nothing, before or after a choice has been made. */
    #[Test]
    public function a_silent_request_never_writes_the_selection(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics')->assertOk();
        self::assertNull($this->storedRow($user->id), 'a request that chose nothing stored a choice');

        $this->actingAs($user)->putJson(self::SWITCH, ['companies' => [$this->second]])->assertOk();
        $after = $this->storedRow($user->id)?->updated_at?->toIso8601String();

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics')->assertOk();

        self::assertSame(['company_ids' => [$this->second]], $this->storedRow($user->id)?->value);
        self::assertSame($after, $this->storedRow($user->id)?->updated_at?->toIso8601String());
    }

    /** `all` is a report shape rather than a place to be, and is never stored. */
    #[Test]
    public function asking_for_everything_is_not_remembered_as_a_choice(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->getJson('/api/v1/analytics/metrics?companies=all')->assertOk();

        self::assertNull($this->storedRow($user->id));
    }

    /**
     * The defect itself, as the refuter reproduced it, now answered the other way.
     *
     * Step for step: the reader chooses the first company, holds an order in it, and opens it.
     * Another surface — a second tab, a deep link, a background poll — reads the second
     * company. The byte-identical record GET then returned 404, and a later silent list
     * reported the second company's scope and no rows. It now returns the same 200, and the
     * silent request still lands where the reader put themselves.
     */
    #[Test]
    public function a_read_naming_another_company_does_not_relocate_the_readers_other_surfaces(): void
    {
        $user = $this->reader();
        $order = $this->order($this->firstCompany, 'SO/STICKY/1');

        $this->actingAs($user)->putJson(self::SWITCH, ['companies' => [$this->first]])->assertOk();

        $this->actingAs($user)->getJson('/api/v1/orders/'.$order->id)->assertOk();

        // The other surface, naming the other company. Answered for it, and nothing else.
        $this->actingAs($user)
            ->getJson('/api/v1/orders?companies='.$this->second)
            ->assertOk()
            ->assertJsonPath('meta.company_scope', [$this->second]);

        $this->actingAs($user)->getJson('/api/v1/orders/'.$order->id)->assertOk();

        self::assertSame([$this->first], $this->storedIds($user->id));

        // And the silent list the reader comes back to is still their own company's.
        $silent = $this->actingAs($user)->getJson('/api/v1/orders')->assertOk();
        self::assertSame([$this->first], $silent->json('meta.company_scope'));
        self::assertSame([$order->name], array_column((array) $silent->json('data'), 'number'));
    }

    // ── The request that means to store one ───────────────────────────────────────────────

    /** The switch endpoint stores the choice, and says where a silent request will now land. */
    #[Test]
    public function the_switch_endpoint_stores_the_choice(): void
    {
        $user = $this->reader();

        $this->actingAs($user)
            ->putJson(self::SWITCH, ['companies' => [$this->second]])
            ->assertOk()
            ->assertJsonPath('data.companies', [$this->second]);

        self::assertSame(['company_ids' => [$this->second]], $this->storedRow($user->id)?->value);
    }

    /** A genuine change is written, which is what proves the idempotence below narrowed nothing. */
    #[Test]
    public function changing_the_choice_is_still_written(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->putJson(self::SWITCH, ['companies' => [$this->second]])->assertOk();
        $this->actingAs($user)->putJson(self::SWITCH, ['companies' => [$this->first]])->assertOk();

        self::assertSame(['company_ids' => [$this->first]], $this->storedRow($user->id)?->value);
    }

    /**
     * And re-asserting the same choice writes nothing at all.
     *
     * The measurement the docblock above rests on, moved from the read path to the endpoint
     * that now reaches `remember()`. Measured on the row's own `updated_at` and on the write
     * count, because the stored value being right afterwards is true either way and says
     * nothing about whether a write happened.
     */
    #[Test]
    public function re_asserting_the_same_choice_does_not_write_again(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->putJson(self::SWITCH, ['companies' => [$this->second]])->assertOk();

        $before = $this->storedRow($user->id);
        self::assertNotNull($before);

        $writes = 0;
        DB::listen(static function ($query) use (&$writes): void {
            $sql = strtolower($query->sql);

            if (str_contains($sql, 'user_preferences')
                && (str_starts_with($sql, 'insert') || str_starts_with($sql, 'update'))) {
                $writes++;
            }
        });

        // Five more switches to the company already chosen, as a client that re-asserts its
        // own state on every sign-in makes.
        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($user)->putJson(self::SWITCH, ['companies' => [$this->second]])->assertOk();
        }

        self::assertSame(0, $writes, 're-asserting the stored scope wrote to user_preferences');
        self::assertEquals(
            $before->updated_at?->toIso8601String(),
            $this->storedRow($user->id)?->updated_at?->toIso8601String(),
        );
    }

    /**
     * Choosing no company clears the stored selection.
     *
     * An empty list is both clients' "every company I may see", and it is a choice: a reader
     * who has just stopped choosing a company must not stay pinned to it on their next silent
     * request. `ScopeSelection::forget()` existed for this and had no caller.
     */
    #[Test]
    public function choosing_no_company_clears_the_stored_selection(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->putJson(self::SWITCH, ['companies' => [$this->second]])->assertOk();
        self::assertNotNull($this->storedRow($user->id));

        $this->actingAs($user)
            ->putJson(self::SWITCH, ['companies' => []])
            ->assertOk()
            ->assertJsonPath('data.companies', [$this->first]);

        self::assertNull($this->storedRow($user->id));
    }

    /** A selection naming nothing the reader holds is refused rather than stored. */
    #[Test]
    public function a_selection_the_reader_may_not_see_is_refused(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first]);

        $this->actingAs($user)
            ->putJson(self::SWITCH, ['companies' => [$this->second]])
            ->assertStatus(422);

        self::assertNull($this->storedRow($user->id));
    }

    /** Combining companies is `reports.view_combined` here exactly as it is on a read. */
    #[Test]
    public function combining_companies_needs_the_permission_for_it(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->first, $this->second]);

        $this->actingAs($user)
            ->putJson(self::SWITCH, ['companies' => [$this->first, $this->second]])
            ->assertForbidden();

        self::assertNull($this->storedRow($user->id));

        $combiner = $this->reader();

        $this->actingAs($combiner)
            ->putJson(self::SWITCH, ['companies' => [$this->first, $this->second]])
            ->assertOk();

        self::assertSame([$this->first, $this->second], $this->storedIds($combiner->id));
    }

    /** `all` is not a selection on the endpoint either, and is refused by shape. */
    #[Test]
    public function the_switch_endpoint_refuses_all_as_a_selection(): void
    {
        $user = $this->reader();

        $this->actingAs($user)
            ->putJson(self::SWITCH, ['companies' => ScopeSelection::ALL])
            ->assertStatus(422);

        self::assertNull($this->storedRow($user->id));
    }

    /** A body that names no selection at all is a malformed switch, not a clearing one. */
    #[Test]
    public function the_switch_endpoint_requires_the_selection_to_be_named(): void
    {
        $user = $this->reader();

        $this->actingAs($user)->putJson(self::SWITCH, [])->assertStatus(422);

        self::assertNull($this->storedRow($user->id));
    }

    private function order(Company $company, string $name): SalesOrder
    {
        return SalesOrder::query()->create([
            'odoo_connection_id' => $this->connection->id,
            'odoo_id' => crc32($name),
            'company_id' => $company->id,
            'name' => $name,
            'partner_odoo_id' => 5000,
            'commercial_partner_odoo_id' => 5000,
            'partner_name' => 'A Customer',
            'date_order' => CarbonImmutable::now()->subDay()->toDateTimeString(),
            'state' => 'sale',
            'currency_code' => 'KWD',
            'company_currency_code' => 'KWD',
            'amount_untaxed' => '100.000',
            'amount_tax' => '0',
            'amount_total' => '100.000',
            'amount_untaxed_company' => '100.000',
            'amount_total_company' => '100.000',
            'synced_at' => now(),
        ]);
    }
}
