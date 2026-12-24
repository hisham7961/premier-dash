<?php

declare(strict_types=1);

namespace Tests\Feature\Odoo;

use App\Domain\Odoo\Exceptions\OdooException;
use App\Domain\Odoo\HostApprovals;
use App\Domain\Odoo\PrivateNetwork\NeverReached;
use App\Domain\Odoo\PrivateNetwork\PrivateDestinations;
use App\Domain\Odoo\PrivateNetwork\PrivateNetwork;
use App\Domain\Odoo\ProviderFactory;
use App\Domain\Support\PublicAddress;
use App\Models\OdooConnection;
use App\Models\OdooPrivateDestination;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\OpensAPrivateOdoo;
use Tests\TestCase;

/** An Odoo inside the company's own network: off as shipped, one address for one account, and closed at once. */
final class PrivateDestinationTest extends TestCase
{
    use OpensAPrivateOdoo;
    use RefreshDatabase;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->owner = $this->userWith([], isOwner: true);
        $this->owner->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
    }

    #[Test]
    public function it_is_off_as_shipped_and_no_route_turns_it_on(): void
    {
        self::assertFalse((require config_path('odoo.php'))['private_network']['enabled']);
        self::assertFalse(PrivateNetwork::isSwitchedOn());

        $account = $this->account();
        $this->ask('POST', $account, '', ['host' => self::INSIDE, 'addresses' => [self::AT], 'reason' => 'Our own server'])
            ->assertUnprocessable()->assertJsonPath('problems', ['switched_off']);
        $this->ask('GET', $account)->assertOk()->assertJsonPath('data.server.allows', false)
            ->assertJsonPath('data.server.settings', ['ODOO_PRIVATE_NETWORK', 'ODOO_PRIVATE_RANGES'])->assertJsonPath('data.may.ask', false);
        $this->assertDatabaseCount('odoo_private_destinations', 0);

        // The switch without a range that counts is no switch.
        config(['odoo.private_network' => ['enabled' => true, 'ranges' => ['10.0.0.0/8']]]);
        self::assertFalse(PrivateNetwork::isSwitchedOn());
    }

    /** @return iterable<string, array{string, string}> */
    public static function rangesThatDoNotCount(): iterable
    {
        yield 'a whole network' => ['10.0.0.0/8', 'too_wide'];
        yield 'one bit too wide' => ['10.20.30.0/23', 'too_wide'];
        yield 'one bit too wide in IPv6' => ['fd00:1::/119', 'too_wide'];
        yield 'loopback' => ['127.0.0.0/24', 'not_a_private_range'];
        yield 'link-local' => ['169.254.169.0/24', 'not_a_private_range'];
        yield 'public' => ['93.184.216.0/24', 'not_a_private_range'];
        yield 'one that holds a metadata service' => ['100.100.100.0/24', 'holds_what_is_never_reached'];
        yield 'the same in IPv6' => ['fd00:ec2::254/128', 'holds_what_is_never_reached'];
        yield 'an address without a length' => ['10.20.30.5', 'not_a_range'];
        yield 'a length nothing has' => ['10.20.30.5/33', 'not_a_range'];
        yield 'words' => ['our network', 'not_a_range'];
    }

    #[Test]
    #[DataProvider('rangesThatDoNotCount')]
    public function a_range_that_is_too_wide_or_of_something_else_does_not_count(string $range, string $why): void
    {
        config(['odoo.private_network.ranges' => [$range, '10.20.30.0/24']]);

        self::assertSame(['10.20.30.0/24'], PrivateNetwork::ranges());
        self::assertSame([['range' => $range, 'why' => $why]], PrivateNetwork::refusedRanges());
    }

    #[Test]
    public function an_address_is_asked_for_approved_tried_and_opened_and_then_read(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();

        $id = $this->ask('POST', $account, '', ['host' => self::INSIDE, 'addresses' => [self::AT], 'reason' => 'Our own server'])
            ->assertCreated()->assertJsonPath('data.request.state', 'requested')->json('data.request.id');
        $this->assertRefused($account, 'private_destination_not_approved');

        $this->ask('POST', $account, '/activation', ['request' => $id])->assertJsonPath('problems', ['not_approved']);
        $this->ask('POST', $account, '/test', ['request' => $id])->assertJsonPath('problems', ['not_approved']);
        // One owner and nobody else who could: they decide alone, and the page says so.
        $this->ask('POST', $account, '/approval', ['request' => $id])->assertOk()
            ->assertJsonPath('data.request.state', 'approved')->assertJsonPath('data.request.one_person_decided', true);
        $this->assertRefused($account, 'private_destination_not_approved');
        $this->ask('POST', $account, '/activation', ['request' => $id])->assertJsonPath('problems', ['not_tested']);

        $sent = $this->odooAnswers();
        $this->ask('POST', $account, '/test', ['request' => $id])->assertOk()
            ->assertJsonPath('data.request.state', 'tested')->assertJsonPath('data.request.tested.passed', true);
        $this->ask('POST', $account, '/activation', ['request' => $id])->assertOk()->assertJsonPath('data.request.state', 'open');
        self::assertCount(1, $sent);

        $sent = $this->odooAnswers([['id' => 1]]);
        self::assertSame([['id' => 1]], $this->read($account)->records);
        self::assertSame([CURLOPT_RESOLVE => [self::INSIDE.':443:'.self::AT]], $sent[0]['options']['curl']);
        self::assertSame(['', false, true], [$sent[0]['options']['proxy'], $sent[0]['options']['allow_redirects'], $sent[0]['options']['verify']]);

        self::assertSame(['admin.odoo_private_requested', 'admin.odoo_private_approved', 'admin.odoo_private_tested', 'admin.odoo_private_activated'],
            DB::table('audit_logs')->where('action', 'like', 'admin.odoo_private_%')->orderBy('id')->pluck('action')->all());
        $kept = json_decode((string) DB::table('audit_logs')->where('action', 'admin.odoo_private_activated')->value('context'), true);
        self::assertSame([self::INSIDE, 443, [self::AT]], [$kept['host'], $kept['port'], $kept['addresses']]);
    }

    #[Test]
    public function the_test_sends_no_key_no_login_and_no_name_of_a_database(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $account->forceFill(['auth_login' => 'login-that-stays-here'])->save();
        $desk = app(PrivateDestinations::class);
        [$one] = $desk->request($account, ['addresses' => [self::AT], 'certificate' => null, 'reason' => 'Our own server', 'expires_at' => null], $this->owner);
        $desk->approve($account, $one->id, $this->owner);

        // Nothing there is an Odoo, so every one of the four questions goes out.
        $sent = new \ArrayObject;
        Http::fake(function (Request $request) use ($sent) {
            $sent[] = $request->url().json_encode($request->headers()).$request->body();

            return Http::response('<h1>Printer</h1>');
        });
        [$one] = $desk->test($account, $one->id, $this->owner);

        self::assertCount(4, $sent);
        self::assertStringNotContainsString('stays', implode('', (array) $sent));
        self::assertFalse($one->test_passed);
        self::assertSame('no_odoo_there', $one->test_result);
        self::assertSame(['not_tested'], $desk->activate($account, $one->id, $this->owner));
    }

    #[Test]
    public function a_test_counts_for_a_day_and_for_the_request_it_was_made_for(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $desk = app(PrivateDestinations::class);
        $asked = ['addresses' => [self::AT], 'certificate' => null, 'reason' => 'Our own server', 'expires_at' => null];
        [$first] = $desk->request($account, $asked, $this->owner);
        $desk->approve($account, $first->id, $this->owner);
        $this->odooAnswers();
        $desk->test($account, $first->id, $this->owner);

        $this->travel(24)->hours();
        self::assertSame(['not_tested'], $desk->activate($account, $first->id, $this->owner));

        [$second] = $desk->request($account, $asked, $this->owner);
        self::assertSame(['another_request'], $desk->activate($account, $first->id, $this->owner));
        self::assertSame(['not_approved'], $desk->activate($account, $second->id, $this->owner));
        self::assertSame(OdooPrivateDestination::CLOSED, $first->refresh()->state());
    }

    /** @return iterable<string, array{string, string, list<string>}> */
    public static function neverOpened(): iterable
    {
        yield 'loopback' => ['127.0.0.1', 'not_of_a_company', []];
        yield 'loopback in IPv6' => ['::1', 'not_of_a_company', []];
        yield 'loopback, mapped' => ['::ffff:127.0.0.1', 'not_of_a_company', []];
        yield 'link-local, where clouds keep their secrets' => ['169.254.169.254', 'not_of_a_company', []];
        yield 'metadata of a cloud in a company range' => ['100.100.100.200', 'metadata', ['100.100.100.201/32']];
        yield 'metadata in IPv6' => ['fd00:ec2::254', 'metadata', []];
        yield 'multicast' => ['224.0.0.1', 'not_of_a_company', []];
        yield 'nowhere' => ['0.0.0.0', 'not_of_a_company', []];
        yield 'a public one' => ['93.184.216.34', 'not_of_a_company', []];
        yield 'this server' => ['172.18.0.4', 'this_server', ['172.18.0.4/32']];
        yield 'the machine its containers run on' => ['172.18.0.1', 'this_server', ['172.18.0.1/32']];
        yield 'something beside it' => ['172.18.0.9', 'beside_this_server', ['172.18.0.0/24']];
        yield 'the database' => ['10.20.30.7', 'own_service', ['10.20.30.0/28']];
        yield 'outside the ranges' => ['10.20.30.77', 'outside_the_servers_ranges', ['10.20.30.0/28']];
    }

    /** @param list<string> $ranges */
    #[Test]
    #[DataProvider('neverOpened')]
    public function some_addresses_are_never_opened_whoever_asks_and_whatever_was_approved(string $address, string $why, array $ranges): void
    {
        $this->ownServices = ['db.platform.example'];
        $this->names = [self::INSIDE => [$address], 'db.platform.example' => ['10.20.30.7']];
        $this->theServerAllowsIt(...($ranges === [] ? ['10.20.30.0/28'] : $ranges));
        $account = $this->account();

        $this->ask('POST', $account, '', ['host' => self::INSIDE, 'addresses' => [$address], 'reason' => 'Our own server'])
            ->assertUnprocessable()->assertJsonPath('problems', [$why]);

        // Also where a row says that it is open, as somebody with a hand in the database could write it.
        $this->rowThatSaysOpen($account, $address);
        $this->assertRefused($account, 'private_destination_off');
    }

    #[Test]
    public function an_address_beside_this_server_is_opened_only_where_the_server_names_it_alone(): void
    {
        $this->names = [self::INSIDE => ['172.18.0.9']];
        $this->theServerAllowsIt('172.18.0.0/24', '172.18.0.9/32');
        self::assertNull(app(NeverReached::class)->why('172.18.0.9'));
        self::assertSame('beside_this_server', app(NeverReached::class)->why('172.18.0.8'));
    }

    #[Test]
    public function ports_of_databases_and_of_administration_are_refused(): void
    {
        $this->theServerAllowsIt();

        foreach ([22, 2375, 5432, 6379, 8006, 9200, 10250] as $port) {
            $this->ask('POST', $this->account('https://'.self::INSIDE.":{$port}", "Port {$port}"), '', ['host' => self::INSIDE, 'addresses' => [self::AT], 'reason' => 'Our own server'])
                ->assertJsonPath('problems', ['port_of_another_service']);
        }
    }

    #[Test]
    public function the_way_of_one_account_is_no_other_accounts(): void
    {
        $this->theServerAllowsIt();
        $this->opened($this->account(), $this->owner);
        $other = $this->account(name: 'The other one');
        HostApprovals::approve($other, self::INSIDE, $this->owner);

        $this->assertRefused($other, null);
        // An authorised host stands in for none of it either.
        config(['odoo.allowed_hosts' => [self::INSIDE]]);
        $this->assertRefused($other, null);
    }

    #[Test]
    public function the_way_is_to_one_port(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $this->opened($account, $this->owner);
        $account->forceFill(['base_url' => 'https://'.self::INSIDE.':8443'])->save();

        $this->assertRefused($account, null);
    }

    #[Test]
    public function a_name_that_leads_elsewhere_afterwards_is_refused_and_nothing_is_learnt(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $one = $this->opened($account, $this->owner);

        foreach ([['10.20.30.6'], [self::AT, '10.20.30.6'], [self::AT, '93.184.216.34'], ['93.184.216.34'], ['127.0.0.1']] as $answer) {
            $this->names[self::INSIDE] = $answer;
            $this->assertRefused($account, 'private_destination_changed');
        }

        $this->names[self::INSIDE] = [];
        $this->assertRefused($account, 'dns_failure');
        self::assertSame([self::AT], $one->refresh()->addresses);

        // The same address in the other spelling is the same address.
        $this->names[self::INSIDE] = ['::ffff:'.self::AT];
        $sent = $this->odooAnswers([]);
        $this->read($account);
        self::assertSame([self::INSIDE.':443:'.self::AT], $sent[0]['options']['curl'][CURLOPT_RESOLVE]);
    }

    #[Test]
    public function turning_the_servers_switch_off_closes_what_was_open(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $this->opened($account, $this->owner);

        config(['odoo.private_network.enabled' => false]);
        $this->assertRefused($account, 'private_destination_off');
        // What stands on record can still be ended.
        $this->ask('DELETE', $account, confirmed: false)->assertOk()->assertJsonPath('data.request.state', 'closed');

        config(['odoo.private_network.enabled' => true]);
        $this->assertRefused($account, 'private_destination_revoked');
    }

    #[Test]
    public function closing_it_reaches_the_next_request_of_a_client_that_is_already_reading(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $this->opened($account, $this->owner);
        $sent = $this->odooAnswers([['id' => 1]]);
        $provider = app(ProviderFactory::class)->for($account);
        $provider->searchRead('res.partner', [], ['id'], limit: 1);

        // No password and no code: nothing delays it.
        $this->ask('DELETE', $account, confirmed: false)->assertOk();

        try {
            $provider->searchRead('res.partner', [], ['id'], limit: 1);
            self::fail('it went on being read');
        } catch (OdooException $e) {
            self::assertSame('private_destination_revoked', $e->kind());
        }

        self::assertCount(1, $sent);
        self::assertFalse(HostApprovals::isApproved($account), 'the approval given by opening it ends with it');
    }

    #[Test]
    public function closing_it_reaches_a_request_that_was_about_to_be_tried_again(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $this->opened($account, $this->owner);
        $account->forceFill(['max_retries' => 3])->save();
        $tries = 0;
        Http::fake(function () use ($account, &$tries) {
            $tries++;
            app(PrivateDestinations::class)->close($account, $this->owner);

            return Http::response('', 503);
        });

        $this->assertThrowsKind('private_destination_revoked', fn () => $this->read($account));
        self::assertSame(1, $tries);
    }

    #[Test]
    public function a_day_it_ends_on_ends_it(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $this->opened($account, $this->owner, ['expires_at' => now()->addDays(2)->toIso8601String()]);
        $this->travel(3)->days();

        $this->assertRefused($account, 'private_destination_revoked');
    }

    #[Test]
    public function a_redirect_from_inside_is_not_followed(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $this->opened($account, $this->owner);
        Http::fake(['*' => Http::response('', 303, ['Location' => 'https://10.20.30.9/web/login'])]);

        $this->assertThrowsKind(null, fn () => $this->read($account));
        Http::assertSentCount(1);
    }

    #[Test]
    public function moving_the_account_to_another_address_closes_the_way(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $one = $this->opened($account, $this->owner);
        $this->names['new.company.example'] = ['10.20.30.6'];

        $this->by($this->tokenOf($this->owner), 'PATCH', "/admin/odoo/{$account->id}", ['base_url' => 'https://new.company.example'])->assertOk();

        self::assertSame(OdooPrivateDestination::CLOSED, $one->refresh()->state());
        $this->assertRefused($account->fresh(), null);
    }

    #[Test]
    public function an_account_may_be_saved_with_an_address_inside_only_where_the_server_allows_one(): void
    {
        $send = fn () => $this->by($this->tokenOf($this->owner), 'POST', '/admin/odoo', ['name' => 'New', 'base_url' => 'https://'.self::INSIDE]);
        $send()->assertUnprocessable();

        $this->theServerAllowsIt();
        $send()->assertSuccessful();

        $this->names[self::INSIDE] = ['10.99.0.1'];
        $send()->assertUnprocessable();
    }

    #[Test]
    public function whoever_asked_does_not_approve_where_somebody_else_can(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $second = $this->userWith([], isOwner: true);
        $second->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        $id = $this->ask('POST', $account, '', ['host' => self::INSIDE, 'addresses' => [self::AT], 'reason' => 'Our own server'])
            ->assertJsonPath('data.waits_for_somebody_else', true)->assertJsonPath('data.may.approve', false)->json('data.request.id');

        $this->ask('POST', $account, '/approval', ['request' => $id])->assertJsonPath('problems', ['asked_for_it_yourself']);
        $this->ask('POST', $account, '/approval', ['request' => $id], as: $second)->assertOk()->assertJsonPath('data.request.one_person_decided', false);
    }

    #[Test]
    public function managing_odoo_asks_and_closes_and_opens_nothing(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $manager = $this->userWith(['admin.view', 'admin.manage_odoo']);
        $manager->forceFill(['two_factor_secret' => 'JBSWY3DPEHPK3PXP', 'two_factor_confirmed_at' => now()])->save();
        $reader = $this->userWith(['admin.view']);
        $reader->forceFill(['role_id' => null])->save();

        $id = $this->ask('POST', $account, '', ['host' => self::INSIDE, 'addresses' => [self::AT], 'reason' => 'Our own server'], as: $manager)->assertCreated()->json('data.request.id');

        foreach (['/approval', '/test', '/activation'] as $act) {
            $this->ask('POST', $account, $act, ['request' => $id], as: $manager)->assertForbidden();
        }

        $this->ask('GET', $account, as: $reader)->assertForbidden();
        $this->ask('POST', $account, '/approval', ['request' => $id], confirmed: false)->assertForbidden()->assertJsonPath('strong', true);
        $this->ask('DELETE', $account, as: $manager, confirmed: false)->assertOk();
    }

    #[Test]
    public function what_was_asked_for_is_the_account_as_it_stands(): void
    {
        $this->theServerAllowsIt();
        $account = $this->account();
        $ask = fn (array $with) => $this->ask('POST', $account, '', $with + ['host' => self::INSIDE, 'addresses' => [self::AT], 'reason' => 'Our own server'])->assertUnprocessable();

        $ask(['host' => 'other.company.example'])->assertJsonPath('problems', ['another_host']);
        $ask(['addresses' => ['10.20.30.6']])->assertJsonPath('problems', ['leads_to_another_address']);
        $ask(['addresses' => ['10.20.30.0/28']])->assertJsonValidationErrors('addresses.0');
        $ask(['certificate' => '-----BEGIN PRIVATE '."KEY-----\nabc\n-----END PRIVATE ".'KEY-----'])->assertJsonPath('problems', ['certificate_is_a_private_key']);
        $ask(['certificate' => 'nothing'])->assertJsonPath('problems', ['certificate_is_unreadable']);
        $this->assertDatabaseCount('odoo_private_destinations', 0);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    private function tokenOf(User $as, bool $confirmed = true): string
    {
        $token = $as->createToken('fixture')->plainTextToken;

        return $confirmed ? $this->confirmed($token) : $token;
    }

    /** @param array<string, mixed> $sent */
    private function ask(string $method, OdooConnection $account, string $act = '', array $sent = [], ?User $as = null, bool $confirmed = true): TestResponse
    {
        return $this->by($this->tokenOf($as ?? $this->owner, $confirmed), $method, "/admin/odoo/{$account->id}/private-destination{$act}", $sent);
    }

    /** @return \ArrayObject<int, array{url: string, options: array<string, mixed>}> */
    private function odooAnswers(mixed $with = null): \ArrayObject
    {
        $sent = new \ArrayObject;
        Http::swap(new Factory);
        Http::fake(function (Request $request, array $options) use ($sent, $with) {
            $sent[] = ['url' => $request->url(), 'options' => $options];

            return Http::response($with ?? ['jsonrpc' => '2.0', 'id' => 1, 'result' => ['server_version' => '19.0', 'server_version_info' => [19, 0, 0, 'final', 0, ''], 'server_serie' => '19.0']]);
        });

        return $sent;
    }

    private function read(OdooConnection $account): mixed
    {
        return app(ProviderFactory::class)->for($account)->searchRead('res.partner', [], ['id'], limit: 1);
    }

    private function assertRefused(OdooConnection $account, ?string $kind): void
    {
        $sent = $this->odooAnswers([]);
        $this->assertThrowsKind($kind, fn () => $this->read($account));
        self::assertCount(0, $sent, 'something was sent');
    }

    private function assertThrowsKind(?string $kind, \Closure $act): void
    {
        try {
            $act();
        } catch (OdooException $e) {
            $kind === null ? $this->addToAssertionCount(1) : self::assertSame($kind, $e->kind());

            return;
        }

        self::fail('it was let through');
    }

    private function rowThatSaysOpen(OdooConnection $account, string $address): void
    {
        OdooPrivateDestination::query()->create([
            'odoo_connection_id' => $account->id, 'host' => self::INSIDE, 'port' => 443, 'addresses' => [PublicAddress::plain($address)], 'reason' => 'written by hand',
            'requested_at' => now(), 'approved_at' => now(), 'tested_at' => now(), 'test_passed' => true, 'activated_at' => now(),
        ]);
    }
}
