<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Connect\Registry\Connector;
use App\Domain\Connect\Registry\Connectors;
use App\Domain\Fabric\Datasets\Datasets;
use App\Models\ConnectAccount;
use App\Models\ConnectEvidence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** Mock, trial account and real account are never the same word, and nobody can type one of them. */
final class HowFarAConnectorIsProvenTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;
    use SignsInAfresh;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheEnterprise();
        $this->openTheWire();
    }

    #[Test]
    public function the_state_follows_the_evidence_and_begins_anew_with_another_manifest(): void
    {
        $shop = $this->shape('shape_shop');
        [$account] = $this->connected($shop, $this->ours);
        self::assertSame(Connector::IMPLEMENTED, $this->stateNow());

        // Seen with the manifest of yesterday it is no evidence for the one of today.
        $seen = fn (string $kind, string $digest): ConnectEvidence => ConnectEvidence::query()->create(['legal_entity_id' => $this->ours->id, 'connect_account_id' => $account->id, 'provider' => $shop->key, 'manifest_version' => 1, 'manifest_digest' => $digest, 'kind' => $kind, 'dataset' => 'orders', 'rows' => 12, 'seen_at' => now(), 'confirmed_by' => $this->owner->id]);
        $seen(ConnectEvidence::LIVE, str_repeat('0', 64));
        self::assertSame(Connector::IMPLEMENTED, $this->stateNow());
        $seen(ConnectEvidence::SANDBOX, $shop->digest());
        self::assertSame(Connector::SANDBOX_VERIFIED, $this->stateNow());
        $seen(ConnectEvidence::LIVE, $shop->digest());
        self::assertSame(Connector::LIVE_VERIFIED, $this->stateNow());

        // Another company did not see it.
        self::assertSame(Connector::IMPLEMENTED, $this->inCompany($this->theirs, $this->owner, fn (): string => app(Connectors::class)->all()['shape_shop']->state));

        // A right that ended says nothing of the connector. Another answer than it knows, everywhere, does.
        foreach ([Refused::AUTHORITY_ENDED => Connector::LIVE_VERIFIED, Refused::THEIR_FAULT => Connector::LIVE_VERIFIED, Refused::NOT_AN_ANSWER => Connector::DEGRADED] as $why => $state) {
            ConnectAccount::query()->withoutLegalEntityScope()->whereKey($account->id)->update(['failing_since' => now(), 'failing_why' => $why]);
            self::assertSame($state, $this->stateNow(), $why);
        }

        $this->connected($shop, $this->ours);
        self::assertSame(Connector::LIVE_VERIFIED, $this->stateNow(), 'one account of two still reads');
    }

    #[Test]
    public function the_catalogue_names_what_is_not_built_and_why(): void
    {
        $answer = $this->callAs($this->owner, 'GET', "/api/v1/enterprise/companies/{$this->ours->id}/connectors")->assertOk();
        $all = array_column($answer->json('data'), null, 'key');
        self::assertCount(8, $answer->json('meta.states'));
        self::assertGreaterThan(45, count($all));

        foreach ($all as $key => $one) {
            self::assertNotSame($one['state_label'], $one['state_label_ar'], $key);
            self::assertContains($one['area'], ManifestCheck::AREAS, $key);

            if (in_array($one['state'], [Connector::CATALOGUED, Connector::BLOCKED], true)) {
                self::assertFalse($one['can_be_connected'], $key);
                self::assertNotEmpty($one['why'], $key);
                self::assertMatchesRegularExpression('/\p{Arabic}/u', $one['why_ar'], $key);
                self::assertSame([], $one['datasets'], 'nothing is promised of what is not built');
                self::assertNotEmpty($one['by_file'], $key);
                self::assertSame([], array_filter($one['by_file'], static fn (string $set): bool => ! isset(Datasets::all()[$set])), $key);
            }
        }

        $shop = $this->callAs($this->owner, 'GET', "/api/v1/enterprise/companies/{$this->ours->id}/connectors/shape_shop")->assertOk()->json('data');
        self::assertSame(['shop'], array_column($shop['connect']['settings'], 'key'));
        self::assertSame(['orders', 'returns'], array_column($shop['datasets'], 'key'));
        self::assertSame(['Cost of goods'], $shop['connect']['gaps']);
        self::assertTrue($shop['connect']['reach_can_be_told']);
        $this->callAs($this->owner, 'GET', "/api/v1/enterprise/companies/{$this->ours->id}/connectors/nobody")->assertNotFound();
    }

    /** What comes with the platform is whole, each version under its own name, and no invented one is among it. */
    #[Test]
    public function what_comes_with_the_platform_is_whole(): void
    {
        $shipped = new ShippedManifests(resource_path('connect'));

        foreach ($shipped->all() as $told) {
            self::assertSame([], ManifestCheck::problems($told), (string) ($told['key'] ?? '?'));
            self::assertStringStartsNotWith('shape_', $told['key']);
        }

        self::assertSame(count($shipped->all()), count((new Manifests([$shipped]))->all()));
        self::assertNull($shipped->find('../../config/app', null, 1));

        foreach (ShippedManifests::NO_CONNECTOR as $file) {
            self::assertNull($shipped->find($file, null, 1));
        }

        self::assertNull($shipped->find('nobody', 1, 1));
    }

    private function stateNow(): string
    {
        return $this->inCompany($this->ours, $this->owner, static fn (): string => app(Connectors::class)->all()['shape_shop']->state);
    }
}
