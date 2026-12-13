<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Http\Middleware\ApiContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A shipped phone build and this backend must not disagree quietly.
 *
 * The failure this guards against is not a crash. It is an old build reading a field that was
 * renamed, finding nothing, and drawing a dash where a figure belongs — a dashboard that looks
 * right and is wrong. Every assertion here is about making that loud instead.
 */
final class ApiContractTest extends TestCase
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
    public function every_api_response_says_which_contract_it_was_built_to(): void
    {
        config()->set('premier.api.contract', 4);

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($user)
            ->getJson('/api/v1/dashboard')
            ->assertOk()
            ->assertHeader(ApiContract::HEADER, '4');
    }

    #[Test]
    public function a_client_older_than_the_oldest_supported_build_is_told_to_update(): void
    {
        config()->set('premier.api.contract', 4);
        config()->set('premier.api.oldest_supported_client', 3);

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $response = $this->actingAs($user)
            ->withHeader(ApiContract::HEADER, '2')
            ->getJson('/api/v1/dashboard');

        $response->assertStatus(426);
        $response->assertJsonPath('error', 'client_outdated');
        $response->assertJsonPath('contract.server', 4);
        $response->assertJsonPath('contract.client', 2);

        // No figures came back with it. A refused request must not leak the thing it refused
        // to serve, or the old build would happily render it.
        $response->assertJsonMissingPath('data');
    }

    #[Test]
    public function a_build_between_the_oldest_supported_and_the_current_one_is_served(): void
    {
        config()->set('premier.api.contract', 4);
        config()->set('premier.api.oldest_supported_client', 2);

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($user)
            ->withHeader(ApiContract::HEADER, '3')
            ->getJson('/api/v1/dashboard')
            ->assertOk();
    }

    #[Test]
    public function a_client_newer_than_the_server_is_told_the_server_is_behind(): void
    {
        config()->set('premier.api.contract', 2);
        config()->set('premier.api.oldest_supported_client', 1);

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $response = $this->actingAs($user)
            ->withHeader(ApiContract::HEADER, '5')
            ->getJson('/api/v1/dashboard');

        $response->assertStatus(409);
        $response->assertJsonPath('error', 'server_outdated');
    }

    #[Test]
    public function a_caller_that_sends_no_contract_is_not_checked(): void
    {
        // The web dashboard ships inside this application, so it cannot drift. Neither can
        // curl or anything reading the OpenAPI document.
        config()->set('premier.api.contract', 4);
        config()->set('premier.api.oldest_supported_client', 4);

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($user)->getJson('/api/v1/dashboard')->assertOk();
    }

    #[Test]
    public function a_mangled_contract_header_is_treated_as_absent_rather_than_as_a_mismatch(): void
    {
        // A proxy that rewrites or truncates a header should not lock the owner out of their
        // own dashboard. The check exists to catch drift, not to be a second authorisation.
        //
        // `99999999` used to be in this list, and it should never have been: it parses as a
        // number, so it is a claim about a build and is now answered with 409 rather than
        // waved through. ContractHeaderSpellingTest holds the full matrix of spellings and
        // which side of the line each one falls on.
        config()->set('premier.api.contract', 4);
        config()->set('premier.api.oldest_supported_client', 4);

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        foreach (['', 'latest', '3.1', '-2', '0'] as $raw) {
            $this->actingAs($user)
                ->withHeader(ApiContract::HEADER, $raw)
                ->getJson('/api/v1/dashboard')
                ->assertOk();
        }
    }

    #[Test]
    public function an_outdated_client_is_refused_before_its_token_is_even_considered(): void
    {
        // An old build whose token also expired should be told to update, not to sign in
        // again — signing in again on that build would land in the same place.
        config()->set('premier.api.contract', 4);
        config()->set('premier.api.oldest_supported_client', 3);

        $this->withHeader(ApiContract::HEADER, '1')
            ->getJson('/api/v1/dashboard')
            ->assertStatus(426)
            ->assertJsonPath('error', 'client_outdated');
    }

    #[Test]
    public function the_shipped_app_agrees_with_the_shipped_server(): void
    {
        // The one assertion that would have caught the gap this closes: the number compiled
        // into the Flutter build and the number this backend serves are the same number.
        $env = (string) file_get_contents(base_path('../mobile/lib/core/env.dart'));

        self::assertSame(
            1,
            preg_match('/static const int contract = (\d+);/', $env, $matches),
            'mobile/lib/core/env.dart no longer declares `static const int contract`.',
        );

        self::assertSame(
            (int) config('premier.api.contract'),
            (int) $matches[1],
            'The app was built against a different API contract than this backend serves. '
            .'Bump both, or neither.',
        );
    }
}
