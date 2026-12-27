<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\SaysWhetherItMayCost;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\ManifestCheck;
use App\Domain\Connect\Reading\FirstLook;
use App\Domain\Connect\Way\Xml;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Contracts\Span;
use App\Models\ConnectAccount;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/** What is special about each provider of code, servers, models, apps and watching: units, zones, estimates, states and what is left out. */
final class WhatSystemsSayTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheEnterprise();
        $this->openTheWire(clockGoesOn: true);
    }

    /** @return array<string, array{0: string, 1: list<string>}> the sources an account of each finds, as the invented answers have them */
    public static function lists(): array
    {
        return [
            'github' => ['github', ['till', 'shelf']],
        ];
    }

    /** @param  list<string>  $keys */
    #[Test]
    #[DataProvider('lists')]
    public function what_stands_in_an_account_is_found_and_given_to_nobody_by_itself(string $provider, array $keys): void
    {
        $manifest = $this->shipped($provider);
        [$account] = $this->connected($manifest, $this->ours);
        $this->provider($manifest);

        self::assertSame($keys, array_map(static fn ($one): string => $one->key, app(FirstLook::class)->sources($account)));
    }

    #[Test]
    public function a_list_of_several_questions_that_is_read_by_its_time_asks_all_of_them_for_the_same_time(): void
    {
        $github = $this->shipped('github');
        [, $source] = $this->connected($github, $this->ours, to: $this->ownBooks, key: 'till');
        $this->provider($github);
        $wanted = new Wanted('backfill', days: new Span(CarbonImmutable::parse('2026-12-01', 'UTC'), CarbonImmutable::parse('2026-12-02', 'UTC')));
        $pages = $this->readOut($source, 'work_items', $wanted)['pages'];

        // Cut off after the first question and gone on with later, when nobody knows any more which days were wanted.
        $first = array_find($pages, static fn (Page $page): bool => ($page->cursor['part'] ?? null) === 1)->cursor;
        self::assertSame(['from' => '2026-12-01T00:00:00Z', 'until' => '2026-12-02T23:59:59Z'], $first['span']);
        $this->provider($github);
        self::assertNull($this->readOut($source, 'work_items', new Wanted('backfill', cursor: $first))['refused']);
        $asked = array_values(array_map(static fn (Request $one): string => $one->data()['created'], array_filter($this->sent, static fn (Request $one): bool => str_contains($one->url(), '/actions/runs'))));

        self::assertSame(['2026-12-01T00:00:00Z..2026-12-01T23:59:59Z', '2026-12-02T00:00:00Z..2026-12-02T23:59:59Z'], $asked);
        self::assertTrue(array_last($pages)->isLast);
        self::assertSame(1, count(array_filter($pages, static fn (Page $page): bool => $page->isLast)));
    }

    #[Test]
    public function a_part_of_what_is_read_by_its_time_has_a_question_of_its_own(): void
    {
        $github = require resource_path('connect/github.php');
        unset($github['datasets']['work_items']['parts']['releases']['ask']);
        self::assertSame(['datasets.work_items.parts.releases not_a_key'], $this->whyNot($github));

        // What is whole with its last part may hold no part that is not.
        $github = require resource_path('connect/github.php');
        $github['datasets']['work_items']['by'] = ['kind' => 'none'];
        self::assertContains('datasets.work_items.parts.runs not_a_key', $this->whyNot($github));
    }

    #[Test]
    public function nothing_a_person_wrote_or_is_called_comes_in_from_a_repository(): void
    {
        $read = json_encode($this->rowsOf('github', 'work_items', 'till'));

        self::assertStringNotContainsString('invented-person', $read);
        self::assertStringNotContainsString('A sentence nobody takes in', $read);
    }

    #[Test]
    public function a_day_with_more_runs_than_github_hands_out_is_not_told_as_whole(): void
    {
        $github = $this->shipped('github');
        [, $source] = $this->connected($github, $this->ours, to: $this->ownBooks, key: 'till');
        $page = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/github/work_items.runs-1.json')), true);
        $this->provider($github, ['work_items.runs' => [Http::response(['total_count' => 1_400] + $page)]]);

        self::assertSame('total_does_not_fit', $this->readOut($source, 'work_items')['refused']?->detail);
    }

    #[Test]
    public function aws_is_asked_for_costs_only_with_a_budget_and_for_what_runs_without_one(): void
    {
        $aws = $this->shipped('aws');
        [, $source] = $this->connected($aws, $this->ours, to: $this->ownBooks, key: '111122220000', currency: 'USD');
        $this->provider($aws);

        self::assertSame('costs_without_a_budget', $this->readOut($source, 'cost_lines')['refused']?->detail);
        self::assertSame([], $this->sent);
        self::assertNull($this->readOut($source, 'resources')['refused']);
    }

    #[Test]
    public function each_service_of_aws_is_signed_for_with_its_own_name_and_region_and_with_what_it_is_told_to_do(): void
    {
        $this->withABudget();
        $aws = $this->shipped('aws');
        [, $source] = $this->connected($aws, $this->ours, to: $this->ownBooks, key: '111122220000', currency: 'USD');
        $this->provider($aws);
        $this->readOut($source, 'cost_lines');
        $costs = $this->sent[0]->header('Authorization')[0];
        self::assertStringContainsString('/20261223/us-east-1/ce/aws4_request', $costs);
        self::assertStringContainsString('SignedHeaders=host;x-amz-content-sha256;x-amz-date;x-amz-target,', $costs);
        self::assertSame(['AWSInsightsIndexService.GetCostAndUsage'], $this->sent[0]->header('X-Amz-Target'));
        // The first day is read again as long as its month is worked over, and the end is the day after the last.
        self::assertSame(['Start' => '2026-11-17', 'End' => '2026-12-24'], $this->sent[0]->data()['TimePeriod']);

        $this->provider($aws);
        $this->readOut($source, 'resources');
        self::assertStringContainsString('/20261223/eu-west-1/ec2/aws4_request', $this->sent[0]->header('Authorization')[0]);
        self::assertStringContainsString('/20261223/eu-west-1/rds/aws4_request', array_last($this->sent)->header('Authorization')[0]);
    }

    #[Test]
    public function an_address_that_stands_for_everything_is_asked_for_nothing_but_reading(): void
    {
        $aws = require resource_path('connect/aws.php');
        $aws['datasets']['cost_lines']['ask']['headers']['X-Amz-Target'] = 'AWSInsightsIndexService.DeleteAnomalyMonitor';
        self::assertSame(['datasets.cost_lines.ask.headers.X-Amz-Target path_changes'], $this->whyNot($aws));

        $aws = require resource_path('connect/aws.php');
        $aws['datasets']['resources']['ask']['query']['Action'] = 'TerminateInstances';
        self::assertSame(['datasets.resources.ask.path path_changes'], $this->whyNot($aws));
    }

    #[Test]
    public function an_answer_in_xml_is_read_as_what_it_means_and_brings_nothing_along(): void
    {
        self::assertSame(['a' => '1', 'none' => null, 'set' => [['x' => '1']], 'Names' => ['p', 'q'], 'Things' => ['one']], Xml::read('<r><a>1</a><none/><set><item><x>1</x></item></set><Names><n>p</n><n>q</n></Names><Things><Thing>one</Thing></Things></r>'));
        self::assertFalse(Xml::read('<!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/hostname">]><r><a>&x;</a></r>'));
        self::assertFalse(Xml::read('<r><a>&undefined;</a></r>'));
        self::assertFalse(Xml::read('<r><a>1</a>'));
        self::assertFalse(Xml::read('<r><a>1</a></r><b/>'));
        self::assertFalse(Xml::read(str_repeat('<a>', 60).str_repeat('</a>', 60)));
    }

    private function withABudget(): void
    {
        $this->app->instance(SaysWhetherItMayCost::class, new class implements SaysWhetherItMayCost
        {
            public function mayAsk(ConnectAccount $account): bool
            {
                return true;
            }
        });
    }

    /** @return list<Row> */
    private function rowsOf(string $provider, string $dataset, string $key, array $answers = [], ?Wanted $wanted = null, string $currency = 'USD'): array
    {
        $manifest = $this->shipped($provider);
        [, $source] = $this->connected($manifest, $this->ours, to: $this->ownBooks, key: $key, currency: $currency);
        $this->provider($manifest, $answers);
        ['pages' => $pages, 'refused' => $refused] = $this->readOut($source, $dataset, $wanted);
        self::assertNull($refused, (string) $refused?->getMessage());

        return array_merge(...array_map(static fn (Page $page): array => $page->rows, $pages));
    }

    /**
     * @param  array<string, mixed>  $told
     * @return list<string>
     */
    private function whyNot(array $told): array
    {
        return array_map(static fn (array $one): string => $one['at'].' '.$one['why'], ManifestCheck::problems($told));
    }

    private function shipped(string $key): Manifest
    {
        return Manifest::of(require resource_path("connect/{$key}.php"));
    }
}
