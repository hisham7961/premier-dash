<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Life;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Life\BeforeItGoesOn;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Connect\Runs\Stops;
use App\Models\ConnectAccount;
use App\Models\ConnectManifest;
use App\Models\ConnectProposal;
use App\Models\ConnectSecret;
use App\Models\ConnectStop;
use App\Models\FabricDrift;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Lang;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\LivesWithAnAccount;
use Tests\Support\WritesConnectors;
use Tests\TestCase;

/** What is handed to whoever helps, what a source says that nobody described, and what to look at before a stop is lifted. */
final class WhoeverHelpsTest extends TestCase
{
    use LivesWithAnAccount;
    use RefreshDatabase;
    use WritesConnectors {
        WritesConnectors::at as private;
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheLife();
        $this->provider($this->shape('shape_shop'));
    }

    #[Test]
    public function a_diagnosis_holds_no_secret_no_mark_of_one_no_address_and_no_name(): void
    {
        [$account, $source, $stream] = $this->shopThatIsRead();
        $account->forceFill(['name' => 'Shop of Invented Person', 'settings' => ['shop' => 'very-own-shop']])->save();
        $this->provider($this->shape('shape_shop'));
        $this->readNow($stream);
        FabricDrift::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $source->id, 'dataset' => 'orders', 'kind' => FabricDrift::STATE, 'field' => 'state', 'word' => 'someone@person.example', 'from_day' => '2026-12-23']);
        FabricDrift::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $source->id, 'dataset' => 'orders', 'kind' => FabricDrift::STATE, 'field' => 'state', 'word' => 'on_hold', 'from_day' => '2026-12-23']);
        $told = $this->say('get', "accounts/{$account->id}/diagnosis")->assertOk()->json('data');
        $text = (string) json_encode($told, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $secret = ConnectSecret::query()->withoutLegalEntityScope()->sole();
        $forbidden = [
            $secret->sealed, $secret->getRawOriginal('sealed'), hash('sha256', (string) $secret->sealed), substr((string) $secret->sealed, -4), 'very-own-shop', 'Invented Person', 'shape-shop.example', 'someone@person.example', '9001', $source->name,
            $this->shape('shape_shop')->digest(), 'http', $this->ours->name, $this->owner->email, $this->owner->name,
        ];

        // The number a record has here is told, and may happen to end like a secret does.
        $beside = preg_replace('/"number":(?:'.$account->id.'|'.$source->id.')(?=[,}])/', '', $text);

        foreach (array_filter($forbidden) as $one) {
            self::assertStringNotContainsStringIgnoringCase((string) $one, $beside, (string) $one);
        }

        self::assertDoesNotMatchRegularExpression('/[0-9a-f]{32,}/', $text, 'no digest of any kind');
        self::assertSame(['shop'], $told['account']['settings_filled']);
        self::assertSame(['on_hold', 'left_out'], array_column($told['sources'][0]['not_described'], 'word'));
        self::assertNotSame([], $told['sources'][0]['streams'][0]['readings']);

        // What is taken is what was shown, and that it was taken stands on the trail.
        $file = $this->say('post', "accounts/{$account->id}/diagnosis/file", ['format' => 'json'])->assertOk();
        self::assertStringContainsString('attachment', (string) $file->headers->get('Content-Disposition'));
        self::assertSame($told['sources'], $file->json('sources'));
        self::assertSame(1, DB::table('audit_logs')->where('action', 'enterprise.account.diagnosed')->count());
        $this->say('get', "accounts/{$account->id}/diagnosis", as: $this->stranger, company: $this->theirs)->assertNotFound();
    }

    /** Its page is opened all the same: what it brought, and what it said last. */
    #[Test]
    public function what_a_source_said_that_nobody_described_stands_also_where_the_version_of_its_connector_is_gone(): void
    {
        $account = $this->accountOf($this->ours, 'a_shop_no_longer_kept');
        $source = $this->giveSource($account, $this->ours, key: 'gone-1');
        self::assertSame([], $this->say('get', "accounts/{$account->id}/words", as: $this->insider)->assertOk()->json('data'));

        FabricDrift::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $source->id, 'dataset' => 'orders', 'kind' => FabricDrift::STATE, 'field' => 'state', 'word' => 'zwischenlager', 'from_day' => '2026-12-23']);
        [$word] = $this->say('get', "accounts/{$account->id}/words", as: $this->insider)->assertOk()->json('data');
        self::assertSame(['zwischenlager', null, false], [$word['word'], $word['may_be'], $word['can_be_taken']]);
    }

    #[Test]
    public function a_new_word_of_a_connector_written_here_becomes_a_proposal_and_changes_nothing_by_itself(): void
    {
        $this->openTheBuilder();
        $version = $this->inForce();
        [$account] = [$this->accountOf($this->ours, $version->key, ['origin' => ConnectAccount::WRITTEN, 'manifest_version' => 1])];
        $source = $this->giveSource($account, $this->ours, key: 'desk-1');
        $drift = FabricDrift::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $source->id, 'dataset' => 'orders', 'kind' => FabricDrift::STATE, 'field' => 'state', 'word' => 'SENT!', 'from_day' => '2026-12-23']);
        $theirs = FabricDrift::query()->create(['legal_entity_id' => $this->ours->id, 'connect_source_id' => $source->id, 'dataset' => 'orders', 'kind' => FabricDrift::STATE, 'field' => 'state', 'word' => 'zwischenlager', 'from_day' => '2026-12-23']);

        $words = collect($this->say('get', "accounts/{$account->id}/words", as: $this->insider)->assertOk()->json('data'))->keyBy('id');
        self::assertSame(['shipped', true], [$words[$drift->id]['may_be'], $words[$drift->id]['can_be_taken']]);
        self::assertNull($words[$theirs->id]['may_be'], 'nothing is guessed for a word like none that is known');
        // It says itself what came, and every meaning by its name: nobody chooses among words of a machine.
        self::assertStringContainsString('SENT!', $words[$drift->id]['says']['en']);
        self::assertStringContainsString('SENT!', $words[$drift->id]['says']['ar']);
        self::assertSame($words[$drift->id]['choices'], array_column($words[$drift->id]['meanings'], 'value'));
        self::assertSame(['en' => 'Shipped', 'ar' => 'تم الشحن'], array_column($words[$drift->id]['meanings'], 'title', 'value')['shipped']);
        self::assertSame(['en' => 'Orders of a store', 'ar' => 'طلبات المتجر'], $words[$drift->id]['dataset_title']);

        $this->say('post', "accounts/{$account->id}/words/{$drift->id}", ['means' => 'sold_out_forever'], as: $this->insider)->assertStatus(422)->assertJsonPath('problems', ['no_such_meaning']);
        $this->say('post', "accounts/{$account->id}/words/{$drift->id}", ['means' => 'shipped'], as: $this->onlyConnects())->assertForbidden();
        $this->say('post', "accounts/{$account->id}/words/{$drift->id}", ['means' => 'shipped'], as: $this->insider)->assertCreated();
        $proposal = ConnectProposal::query()->withoutLegalEntityScope()->where('state', ConnectProposal::OPEN)->sole();
        self::assertSame(['open' => 'placed', 'sent' => 'shipped', 'SENT!' => 'shipped'], $proposal->told['datasets']['orders']['map']['state']['one_of']);
        self::assertSame(1, ConnectManifest::query()->withoutLegalEntityScope()->count(), 'no version comes of it before somebody hands it in and somebody else approves');
        self::assertSame(1, $this->again($account)->manifest_version);
    }

    #[Test]
    public function before_a_stop_is_lifted_it_is_told_what_ended_and_what_waits(): void
    {
        [$account, , $stream] = $this->shopThatIsRead();
        $this->app->make(LegalEntityContext::class)->runOnly((int) $this->ours->id, fn () => app(RunDesk::class)->ask($stream->fresh(), 'incremental'));
        $stop = $this->app->make(LegalEntityContext::class)->runOnly((int) $this->ours->id, fn (): ConnectStop => app(Stops::class)->stop($this->ours, null, 'Something was wrong', null, $this->owner));
        ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->update(['ends_at' => now()->subHour()]);
        $told = collect($this->say('get', "reading-stops/{$stop->id}/look")->assertOk()->json('data'))->keyBy('key');
        self::assertSame([1, true], [$told['rights_over']['count'], $told['rights_over']['look']]);
        self::assertSame([1, false], [$told['readings_that_wait']['count'], $told['readings_that_wait']['look']]);
        self::assertSame([0, false], [$told['laid_aside']['count'], $told['laid_aside']['look']]);
        self::assertNotSame($told['rights_over']['label'], $told['rights_over']['label_ar']);
        $this->say('get', "reading-stops/{$stop->id}/look", as: $this->stranger, company: $this->theirs)->assertNotFound();
        self::assertSame(ConnectAccount::ACTIVE, $this->again($account)->state, 'looking lifts nothing');
    }

    #[Test]
    public function an_account_that_waits_for_a_right_is_counted_once_before_a_stop_is_lifted(): void
    {
        [$account] = $this->shopThatIsRead();
        ConnectSecret::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->update(['ends_at' => now()->subHour()]);
        $this->artisan('premier:connect-rights')->assertSuccessful();
        self::assertSame(ConnectAccount::NEEDS_AUTHORITY, $this->again($account)->state);
        $stop = app(LegalEntityContext::class)->runOnly((int) $this->ours->id, fn (): ConnectStop => app(Stops::class)->stop($this->ours, null, 'Something was wrong', null, $this->owner));
        $told = fn (): int => collect($this->say('get', "reading-stops/{$stop->id}/look")->assertOk()->json('data'))->firstWhere('key', 'rights_over')['count'];
        self::assertSame(1, $told());
        $this->connected($this->shape('shape_ads'), $this->ours)[0]->forceFill(['state' => ConnectAccount::NEEDS_AUTHORITY, 'state_why' => 'right_beyond'])->save();
        self::assertSame(2, $told());
    }

    /** One thing is read through one account, and two that only look alike are a person's to tell apart. */
    #[Test]
    public function a_shop_that_is_read_already_is_not_read_a_second_time(): void
    {
        [, $first] = $this->shopThatIsRead();
        $second = $this->accountOf($this->ours, 'shape_shop', ['name' => 'The same shop again', 'settings' => ['shop' => 'my-shop']]);
        $found = $this->giveSource($second, $this->ours, key: '9002', as: ['name' => $first->name, 'state' => 'found', 'given_at' => null, 'given_by' => null, 'legal_entity_id' => $this->ours->id]);
        $give = ['company_id' => $this->ours->id, 'zone' => 'Asia/Kuwait'];
        $told = $this->say('put', "sources/{$found->id}/company", $give)->assertStatus(422)->assertJsonPath('problems', ['looks_like_one'])->json();
        self::assertSame([(int) $first->id], array_column($told['sources'], 'id'));
        $this->say('put', "sources/{$found->id}/company", $give + ['is_another' => true])->assertOk();
    }

    /** Whatever is refused is said in both languages, and in one that is not the other. */
    #[Test]
    public function the_words_of_every_refusal_are_there_in_both_languages(): void
    {
        $codes = [];

        foreach (glob(app_path('Domain/Connect/Life/*.php')) as $file) {
            // Those of messages stand in a catalogue of their own.
            if (! in_array(basename($file), ['HookDesk.php'], true)) {
                preg_match_all("/(?:because|why:)\(?(?:[^';()]*(?:\([^()]*\))?[^';()]*\? )?'([a-z_]+)/", (string) file_get_contents($file), $found);
                $codes = [...$codes, ...$found[1]];
            }
        }

        $codes = array_unique([...$codes, 'account_is_over', 'connector_is_kept_up', 'look_for_sources_first', 'needs_a_source', 'not_before_a_right', 'nothing_fits', 'paused_now', 'read_already', 'renew_instead', 'right_beyond', 'right_holds', 'secret_missing', 'test_first']);
        self::assertGreaterThan(40, count($codes));

        foreach ($codes as $code) {
            foreach (['en', 'ar'] as $language) {
                self::assertTrue(Lang::has("enterprise_wire.problems.{$code}", $language, false), "{$language}: {$code}");
            }

            self::assertMatchesRegularExpression('/\p{Arabic}/u', (string) __("enterprise_wire.problems.{$code}", locale: 'ar'));
        }
    }

    /** What stands before a stop is lifted has a word for each thing in both languages. */
    #[Test]
    public function each_thing_to_look_at_has_its_words(): void
    {
        $told = $this->app->make(LegalEntityContext::class)->runOnly((int) $this->ours->id, static fn (): array => app(BeforeItGoesOn::class)->of(new ConnectStop(['provider' => 'shape_shop'])));

        foreach (array_column($told, 'key') as $key) {
            self::assertTrue(Lang::has("enterprise_wire.life.before.{$key}", 'en', false) && Lang::has("enterprise_wire.life.before.{$key}", 'ar', false), $key);
        }
    }
}
