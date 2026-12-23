<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Access\Permissions;
use App\Domain\Odoo\KeyLife;
use App\Domain\Odoo\OdooSetupGuide;
use App\Models\AuditLog;
use App\Models\Notification;
use App\Models\OdooConnection;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A key ends when Odoo says it ends, and a key without an end stops nothing.
 *
 * Every key had to be given a day of at most three months ahead. Keys of Odoo 17 and older have none, so
 * their owner invented one, and on that day an account with a good key was no longer read. The other way
 * round, a day that was left out was filled in with one ninety days ahead that nobody had seen.
 */
final class KeyLifeTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'the owner of an invented company';

    private const KEY = 'an-invented-key-0000000000000000000000';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::create(2026, 6, 15, 7, 0, 0, 'UTC'));
        $this->seedPermissions();
        config(['odoo.allowed_hosts' => ['books.example.test'], 'odoo.resolve_dns' => false]);

        $owner = $this->userWith([Permissions::ADMIN_VIEW, Permissions::ADMIN_MANAGE_ODOO], isOwner: true);
        $owner->forceFill(['password' => Hash::make(self::PASSWORD), 'two_factor_secret' => 'unused', 'two_factor_confirmed_at' => now()])->save();
        $this->actingAs($owner->fresh());
    }

    /** @return iterable<string, array{string|null, bool|null}> */
    public static function releases(): iterable
    {
        yield '14.0' => ['14.0', false];
        yield '17.0' => ['17.0', false];
        yield 'an online one between the two, which nobody read' => ['17.2', null];
        yield '18.0' => ['18.0', true];
        yield '20.1' => ['20.1', true];
        yield 'not known' => [null, null];
    }

    #[Test]
    #[DataProvider('releases')]
    public function the_version_decides_whether_a_day_is_asked_for(?string $series, ?bool $haveAnEnd): void
    {
        $account = $this->account(['server_series' => $series]);

        $this->install($account, ['api_key' => self::KEY])->assertStatus($haveAnEnd === false ? 200 : 422);
        self::assertSame($haveAnEnd, $this->shown($account)['asks']['have_an_end']);
        self::assertSame($haveAnEnd === false ? KeyLife::NEVER : null, $this->shown($account)['ends'], 'and nothing is kept of what was refused');

        // A day is what a key of an older Odoo cannot have, and is refused rather than kept and counted.
        $this->install($account, ['api_key' => self::KEY, 'expires_at' => '2026-08-01'])->assertStatus($haveAnEnd === false ? 422 : 200);
    }

    #[Test]
    public function an_invented_day_no_longer_stops_an_account_whose_keys_have_no_end(): void
    {
        $older = $this->account(['server_series' => '17.0', 'api_key_expires_at' => now()->subDay(), 'auth_login' => 'reader@example.test']);
        $newer = $this->account(['server_series' => '19.0', 'api_key_expires_at' => now()->subDay()]);

        self::assertSame(OdooSetupGuide::DONE, $this->stepOfTheKey($older)['state']);
        self::assertSame(['the_installed_key_has_expired', OdooSetupGuide::WAITING], [$this->stepOfTheKey($newer)['reason'], $this->stepOfTheKey($newer)['state']]);

        $this->artisan('odoo:key-reminders')->assertSuccessful();
        self::assertSame([$newer->id], Notification::query()->get()->pluck('data.connection_id')->unique()->values()->all());
    }

    #[Test]
    public function a_key_without_an_end_is_said_and_one_nobody_spoke_of_is_not_taken_for_one(): void
    {
        $account = $this->account(['server_series' => '19.0']);

        $this->install($account, ['api_key' => self::KEY, 'without_end' => true])->assertOk()
            ->assertJsonPath('data.api_key.ends', KeyLife::NEVER)->assertJsonPath('data.api_key.expires_at', null);

        // Stored by a program that knew no day. None is filled in for it.
        $account = $account->fresh();
        $account->setApiKey(self::KEY);
        $account->save();
        self::assertSame(KeyLife::NOT_RECORDED, $this->shown($account)['ends']);
    }

    #[Test]
    public function a_day_further_ahead_than_usual_is_kept_once_somebody_says_that_odoo_shows_it(): void
    {
        $account = $this->account(['server_series' => '19.0']);
        $given = ['api_key' => self::KEY, 'expires_at' => '2027-06-01'];

        $this->install($account, $given)->assertStatus(422)->assertJsonValidationErrors('expires_at');
        self::assertFalse($account->fresh()->hasApiKey());

        $this->install($account, $given + ['expires_at_confirmed' => true])->assertOk()->assertJsonPath('data.api_key.days_remaining', 351);
    }

    #[Test]
    public function only_the_end_is_put_right_without_the_key_and_the_trail_says_so(): void
    {
        // Odoo shows a key once. Whoever mistyped its day had to make another one.
        $account = $this->account(['server_series' => '19.0', 'verified_at' => now()]);
        $this->install($account, ['api_key' => self::KEY, 'expires_at' => '2026-07-01'])->assertOk();
        $account->fresh()->forceFill(['verified_at' => now()])->save();

        $this->install($account, ['expires_at' => '2026-08-01', 'current_password' => 'not the password'])->assertStatus(422)->assertJsonValidationErrors('current_password');
        $this->install($account, ['expires_at' => '2026-08-01'])->assertOk()->assertJsonPath('data.api_key.days_remaining', 47);

        $after = $account->fresh();
        self::assertSame(self::KEY, $after->plainApiKey());
        self::assertNotNull($after->verified_at, 'the key is the same, and so is what was found out with it');

        $entry = AuditLog::query()->where('action', 'odoo.key_end_changed')->sole();
        self::assertSame(['2026-07-01', '2026-08-01'], [$entry->context['from']['expires_at'], $entry->context['to']['expires_at']]);
        self::assertStringNotContainsString(self::KEY, (string) json_encode(AuditLog::query()->get()->toArray()));
    }

    /** @param  array<string, mixed>  $over */
    private function account(array $over = []): OdooConnection
    {
        $account = new OdooConnection;
        $account->forceFill($over + [
            'name' => 'Invented '.(OdooConnection::query()->count() + 1), 'base_url' => 'https://books.example.test', 'provider' => 'mock', 'is_active' => true,
            'api_key_encrypted' => array_key_exists('api_key_expires_at', $over) ? 'whatever-encrypt-produced' : null,
        ])->save();

        return $account->fresh();
    }

    /** @param  array<string, mixed>  $body */
    private function install(OdooConnection $account, array $body): TestResponse
    {
        return $this->putJson("/api/v1/admin/odoo/{$account->id}/key", $body + ['current_password' => self::PASSWORD]);
    }

    /** @return array<string, mixed> */
    private function shown(OdooConnection $account): array
    {
        return $this->getJson("/api/v1/admin/odoo/{$account->id}")->assertOk()->json('data.api_key');
    }

    /** @return array<string, mixed> */
    private function stepOfTheKey(OdooConnection $account): array
    {
        $this->approveHost($account);

        return collect(OdooSetupGuide::for($account->fresh())['steps'])->firstWhere('key', OdooSetupGuide::CREDENTIAL);
    }
}
