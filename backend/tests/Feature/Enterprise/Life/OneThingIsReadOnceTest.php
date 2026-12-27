<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Life;

use App\Domain\Connect\Manifest\Manifest;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use App\Models\FabricOrder;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LivesWithAnAccount;
use Tests\TestCase;

/** One shop is one shop, through however many accounts it is reached and however often it is connected again. */
final class OneThingIsReadOnceTest extends TestCase
{
    use LivesWithAnAccount;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLife();
    }

    #[Test]
    public function what_another_account_reads_is_not_given_a_second_time_and_whose_it_is_is_told_only_to_whoever_may_see_it(): void
    {
        $shop = $this->oneEverywhere();
        [, $first] = $this->shopThatIsRead(manifest: $shop);
        $again = $this->found($shop, $this->ours);
        $told = $this->give($again)->assertStatus(422)->assertJsonPath('problems', ['read_already'])->json('sources');
        self::assertSame([(int) $first->id], array_column($told, 'id'));
        $this->give($again, ['is_another' => true])->assertStatus(422)->assertJsonPath('problems', ['read_already']);

        // In another company nobody learns more than that it is read.
        $theirs = $this->found($shop, $this->theirs);
        $refused = $this->give($theirs, company: $this->theirs, as: $this->stranger)->assertStatus(422)->assertJsonPath('problems', ['read_already'])->assertJsonPath('sources', []);
        self::assertStringNotContainsString((string) $this->ours->displayName('en'), (string) $refused->getContent());
        self::assertSame(ConnectSource::FOUND, $theirs->fresh()->state);
    }

    /** The account was ended and the shop connected anew: what was sold is there once, and is read on in the same row. */
    #[Test]
    public function a_shop_that_is_connected_again_goes_on_where_it_ended_and_no_order_is_there_twice(): void
    {
        $shop = $this->oneEverywhere();
        [$account, $source, $stream] = $this->shopThatIsRead(manifest: $shop);
        $this->provider($shop, folder: base_path('tests/Fixtures/connect/_shape/shape_shop'));
        $this->readNow($stream);
        $before = $this->orders();
        self::assertGreaterThan(0, $before);
        $this->say('post', "accounts/{$account->id}/disconnect", ['lock_version' => $this->again($account)->lock_version, 'why' => 'Another person takes it over'])->assertOk();

        $found = $this->found($shop, $this->ours);
        $given = $this->give($found)->assertOk()->json('data');
        self::assertSame((int) $source->id, $given['id']);
        $now = ConnectSource::query()->withoutLegalEntityScope()->findOrFail($source->id);
        self::assertSame([ConnectSource::GIVEN, (int) $found->connect_account_id, null], [$now->state, (int) $now->connect_account_id, $now->ended_at]);
        self::assertSame(ConnectSource::ENDED, ConnectSource::query()->withoutLegalEntityScope()->findOrFail($found->id)->state);

        $stream->fresh()->update(['is_on' => true, 'on_since' => now()]);
        $this->provider($shop, folder: base_path('tests/Fixtures/connect/_shape/shape_shop'));
        $this->readNow($stream);
        self::assertSame([$before, $before], [$this->orders(), FabricOrder::query()->withoutLegalEntityScope()->distinct()->count('key')]);
    }

    /** What the company of before read stays with it, and the next company has a row of its own. */
    #[Test]
    public function another_company_never_takes_up_what_was_read_for_the_first(): void
    {
        $shop = $this->oneEverywhere();
        [$account, $source] = $this->shopThatIsRead(manifest: $shop);
        $this->say('post', "accounts/{$account->id}/disconnect", ['lock_version' => $account->lock_version, 'why' => 'The shop was sold'])->assertOk();
        $theirs = $this->found($shop, $this->theirs);
        $this->give($theirs, company: $this->theirs, as: $this->stranger)->assertOk()->assertJsonPath('data.id', (int) $theirs->id);
        self::assertSame([ConnectSource::ENDED, (int) $this->ours->id], [$source->fresh()->state, (int) $source->fresh()->legal_entity_id]);
    }

    #[Test]
    public function where_the_key_says_nothing_beyond_its_account_a_person_says_whether_it_is_the_one_of_before(): void
    {
        $shop = $this->shape('shape_shop');
        [$account, $source] = $this->shopThatIsRead();
        $this->say('post', "accounts/{$account->id}/disconnect", ['lock_version' => $account->lock_version, 'why' => 'Connected with the wrong person'])->assertOk();

        $found = $this->found($shop, $this->ours, key: '7', name: $source->name);
        $told = $this->give($found)->assertStatus(422)->assertJsonPath('problems', ['was_read_before'])->json('sources');
        self::assertSame([(int) $source->id], array_column($told, 'id'));
        self::assertNotNull($told[0]['ended_at']);
        $this->give($found, ['goes_on_from' => $source->id + 1_000])->assertStatus(422)->assertJsonPath('problems', ['was_read_before']);
        $this->give($found, ['goes_on_from' => $source->id])->assertOk()->assertJsonPath('data.id', (int) $source->id);

        $another = $this->found($shop, $this->ours, key: '8', name: 'Something else');
        $this->give($another)->assertOk()->assertJsonPath('data.id', (int) $another->id);
    }

    /** However many readings meet a word, whoever may do something about it hears of it once. */
    #[Test]
    public function a_word_nobody_described_is_said_once_and_the_reading_goes_on(): void
    {
        [$account, , $stream] = $this->shopThatIsRead();
        $connects = $this->onlyConnects();
        $page = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/_shape/shape_shop/orders-2.json')), true);
        $page['orders'][0]['state'] = 'on_hold';
        $told = fn (User $who): int => DB::table('notifications')->where('user_id', $who->id)->where('type', 'enterprise_source')->count();

        foreach (range(1, 3) as $_) {
            $this->provider($this->shape('shape_shop'), ['orders' => [Http::response($page)]]);
            $this->readNow($stream);
        }

        self::assertSame(1, $this->orders(), 'the order is there, and only its state is not known');
        self::assertSame([1, 1, 0], [$told($this->owner), $told($connects), $told($this->stranger)]);
        self::assertSame(['on_hold'], array_column($this->say('get', "accounts/{$account->id}/words")->assertOk()->json('data'), 'word'));
        self::assertSame(ConnectAccount::ACTIVE, $this->again($account)->state);
    }

    private function oneEverywhere(): Manifest
    {
        return $this->aNewerVersion(static function (array $told): array {
            $told['sources']['is_one_everywhere'] = true;

            return $told;
        });
    }

    /** The shop as it is found in another account, and nobody gave it to a company yet. */
    private function found(Manifest $shop, LegalEntity $company, string $key = '9001', string $name = 'Invented shop'): ConnectSource
    {
        [, $source] = $this->connected($shop, $company, key: $key);
        $source->update(['name' => $name, 'state' => ConnectSource::FOUND, 'given_at' => null, 'given_by' => null]);

        return $source->refresh();
    }

    /** @param  array<string, mixed>  $more */
    private function give(ConnectSource $source, array $more = [], ?LegalEntity $company = null, ?User $as = null): TestResponse
    {
        return $this->say('put', "sources/{$source->id}/company", ['company_id' => ($company ?? $this->ours)->id, 'zone' => 'Asia/Kuwait', ...$more], as: $as, company: $company);
    }
}
