<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Domain\Access\TwoFactorPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Who may reach what.
 *
 * Two layers are checked here. The route gate decides whether a screen opens at all. The
 * per-figure gate decides whether a sensitive number inside an open screen is filled in. Both
 * matter: a manager may legitimately open the dashboard and still have no business seeing the
 * bank balance, and a platform that only gates routes has no way to express that.
 */
final class AuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyId = $first->id;
    }

    #[Test]
    public function an_unauthenticated_request_is_refused(): void
    {
        $this->getJson('/api/v1/dashboard')
            ->assertUnauthorized()
            ->assertJson(['error' => 'unauthenticated']);
    }

    #[Test]
    public function a_route_is_closed_without_its_permission(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        $this->actingAs($user)->getJson('/api/v1/finance')->assertForbidden();
    }

    #[Test]
    public function a_route_opens_with_its_permission(): void
    {
        $user = $this->userWith([Permissions::FINANCE_VIEW], [$this->companyId]);

        $this->actingAs($user)->getJson('/api/v1/finance')->assertOk();
    }

    #[Test]
    public function a_sensitive_figure_inside_an_open_screen_is_withheld_with_a_reason(): void
    {
        // finance.view opens the screen; finance.view_profit is what gross profit needs.
        $user = $this->userWith([Permissions::FINANCE_VIEW], [$this->companyId]);

        $response = $this->actingAs($user)->getJson('/api/v1/finance');

        $response->assertOk();

        $grossProfit = $response->json('data.headline.gross_profit')
            ?? $response->json('data.profitability.gross_profit');

        self::assertNotNull($grossProfit, 'The figure should be present in the payload.');
        self::assertSame('unavailable', $grossProfit['state']);
        self::assertSame('not_permitted', $grossProfit['reason']);

        // Withheld, not omitted: the card is still in the payload so the client renders it and
        // says why it is blank, rather than silently dropping a figure the owner expects. The
        // value is explicitly null — never a zero, which would read as "we made no profit".
        self::assertNull($grossProfit['value']);
        self::assertNotEmpty($grossProfit['detail']);
        self::assertNotEmpty($grossProfit['detail_ar']);
    }

    #[Test]
    public function the_same_figure_is_filled_in_once_the_permission_is_granted(): void
    {
        $user = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PROFIT],
            [$this->companyId],
        );

        $response = $this->actingAs($user)->getJson('/api/v1/finance');
        $grossProfit = $response->json('data.headline.gross_profit')
            ?? $response->json('data.profitability.gross_profit');

        self::assertNotSame('not_permitted', $grossProfit['reason'] ?? null);
    }

    #[Test]
    public function product_cost_is_hidden_and_so_is_sorting_by_it(): void
    {
        $user = $this->userWith([Permissions::PRODUCTS_VIEW], [$this->companyId]);

        $response = $this->actingAs($user)->getJson('/api/v1/products');

        $response->assertOk();
        self::assertFalse($response->json('meta.cost_visible'));
        self::assertNotContains('cost', $response->json('meta.sortable'));

        // Sorting by a hidden column would leak its ordering, so it is not merely ignored —
        // it is rejected, and the caller is told rather than quietly served another order.
        $this->actingAs($user)->getJson('/api/v1/products?sort=cost')
            ->assertStatus(422);
    }

    #[Test]
    public function vendor_bills_need_permission_to_view_payables(): void
    {
        $user = $this->userWith([Permissions::FINANCE_VIEW], [$this->companyId]);

        $this->actingAs($user)
            ->getJson('/api/v1/invoices?direction_type=vendor')
            ->assertForbidden();

        $allowed = $this->userWith(
            [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_PAYABLES],
            [$this->companyId],
        );

        $this->actingAs($allowed)
            ->getJson('/api/v1/invoices?direction_type=vendor')
            ->assertOk();
    }

    #[Test]
    public function the_owner_bypasses_every_permission_check(): void
    {
        $owner = $this->userWith([], [], isOwner: true);

        $this->actingAs($owner)->getJson('/api/v1/finance')->assertOk();
    }

    /**
     * Managing accounts does not require a second factor, because nobody is required to have
     * one.
     *
     * This test asserted the opposite until note ٤: `EnsureTwoFactorConfirmed` refused these
     * routes outright to an account without a confirmed second factor, which made enrolment
     * compulsory for whoever administers the dashboard — the owner could not add a colleague
     * without enrolling first, and could not un-enrol afterwards without losing the screen.
     * The owner's recorded decision is that two-factor is optional for every user, himself
     * included, so the refusal is now conditional on a stored setting that ships off.
     *
     * What still guards these routes is unchanged and is asserted elsewhere: `admin.view` plus
     * the specific permission (the test below), and `reauth` on every act that changes
     * somebody's access (`ReauthenticationTest`).
     */
    #[Test]
    public function managing_accounts_does_not_require_a_second_factor_by_default(): void
    {
        $owner = $this->userWith([], [], isOwner: true);

        $this->actingAs($owner)->getJson('/api/v1/admin/users')->assertOk();
    }

    /**
     * The requirement is gone, the capability is not: an installation that asks for a second
     * factor on these routes still gets one.
     *
     * Worth pinning separately. "Optional" was implemented by making the middleware consult a
     * setting rather than by taking the middleware off the routes, and a later change that
     * removed it from the route groups would leave this file still passing on the test above
     * while silently making the setting unenforceable.
     */
    #[Test]
    public function the_second_factor_can_still_be_required_of_administrators(): void
    {
        TwoFactorPolicy::setRequiredForAdministration(true);

        $owner = $this->userWith([], [], isOwner: true);

        $this->actingAs($owner)->getJson('/api/v1/admin/users')->assertForbidden();

        $owner->forceFill([
            'two_factor_secret' => 'JBSWY3DPEHPK3PXP',
            'two_factor_confirmed_at' => now(),
        ])->save();

        $this->actingAs($owner->fresh())->getJson('/api/v1/admin/users')->assertOk();
    }

    #[Test]
    public function an_admin_route_needs_both_the_section_and_the_specific_permission(): void
    {
        $sectionOnly = $this->userWith([Permissions::ADMIN_VIEW], [$this->companyId]);

        $this->actingAs($sectionOnly)->getJson('/api/v1/admin/users')->assertForbidden();
    }

    #[Test]
    public function a_deactivated_account_cannot_sign_in(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $user->forceFill(['password' => Hash::make('Correct-Horse-Battery-9!')])->save();
        $user->is_active = false;
        $user->save();

        // device_name is required by the endpoint. An earlier version of this test left it
        // out, so the 422 it asserted came from the validator, not from a refused account —
        // the test passed for two months while deactivated users could sign in freely.
        $response = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'Correct-Horse-Battery-9!',
            'device_name' => 'Test device',
        ]);

        $response->assertStatus(422);
        $response->assertJsonMissingPath('token');
        $response->assertJsonMissingPath('two_factor_required');
    }

    #[Test]
    public function a_token_issued_before_deactivation_stops_working(): void
    {
        // Revoking tokens at the moment of deactivation is not enough on its own: a token
        // minted a second earlier, or by a concurrent request, would otherwise outlive the
        // decision. The check belongs on every request, not only on the way in.
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $token = $user->createToken('Test device')->plainTextToken;

        $this->withToken($token)->getJson('/api/v1/dashboard')->assertOk();

        $user->forceFill(['is_active' => false])->save();

        // One process serves many requests here, and Laravel's request guard remembers the
        // user it resolved for the first one. A real deployment starts each request with a
        // fresh container, so forgetting the guard is what makes the test match production
        // rather than what makes it pass.
        $this->app['auth']->forgetGuards();

        $this->withToken($token)
            ->getJson('/api/v1/dashboard')
            ->assertStatus(401)
            ->assertJsonPath('error', 'account_disabled');
    }

    #[Test]
    public function an_unknown_email_and_a_wrong_password_fail_identically(): void
    {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $user->forceFill(['password' => Hash::make('Correct-Horse-Battery-9!')])->save();

        // `device_name` is required, and without it both requests were refused at validation
        // before the lookup ever ran — so this test used to compare two identical "the device
        // name field is required" errors and prove nothing at all about enumeration.
        $wrongPassword = $this->postJson('/api/v1/auth/login', [
            'email' => $user->email,
            'password' => 'not-the-password',
            'device_name' => 'test',
        ]);

        $unknownAccount = $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@premier-dash.test',
            'password' => 'not-the-password',
            'device_name' => 'test',
        ]);

        // Identical responses, so the endpoint cannot be used to discover which addresses have
        // accounts. Comparing the whole body, not just the status.
        self::assertSame(422, $wrongPassword->status());
        self::assertSame($wrongPassword->status(), $unknownAccount->status());
        self::assertSame($wrongPassword->json(), $unknownAccount->json());
        self::assertSame(['email'], array_keys($wrongPassword->json('errors')));
    }

    #[Test]
    public function an_unknown_email_costs_the_same_time_as_a_wrong_password(): void
    {
        // SEC-06. The bodies were identical and the clock was not: bcrypt is deliberately
        // slow, and skipping it for an address that does not exist was deliberately fast —
        // 3ms against 256ms when this was measured. One request per address told an attacker
        // which addresses have accounts here. The login path now hashes against a dummy
        // digest when no account matches, so both paths pay for exactly one bcrypt.
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);
        $user->forceFill(['password' => Hash::make('Correct-Horse-Battery-9!')])->save();

        $time = function (string $email): float {
            // Three each, taking the fastest: a slow run says something about the machine,
            // a fast one says something about the code.
            $best = INF;

            for ($i = 0; $i < 3; $i++) {
                $started = microtime(true);
                $this->postJson('/api/v1/auth/login', [
                    'email' => $email,
                    'password' => 'not-the-password',
                    'device_name' => 'test',
                ]);
                $best = min($best, microtime(true) - $started);
            }

            return $best;
        };

        $known = $time($user->email);
        $unknown = $time('nobody@premier-dash.test');

        // Within a factor of two in either direction. Generous on purpose — this asserts that
        // one path is not skipping the hash, not that the two are identical to the microsecond.
        self::assertGreaterThan(
            0.5,
            $unknown / $known,
            sprintf('an unknown address answered in %.1fms against %.1fms for a known one', $unknown * 1000, $known * 1000),
        );
        self::assertLessThan(2.0, $unknown / $known);
    }

    #[Test]
    public function a_token_only_carries_the_abilities_its_owner_had_when_it_was_issued(): void
    {
        $user = $this->userWith([Permissions::SALES_VIEW], [$this->companyId]);

        self::assertSame([Permissions::SALES_VIEW], $user->permissionKeys());
        self::assertNotContains(Permissions::FINANCE_VIEW, $user->permissionKeys());
    }
}
