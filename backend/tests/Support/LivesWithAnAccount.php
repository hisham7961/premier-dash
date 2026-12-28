<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Connect\Runs\RunDesk;
use App\Domain\Connect\Runs\Runner;
use App\Jobs\Enterprise\ReadASource;
use App\Models\ConnectAccount;
use App\Models\ConnectChange;
use App\Models\ConnectRun;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use App\Models\FabricOrder;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

/**
 * An account of an invented shop and everything that can become of it. The shop answers from its files under
 * tests/Fixtures/connect/_shape. Every name, key and address is made up.
 */
trait LivesWithAnAccount
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use SignsInAfresh;

    private const NEW_KEY = 'shp_invented_second_7d2e';

    private const NOON = '2026-12-23 12:00:00';

    private function openTheLife(): void
    {
        $this->travelTo(self::NOON);
        $this->openTheEnterprise([P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES, P::ENTERPRISE_ADMINISTER, P::ENTERPRISE_APPROVE_CONNECTORS, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_CUSTOMERS]);
        $this->openTheWire();
        Queue::fake([ReadASource::class]);
    }

    /**
     * An account that is read, with the store its provider names and a stream for its orders.
     *
     * @return array{0: ConnectAccount, 1: ConnectSource, 2: ConnectStream}
     */
    private function shopThatIsRead(?LegalEntity $company = null, ?LegalEntity $to = null, ?Manifest $manifest = null): array
    {
        $manifest ??= $this->shape('shape_shop');
        [$account, $source] = $this->connected($manifest, $company ?? $this->ours, to: $to, key: '9001');
        app(LegalEntityContext::class)->runOnly((int) ($company ?? $this->ours)->id, fn () => ConnectChange::query()->create(['legal_entity_id' => $account->legal_entity_id, 'connect_account_id' => $account->id, 'what' => 'activated', 'state_before' => ConnectAccount::TESTED, 'state_after' => ConnectAccount::ACTIVE, 'facts' => (object) [], 'by' => $this->owner->id, 'at' => now()->subDay()]));
        $account->forceFill(['proven_at' => now()->subDay()])->save();
        $source->update(['is_tax_inside' => true]);
        $stream = app(LegalEntityContext::class)->runOnly((int) ($to ?? $company ?? $this->ours)->id, static fn (): ConnectStream => ConnectStream::query()->create([
            'legal_entity_id' => $source->legal_entity_id, 'connect_source_id' => $source->id, 'dataset' => 'orders', 'is_on' => true, 'every_minutes' => 60, 'on_since' => now(), 'mark_at' => now()->subHour(), 'next_at' => now()->addHour(),
        ])->refresh());

        return [$account->refresh(), $source, $stream];
    }

    /** Beside the version of an account stands a newer one, with its own answers and its own proof. */
    private function aNewerVersion(callable $changed): Manifest
    {
        $folder = sys_get_temp_dir().'/life-'.getmypid().'-'.bin2hex(random_bytes(4));
        $of = base_path('tests/Fixtures/connect/_shape');
        array_map(static fn (string $one): bool => mkdir("{$folder}{$one}", recursive: true), ['/m', '/proof', '/answers/shape_shop']);
        copy("{$of}/shape_shop.php", "{$folder}/m/shape_shop.v1.php");
        $told = $changed(require "{$of}/shape_shop.php");
        file_put_contents("{$folder}/m/shape_shop.php", '<?php return '.var_export(['version' => 2] + $told, true).';');
        array_map(static fn (string $one): bool => copy($one, "{$folder}/answers/shape_shop/".basename($one)), glob("{$of}/shape_shop/*"));
        $next = Manifest::of(['version' => 2] + $told);

        foreach (['shape_shop' => $next, 'shape_shop.v1' => $this->shape('shape_shop')] as $name => $one) {
            file_put_contents("{$folder}/proof/{$name}.json", json_encode(['version' => $one->version, 'manifest' => $one->digest(), 'answers' => 7]));
        }

        config(['premier.connect.proof' => "{$folder}/proof", 'premier.connect.answers' => "{$folder}/answers"]);
        $this->app->instance(Manifests::class, new Manifests([new ShippedManifests("{$folder}/m")]));
        // An address that was asked before keeps who answers it, and with it the versions known until then.
        array_map(static fn (Route $one) => $one->flushController(), $this->app->make('router')->getRoutes()->getRoutes());
        $this->beforeApplicationDestroyed(static fn () => array_map(static fn (string $one): bool => is_dir($one) ? rmdir($one) : unlink($one), [...glob("{$folder}/*/*/*"), ...glob("{$folder}/*/*"), ...glob("{$folder}/*"), $folder]));

        return $next;
    }

    /** @param  array<string, mixed>  $body */
    private function say(string $how, string $at, array $body = [], ?User $as = null, bool $isFresh = true, ?LegalEntity $company = null): TestResponse
    {
        return $this->callAs($as ?? $this->owner, strtoupper($how), '/api/v1/enterprise/companies/'.($company ?? $this->ours)->id.'/'.$at, $body, $isFresh);
    }

    private function again(ConnectAccount $account): ConnectAccount
    {
        return ConnectAccount::query()->withoutLegalEntityScope()->findOrFail($account->id);
    }

    /** @return list<string> */
    private function linesOf(ConnectAccount $account): array
    {
        return ConnectChange::query()->withoutLegalEntityScope()->where('connect_account_id', $account->id)->orderBy('id')->pluck('what')->all();
    }

    /** Of our company, and with nothing but the right to connect and to look. */
    private function onlyConnects(): User
    {
        return $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_CONNECT], [$this->books['ours']->id]);
    }

    private function readNow(ConnectStream $stream): ConnectRun
    {
        $run = app(LegalEntityContext::class)->runOnly((int) $stream->legal_entity_id, static fn (): ConnectRun => app(RunDesk::class)->ask(ConnectStream::query()->findOrFail($stream->id), 'incremental'));
        $this->workOffReadings();

        return ConnectRun::query()->withoutLegalEntityScope()->findOrFail($run->id);
    }

    /** As the workers do it, until nothing is in the line. */
    private function workOffReadings(): void
    {
        for ($turn = 0; $turn < 20; $turn++) {
            $live = ConnectRun::query()->withoutLegalEntityScope()->where('state', ConnectRun::QUEUED)->orderBy('id')->get();

            foreach ($live as $run) {
                app(Runner::class)->take((int) $run->legal_entity_id, (int) $run->id);
            }

            if ($live->isEmpty()) {
                return;
            }

            $this->travel(2)->minutes();
        }
    }

    private function orders(): int
    {
        return FabricOrder::query()->withoutLegalEntityScope()->count();
    }
}
