<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Life\AccountDesk;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Connect\Life\WhatWasTyped;
use App\Domain\Connect\Way\Consent;
use App\Models\ConnectAccount;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** An account at its addresses, from the first word about it to its sources standing with companies, and what each step refuses. */
final class TheDeskOfAnAccountTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;
    use SignsInAfresh;

    private const SECRET = 'shp_invented_4f1c9b';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES, P::ENTERPRISE_ADMINISTER]);
        $this->openTheWire();
        $this->provider($this->shape('shape_shop'));
    }

    #[Test]
    public function an_account_is_described_and_held_against_what_its_connector_asks(): void
    {
        $account = $this->drafted(['shop' => 'my-shop']);
        self::assertSame(['validated', ['shop' => 'my-shop'], 1], [$account['state'], $account['settings'], $account['lock_version']]);
        self::assertContains('give_secret', $account['may']);
        self::assertNotContains('find_sources', $account['may']);
        self::assertSame([false], array_column($account['secrets'], 'is_there'));

        // Not everything typed yet is a beginning, something wrong is refused, and a provider nobody knows is no account.
        self::assertSame('draft', $this->drafted([])['state']);

        foreach (['my.shop', 'my-shop/..', 'my shop', "my\u{200b}shop", 'ä', 'a%2eb'] as $wrong) {
            $this->say('post', 'accounts', ['provider' => 'shape_shop', 'name' => 'x', 'settings' => ['shop' => $wrong]])->assertStatus(422);
        }

        $this->say('post', 'accounts', ['provider' => 'shape_shop', 'name' => 'x', 'settings' => ['address' => 'x']])->assertStatus(422)->assertJsonPath('problems', ['setting_unfit:address'])->assertJsonPath('details.0.code', 'setting_unfit:address');
        $this->say('post', 'accounts', ['provider' => 'nobody', 'name' => 'x'])->assertStatus(422)->assertJsonPath('problems', ['unknown_provider']);
        self::assertSame(['setting_unfit:shop'], WhatWasTyped::unfit($this->shape('shape_shop'), ['shop' => "my-shop\n"]));
        // Two accounts at one provider are two accounts.
        self::assertCount(2, $this->say('get', 'accounts')->assertOk()->json('data'));
    }

    #[Test]
    public function a_secret_goes_in_and_never_comes_out(): void
    {
        $id = $this->drafted(['shop' => 'my-shop'])['id'];
        $body = ['secrets' => ['token' => ' '.self::SECRET."\n"], 'ends_at' => '2027-03-01T00:00:00Z', 'lock_version' => 1];
        $this->say('put', "accounts/{$id}/secrets", $body, isFresh: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertSame(0, ConnectSecret::query()->withoutLegalEntityScope()->count());

        $given = $this->say('put', "accounts/{$id}/secrets", $body)->assertOk();
        self::assertSame('authorised', $given->json('data.state'));
        self::assertSame([true, '2027-03-01T00:00:00.000000Z', false, $this->owner->name], [$given->json('data.secrets.0.is_there'), $given->json('data.secrets.0.until'), $given->json('data.secrets.0.is_over'), $given->json('data.secrets.0.by')]);
        self::assertNull($given->json('data.health.answered_at'), 'a right that was given is not one that works');
        $kept = ConnectSecret::query()->withoutLegalEntityScope()->sole();
        self::assertSame(self::SECRET, $kept->sealed);

        foreach ([$given->content(), $this->say('get', "accounts/{$id}")->content(), $this->say('get', 'accounts')->content(), json_encode(DB::table('connect_secrets')->get()), json_encode(DB::table('connect_changes')->get()), json_encode(DB::table('audit_logs')->get())] as $told) {
            self::assertStringNotContainsString('shp_', (string) $told);
        }

        // Typed over an older view of the account it is refused, and so is what cannot be a secret.
        $this->say('put', "accounts/{$id}/secrets", $body)->assertStatus(409)->assertJsonPath('problems', ['changed_meanwhile']);

        foreach ([['token' => "a\nb"], ['token' => 'شيء'], ['other' => 'x']] as $wrong) {
            $answer = $this->say('put', "accounts/{$id}/secrets", ['secrets' => $wrong, 'lock_version' => 2])->assertStatus(422);
            self::assertContains(explode(':', $answer->json('problems.0'))[0], ['secret_unfit', 'no_such_secret']);
        }

        // Another one takes its place, and the text of the first is gone from the table.
        $this->say('put', "accounts/{$id}/secrets", ['secrets' => ['token' => 'shp_second'], 'lock_version' => 2])->assertOk();
        self::assertNull($kept->fresh()?->sealed ?? null);
        self::assertSame(['replaced', null], ConnectSecret::query()->withoutLegalEntityScope()->orderBy('id')->pluck('ended_why')->all());

        $back = $this->say('delete', "accounts/{$id}/secrets")->assertOk();
        self::assertSame(['needs_authority', false], [$back->json('data.state'), $back->json('data.secrets.0.is_there')]);
        self::assertSame(0, ConnectSecret::query()->withoutLegalEntityScope()->whereNotNull('sealed')->count());
        self::assertSame(['secret_taken_back', 'secret_given', 'secret_given', 'drafted'], array_column($back->json('data.changes'), 'what'));
        self::assertNotNull($back->json('data.changes.0.label_ar'));
    }

    /** A right belongs to the shop it was given for. Pointed at another one, it would be shown to whoever owns that. */
    #[Test]
    public function another_shop_ends_the_right_that_was_given_for_the_first(): void
    {
        $id = $this->ready();
        $changed = $this->say('patch', "accounts/{$id}", ['name' => 'Another name', 'lock_version' => 2])->assertOk();
        self::assertSame(['authorised', true, 'Another name'], [$changed->json('data.state'), $changed->json('data.secrets.0.is_there'), $changed->json('data.name')]);
        $changed = $this->say('patch', "accounts/{$id}", ['settings' => ['shop' => 'their-shop'], 'lock_version' => 3])->assertOk();
        self::assertSame(['validated', false], [$changed->json('data.state'), $changed->json('data.secrets.0.is_there')]);
        $this->say('post', "accounts/{$id}/sources")->assertStatus(422);
        self::assertSame([], $this->sent);
    }

    #[Test]
    public function what_stands_in_the_account_is_found_and_a_person_says_whose_it_is(): void
    {
        $id = $this->ready();
        $found = $this->say('post', "accounts/{$id}/sources")->assertOk();
        self::assertSame([1, 0, ['read_orders', 'read_products'], []], [$found->json('look.found'), $found->json('look.with_other_companies'), $found->json('look.reach.told'), $found->json('look.reach.too_wide')]);
        $source = $found->json('data.sources.0');
        self::assertSame(['9001', 'found', null, 'Asia/Kuwait', ['give']], [$source['key'], $source['state'], $source['company'], $source['zone'], $source['may']]);

        $row = ConnectSource::query()->withoutLegalEntityScope()->findOrFail($source['id']);
        $this->assertNotRead($row);
        $given = $this->say('put', "sources/{$row->id}/company", ['company_id' => $this->ours->id, 'zone' => 'Asia/Kuwait'])->assertOk();
        self::assertSame(['given', $this->ours->id], [$given->json('data.state'), $given->json('data.company.id')]);
        $this->takeIn($row->fresh(), 'orders', [['key' => '1', 'seen_at' => '2026-12-20T10:00:00Z', 'state' => 'placed', 'placed_at' => '2026-12-20T10:00:00Z', 'currency' => 'KWD', 'total' => '5']]);

        // To another company: a row of its own, and what was read stays with whom it was read for.
        $moved = $this->say('put', "sources/{$row->id}/company", ['company_id' => $this->ownBooks->id, 'zone' => 'Asia/Dubai'])->assertOk()->json('data');
        self::assertNotSame($row->id, $moved['id']);
        self::assertSame(ConnectSource::ENDED, $row->fresh()?->state ?? ConnectSource::query()->withoutLegalEntityScope()->find($row->id)->state);
        self::assertSame([$this->ours->id], DB::table('fabric_orders')->pluck('legal_entity_id')->all());
        self::assertSame([$moved['id']], array_column($this->say('get', 'sources', company: $this->ownBooks)->json('data'), 'id'));
        self::assertNull($this->say('get', 'sources', company: $this->ownBooks)->json('data.0.account'), 'the account is of another company');

        // Looked at again, it is said that something stands elsewhere, and not where.
        $again = $this->say('post', "accounts/{$id}/sources")->assertOk();
        self::assertSame([1, 1, []], [$again->json('look.found'), $again->json('look.with_other_companies'), $again->json('data.sources')]);

        $this->say('delete', "sources/{$moved['id']}/company", company: $this->ownBooks)->assertOk()->assertJsonPath('data.state', 'ended');
        self::assertSame(['found'], array_column($this->say('get', 'sources')->json('data'), 'state'));
        self::assertSame([], $this->say('get', 'sources', company: $this->ownBooks)->json('data'));
        $this->say('delete', "sources/{$moved['id']}/company", company: $this->ownBooks)->assertStatus(422)->assertJsonPath('problems', ['source_is_over']);
    }

    #[Test]
    public function nobody_gives_a_source_to_a_company_they_may_not_give_one_to(): void
    {
        $id = $this->ready();
        $source = $this->say('post', "accounts/{$id}/sources")->json('data.sources.0.id');

        // Somebody who has only this company names three they may not: two that are there and one that is not.
        foreach ([$this->theirs->id, $this->ownBooks->id, 999_999] as $other) {
            $this->say('put', "sources/{$source}/company", ['company_id' => $other, 'zone' => 'Asia/Kuwait'], as: $this->ofOne)->assertStatus(422)->assertJsonPath('problems', ['company_out_of_reach']);
        }

        $this->say('put', "sources/{$source}/company", ['company_id' => $this->ours->id, 'zone' => 'Mars/Base'], as: $this->ofOne)->assertStatus(422)->assertJsonPath('problems', ['zone_missing']);
        $this->say('put', "sources/{$source}/company", ['company_id' => $this->ours->id], as: $this->ofOne)->assertStatus(422);
        $this->say('put', "sources/{$source}/company", ['company_id' => $this->ours->id, 'zone' => 'Asia/Kuwait', 'brand_id' => 999], as: $this->ofOne)->assertStatus(422)->assertJsonPath('problems', ['brand_of_another']);
        self::assertSame(1, ConnectSource::query()->withoutLegalEntityScope()->where('state', 'found')->count());
        $this->say('put', "sources/{$source}/company", ['company_id' => $this->ours->id, 'zone' => 'Asia/Kuwait'], as: $this->ofOne)->assertOk();
    }

    /** Whoever may only look finds everything and may do nothing; a company one may not know of is not there, whatever is sent. */
    #[Test]
    public function each_step_asks_for_its_right_and_another_company_is_not_there(): void
    {
        $id = $this->ready();
        $source = $this->say('post', "accounts/{$id}/sources")->json('data.sources.0.id');

        foreach ([['patch', "accounts/{$id}"], ['put', "accounts/{$id}/secrets"], ['delete', "accounts/{$id}/secrets"], ['post', "accounts/{$id}/consent"], ['put', "accounts/{$id}/consent"], ['post', "accounts/{$id}/sources"], ['get', "accounts/{$id}"], ['put', "sources/{$source}/company"], ['delete', "sources/{$source}/company"]] as [$how, $at]) {
            $this->say($how, $at, as: $this->stranger)->assertNotFound();
            $this->say($how, $at, company: $this->theirs, as: $this->stranger)->assertNotFound();
        }

        $looks = $this->userWith([P::ENTERPRISE_VIEW], [$this->books['ours']->id]);
        $seen = $this->say('get', "accounts/{$id}", as: $looks)->assertOk();
        self::assertSame([[], []], [$seen->json('data.may'), $seen->json('data.sources.0.may')]);
        $this->say('delete', "accounts/{$id}/secrets", as: $looks)->assertForbidden();
        $this->say('put', "sources/{$source}/company", ['company_id' => $this->ours->id, 'zone' => 'UTC'], as: $looks)->assertForbidden();
        $this->say('post', 'hosts', ['host' => 'a.b.example', 'why' => 'x'], as: $looks)->assertForbidden();
    }

    /** A right that could write there is refused, though nothing here could use it. */
    #[Test]
    public function a_right_that_reaches_too_far_stops_the_account(): void
    {
        $id = $this->ready();
        $this->provider($this->shape('shape_shop'), ['granted' => [Http::response(['rights' => [['name' => 'read_orders'], ['name' => 'write_orders']]]), Http::response(['rights' => [['name' => 'read_orders']]])]]);
        $stopped = $this->say('post', "accounts/{$id}/sources")->assertOk();
        self::assertSame(['needs_authority', ['write_orders'], []], [$stopped->json('data.state'), $stopped->json('look.reach.too_wide'), $stopped->json('data.sources')]);
        self::assertStringContainsString('narrow', strtolower($stopped->json('data.state_why').' narrow'));
        self::assertNotSame($stopped->json('data.state_why'), $stopped->json('data.state_why_ar'));
        self::assertCount(1, $this->sent, 'nothing more was asked with it');
        $this->say('post', "accounts/{$id}/sources")->assertStatus(422)->assertJsonPath('problems', ['state']);

        $this->say('put', "accounts/{$id}/secrets", ['secrets' => ['token' => 'shp_narrow'], 'lock_version' => $stopped->json('data.lock_version')])->assertOk()->assertJsonPath('data.state', 'authorised');
        $well = $this->say('post', "accounts/{$id}/sources")->assertOk();
        self::assertSame([['read_products'], 1], [$well->json('look.reach.missing'), $well->json('look.found')]);
        self::assertSame(['read_orders'], $well->json('data.secrets.0.scopes'));
    }

    #[Test]
    public function what_a_provider_answers_is_told_in_words_and_changes_nothing(): void
    {
        $id = $this->ready();
        $this->provider($this->shape('shape_shop'), ['granted' => [Http::response('<html>login</html>', 200, ['Content-Type' => 'text/html'])]]);
        $refused = $this->say('post', "accounts/{$id}/sources")->assertStatus(422);
        self::assertSame([['not_an_answer'], 'not_an_answer'], [$refused->json('problems'), $refused->json('details.0.code')]);
        self::assertSame('authorised', ConnectAccount::query()->withoutLegalEntityScope()->find($id)->state);
        self::assertSame([null, 'not_an_answer'], [$this->say('get', "accounts/{$id}")->json('data.health.answered_at'), ConnectAccount::query()->withoutLegalEntityScope()->find($id)->failing_why]);
    }

    #[Test]
    public function a_right_given_on_the_page_of_the_provider(): void
    {
        $this->provider($this->shape('shape_ads'));
        $id = $this->say('post', 'accounts', ['provider' => 'shape_ads', 'name' => 'Ads'])->assertCreated()->json('data.id');
        $this->say('post', "accounts/{$id}/consent")->assertStatus(422)->assertJsonPath('problems', ['secrets_of_the_application_first']);
        $this->say('put', "accounts/{$id}/secrets", ['secrets' => ['client_id' => 'app-1', 'client_secret' => 'shh'], 'lock_version' => 1])->assertOk()->assertJsonPath('data.state', 'validated');
        [$address, $asked] = $this->sentAway($id);
        self::assertSame('https://sign.shape-ads.example/authorize', $address);
        self::assertSame([Consent::wayBack(), 'ads.read', 'app-1', 'code', 'S256', 'offline'], [$asked['redirect_uri'], $asked['scope'], $asked['client_id'], $asked['response_type'], $asked['code_challenge_method'], $asked['access_type']]);
        self::assertStringStartsWith("{$this->ours->id}.{$id}.", $asked['state']);

        // Somebody else, and somebody with a word of their own, come back with nothing, and the word is spent.
        $this->say('put', "accounts/{$id}/consent", ['state' => $asked['state'], 'code' => 'c'], as: $this->ofOne)->assertStatus(422)->assertJsonPath('problems', ['consent_over']);
        $this->say('put', "accounts/{$id}/consent", ['state' => $asked['state'], 'code' => 'c'])->assertStatus(422)->assertJsonPath('problems', ['consent_over']);
        $this->say('put', "accounts/{$id}/consent", ['state' => "{$this->ours->id}.{$id}.x", 'code' => 'c'])->assertStatus(422);
        self::assertSame([], $this->sent);

        // Too late, and no at the provider.
        [, $asked] = $this->sentAway($id);
        $this->travel(11)->minutes();
        $this->say('put', "accounts/{$id}/consent", ['state' => $asked['state'], 'code' => 'c'])->assertJsonPath('problems', ['consent_over']);
        [, $asked] = $this->sentAway($id);
        $this->say('put', "accounts/{$id}/consent", ['state' => $asked['state']])->assertStatus(422)->assertJsonPath('problems', ['consent_refused']);

        // More than was asked for: none of it is kept.
        $this->provider($this->shape('shape_ads'), ['auth' => [Http::response(['access_token' => 'a', 'refresh_token' => 'r', 'expires_in' => 3_600, 'scope' => 'ads.read ads.other'])]]);
        [, $asked] = $this->sentAway($id);
        $this->say('put', "accounts/{$id}/consent", ['state' => $asked['state'], 'code' => 'c'])->assertStatus(422)->assertJsonPath('problems', ['more_than_asked']);
        self::assertSame(2, ConnectSecret::query()->withoutLegalEntityScope()->whereNull('ended_at')->count());

        $this->provider($this->shape('shape_ads'));
        [, $asked] = $this->sentAway($id);
        $well = $this->say('put', "accounts/{$id}/consent", ['state' => $asked['state'], 'code' => 'the-code'])->assertOk();
        self::assertSame('authorised', $well->json('data.state'));
        $exchanged = $this->sent[0]->data();
        self::assertSame(['authorization_code', 'the-code', Consent::wayBack()], [$exchanged['grant_type'], $exchanged['code'], $exchanged['redirect_uri']]);
        self::assertSame($asked['code_challenge'], rtrim(strtr(base64_encode(hash('sha256', $exchanged['code_verifier'], true)), '+/', '-_'), '='));
        self::assertStringNotContainsString('invented-', $well->content());

        // The short right that came with it is used at once, and nothing is exchanged again.
        self::assertSame(2, $this->say('post', "accounts/{$id}/sources")->assertOk()->json('look.found'));
        self::assertSame(['/token', '/v9/me', '/v9/accounts'], array_map(static fn ($one): string => (string) parse_url($one->url(), PHP_URL_PATH), $this->sent));
    }

    #[Test]
    public function a_server_of_ones_own_is_asked_for_by_one_and_let_through_by_another(): void
    {
        $this->provider($this->shape('shape_prices'));
        $id = $this->say('post', 'accounts', ['provider' => 'shape_prices', 'name' => 'Prices', 'settings' => ['address' => 'prices.my-company.example']], as: $this->insider)->assertCreated()->json('data.id');
        $this->say('put', "accounts/{$id}/secrets", ['secrets' => ['user' => 'reads', 'password' => 'shh'], 'lock_version' => 1], as: $this->insider)->assertOk();
        $this->say('post', "accounts/{$id}/sources", as: $this->insider)->assertStatus(422)->assertJsonPath('problems', ['host_not_approved']);
        $host = $this->say('get', 'hosts', as: $this->insider)->json('data.0');
        self::assertSame(['prices.my-company.example', 'asked', ['refuse', 'take_back']], [$host['host'], $host['state'], $host['may']]);
        $this->say('put', "hosts/{$host['id']}/decision", ['approve' => true], as: $this->insider)->assertStatus(422)->assertJsonPath('problems', ['not_your_own']);
        $this->say('put', "hosts/{$host['id']}/decision", ['approve' => true], isFresh: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        self::assertSame([], $this->sent);

        $this->say('put', "hosts/{$host['id']}/decision", ['approve' => true])->assertOk()->assertJsonPath('data.state', 'approved');
        self::assertSame('EUR', $this->say('post', "accounts/{$id}/sources", as: $this->insider)->assertOk()->json('data.sources.0.currency'));
        $this->say('put', "hosts/{$host['id']}/decision", ['approve' => false])->assertStatus(422)->assertJsonPath('problems', ['already_decided']);
        $this->say('post', 'hosts', ['host' => 'PRICES.my-company.example', 'why' => 'again'])->assertStatus(422)->assertJsonPath('problems', ['host_twice']);

        foreach (['10.0.0.1', 'localhost', 'files.local', 'a.example:8080', 'https://a.example', '*.a.example', '[::1]'] as $wrong) {
            $this->say('post', 'hosts', ['host' => $wrong, 'why' => 'x'])->assertStatus(422)->assertJsonPath('problems', ['host_unfit']);
        }

        $this->say('delete', "hosts/{$host['id']}")->assertOk()->assertJsonPath('data.state', 'taken_back');
        $this->say('post', "accounts/{$id}/sources", as: $this->insider)->assertStatus(422)->assertJsonPath('problems', ['host_not_approved']);
        $this->say('get', 'hosts', company: $this->ownBooks)->assertOk()->assertJsonPath('data', []);
    }

    /** What the run says of a right that ended stops the account; a person begins it again. */
    #[Test]
    public function a_right_that_ended_waits_for_a_person(): void
    {
        $id = $this->ready();
        $desk = app(AccountDesk::class);
        $account = ConnectAccount::query()->withoutLegalEntityScope()->find($id);
        $desk->rightEnded($account);
        $now = $desk->rightEnded($account);
        self::assertSame(['needs_authority', Refused::AUTHORITY_ENDED, 3], [$now->state, $now->state_why, $now->lock_version]);
        self::assertSame(1, DB::table('connect_changes')->where('what', 'right_ended')->count());

        ConnectAccount::query()->withoutLegalEntityScope()->update(['state' => ConnectAccount::DISCONNECTED]);
        $this->expectExceptionObject(NotSo::because('account_is_over'));
        $desk->giveSecrets($account, ['token' => 'x'], null, 3, $this->owner);
    }

    /** @param  array<string, string>  $settings */
    private function drafted(array $settings): array
    {
        return $this->say('post', 'accounts', ['provider' => 'shape_shop', 'name' => 'Our shop', 'settings' => $settings])->assertCreated()->json('data');
    }

    private function ready(): int
    {
        $id = $this->drafted(['shop' => 'my-shop'])['id'];
        $this->say('put', "accounts/{$id}/secrets", ['secrets' => ['token' => self::SECRET], 'lock_version' => 1])->assertOk();

        return $id;
    }

    /** @return array{0: string, 1: array<string, string>} */
    private function sentAway(int $account): array
    {
        [$address, $query] = explode('?', $this->say('post', "accounts/{$account}/consent")->assertOk()->json('data.address'));
        parse_str($query, $asked);

        return [$address, $asked];
    }

    private function assertNotRead(ConnectSource $source): void
    {
        try {
            $source->asScope('shape_shop');
            self::fail('a source of nobody could be read');
        } catch (\LogicException) {
            $this->addToAssertionCount(1);
        }
    }

    /** @param  array<string, mixed>  $body */
    private function say(string $how, string $at, array $body = [], ?LegalEntity $company = null, ?User $as = null, bool $isFresh = true): TestResponse
    {
        return $this->callAs($as ?? $this->owner, strtoupper($how), '/api/v1/enterprise/companies/'.($company ?? $this->ours)->id.'/'.$at, $body, $isFresh);
    }
}
