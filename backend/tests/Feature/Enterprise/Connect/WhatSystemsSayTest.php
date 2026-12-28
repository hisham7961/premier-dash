<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Adapters\Shapes\AppSales;
use App\Domain\Connect\Adapters\Shapes\Grafana;
use App\Domain\Connect\Adapters\Shapes\Prometheus;
use App\Domain\Connect\Adapters\Shapes\StripeBilling;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\Refused;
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

    #[Test]
    public function a_number_two_kinds_of_things_share_is_told_apart_by_what_it_stands_under(): void
    {
        $keys = array_map(static fn (Row $row): string => $row->key, $this->rowsOf('gitlab', 'work_items', '16'));
        self::assertSame(['issue:42', 'change:42', 'milestone:42', 'run:42'], array_values(array_filter($keys, static fn (string $key): bool => str_ends_with($key, ':42'))));

        $gitlab = require resource_path('connect/gitlab.php');
        $gitlab['datasets']['work_items']['map']['number'] = ['iid', 'under' => 'issue'];
        self::assertCount(1, $this->whyNot($gitlab));
        $gitlab['datasets']['work_items']['map']['number'] = 'iid';
        $gitlab['datasets']['work_items']['one'] = ['path' => '/api/v4/projects/{source}/issues/{key}'];
        self::assertNotSame([], $this->whyNot($gitlab));
    }

    #[Test]
    public function a_row_may_bear_the_number_of_the_source_that_was_asked_and_nothing_else_may(): void
    {
        self::assertSame(['16'], array_values(array_unique(array_map(static fn (Row $row): string => $row->values['project_key'], $this->rowsOf('gitlab', 'work_items', '16')))));

        $gitlab = require resource_path('connect/gitlab.php');
        $gitlab['datasets']['work_items']['map']['made_at'] = ['source_key'];
        self::assertSame(['datasets.work_items.map.made_at not_a_place'], $this->whyNot($gitlab));
    }

    #[Test]
    public function a_file_that_is_written_by_month_is_asked_for_once_a_month(): void
    {
        $play = $this->shipped('google_play');
        [, $source] = $this->connected($play, $this->ours, to: $this->ownBooks, key: 'com.invented.till');
        $this->provider($play);
        $this->readOut($source, 'usage_days', new Wanted('backfill', days: new Span(CarbonImmutable::parse('2026-10-20', 'UTC'), CarbonImmutable::parse('2026-12-05', 'UTC'))));
        $months = array_count_values(array_map(static fn (Request $one): string => preg_match('/_(2026\d\d)_/', $one->url(), $met) === 1 ? $met[1] : '', $this->sent));
        unset($months['']);
        self::assertSame(['202610', '202611', '202612'], array_map(strval(...), array_keys($months)));
        self::assertCount(1, array_unique($months));

        $told = require resource_path('connect/google_play.php');
        $told['datasets']['usage_days']['days']['at_once'] = 'week';
        self::assertNotSame([], $this->whyNot($told));
    }

    #[Test]
    public function a_first_question_that_needs_a_day_asks_for_one_a_week_ago(): void
    {
        $anthropic = $this->shipped('anthropic');
        [$account] = $this->connected($anthropic, $this->ours);
        $this->provider($anthropic);
        app(FirstLook::class)->sources($account);

        self::assertNotEmpty(array_filter($this->sent, static fn (Request $one): bool => str_contains(urldecode($one->url()), 'starting_at=2026-12-16T00:00:00Z')));
    }

    #[Test]
    public function a_sign_in_page_in_place_of_a_packed_file_is_no_file_and_half_a_file_is_cut_off(): void
    {
        $store = $this->shipped('app_store_connect');
        [, $source] = $this->connected($store, $this->ours, to: $this->ownBooks, key: (string) json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/app_store_connect/expected.json')), true)['@key']);
        $whole = (string) gzencode(str_repeat("Provider\tSKU\n", 400));

        foreach (['<!DOCTYPE html><html><body>Sign in</body></html>' => 'sign_in_page', substr($whole, 0, -12) => 'cut_off'] as $body => $why) {
            $this->provider($store, ['usage_days' => [Http::response($body, 200, ['Content-Type' => 'application/a-gzip'])]]);
            self::assertSame($why, $this->readOut($source, 'usage_days')['refused']?->detail);
        }
    }

    /** The minutes are counted from the first step. What is told of each: its thing, from when, until when, and how it stands. */
    #[Test]
    public function an_incident_lasts_until_its_own_thing_is_seen_well_again_and_no_data_neither_begins_nor_ends_one(): void
    {
        $step = static fn (int $at, string $thing, string $was, string $is): array => ['id' => $at, 'alertUID' => 'u', 'alertName' => 'Till {all}', 'time' => 1_797_760_800_000 + $at * 60_000, 'prevState' => $was, 'newState' => $is] + ($thing === '' ? [] : ['text' => "Till {all} {alertname=Till, till={$thing}} - B=1"]);
        $told = static fn (array ...$steps): array => array_map(static fn (array $one): array => [($one['began'] - 1_797_760_800_000) / 60_000, $one['ended'] === null ? null : ($one['ended'] - 1_797_760_800_000) / 60_000, $one['state']], (new Grafana)->shape('incidents', array_reverse($steps)));
        [$a, $b] = [$step(1, 'a', 'Normal', 'Alerting'), $step(5, 'b', 'Pending', 'Alerting')];

        self::assertSame([], $told($step(1, 'a', 'Normal', 'NoData'), $step(2, 'a', 'NoData', 'Alerting (NoData)'), $step(3, 'a', 'Alerting (NoData)', 'Normal')));
        self::assertSame([], $told($step(1, 'a', 'Alerting', 'Normal')));

        foreach (['NoData', 'Error', 'Alerting (NoData, KeepLast)', 'Recovering'] as $unseen) {
            self::assertSame([[1, null, 'open']], $told($a, $step(2, 'a', 'Alerting', $unseen)), $unseen);
            self::assertSame([[1, 4, 'closed']], $told($a, $step(2, 'a', 'Alerting', $unseen), $step(3, 'a', $unseen, 'Alerting'), $step(4, 'a', 'Alerting', 'Normal')), $unseen);
        }

        // The thing is no more, or its rule: nobody saw it well.
        self::assertSame([[1, null, 'unknown']], $told($a, $step(2, 'a', 'Alerting', 'Normal (MissingSeries)')));

        // The one beside it is the same incident whether the beginning of the other still lies in the time asked for or not, and does not end with it.
        $ofB = static fn (array ...$steps): array => array_values(array_filter((new Grafana)->shape('incidents', $steps), static fn (array $one): bool => $one['began'] === $b['time']));
        self::assertSame([[1, 9, 'closed'], [5, null, 'open']], $told($a, $b, $step(9, 'a', 'Alerting', 'Normal')));
        self::assertSame([[5, null, 'open']], $told($b, $step(9, 'a', 'Alerting', 'Normal')));
        self::assertSame($ofB($a, $b), $ofB($b));

        // Where Grafana does not say which thing it was, as many have to come back as left.
        [$one, $other] = [$step(1, '', 'Normal', 'Alerting'), $step(2, '', 'Normal', 'Alerting')];
        self::assertSame([[1, null, 'open']], $told($one, $other, $step(3, '', 'Alerting', 'Error'), $step(4, '', 'Alerting', 'Normal')));
        self::assertSame([[1, 5, 'closed']], $told($one, $other, $step(4, '', 'Alerting', 'Normal'), $step(5, '', 'Alerting', 'Normal')));
    }

    /** One of 1,440 minutes was up for 100, the other for all: the one is down for 1,340 minutes of 60 seconds. */
    #[Test]
    public function two_things_of_one_name_are_watched_each_for_itself(): void
    {
        $told = static fn (string $at, string $what, string $n, string $name = 'Shop', ?string $project = null): array => ['metric' => array_filter(['job' => 'kuma', 'instance' => $at, 'monitor_name' => $name, 'project' => $project, 'told' => $what]), 'value' => [1_797_724_800, $n]];
        $shape = static fn (array ...$all): array => array_map(static fn (array $one): array => [$one['service'], $one['name'] ?? null, $one['down_seconds'] ?? null], (new Prometheus)->shape('service_checks', ['result' => $all]));
        [$first, $second] = [[$told('one.example', 'watched', '1440'), $told('one.example', 'up', '100')], [$told('two.example', 'watched', '1440'), $told('two.example', 'up', '1440')]];

        // Its number is the same with and without the other beside it. Only where two bear one name does the name say where.
        self::assertSame([['kuma Shop one.example', 'kuma Shop', 80_400]], $shape(...$first));
        self::assertSame([['kuma Shop one.example', 'kuma Shop one.example', 80_400], ['kuma Shop two.example', 'kuma Shop two.example', 0]], $shape(...$first, ...$second));
        self::assertSame([['kuma Shop one.example a', 'kuma Shop one.example a', 1_440 * 60], ['kuma Shop one.example b', 'kuma Shop one.example b', 0]], $shape($told('one.example', 'watched', '1440', project: 'a'), $told('one.example', 'up', '0', project: 'a'), $told('one.example', 'watched', '1440', project: 'b'), $told('one.example', 'up', '1440', project: 'b')));
        // Told apart only by what is not kept.
        self::assertSame([[null, null, null], [null, null, null]], $shape($told('x:y@one.example', 'watched', '1'), $told('z:y@one.example', 'watched', '1')));
    }

    /** 76.50 a month with a fifth off is 15.30 less. */
    #[Test]
    public function what_is_taken_off_a_subscription_is_told_as_it_stands_now(): void
    {
        $one = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/stripe_billing/subscriptions-1.json')), true)['data'][0];
        $told = static fn (array $as): array => array_values(array_intersect_key((new StripeBilling)->shape('subscriptions', $as + $one)[0], ['@reduction' => 1, '@reduction_ends' => 1]));
        $coupon = static fn (array $as): array => ['discounts' => [['id' => 'di', 'end' => null, 'source' => ['type' => 'coupon', 'coupon' => $as + ['id' => 'c', 'percent_off' => 20, 'amount_off' => null]]]]];
        $periodEnds = max(array_map(static fn (array $item): int => $item['current_period_end'], $one['items']['data']));
        $ofAnItem = $one['items'];
        $ofAnItem['data'][0]['discounts'] = ['di_of_an_item'];

        self::assertSame(['0', null], $told(['discounts' => []]));
        self::assertSame(['15.3', null], $told($coupon(['duration' => 'forever'])));
        self::assertSame(['15.3', $periodEnds], $told($coupon(['duration' => 'once'])));
        self::assertSame([null, null], $told($coupon(['duration' => 'forever', 'percent_off' => null])));
        self::assertSame([null, null], $told(['discounts' => [], 'items' => $ofAnItem]));
        self::assertSame([null, null], $told(['discounts' => ['di_not_told']]));
    }

    #[Test]
    public function a_line_of_apple_with_money_and_no_unit_is_laid_aside_aloud_and_a_bundle_is_no_refund(): void
    {
        $line = ['SKU' => 'till', 'Units' => '-1', 'Developer Proceeds' => '3.50', 'Customer Price' => '-4.99', 'Currency of Proceeds' => 'USD', 'Product Type Identifier' => '1F', 'Begin Date' => '12/01/2026', 'Country Code' => 'KW', 'CMB' => ''];
        $told = static fn (array $as): array => array_map(static fn (array $one): array => [$one['@measure'], $one['@value']], (new AppSales)->shape('usage_days', $as + $line));

        self::assertSame([['refunds', '1'], ['proceeds', '-3.50']], $told([]));
        self::assertSame([['bundle_credits', '1'], ['proceeds', '-3.50']], $told(['CMB' => 'CMB-C']));
        self::assertSame([['downloads', '0']], $told(['Units' => '0', 'Developer Proceeds' => '0', 'Customer Price' => '0']));

        $page = "Units\tBegin Date\tDeveloper Proceeds\tSKU\tCustomer Price\tCurrency of Proceeds\tProduct Type Identifier\tCountry Code\n0\t12/21/2026\t-3.50\ttill\t-4.99\tUSD\tIAY\tKW\n";
        $manifest = $this->shipped('app_store_connect');
        [, $source] = $this->connected($manifest, $this->ours, to: $this->ownBooks, key: '80012345');
        $this->provider($manifest, ['usage_days' => array_map(static fn (int $nth): mixed => Http::response(gzencode($nth === 0 ? $page : strtok($page, "\n")."\n"), 200, ['Content-Type' => 'application/a-gzip']), range(0, 9))]);
        $pages = $this->readOut($source, 'usage_days')['pages'];

        self::assertSame(['not_an_amount'], array_column(array_merge(...array_map(static fn (Page $page): array => $page->refused, $pages)), 'why'));
        self::assertSame([], array_merge(...array_map(static fn (Page $page): array => $page->rows, $pages)));
    }

    #[Test]
    public function a_cloud_is_asked_for_the_costs_of_what_was_given_to_the_company_and_of_nothing_beside_it(): void
    {
        $this->withABudget();
        $this->rowsOf('aws', 'cost_lines', '111122220000');
        self::assertSame(['Dimensions' => ['Key' => 'LINKED_ACCOUNT', 'Values' => ['111122220000']]], $this->sent[0]->data()['Filter']);

        $google = $this->shipped('google_cloud');
        [, $source] = $this->connected($google, $this->ours, ['project' => 'invented-project', 'export' => 'invented-billing'], to: $this->ownBooks, key: 'invented-project', currency: 'USD');
        $this->provider($google);
        $this->readOut($source, 'cost_lines');
        $asked = array_find($this->sent, static fn (Request $one): bool => str_contains($one->url(), '/queries'));
        self::assertStringContainsString('/projects/invented-billing/queries', $asked->url());
        self::assertStringContainsString('WHERE project.id = @project AND ', $asked->data()['query']);
        self::assertSame(['name' => 'project', 'parameterType' => ['type' => 'STRING'], 'parameterValue' => ['value' => 'invented-project']], $asked->data()['queryParameters'][0]);
    }

    #[Test]
    public function too_many_questions_to_the_servers_of_aws_are_waited_for_and_are_no_fault_of_aws(): void
    {
        $aws = $this->shipped('aws');
        $told = function (string $code, int $status) use ($aws): ?string {
            [, $source] = $this->connected($aws, $this->ours, to: $this->ownBooks, key: '111122220000', currency: 'USD');
            $this->provider($aws, ['resources' => [Http::response("<Response><Errors><Error><Code>{$code}</Code><Message>x</Message></Error></Errors><RequestID>1</RequestID></Response>", $status, ['Content-Type' => 'text/xml'])]]);

            return $this->readOut($source, 'resources')['refused']?->why;
        };

        self::assertSame([Refused::TOO_FAST, Refused::NOT_ALLOWED, Refused::AUTHORITY_ENDED], [$told('RequestLimitExceeded', 503), $told('UnauthorizedOperation', 403), $told('AuthFailure', 401)]);
    }

    /** The last reading was at 10:00 on the 23rd: runs are asked for a week back, what changed an hour. */
    #[Test]
    public function each_question_of_a_list_goes_back_as_far_as_it_has_to_and_no_further_than_its_provider(): void
    {
        $github = $this->shipped('github');
        [, $source] = $this->connected($github, $this->ours, to: $this->ownBooks, key: 'till');
        $asked = fn (string $path, string $word): array => array_values(array_filter(array_map(static fn (Request $one): ?string => str_contains($one->url(), $path) ? $one->data()[$word] ?? null : null, $this->sent)));
        $this->provider($github);
        $pages = $this->readOut($source, 'work_items', new Wanted('incremental', since: CarbonImmutable::parse('2026-12-23 10:00:00')))['pages'];

        self::assertSame('2026-12-23T09:00:00Z', $asked('/issues', 'since')[0]);
        $runs = $asked('/actions/runs', 'created');
        self::assertSame(['2026-12-16T10:00:00Z..2026-12-17T09:59:59Z', 8], [$runs[0], count($runs)]);
        self::assertStringEndsWith('..2026-12-23T12:00:00Z', $runs[7]);

        // Cut off and gone on with later: up to the same moment.
        $this->travel(3)->hours();
        $first = array_find($pages, static fn (Page $page): bool => ($page->cursor['part'] ?? null) === 1)->cursor;
        $this->provider($github);
        $this->readOut($source, 'work_items', new Wanted('incremental', cursor: $first));
        self::assertSame($runs, $asked('/actions/runs', 'created'));

        // GitHub keeps runs for 400 days: named days before that are refused, and a first reading begins there.
        $this->provider($github);
        $days = new Span(CarbonImmutable::parse('2025-06-01', 'UTC'), CarbonImmutable::parse('2025-06-02', 'UTC'));
        self::assertSame('before_its_history', $this->readOut($source, 'work_items', new Wanted('backfill', days: $days))['refused']?->detail);
        self::assertSame([], $asked('/actions/runs', 'created'));
    }

    #[Test]
    public function costs_are_not_described_without_saying_whether_they_are_an_estimate(): void
    {
        $azure = require resource_path('connect/azure.php');
        unset($azure['datasets']['cost_lines']['map']['is_estimate']);
        self::assertSame(['datasets.cost_lines.map.is_estimate missing'], $this->whyNot($azure));

        // It would never be read once more as a sure one.
        $azure = require resource_path('connect/azure.php');
        $azure['datasets']['cost_lines']['by']['overlap_days'] = 39;
        self::assertSame(['datasets.cost_lines.map.is_estimate never_said'], $this->whyNot($azure));
    }

    #[Test]
    public function a_minute_nobody_watched_is_neither_up_nor_down_and_an_address_keeps_no_password(): void
    {
        $told = static fn (string $what, string $value): array => ['metric' => ['job' => 'web', 'instance' => 'https://name:secret@till.example/x?key=secret', 'told' => $what], 'value' => [1_797_724_800, $value]];
        [$one] = (new Prometheus)->shape('service_checks', ['result' => [$told('watched', '600'), $told('up', '590')]]);

        self::assertSame([36_000, 35_400, 600], [$one['watched_seconds'], $one['up_seconds'], $one['down_seconds']]);
        self::assertStringNotContainsString('secret', $one['service']);
        // How much was up without how long was looked says nothing.
        [$half] = (new Prometheus)->shape('service_checks', ['result' => [$told('up', '590')]]);
        self::assertArrayNotHasKey('down_seconds', $half);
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
