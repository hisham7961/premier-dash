<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Life;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Runs\RunDesk;
use App\Models\ConnectAccount;
use App\Models\ConnectRun;
use App\Models\ConnectStream;
use App\Models\FabricOrder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LivesWithAnAccount;
use Tests\TestCase;

/** A newer version of a connector: shown with what it would change, tried, gone over to by a person, and gone back from. */
final class FromOneVersionToTheNextTest extends TestCase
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
    public function a_version_that_would_change_what_was_read_says_so_first_and_can_be_gone_back_from(): void
    {
        [$account, , $stream] = $this->shopThatIsRead();
        $this->readNow($stream);
        $before = $this->statesOfOrders();
        $next = $this->aNewerVersion(static function (array $told): array {
            $told['datasets']['orders']['map']['state']['one_of'] = ['open' => 'processing', 'packed' => 'processing', 'sent' => 'shipped', 'done' => 'shipped', 'cancelled' => 'cancelled'];

            return $told;
        });
        $at = "accounts/{$account->id}";
        // Nobody goes over by itself: neither the account nor a reading of it.
        self::assertSame(1, $this->again($account)->manifest_version);
        $life = $this->say('get', "{$at}/life")->assertOk()->json('data');
        self::assertSame(['runs_on' => 1, 'before' => null, 'newer' => 2], $life['version']);
        self::assertContains('move_version', $life['may']);

        $shown = $this->say('get', "{$at}/versions/2")->assertOk()->json('data');
        self::assertSame(['passed', true, []], [$shown['contract']['state'], $shown['may_move'], $shown['missing']]);
        self::assertGreaterThan(0, $shown['contract']['datasets']['orders']['rows'], 'its invented answers were played once more');
        self::assertNotSame([], $shown['differs']);
        self::assertNotSame([], array_filter($shown['would_change'], static fn (array $one): bool => array_sum(array_filter($one, is_int(...))) > 0));
        self::assertSame($before, $this->statesOfOrders(), 'looking changes nothing');

        $lock = $this->again($account)->lock_version;
        $this->say('put', "{$at}/version", ['version' => 2, 'digest' => str_repeat('0', 64), 'lock_version' => $lock])->assertStatus(422)->assertJsonPath('problems', ['look_again']);
        $this->provider($next, ['orders' => [Http::response(['orders' => 'none of that'])]]);
        $this->say('put', "{$at}/version", ['version' => 2, 'digest' => $shown['digest'], 'lock_version' => $lock])->assertStatus(422);
        self::assertSame(1, $this->again($account)->manifest_version, 'a version that does not read the account is not gone over to');

        $this->provider($next, folder: base_path('tests/Fixtures/connect/_shape/shape_shop'));
        $moved = $this->say('put', "{$at}/version", ['version' => 2, 'digest' => $shown['digest'], 'lock_version' => $lock])->assertOk()->json('data');
        self::assertSame([2, ConnectAccount::ACTIVE], [$moved['provider']['version'], $moved['state']]);
        self::assertSame($before, $this->statesOfOrders(), 'what was read before stays until somebody asks for it to be read again');

        // New rows come by the new version, and then somebody goes back.
        $this->readNow($stream);
        $rows = $this->orders();
        $back = $this->say('delete', "{$at}/version", ['lock_version' => $this->again($account)->lock_version])->assertOk()->json('data');
        self::assertSame([1, ConnectAccount::ACTIVE], [$back['provider']['version'], $back['state']]);
        $this->provider($this->shape('shape_shop'));
        $this->readNow($stream);
        self::assertSame([$rows, $rows], [$this->orders(), FabricOrder::query()->withoutLegalEntityScope()->distinct()->count('key')], 'nothing is there twice');
        $this->say('delete', "{$at}/version", ['lock_version' => $this->again($account)->lock_version])->assertStatus(422)->assertJsonPath('problems', ['no_version_before']);
        self::assertSame(['activated', 'version_moved', 'version_back'], $this->linesOf($account));
    }

    #[Test]
    public function a_reading_under_way_ends_and_one_that_asks_otherwise_begins_its_list_anew(): void
    {
        [$account, , $stream] = $this->shopThatIsRead();
        $stream->update(['cursor' => ['page_info' => 'invented']]);
        $this->aNewerVersion(static function (array $told): array {
            $told['datasets']['orders']['ask']['size'] = 3;

            return $told;
        });
        app(LegalEntityContext::class)->runOnly((int) $this->ours->id, static fn () => app(RunDesk::class)->ask(ConnectStream::query()->findOrFail($stream->id), 'incremental'));
        $shown = $this->say('get', "accounts/{$account->id}/versions/2")->assertOk()->json('data');
        self::assertSame(['orders'], $shown['asked_otherwise']);
        $this->say('put', "accounts/{$account->id}/version", ['version' => 2, 'digest' => $shown['digest'], 'lock_version' => $this->again($account)->lock_version])->assertOk();
        $run = ConnectRun::query()->withoutLegalEntityScope()->sole();
        self::assertSame('version_changed', $run->why);
        self::assertNotContains($run->state, ConnectRun::LIVE);
        self::assertNull(ConnectStream::query()->withoutLegalEntityScope()->findOrFail($stream->id)->cursor);
    }

    #[Test]
    public function a_version_without_a_proof_of_just_this_text_is_not_gone_over_to(): void
    {
        [$account] = $this->shopThatIsRead();
        $this->aNewerVersion(static fn (array $told): array => ['names' => ['en' => 'Invented shop, once more', 'ar' => 'متجر مُختلق من جديد']] + $told);
        file_put_contents(config('premier.connect.proof').'/shape_shop.json', json_encode(['version' => 2, 'manifest' => str_repeat('a', 64), 'answers' => 7]));
        $shown = $this->say('get', "accounts/{$account->id}/versions/2")->assertOk()->json('data');
        self::assertSame(['not_tried', false], [$shown['contract']['state'], $shown['may_move']]);
        $this->say('put', "accounts/{$account->id}/version", ['version' => 2, 'digest' => $shown['digest'], 'lock_version' => $account->lock_version])->assertStatus(422)->assertJsonPath('problems', ['version_not_proven']);
        $this->say('get', "accounts/{$account->id}/versions/9")->assertStatus(422);
        $this->say('get', "accounts/{$account->id}/versions/1")->assertStatus(422)->assertJsonPath('problems', ['version_is_this_one']);
    }

    /** One that reads with a right or a setting the account never got says which, before anybody goes over. */
    #[Test]
    public function what_a_version_needs_besides_is_named(): void
    {
        [$account] = $this->shopThatIsRead();
        $this->aNewerVersion(static function (array $told): array {
            $told['auth']['secrets'][] = ['key' => 'second', 'names' => ['en' => 'Second word', 'ar' => 'كلمة ثانية'], 'says' => ['en' => 'Shown beside the first.', 'ar' => 'تظهر بجانب الأولى.']];

            return $told;
        });
        $shown = $this->say('get', "accounts/{$account->id}/versions/2")->assertOk()->json('data');
        self::assertSame([['secret_missing:second'], false], [$shown['missing'], $shown['may_move']]);
        $this->say('put', "accounts/{$account->id}/version", ['version' => 2, 'digest' => $shown['digest'], 'lock_version' => $account->lock_version])->assertStatus(422)->assertJsonPath('problems', ['secret_missing:second']);
    }

    /** What came by one version is no proof of the other, and what came with another key is none either. */
    #[Test]
    public function one_step_back_goes_on_only_where_that_version_had_read_with_this_right(): void
    {
        [$account] = $this->shopThatIsRead();
        $account->forceFill(['state' => ConnectAccount::AUTHORISED, 'proven_at' => null])->save();
        $next = $this->aNewerVersion(static function (array $told): array {
            $told['datasets']['orders']['map']['state']['one_of']['done'] = 'shipped';

            return $told;
        });
        $at = "accounts/{$account->id}";
        $lock = fn (): array => ['lock_version' => $this->again($account)->lock_version];
        $over = fn () => $this->say('put', "{$at}/version", ['version' => 2, 'digest' => $this->say('get', "{$at}/versions/2")->json('data.digest')] + $lock())->assertOk();
        $back = function () use ($at, $lock, $account): array {
            $this->say('delete', "{$at}/version", $lock())->assertOk();
            $now = $this->again($account);

            return [$now->manifest_version, $now->state, $now->state_why, $now->proven_at === null];
        };
        $this->provider($next);
        $over();
        $this->say('post', "{$at}/test")->assertOk();
        $this->say('post', "{$at}/activate", $lock())->assertOk();
        self::assertSame([1, ConnectAccount::AUTHORISED, 'test_first', true], $back());

        // Tried by both, it goes on.
        $this->provider($this->shape('shape_shop'));
        $this->say('post', "{$at}/test")->assertOk();
        $this->say('post', "{$at}/activate", $lock())->assertOk();
        $proven = $this->again($account)->proven_at;
        $this->travel(1)->hours();
        $this->provider($next);
        $over();
        self::assertSame([1, ConnectAccount::ACTIVE, null, false], $back());
        self::assertTrue($proven->equalTo($this->again($account)->proven_at), 'the day on which it was read and not the day somebody went back');

        // With another key since then, it is not known that this version reads.
        $over();
        $this->say('put', "{$at}/right", ['secrets' => ['token' => self::NEW_KEY]] + $lock())->assertOk()->assertJsonPath('data.state', ConnectAccount::ACTIVE);
        self::assertSame([1, ConnectAccount::AUTHORISED, 'test_first', true], $back());
    }

    #[Test]
    public function what_the_version_before_needs_and_the_account_has_no_more_is_named(): void
    {
        [$account] = $this->shopThatIsRead();
        $this->aNewerVersion(static fn (array $told): array => $told + ['about' => 'x']);
        $account->forceFill(['manifest_version' => 2, 'version_before' => 1, 'settings' => []])->save();
        $this->say('delete', "accounts/{$account->id}/version", ['lock_version' => $this->again($account)->lock_version])->assertStatus(422)->assertJsonPath('problems', ['setting_missing:shop']);
        self::assertSame(2, $this->again($account)->manifest_version);
    }

    /** @return array<string, string> */
    private function statesOfOrders(): array
    {
        return FabricOrder::query()->withoutLegalEntityScope()->orderBy('key')->pluck('state', 'key')->all();
    }
}
