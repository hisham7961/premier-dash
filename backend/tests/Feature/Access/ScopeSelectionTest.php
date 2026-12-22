<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\ScopeSelection;
use App\Models\Company;
use App\Models\Permission;
use App\Models\SalesOrder;
use App\Models\UserPreference;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * What a request is about when the request did not say.
 *
 * Until V3 the answer was "every company you may see, added together". The owner found two
 * businesses' sales in one figure with nothing on the screen saying so, which is the defect
 * V3 §7 and §8 exist to close: one company by default, and combining them is a permission.
 *
 * **Three cases below make their choice with `PUT /api/v1/companies/selection` where they used
 * to make it with a GET naming a company.** The owner's decision of 2026-12-19 — a company
 * selection is stored only by a request that means to store one — took the storing out of
 * `ResolveCompanyContext`, so a read no longer leaves a choice behind for the next silent
 * request to find (`a-read-request-rewrites-the-readers-default-company-scope`). What those
 * cases are about is `ScopeSelection::remembered()`, which is unchanged: a stored choice is
 * honoured, rechecked against the grant, and rechecked against `reports.view_combined`. Two of
 * them would now pass with nothing stored at all, because a reader with no stored selection
 * also lands on their first company — so the switch is what keeps them testing anything.
 */
final class ScopeSelectionTest extends TestCase
{
    use RefreshDatabase;

    private int $firstId;

    private int $secondId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [$connection, $first, $second] = $this->seedCompanies();

        $this->firstId = $first->id;
        $this->secondId = $second->id;

        foreach ([[$first->id, 'S-FIRST-1', '1000'], [$second->id, 'S-SECOND-1', '2000']] as [$companyId, $name, $amount]) {
            SalesOrder::query()->create([
                'odoo_connection_id' => $connection->id,
                'odoo_id' => crc32($name),
                'company_id' => $companyId,
                'name' => $name,
                'partner_name' => 'A Customer',
                'date_order' => CarbonImmutable::now()->subDay(),
                'state' => 'sale',
                'currency_code' => 'KWD',
                'amount_untaxed' => $amount,
                'amount_tax' => '0',
                'amount_total' => $amount,
                'company_currency_code' => 'KWD',
                'amount_untaxed_company' => $amount,
                'amount_total_company' => $amount,
            ]);
        }
    }

    #[Test]
    public function a_request_that_names_no_company_gets_one_company(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId, $this->secondId]);

        $response = $this->actingAs($user)->getJson('/api/v1/orders');

        $response->assertOk();
        self::assertSame(
            ['S-FIRST-1'],
            array_column($response->json('data'), 'number'),
            'A request that chose nothing was answered with both companies combined.',
        );
    }

    #[Test]
    public function naming_several_companies_without_the_permission_is_refused(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId, $this->secondId]);

        $response = $this->actingAs($user)->getJson('/api/v1/orders?companies='.$this->firstId.','.$this->secondId);

        $response->assertStatus(403);
        $response->assertJsonPath('error', 'combined_scope_forbidden');
    }

    #[Test]
    public function asking_for_all_companies_without_the_permission_is_refused(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId, $this->secondId]);

        $this->actingAs($user)->getJson('/api/v1/orders?companies=all')->assertStatus(403);
    }

    #[Test]
    public function naming_several_companies_with_the_permission_combines_them(): void
    {
        $user = $this->userWith(
            [Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->firstId, $this->secondId],
        );

        $response = $this->actingAs($user)
            ->getJson('/api/v1/orders?companies='.$this->firstId.','.$this->secondId);

        $response->assertOk();
        $numbers = array_column($response->json('data'), 'number');
        sort($numbers);

        self::assertSame(['S-FIRST-1', 'S-SECOND-1'], $numbers);
    }

    #[Test]
    public function all_means_every_authorised_company_for_someone_who_may_combine(): void
    {
        $user = $this->userWith(
            [Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->firstId, $this->secondId],
        );

        $response = $this->actingAs($user)->getJson('/api/v1/orders?companies=all');

        $response->assertOk();
        self::assertCount(2, $response->json('data'));
    }

    #[Test]
    public function one_company_named_explicitly_needs_no_permission(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId, $this->secondId]);

        $response = $this->actingAs($user)->getJson('/api/v1/orders?companies='.$this->secondId);

        $response->assertOk();
        self::assertSame(['S-SECOND-1'], array_column($response->json('data'), 'number'));
    }

    /**
     * §7's rule, and the only reason the stored row exists.
     *
     * The choice is made by the request that means to make one. It used to be made by the GET
     * on the line above this comment's predecessor — `/api/v1/orders?companies=<second>` — and
     * that is what the owner's decision changed; what it did not change is that a choice, once
     * made, is where the next silent request lands.
     */
    #[Test]
    public function the_choice_is_remembered_for_the_next_silent_request(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId, $this->secondId]);

        $this->actingAs($user)
            ->putJson('/api/v1/companies/selection', ['companies' => [$this->secondId]])
            ->assertOk();

        $stored = UserPreference::query()
            ->where('user_id', $user->id)
            ->where('key', ScopeSelection::PREFERENCE_KEY)
            ->value('value');

        self::assertSame(['company_ids' => [$this->secondId]], $stored);

        $response = $this->actingAs($user)->getJson('/api/v1/orders');

        $response->assertOk();
        self::assertSame(
            ['S-SECOND-1'],
            array_column($response->json('data'), 'number'),
            'The company the user chose was forgotten on the next request.',
        );
    }

    #[Test]
    public function a_remembered_company_the_user_may_no_longer_see_falls_back(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId, $this->secondId]);

        // Chosen, not merely read: since the owner's decision a read stores nothing, and with
        // nothing stored this case would pass without exercising `remembered()` at all.
        $this->actingAs($user)
            ->putJson('/api/v1/companies/selection', ['companies' => [$this->secondId]])
            ->assertOk();

        // Access to that company is withdrawn.
        $user->companies()->sync([$this->firstId]);

        $response = $this->actingAs($user->fresh(['companies']))->getJson('/api/v1/orders');

        $response->assertOk();
        self::assertSame(['S-FIRST-1'], array_column($response->json('data'), 'number'));
    }

    #[Test]
    public function a_remembered_combination_stops_working_when_the_permission_is_revoked(): void
    {
        $user = $this->userWith(
            [Permissions::SALES_VIEW, Permissions::REPORTS_VIEW_COMBINED],
            [$this->firstId, $this->secondId],
        );

        // Chosen, not merely read, for the same reason as the case above: a read leaves
        // nothing behind, and a reader with nothing stored already lands on one company.
        $this->actingAs($user)
            ->putJson('/api/v1/companies/selection', ['companies' => [$this->firstId, $this->secondId]])
            ->assertOk();

        // The permission goes; the stored selection stays.
        $onlySales = Permission::query()->where('key', Permissions::SALES_VIEW)->pluck('id')->all();
        $user->permissionOverrides()->sync($onlySales);

        $response = $this->actingAs($user->fresh(['permissionOverrides']))->getJson('/api/v1/orders');

        $response->assertOk();
        self::assertCount(
            1,
            $response->json('data'),
            'A stored combination kept combining after the permission that allowed it was revoked.',
        );
    }

    #[Test]
    public function a_user_with_no_company_access_still_sees_nothing(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], []);

        $response = $this->actingAs($user)->getJson('/api/v1/orders');

        $response->assertOk();
        self::assertSame([], $response->json('data'));
    }

    #[Test]
    public function the_owner_lands_on_one_company_too(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [], isOwner: true);

        $response = $this->actingAs($user)->getJson('/api/v1/orders');

        $response->assertOk();
        self::assertSame(
            ['S-FIRST-1'],
            array_column($response->json('data'), 'number'),
            'The owner, who may see every company, was shown every company added together.',
        );
    }

    /*
     * What the clients are told, so that they can say whose figures are on the screen.
     *
     * Both used to read "nothing chosen" as "every company" and printed that over the one
     * company rule 3 had answered for. They cannot work it out for themselves: only the server
     * knows which company was remembered and whether the reader may still see it.
     */
    #[Test]
    public function the_session_says_which_company_a_silent_request_is_answered_for(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId, $this->secondId]);

        self::assertSame(
            [$this->firstId],
            $this->actingAs($user)->getJson('/api/v1/auth/me')->assertOk()->json('user.selected_company_ids'),
        );

        $this->putJson('/api/v1/companies/selection', ['companies' => [$this->secondId]])->assertOk();

        self::assertSame(
            [$this->secondId],
            $this->getJson('/api/v1/auth/me')->assertOk()->json('user.selected_company_ids'),
            'the session still names the company the reader has moved away from',
        );
        self::assertSame(['S-SECOND-1'], array_column($this->getJson('/api/v1/orders')->json('data'), 'number'));
    }

    #[Test]
    public function the_owner_is_offered_every_company_without_a_row_granting_each(): void
    {
        $owner = $this->userWith([], [], isOwner: true);

        $session = $this->actingAs($owner)->getJson('/api/v1/auth/me')->assertOk();

        self::assertSame([$this->firstId, $this->secondId], array_column($session->json('user.companies'), 'id'));
        self::assertSame([$this->firstId], $session->json('user.selected_company_ids'));
    }

    #[Test]
    public function a_company_that_answers_no_request_is_not_offered(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId, $this->secondId]);
        Company::query()->whereKey($this->firstId)->update(['is_selected' => false]);

        $session = $this->actingAs($user)->getJson('/api/v1/auth/me')->assertOk();

        self::assertSame([$this->secondId], array_column($session->json('user.companies'), 'id'));
        self::assertSame([$this->secondId], $session->json('user.selected_company_ids'));
    }

    #[Test]
    public function signing_in_answers_the_same_question_as_the_session(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->firstId, $this->secondId]);
        $user->forceFill(['password' => Hash::make('a-long-enough-password')])->save();

        $answer = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'a-long-enough-password',
            'device_name' => 'test',
        ])->assertOk();

        self::assertSame([$this->firstId], $answer->json('user.selected_company_ids'));
        self::assertSame([$this->firstId, $this->secondId], array_column($answer->json('user.companies'), 'id'));
    }
}
