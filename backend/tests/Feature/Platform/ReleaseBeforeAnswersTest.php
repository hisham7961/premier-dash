<?php

declare(strict_types=1);

namespace Tests\Feature\Platform;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Tax\TaxCategory;
use App\Models\Approval;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClassConstant;
use Tests\Architecture\LegalBoundaryTest;
use Tests\Support\AgreesToTaxChanges;
use Tests\TestCase;

/**
 * What somebody is answered who comes from the release before: at an address of tax that stayed where it
 * was, and in the phone app they have not brought up to date yet. That both releases have the address and
 * give it to the same roles is held by ReleaseBeforeTest, and here it is asked.
 */
final class ReleaseBeforeAnswersTest extends TestCase
{
    use AgreesToTaxChanges;
    use RefreshDatabase;

    /**
     * The addresses of tax and of privacy that the centre left alone and the release before had: the list of
     * LegalBoundaryTest, by their names, with the roles that could ask each.
     *
     * @return array<string, array{string, list<string>}>
     */
    public static function outsideTheCentre(): array
    {
        $names = (new ReflectionClassConstant(LegalBoundaryTest::class, 'OUTSIDE_THE_CENTRE'))->getValue();
        $before = json_decode((string) file_get_contents(__DIR__.'/../../Fixtures/release_before.json'), true, flags: JSON_THROW_ON_ERROR)['server'];
        $asked = [];

        foreach ($before['addresses'] as $address => ['name' => $name, 'asks' => $asks]) {
            if (in_array($name, $names, true)) {
                $needs = preg_filter('/^permission:/', '', $asks);
                $asked[$name] = [$address, array_keys(array_filter($before['roles'], static fn (array|string $held): bool => $held === '*' || array_diff($needs, $held) === []))];
            }
        }

        return $asked;
    }

    #[Test]
    #[DataProvider('outsideTheCentre')]
    public function an_address_the_centre_left_alone_answers_whoever_could_ask_it(string $address, array $roles): void
    {
        self::assertNotSame([], $roles);
        [$verb, $path] = explode(' ', $address);

        // The page about privacy is read by whoever has no account yet.
        if (! str_starts_with($path, 'v1/')) {
            $this->get("/{$path}")->assertOk();

            return;
        }

        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $tax = DB::table('taxes')->insertGetId([
            'odoo_connection_id' => $company->odoo_connection_id, 'odoo_id' => 4001, 'company_id' => $company->id, 'name' => 'Sales 5%',
            'type_tax_use' => 'sale', 'amount_type' => 'percent', 'amount' => '5',
        ]);

        foreach ($roles as $role) {
            $reader = User::query()->create([
                'name' => $role, 'email' => "{$role}@premier-dash.test", 'password' => Str::random(40), 'locale' => 'en', 'timezone' => 'Asia/Kuwait',
                'role_id' => Role::query()->where('key', $role)->valueOrFail('id'), 'is_owner' => $role === 'owner', 'is_active' => true, 'must_change_password' => false,
            ]);
            $reader->companies()->sync([$company->id]);

            $waiting = str_contains($path, '{approval}') ? $this->aChangeThatWaits($company, $tax) : null;

            // Only whoever asked for something takes it back, and needs to fill in nothing for it.
            $takesBack = str_ends_with($path, '/withdrawal');
            $takesBack && DB::table('approvals')->where('id', $waiting)->update(['requested_by' => $reader->id]);

            // A form with nothing in it is refused for that, once whoever sent it has been let in.
            $this->actingAs($reader->refresh())
                ->json($verb, '/api/'.strtr($path, ['{company}' => $company->id, '{tax}' => $tax, '{approval}' => $waiting]))
                ->assertStatus($verb === 'GET' || $takesBack ? 200 : 422);
        }
    }

    /** What a colleague asked to be changed about a tax, for somebody else to decide. */
    private function aChangeThatWaits(Company $company, int $tax): int
    {
        $waiting = Approval::query()->withoutGlobalScopes()->forOperation(ApprovalOperation::TAX_SETTINGS_CHANGE)->where('status', Approval::PENDING);

        if ((clone $waiting)->doesntExist()) {
            $this->callAs($this->userWith(self::KEEPS_THE_TAX_SETTINGS, [$company->id]), 'PUT', "/api/v1/tax/taxes/{$tax}/category", ['category' => TaxCategory::REDUCED])->assertAccepted();
            $this->withoutHeader('Authorization');
            $this->app['auth']->forgetGuards();
        }

        return (int) $waiting->valueOrFail('id');
    }

    /** The phone app of that release shows `message` alone, whichever language it is set to. */
    #[Test]
    public function a_refused_form_is_told_in_the_language_of_the_reader_where_that_app_looks_for_it(): void
    {
        $this->seedPermissions();
        [, $company] = $this->seedCompanies();
        $this->actingAs($this->userWith(['reports.view', 'reports.export'], [$company->id]));

        $arabic = $this->postJson('/api/v1/exports', [], ['X-Locale' => 'ar'])->assertUnprocessable()->json();
        $english = $this->postJson('/api/v1/exports', [], ['X-Locale' => 'en'])->assertUnprocessable()->json();

        self::assertMatchesRegularExpression('/\p{Arabic}/u', $arabic['message']);
        self::assertSame($arabic['message'], $arabic['message_ar']);
        self::assertDoesNotMatchRegularExpression('/\p{Arabic}/u', $english['message']);
        self::assertMatchesRegularExpression('/\p{Arabic}/u', $english['message_ar']);
    }
}
