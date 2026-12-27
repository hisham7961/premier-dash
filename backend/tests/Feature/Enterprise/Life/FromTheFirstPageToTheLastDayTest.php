<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Life;

use App\Models\ConnectAccount;
use App\Models\ConnectEvidence;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\FabricRecord;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LivesWithAnAccount;
use Tests\TestCase;

/** An account is tried, switched on, held and let go on, each by a person, and never by an answer of a provider alone. */
final class FromTheFirstPageToTheLastDayTest extends TestCase
{
    use LivesWithAnAccount;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLife();
        $this->provider($this->shape('shape_shop'));
    }

    #[Test]
    public function an_account_is_described_given_its_right_tried_and_switched_on(): void
    {
        $told = $this->say('post', 'accounts', ['provider' => 'shape_shop', 'name' => 'Invented shop', 'settings' => ['shop' => 'my-shop']])->assertCreated()->json('data');
        $at = "accounts/{$told['id']}";
        $this->say('post', "{$at}/test")->assertStatus(422)->assertJsonPath('problems', ['not_before_a_right']);
        $told = $this->say('put', "{$at}/secrets", ['secrets' => ['token' => self::NEW_KEY], 'lock_version' => $told['lock_version']])->assertOk()->json('data');
        $this->say('post', "{$at}/test")->assertStatus(422)->assertJsonPath('problems', ['needs_a_source']);
        $told = $this->say('post', "{$at}/sources")->assertOk()->json('data');
        $this->say('put', "sources/{$told['sources'][0]['id']}/company", ['company_id' => $this->ours->id, 'zone' => 'Asia/Kuwait'])->assertOk();
        $this->say('post', "{$at}/activate", ['lock_version' => $this->lock($told['id'])])->assertStatus(422)->assertJsonPath('problems', ['test_first']);

        $tried = $this->say('post', "{$at}/test")->assertOk()->assertJsonPath('data.state', ConnectAccount::TESTED)->json();
        self::assertSame('orders', $tried['page']['dataset']);
        self::assertGreaterThan(0, $tried['page']['taken']);
        self::assertNotSame([], $tried['page']['rows']);
        self::assertSame(0, FabricRecord::query()->withoutLegalEntityScope()->count(), 'a page that was tried is kept nowhere');
        self::assertContains('activate', $tried['data']['may']);

        $this->say('post', "{$at}/activate", ['lock_version' => $tried['data']['lock_version'] - 1])->assertStatus(409);
        $on = $this->say('post', "{$at}/activate", ['lock_version' => $tried['data']['lock_version']])->assertOk()->assertJsonPath('data.state', ConnectAccount::ACTIVE)->json('data');
        $this->say('post', "{$at}/activate", ['lock_version' => $on['lock_version']])->assertStatus(422)->assertJsonPath('problems', ['active_already']);

        // Whoever looked says that it is right. Where the account is a trial of the provider it proves no real one.
        $this->say('post', "{$at}/proof", ['change' => $tried['change'], 'is_trial' => true])->assertOk();
        $this->say('post', "{$at}/proof", ['change' => $tried['change'], 'is_trial' => true])->assertOk();
        $proof = ConnectEvidence::query()->withoutLegalEntityScope()->sole();
        self::assertSame([ConnectEvidence::SANDBOX, 'orders', (int) $this->owner->id], [$proof->kind, $proof->dataset, (int) $proof->confirmed_by]);
        $life = $this->say('get', "{$at}/life")->assertOk()->json('data');
        self::assertTrue($life['proofs'][0]['is_of_this_version']);
        self::assertStringNotContainsString(self::NEW_KEY, (string) json_encode([$tried, $on, $life]));
    }

    #[Test]
    public function what_was_read_too_long_ago_or_came_empty_proves_nothing(): void
    {
        [$account] = $this->shopThatIsRead();
        $this->provider($this->shape('shape_shop'), ['orders' => [Http::response(['orders' => []])]]);
        $empty = $this->say('post', "accounts/{$account->id}/test")->assertOk()->assertJsonPath('page.taken', 0)->json('change');
        $this->say('post', "accounts/{$account->id}/proof", ['change' => $empty, 'is_trial' => false])->assertStatus(422)->assertJsonPath('problems', ['nothing_to_confirm']);

        $this->provider($this->shape('shape_shop'));
        $change = $this->say('post', "accounts/{$account->id}/test")->assertOk()->json('change');
        $this->travel(25)->hours();
        $this->say('post', "accounts/{$account->id}/proof", ['change' => $change, 'is_trial' => false])->assertStatus(422)->assertJsonPath('problems', ['page_is_old']);
        self::assertSame(0, ConnectEvidence::query()->withoutLegalEntityScope()->count());
    }

    #[Test]
    public function a_paused_account_asks_nothing_and_goes_on_only_while_its_right_holds(): void
    {
        [$account, , $stream] = $this->shopThatIsRead();
        $at = "accounts/{$account->id}";
        $this->say('post', "{$at}/pause", ['lock_version' => $account->lock_version])->assertStatus(422)->assertJsonPath('problems', ['reason_missing']);
        $this->say('post', "{$at}/pause", ['lock_version' => $account->lock_version, 'why' => 'The token is ghp_0123456789abcdefghijklmnopqrstuvwxyzAB'])->assertStatus(422)->assertJsonPath('problems', ['key_in_reason']);
        $held = $this->say('post', "{$at}/pause", ['lock_version' => $account->lock_version, 'why' => 'The shop is moving'])->assertOk()->assertJsonPath('data.state', ConnectAccount::PAUSED)->json('data');
        $this->say('post', "{$at}/test")->assertStatus(422)->assertJsonPath('problems', ['paused_now']);
        self::assertSame([], $this->sent);

        $on = $this->say('post', "{$at}/resume", ['lock_version' => $held['lock_version']])->assertOk()->assertJsonPath('data.state', ConnectAccount::ACTIVE)->json('data');
        self::assertTrue(ConnectStream::query()->withoutLegalEntityScope()->findOrFail($stream->id)->next_at->lessThanOrEqualTo(now()), 'what was missed is asked for at once');

        $held = $this->say('post', "{$at}/pause", ['lock_version' => $on['lock_version'], 'why' => 'The shop is moving'])->assertOk()->json('data');
        ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->update(['ends_at' => now()->subMinute()]);
        $this->say('post', "{$at}/resume", ['lock_version' => $held['lock_version']])->assertOk()->assertJsonPath('data.state', ConnectAccount::NEEDS_AUTHORITY);
        self::assertSame(['activated', 'paused', 'resumed', 'paused', 'resumed'], $this->linesOf($account));
    }

    #[Test]
    public function an_account_that_is_ended_forgets_its_right_and_keeps_what_it_brought(): void
    {
        [$account, $source] = $this->shopThatIsRead($this->ours, $this->ownBooks);
        $at = "accounts/{$account->id}";
        $this->say('post', "{$at}/disconnect", ['lock_version' => $account->lock_version, 'why' => 'The shop was closed'], isFresh: false)->assertForbidden()->assertJsonPath('error', 'reauth_required');
        $over = $this->say('post', "{$at}/disconnect", ['lock_version' => $account->lock_version, 'why' => 'The shop was closed'])->assertOk()->assertJsonPath('data.state', ConnectAccount::DISCONNECTED)->json();
        self::assertStringContainsString('Invented shop', $over['at_the_provider']['en']);
        self::assertStringContainsString('متجر مُختلق', $over['at_the_provider']['ar']);

        $secret = ConnectSecret::query()->withoutLegalEntityScope()->sole();
        self::assertNull($secret->getRawOriginal('sealed'));
        self::assertNotNull($secret->ended_at);
        $gone = ConnectSource::query()->withoutLegalEntityScope()->findOrFail($source->id);
        self::assertSame([ConnectSource::ENDED, 'disconnected'], [$gone->state, $gone->ended_why]);

        foreach (['test' => [], 'pause' => ['why' => 'Once more'], 'resume' => [], 'activate' => [], 'disconnect' => ['why' => 'Once more']] as $move => $with) {
            $this->say('post', "{$at}/{$move}", $with + ['lock_version' => $over['data']['lock_version']])->assertStatus(422);
        }

        self::assertSame([], $this->say('get', $at)->json('data.may'));
    }

    #[Test]
    public function a_connector_that_is_not_kept_up_leads_its_accounts_to_another(): void
    {
        [$account] = $this->shopThatIsRead();
        [$other] = $this->connected($this->shape('shape_ads'), $this->ours);
        $this->say('post', "accounts/{$account->id}/retire", ['lock_version' => $account->lock_version])->assertStatus(422)->assertJsonPath('problems', ['connector_is_kept_up']);
        $this->aNewerVersion(static fn (array $told): array => ['retired' => ['en' => 'The shop closed its interface.', 'ar' => 'أغلق المتجر واجهته.', 'to' => 'shape_ads']] + $told);
        $account->forceFill(['manifest_version' => 2])->save();
        $account->refresh();

        $this->say('get', "accounts/{$account->id}/life")->assertOk()->assertJsonPath('data.connector_retired.goes_on_with', 'shape_ads');
        $this->say('post', "accounts/{$account->id}/retire", ['lock_version' => $account->lock_version, 'goes_on_with' => $account->id])->assertStatus(422)->assertJsonPath('problems', ['goes_on_with_none']);
        $this->say('post', "accounts/{$account->id}/retire", ['lock_version' => $account->lock_version, 'goes_on_with' => $other->id])->assertOk()->assertJsonPath('data.state', ConnectAccount::RETIRED);
        self::assertSame('retired', last($this->linesOf($account)));
    }

    #[Test]
    public function an_account_of_another_owner_is_not_there_and_whoever_may_only_look_moves_nothing(): void
    {
        [$account] = $this->shopThatIsRead();
        $this->say('post', "accounts/{$account->id}/pause", ['lock_version' => $account->lock_version, 'why' => 'Not mine'], as: $this->stranger, company: $this->theirs)->assertNotFound();
        $this->say('post', "accounts/{$account->id}/pause", ['lock_version' => $account->lock_version, 'why' => 'Not mine'], as: $this->stranger)->assertNotFound();
        self::assertSame(ConnectAccount::ACTIVE, $this->again($account)->state);
    }

    private function lock(int $account): int
    {
        return (int) ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($account)->lock_version;
    }
}
