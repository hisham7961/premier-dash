<?php

declare(strict_types=1);

namespace Tests\Feature\Access;

use App\Domain\Access\Permissions;
use App\Http\Middleware\ApiContract;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * How the contract header is spelled, and which spellings still get checked.
 *
 * The compatibility check reads one header. Everything between a phone and this middleware is
 * free to rewrite it: a proxy folds a repeated header into one comma-separated value, a load
 * balancer pads it, an SDK pads it differently. Each of those produced a value that did not
 * parse as an integer, and a value that did not parse was read as "no header sent" — which
 * means the check did not run and an outdated build was served in full, silently. Measured
 * against a server on contract 4 with 3 as the oldest supported build, only 5 of the 28
 * spellings below were refused; the rest went straight through.
 *
 * So the spellings split into two groups, and both are pinned here. A spelling something on
 * the network can plausibly produce must still be read and still refuse an old build. A
 * spelling no honest client emits is read as absent — deliberately, because a request with no
 * header at all is not checked either (the web dashboard, curl and anything reading the
 * OpenAPI document send none), so refusing a mangled header would lock the owner out of their
 * own dashboard over a proxy's behaviour while an empty-handed caller sailed past. What it
 * must not do is pass unnoticed, so every one of them is logged.
 */
final class ContractHeaderSpellingTest extends TestCase
{
    use RefreshDatabase;

    private int $companyId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first] = $this->seedCompanies();
        $this->companyId = $first->id;

        // A server three contracts ahead of the build in the owner's pocket.
        config()->set('premier.api.contract', 4);
        config()->set('premier.api.oldest_supported_client', 3);
    }

    /**
     * @return iterable<string, array{string, int}>
     */
    public static function readableSpellings(): iterable
    {
        // PHP folds a header that arrived twice into one comma-separated value before any of
        // this runs, so the folded forms below *are* the repeated-header case.
        yield 'plain' => ['1', 1];
        yield 'padded with spaces' => ['  1  ', 1];
        yield 'padded with a tab' => ["\t1", 1];
        yield 'leading zeros' => ['001', 1];
        yield 'folded duplicate' => ['1, 1', 1];
        yield 'folded duplicate, no space' => ['1,1', 1];
        yield 'folded three times' => ['2, 2, 2', 2];
        yield 'trailing comma' => ['1,', 1];
        yield 'leading comma' => [',1', 1];
        yield 'comma and padding together' => [' 2 , 2 ', 2];
    }

    #[Test]
    #[DataProvider('readableSpellings')]
    public function a_spelling_the_network_can_produce_still_refuses_an_outdated_build(
        string $raw,
        int $expected,
    ): void {
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $response = $this->actingAs($user)
            ->withHeader(ApiContract::HEADER, $raw)
            ->getJson('/api/v1/dashboard');

        $response->assertStatus(426);
        $response->assertJsonPath('error', 'client_outdated');
        $response->assertJsonPath('contract.client', $expected);

        // The refusal must not carry the figures it refused to serve.
        $response->assertJsonMissingPath('data');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unreadableSpellings(): iterable
    {
        yield 'disagreeing folded values' => ['1, 3'];
        yield 'zero' => ['0'];
        yield 'negative' => ['-1'];
        yield 'decimal' => ['1.0'];
        yield 'explicit plus' => ['+1'];
        yield 'v prefix' => ['v1'];
        yield 'quoted' => ['"1"'];
        yield 'semicolon parameter' => ['1; q=1'];
        yield 'arabic-indic digit' => ['١'];
        yield 'full-width digit' => ['１'];
        yield 'hexadecimal' => ['0x1'];
        yield 'two numbers, no comma' => ['1 1'];
        yield 'a word' => ['latest'];
        yield 'injection attempt' => ['<script>alert(1)</script>'];
        yield 'longer than any contract number' => ['9999999999'];
    }

    #[Test]
    #[DataProvider('unreadableSpellings')]
    public function a_spelling_no_honest_client_emits_is_read_as_absent_and_logged(string $raw): void
    {
        Log::spy();

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        // Served, because refusing it would lock the owner out over a proxy's behaviour.
        $this->actingAs($user)
            ->withHeader(ApiContract::HEADER, $raw)
            ->getJson('/api/v1/dashboard')
            ->assertOk();

        // But never silently: a check that did not run is worse than one that refused.
        Log::shouldHaveReceived('warning')
            ->withArgs(static fn (string $message): bool => $message === 'api.contract_header_unreadable')
            ->once();
    }

    #[Test]
    public function a_readable_number_far_above_the_server_is_caught_rather_than_ignored(): void
    {
        // Nine digits still parses, so it is a claim about a build, not noise. The server is
        // behind it, which is the 409 case and not a free pass.
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        $this->actingAs($user)
            ->withHeader(ApiContract::HEADER, '999999999')
            ->getJson('/api/v1/dashboard')
            ->assertStatus(409)
            ->assertJsonPath('error', 'server_outdated');
    }

    #[Test]
    public function an_empty_header_is_the_same_as_sending_none_and_is_not_worth_logging(): void
    {
        // A header stripped to nothing carries no claim to misread, so there is nothing to
        // warn about. Logging it would bury the spellings that do matter.
        Log::spy();

        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        foreach (['', '   ', ',', ' , '] as $raw) {
            $this->app['auth']->forgetGuards();

            $this->actingAs($user)
                ->withHeader(ApiContract::HEADER, $raw)
                ->getJson('/api/v1/dashboard')
                ->assertOk();
        }

        Log::shouldNotHaveReceived('warning');
    }

    #[Test]
    public function a_supported_build_is_served_whichever_way_its_header_was_folded(): void
    {
        // The other half of the policy: reading the folded forms must not start refusing
        // builds that are perfectly current.
        $user = $this->userWith([Permissions::DASHBOARD_VIEW], [$this->companyId]);

        foreach (['3', '  4  ', '003', '4, 4', '4,'] as $raw) {
            $this->app['auth']->forgetGuards();

            $this->actingAs($user)
                ->withHeader(ApiContract::HEADER, $raw)
                ->getJson('/api/v1/dashboard')
                ->assertOk()
                ->assertHeader(ApiContract::HEADER, '4');
        }
    }
}
