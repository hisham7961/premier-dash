<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Life\AccountDesk;
use App\Domain\Connect\Life\NotSo;
use App\Domain\Connect\Life\SourceDesk;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Runs\Its;
use App\Domain\Connect\Runs\Stops;
use App\Domain\Enterprise\Contracts\SaysWhatIsStopped;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use LogicException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/** Other settings, another right, another answer about a source: what a person gave to a company keeps its meaning, or it is not read. */
final class WhenAnAccountIsChangedTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    private AccountDesk $desk;

    private Manifest $shop;

    private ConnectAccount $account;

    private ConnectSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES, P::ENTERPRISE_ADMINISTER]);
        $this->openTheWire(clockGoesOn: true);
        $this->desk = app(AccountDesk::class);
        $this->shop = $this->shape('shape_shop');
        // The account is one of the first company, what stands in it was given to another.
        [$this->account, $this->source] = $this->connected($this->shop, $this->ours, to: $this->ownBooks);
        $this->provider($this->shop, $this->tells());
    }

    /** Another shop answers under another number, so nothing of it reaches the company the first was given to. */
    #[Test]
    public function an_account_pointed_at_another_shop_brings_nothing_in_for_what_stood_in_the_first(): void
    {
        self::assertNull($this->readOut($this->source, 'orders')['refused']);
        $this->account = $this->desk->change($this->now(), null, ['shop' => 'other-shop'], $this->now()->lock_version, $this->owner);
        $this->account = $this->desk->giveSecrets($this->account, ['token' => 'shp_of_the_other'], null, $this->account->lock_version, $this->owner);
        self::assertSame(ConnectAccount::AUTHORISED, $this->account->state);
        $this->assertHeldBack(ConnectSource::NOT_SEEN_AGAIN);

        // Looked into, the other shop is found beside it, and the first is still not read.
        $this->provider($this->shop, $this->tells('store-other'));
        $looked = $this->desk->findSources($this->account, $this->owner);
        self::assertSame([1, 0], [$looked['found'], $looked['elsewhere']]);
        self::assertSame(['store-other' => ConnectSource::FOUND, 'store-1' => ConnectSource::GIVEN], DB::table('connect_sources')->orderByDesc('id')->pluck('state', 'key')->all());
        $this->assertHeldBack(ConnectSource::NOT_THERE);
        self::assertSame(0, DB::table('fabric_orders')->count());

        // Pointed back again it is seen again, and read on for the company it was given to.
        $this->account = $this->desk->change($this->account = $this->now(), null, ['shop' => 'my-shop'], $this->account->lock_version, $this->owner);
        $this->desk->giveSecrets($this->account, ['token' => 'shp_of_the_first'], null, $this->account->lock_version, $this->owner);
        $this->provider($this->shop, $this->tells());
        self::assertSame(1, $this->desk->findSources($this->now(), $this->owner)['elsewhere']);
        self::assertNull($this->standing()->held_back_at);
        self::assertNull($this->readOut($this->source, 'orders')['refused']);
        self::assertSame((int) $this->ownBooks->id, (int) $this->standing()->legal_entity_id);
    }

    #[Test]
    public function another_right_is_shown_the_sources_before_they_are_read_with_it_and_the_same_one_is_not(): void
    {
        $was = ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $this->account->id)->sole()->sealed;
        $this->desk->giveSecrets($this->account, ['token' => $was], now()->addYear()->toImmutable(), $this->account->lock_version, $this->owner);
        self::assertNull($this->standing()->held_back_at);

        $this->desk->giveSecrets($this->account, ['token' => 'shp_of_somebody'], null, $this->now()->lock_version, $this->owner);
        $this->assertHeldBack(ConnectSource::NOT_SEEN_AGAIN);

        // Given to another company meanwhile, it is no more certain there.
        $given = app(SourceDesk::class)->give($this->standing(), $this->ours, 'Asia/Kuwait', null, $this->owner);
        self::assertSame(ConnectSource::NOT_SEEN_AGAIN, $given->held_back_why);
        self::assertSame('source_held_back', $this->readOut($given, 'orders')['refused']?->detail);
        $told = $this->callAs($this->owner, 'GET', "/api/v1/enterprise/companies/{$this->ours->id}/accounts/{$this->account->id}")->assertOk()->json('data.sources.0');
        self::assertSame([trans('enterprise_wire.held_back.not_seen_again', [], 'en'), trans('enterprise_wire.held_back.not_seen_again', [], 'ar')], [$told['held_back_why'], $told['held_back_why_ar']]);

        $this->desk->findSources($this->now(), $this->owner);
        self::assertNull($this->readOut($given, 'orders')['refused']);
    }

    /**
     * Where the number of an account is only what a person typed, every key of that provider answers under it. So it takes a
     * person's word that it is still the same one, and that word is asked for again with each further key.
     *
     * @param  array<string, string>  $settings
     * @param  array<string, mixed>  $answer
     */
    #[Test]
    #[DataProvider('thoseWhoTellNoAccount')]
    public function a_source_whose_provider_never_says_whose_it_is_is_read_on_only_once_a_person_gave_it_again(string $provider, array $settings, string $key, string $secret, array $answer): void
    {
        $manifest = Manifest::of(require resource_path("connect/{$provider}.php"));
        self::assertFalse($manifest->tellsWhoseItIs());
        $company = $this->ownBooks;
        [$this->account, $this->source] = $this->connected($manifest, $this->ours, $settings, $company, $key);
        $this->provider($manifest, ['probe' => [Http::response($answer)], 'balances' => [Http::response($answer)], 'charges' => [Http::response($answer)], 'refunds' => [Http::response($answer)], 'disputes' => [Http::response($answer)]], $settings);

        // Looked into with the same key, nothing changes.
        $this->desk->findSources($this->now(), $this->owner);
        self::assertNull($this->standing()->held_back_at);

        foreach (['invented-key-of-another-merchant', 'invented-key-of-a-third'] as $other) {
            $this->desk->giveSecrets($this->now(), [$secret => $other], null, $this->now()->lock_version, $this->owner);

            foreach ([1, 2] as $_) {
                self::assertSame(1, $this->desk->findSources($this->now(), $this->owner)['elsewhere']);
                self::assertSame([ConnectSource::GIVEN, ConnectSource::WHOSE_NOT_TOLD], [$this->standing()->state, $this->standing()->held_back_why]);
                self::assertSame('source_held_back', $this->readOut($this->source, array_key_first($manifest->datasets))['refused']?->detail);
            }

            // It is the same row, so nothing that was read before is read a second time beside it.
            $again = app(SourceDesk::class)->give($this->standing(), $company, 'UTC', null, $this->owner);
            self::assertSame([$this->source->id, null, $this->source->zone], [$again->id, $again->held_back_at, $again->zone]);
            $this->assertNotSo('same_company', fn () => app(SourceDesk::class)->give($this->standing(), $company, 'UTC', null, $this->owner));
        }

        // Taken back, because it was another account, it begins anew where it is given next.
        $this->desk->giveSecrets($this->now(), [$secret => 'invented-key-of-a-fourth'], null, $this->now()->lock_version, $this->owner);
        $this->desk->findSources($this->now(), $this->owner);
        app(SourceDesk::class)->takeBack($this->standing(), $this->owner);
        $free = ConnectSource::query()->withoutLegalEntityScope()->where('connect_account_id', $this->account->id)->where('state', ConnectSource::FOUND)->sole();
        $anew = app(SourceDesk::class)->give($free, $this->ours, 'Asia/Kuwait', null, $this->owner);
        self::assertSame([true, null, ConnectSource::ENDED], [$anew->id !== $this->source->id, $anew->held_back_at, $this->standing()->state]);

        // Given to the company it was with, it goes on where it stood, and the word it waited for is said.
        $back = app(SourceDesk::class)->give($anew, $company, 'UTC', null, $this->owner);
        self::assertSame([$this->source->id, ConnectSource::GIVEN, null, null], [$back->id, $back->state, $back->held_back_at, $back->held_back_why]);
    }

    /** @return array<string, array{0: string, 1: array<string, string>, 2: string, 3: string, 4: array<string, mixed>}> */
    public static function thoseWhoTellNoAccount(): array
    {
        return [
            'myfatoorah' => ['myfatoorah', ['country' => 'api', 'name' => 'invented-store-kw'], 'api', 'token', ['IsSuccess' => true, 'Data' => ['Pagination' => ['PagesCount' => 1], 'Items' => [['Amount' => ['BaseCurrency' => 'KWD']]]]]],
            'stripe' => ['stripe', ['account' => 'acct_1Invented0Account'], 'acct_1Invented0Account', 'key', ['object' => 'balance', 'livemode' => true, 'available' => [['amount' => 1, 'currency' => 'kwd']], 'pending' => []]],
            'tabby' => ['tabby', ['country' => 'api.tabby.sa', 'store' => 'invented_store'], 'invented_store', 'key', ['payments' => [], 'pagination' => ['total_count' => 0]]],
            'tamara' => ['tamara', ['name' => 'invented-store-sa'], 'invented-store-sa', 'token', ['total' => 0, 'data' => []]],
        ];
    }

    #[Test]
    public function a_number_that_stands_in_the_answer_or_in_the_question_says_whose_an_account_is(): void
    {
        foreach (['paypal', 'wise', 'mercury', 'shopify', 'trendyol'] as $provider) {
            self::assertTrue(Manifest::of(require resource_path("connect/{$provider}.php"))->tellsWhoseItIs(), $provider);
        }
    }

    /** The page was asked for with one right and came back with another in force: nobody knows whose it is. */
    #[Test]
    public function a_page_that_was_on_its_way_while_the_account_changed_is_not_handed_on(): void
    {
        $orders = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/_shape/shape_shop/orders-1.json')), true);
        $this->provider($this->shop, ['orders' => [function (Request $request) use ($orders) {
            $this->desk->giveSecrets($this->account, ['token' => 'shp_of_somebody'], null, $this->now()->lock_version, $this->owner);

            return Http::response($orders);
        }]]);
        $read = $this->readOut($this->source, 'orders');
        self::assertSame([[], 'source_held_back'], [$read['pages'], $read['refused']?->detail]);

        // The same holds for what was found while it changed.
        $this->provider($this->shop, ['probe' => [function () {
            $this->desk->giveSecrets($this->account, ['token' => 'shp_of_a_third'], null, $this->now()->lock_version, $this->owner);

            return $this->tells()['probe'][0];
        }], ...array_slice($this->tells(), 1)]);
        $this->assertNotSo('changed_meanwhile', fn () => $this->desk->findSources($this->now(), $this->owner));
        $this->assertHeldBack(ConnectSource::NOT_SEEN_AGAIN);
    }

    #[Test]
    public function what_a_source_means_stays_as_it_was_given_and_what_the_provider_says_now_is_written_down(): void
    {
        $this->source->update(['is_tax_inside' => false]);
        $this->provider($this->shop, $this->tells(more: ['tax_inside' => true, 'zone' => 'Asia/Riyadh', 'name' => 'New name']));
        $this->desk->findSources($this->account, $this->owner);
        $now = $this->standing();
        self::assertSame(['KWD', false, 'New name', null], [$now->currency, $now->is_tax_inside, $now->name, $now->held_back_at]);
        self::assertSame($this->source->zone, $now->zone);
        self::assertSame([['kept' => ['is_tax_inside' => false], 'told' => ['is_tax_inside' => true], 'source' => $now->id]], $this->saidOtherwise());

        // Amounts in another currency are not told in the one that was: a person gives it anew.
        $this->provider($this->shop, $this->tells(more: ['currency' => 'USD', 'tax_inside' => false]));
        $this->desk->findSources($this->now(), $this->owner);
        self::assertSame(['KWD', ConnectSource::IN_ANOTHER_CURRENCY], [$this->standing()->currency, $this->standing()->held_back_why]);
        $this->assertHeldBack(ConnectSource::IN_ANOTHER_CURRENCY);
        self::assertCount(2, $this->saidOtherwise());

        app(SourceDesk::class)->takeBack($this->standing(), $this->owner);
        $this->desk->findSources($this->now(), $this->owner);
        $free = ConnectSource::query()->withoutLegalEntityScope()->where('state', ConnectSource::FOUND)->sole();
        $anew = app(SourceDesk::class)->give($free, $this->ownBooks, 'Asia/Kuwait', null, $this->owner);
        self::assertSame(['USD', null], [$anew->currency, $anew->held_back_at]);

        // Where nothing was known, what is told now is taken.
        $anew->update(['currency' => null, 'is_tax_inside' => null]);
        $this->desk->findSources($this->now(), $this->owner);
        self::assertSame(['USD', false, null], [$anew->refresh()->currency, $anew->is_tax_inside, $anew->held_back_at]);
    }

    #[Test]
    public function an_account_a_person_ended_stays_ended_whatever_is_sent(): void
    {
        foreach (ConnectAccount::OVER as $state) {
            $this->account->update(['state' => $state]);
            $version = $this->now()->lock_version;
            $this->say('PATCH', '', ['settings' => ['shop' => 'other-shop'], 'lock_version' => $version])->assertStatus(422)->assertJsonPath('problems', ['account_is_over']);
            $this->say('PATCH', '', ['name' => 'Again', 'lock_version' => $version])->assertStatus(422)->assertJsonPath('problems', ['account_is_over']);
            $this->say('PUT', '/secrets', ['secrets' => ['token' => 'shp_x'], 'lock_version' => $version])->assertStatus(422)->assertJsonPath('problems', ['account_is_over']);
            $this->say('POST', '/sources')->assertStatus(422)->assertJsonPath('problems', ['account_is_over']);
            $this->assertNotSo('account_is_over', fn () => $this->desk->move($this->now(), null, static fn (ConnectAccount $now) => $now->fill(['state' => ConnectAccount::ACTIVE])));
            self::assertSame([$state, 'my-shop'], [$this->now()->state, $this->now()->settings['shop']]);
        }

        self::assertSame([], $this->sent);
    }

    /** The word of a consent page is exchanged by the same rules a question is asked by. */
    #[Test]
    public function a_right_is_got_only_while_the_account_may_be_asked_and_a_line_says_that_it_was(): void
    {
        $ads = $this->shape('shape_ads');
        [$this->account] = $this->connected($ads, $this->ours);
        $this->provider($ads);
        $stop = new class implements SaysWhatIsStopped
        {
            public bool $holds = false;

            public function among(array $companies): array
            {
                return $this->holds ? $companies : [];
            }
        };
        $this->app->instance(SaysWhatIsStopped::class, $stop);
        $lines = [];
        Log::listen(static function ($line) use (&$lines): void {
            $line->message === 'connect.asked' && $lines[] = [$line->context['question'], $line->context['outcome']];
        });

        // The provider is left alone: whoever comes back keeps their word for later.
        $word = $this->sentAway();
        $this->account->update(['state' => ConnectAccount::DISCONNECTED]);
        $this->say('PUT', '/consent', ['state' => $word, 'code' => 'the-code'])->assertStatus(422)->assertJsonPath('problems', ['account_is_over']);
        $this->account->update(['state' => ConnectAccount::ACTIVE]);
        $stop->holds = true;
        $this->say('PUT', '/consent', ['state' => $word, 'code' => 'the-code'])->assertStatus(422)->assertJsonPath('problems', ['stopped']);
        $this->say('POST', '/consent')->assertStatus(422)->assertJsonPath('problems', ['stopped']);
        self::assertSame([[], []], [$this->sent, $lines]);

        $stop->holds = false;
        $one = app(Stops::class)->stop($this->ours, $this->account, 'A look at it first', null, $this->owner);
        $this->say('PUT', '/consent', ['state' => $word, 'code' => 'the-code'])->assertStatus(422)->assertJsonPath('problems', ['stopped']);
        self::assertSame([[], []], [$this->sent, $lines]);
        app(Stops::class)->lift($one, null, $this->owner);
        $this->say('PUT', '/consent', ['state' => $word, 'code' => 'the-code'])->assertOk();
        self::assertSame([[['auth', 'answered']], 1], [$lines, count($this->sent)]);

        // It takes a turn like any other question, and a provider that is down is left alone after a while.
        $this->provider($ads, ['auth' => [Http::response('oops', 500)]]);

        foreach (range(1, 5) as $_) {
            $this->say('PUT', '/consent', ['state' => $this->sentAway(), 'code' => 'the-code'])->assertStatus(422)->assertJsonPath('problems', ['their_fault']);
        }

        $this->say('POST', '/consent')->assertStatus(422)->assertJsonPath('problems', ['resting']);
        self::assertSame([5, ['auth', Refused::THEIR_FAULT]], [count($this->sent), array_last($lines)]);
        self::assertSame(6, (int) \Cache::get("connect:day:{$this->account->id}:2026-12-23"));
        self::assertNull($this->now()->failing_why, 'a word that was refused says nothing of the right it reads with');
    }

    /** What a provider lists as rights is shown and written down, and never the right itself. */
    #[Test]
    public function a_right_that_stands_among_the_rights_told_is_written_nowhere(): void
    {
        $secret = "invented-token-of-{$this->account->id}";
        $this->provider($this->shop, ['granted' => [Http::response(['rights' => [['name' => 'read_orders'], ['name' => "write_{$secret}"], ['name' => 'orders.write']]])]]);
        $looked = $this->desk->findSources($this->account, $this->owner);
        self::assertSame([['read_orders', 'orders.write'], ['orders.write']], [$looked['reach']['told'], $looked['reach']['too_wide']]);
        self::assertStringNotContainsString($secret, json_encode([DB::table('connect_changes')->get(), DB::table('audit_logs')->get(), DB::table('connect_secrets')->get()], JSON_THROW_ON_ERROR));
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, list<mixed>>
     */
    private function tells(string $key = 'store-1', array $more = []): array
    {
        return ['probe' => [Http::response(['shop' => $more + ['id' => $key, 'name' => 'Invented', 'currency' => 'KWD', 'zone' => 'Asia/Kuwait', 'tax_inside' => null]])], 'granted' => [Http::response(['rights' => [['name' => 'read_orders'], ['name' => 'read_products']]])]];
    }

    private function now(): ConnectAccount
    {
        return ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($this->account->id);
    }

    private function standing(): ConnectSource
    {
        return ConnectSource::query()->withoutLegalEntityScope()->findOrFail($this->source->id);
    }

    private function assertHeldBack(string $why): void
    {
        [$sent, $now] = [count($this->sent), $this->standing()];
        self::assertSame([ConnectSource::GIVEN, $why], [$now->state, $now->held_back_why]);
        self::assertSame('source_held_back', app(Its::class)->whyNot($now, new ConnectAccount(['origin' => $this->account->origin])), 'no reading of it begins or goes on');
        $read = $this->readOut($this->source, 'orders');
        self::assertSame([0, 'source_held_back', $sent], [array_sum(array_map(static fn (Page $page): int => count($page->rows), $read['pages'])), $read['refused']?->detail, count($this->sent)]);

        try {
            $now->asScope('shape_shop');
            self::fail('facts could be written for it');
        } catch (LogicException) {
            self::assertNotNull($now->held_back_at);
        }
    }

    /** @return list<array<string, mixed>> */
    private function saidOtherwise(): array
    {
        return ConnectChange::query()->withoutLegalEntityScope()->where('what', 'source_says_otherwise')->orderBy('id')->get()->map(static fn (ConnectChange $one): array => $one->facts)->all();
    }

    private function assertNotSo(string $problem, \Closure $does): void
    {
        try {
            $does();
            self::fail("{$problem} was not said");
        } catch (NotSo $not) {
            self::assertSame([$problem], $not->problems);
        }
    }

    private function sentAway(): string
    {
        parse_str((string) parse_url($this->say('POST', '/consent')->assertOk()->json('data.address'), PHP_URL_QUERY), $asked);

        return $asked['state'];
    }

    /** @param  array<string, mixed>  $body */
    private function say(string $how, string $at, array $body = []): TestResponse
    {
        return $this->callAs($this->owner, $how, "/api/v1/enterprise/companies/{$this->ours->id}/accounts/{$this->account->id}{$at}", $body, true);
    }
}
