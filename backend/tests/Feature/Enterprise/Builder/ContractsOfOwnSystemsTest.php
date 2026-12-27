<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Builder;

use App\Domain\Connect\Build\OwnContracts;
use App\Domain\Connect\Build\Steps;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Registry\Connector;
use App\Domain\Connect\Registry\Connectors;
use App\Models\ConnectManifest;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\Support\WritesConnectors;
use Tests\TestCase;

/** The systems of the company itself: named, with a contract each, and called no more than catalogued until one answers. */
final class ContractsOfOwnSystemsTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;
    use WritesConnectors;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(CarbonImmutable::parse('2027-01-06 12:00:00'));
        $this->openTheBuilder();
    }

    #[Test]
    public function each_system_stands_in_the_catalogue_with_its_contract_and_what_a_file_can_bring(): void
    {
        $all = app(Connectors::class)->all((int) $this->ours->id);

        foreach (['lynomia' => 'own_platform', 'store_syria' => 'own_shop', 'delivery_syria' => 'own_logistics'] as $key => $contract) {
            $this->assertSame(Connector::CATALOGUED, $all[$key]->state, $key);
            $this->assertNotEmpty($all[$key]->byFile, $key);
            $this->assertStringContainsString($contract, $all[$key]->why['en']);
            $this->assertStringContainsString($contract, $all[$key]->why['ar']);
        }
    }

    #[Test]
    public function the_page_shows_the_very_answers_that_are_read(): void
    {
        $page = (string) file_get_contents(base_path('../docs/v7/OWN_SYSTEMS_CONTRACT.md'));
        preg_match_all('/```json\n(.*?)\n```/s', $page, $shown);
        $names = ['probe', 'plans-1', 'subscriptions-1', 'bills-1', 'usage_days-1', 'service_checks-1', 'incidents-1'];
        $this->assertSame(array_map(static fn (string $name): string => trim((string) file_get_contents(base_path("tests/Fixtures/connect/own_platform/{$name}.json"))), $names), $shown[1]);

        foreach ((require resource_path('connect/own_platform.php'))['datasets'] as $dataset => $one) {
            $this->assertStringContainsString("GET {$one['ask']['path']}?", $page, $dataset);
        }
    }

    #[Test]
    public function every_contract_can_be_begun_with_in_the_builder_and_becomes_a_version(): void
    {
        $contracts = app(OwnContracts::class)->all();
        $this->assertArrayHasKey('own_platform', $contracts);

        foreach (array_keys($contracts) as $nth => $key) {
            $told = $this->actingAs($this->insider)->postJson($this->at('proposals'), ['name' => "from_{$nth}", 'names' => ['en' => 'Invented system', 'ar' => 'نظام مخترع'], 'contract' => $key])->assertCreated()->assertJsonPath('data.problems', 0)->json('data');
            $this->postJson($this->at("proposals/{$told['id']}/version"), ['because' => 'For the test', 'lock_version' => $told['lock_version']])->assertCreated();
            $written = json_decode((string) json_encode($contracts[$key]), true);
            Steps::hold($written);
            $this->assertSame([], ManifestCheck::problems($written), $key);
        }
    }

    #[Test]
    public function one_written_here_is_called_tried_only_when_an_example_was_read_by_these_very_words(): void
    {
        $one = $this->written();
        $state = fn (string $key): string => app(Connectors::class)->all((int) $this->ours->id)[$key]->state;
        $this->assertSame(Connector::IMPLEMENTED, $state($this->approved($this->handedIn($one))->key));

        $tried = $this->written('tried');
        $this->actingAs($this->insider)->postJson($this->at("proposals/{$tried->id}/example"), ['dataset' => 'orders', 'body' => self::answer([]), 'kind' => 'json', 'currency' => 'KWD', 'zone' => 'UTC'])->assertOk();
        $version = $this->approved($this->handedIn($tried));
        $this->assertSame(['orders'], array_keys($version->proven));
        $this->assertSame(Connector::FIXTURE_TESTED, $state($version->key));
        $this->assertSame(ConnectManifest::IN_FORCE, $version->state);
    }
}
