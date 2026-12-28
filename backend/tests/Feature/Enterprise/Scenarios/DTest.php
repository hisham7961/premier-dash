<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Scenarios;

use App\Domain\Access\Permissions as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PlaysAScene;
use Tests\TestCase;

/**
 * Scenario D: a company that sells a service and has no Odoo. In dinars, worked out by hand for May:
 *
 *   paid by the month       20 + 20 + 20, and 240 a year = 20    80, a year of it 960, by 4 who pay: 20 each
 *   one more tries it                                            not among them
 *   of 4 at the start of May one ended, one came                 25 % left, 75 % stayed, + 20 and - 20
 *   bills written and paid  3 x 20                               60
 *   the clouds              9 + 3 + 4 by file, 4 by its account  20, of each subscriber 5
 *   what is left            80 - 20                              60, of each subscriber 15
 *   a server 1 % busy                                            7 a month that could be saved
 *   work                    5 things, 2 of them closed           no share: nobody approved a plan to measure it by
 */
final class DTest extends TestCase
{
    use PlaysAScene;
    use RefreshDatabase;

    private const array MAY = ['start' => '2026-05-01', 'end' => '2026-05-31', 'currency' => 'KWD'];

    private const string BILL = "Day,Service,Project,Category,Amount,Currency\n2026-05-02,Invented hosting,Lantern,compute,9.000,KWD\n2026-05-02,Invented storage,Lantern,storage,3.000,KWD\n2026-05-03,Invented network,Lantern,network,4.000,KWD\n";

    private const array SEES = [P::ENTERPRISE_VIEW_TECHNOLOGY, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::SALES_VIEW, P::REPORTS_EXPORT, P::STRATEGY_VIEW_FINANCE];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(config('premier.exports.disk', 'local'));
        $this->openTheScene('2026-06-02 09:00:00', [P::ENTERPRISE_CONNECT, P::ENTERPRISE_ASSIGN_SOURCES, P::ENTERPRISE_MATCH, P::ENTERPRISE_VIEW_COMMERCE, P::LEGAL_VIEW, ...self::SEES]);
    }

    #[Test]
    public function subscriptions_bills_and_a_file_tell_a_company_without_odoo_and_no_book_is_made_up(): void
    {
        $this->theyHold();
        array_map(fn (string $provider): array => $this->connects($this->insider, $this->ownBooks, $provider), ['invented_billing', 'invented_cloud', 'invented_code']);
        $this->theBillIsBrought();
        $this->anHourGoesBy();
        $this->theProjectsAreOne();

        $recurring = $this->sees($this->insider, 'technology.recurring', $this->may());
        self::assertSame(
            ['monthly' => '~80.000 KWD', 'yearly' => '~960.000 KWD', 'subscribers' => '4', 'subscriptions' => '4', 'per_subscriber' => '~20.000 KWD', 'trials' => '1', 'churn' => '~25.000000', 'kept' => '~75.000000'],
            self::tilesOf($recurring, 'at_a_glance'),
        );
        self::assertSame(['new' => '~20.000 KWD', 'more' => '~0.000 KWD', 'less' => '~0.000 KWD', 'lost' => '~-20.000 KWD'], array_map(self::plain(...), array_column($recurring['blocks']['movement']['steps'], 'value', 'key')));
        $apart = array_column(self::rowsOf($recurring, 'apart'), 'amount', 'word');
        self::assertSame(['60.000 KWD', '60.000 KWD', 'none: no_accounts_connected'], [$apart['Billed'], $apart['Collected'], $apart['Recognised in the books']]);

        $clouds = $this->sees($this->insider, 'technology.clouds', $this->may());
        self::assertSame(['cost' => '20.000 KWD', 'credits' => '0.000 KWD', 'nobodys' => '0.000 KWD', 'nobodys_share' => '0.000000', 'could_save' => '~7.000 KWD'], self::tilesOf($clouds, 'at_a_glance'));
        self::assertEqualsCanonicalizing(['9.000 KWD', '4.000 KWD', '4.000 KWD', '3.000 KWD'], array_column(self::rowsOf($clouds, 'by_service'), 'cost'));
        self::assertSame([['Lantern', '20.000 KWD']], array_map(static fn (array $one): array => [$one['project'], $one['cost']], self::rowsOf($clouds, 'whose')));
        self::assertSame([['Invented server 9', '7.000 KWD']], array_map(static fn (array $one): array => [$one['name'], $one['a_month']], self::rowsOf($clouds, 'idle')));

        self::assertSame(
            ['subscribers' => '4', 'price' => '~20.000 KWD', 'cost_of_one' => '5.000 KWD', 'left_of_one' => '~15.000 KWD', 'leaves' => '~60.000 KWD'],
            array_diff_key(self::tilesOf($this->sees($this->insider, 'technology.plans', $this->may()), 'at_a_glance'), ['anyway' => 1, 'break_even' => 1]),
        );

        // One project, with what it brings and costs. How far it is, nobody can say who approved no plan.
        $project = array_column(self::rowsOf($this->sees($this->insider, 'technology.projects', $this->may()), 'projects'), null, 'project')['Lantern'];
        self::assertSame(['~80.000 KWD', '4', '20.000 KWD', 'none: no_target_set'], [$project['monthly'], $project['subscribers'], $project['cost'], $project['plan']]);
        $work = $this->sees($this->insider, 'technology.work', $this->may());
        self::assertSame(['2', '3'], [self::tilesOf($work, 'at_a_glance')['closed'], self::tilesOf($work, 'at_a_glance')['open_issues']]);
        self::assertSame([['Lantern', 'No approved plan', 'none: no_target_set']], array_map(array_values(...), self::rowsOf($work, 'progress')));

        $this->nothingIsMadeUp();
        self::assertStringContainsString('read as they should be: 3 of 3', (string) json_encode($this->sees($this->insider, 'tower.today', $this->may())['blocks']['sources']));
        $this->eachSeesTheirOwn();
        self::assertSame(['GET'], array_values(array_unique(array_map(static fn (Request $one): string => $one->method(), $this->sent))), 'nothing is started, changed or billed anywhere');
    }

    /** A bill of another cloud comes as a file. How its amounts are written, a person says who has seen it. */
    private function theBillIsBrought(): void
    {
        $source = $this->says($this->insider, $this->ownBooks, 'POST', 'files/sources', ['kind' => 'system', 'name' => 'Invented cloud bills', 'currency' => 'KWD', 'zone' => 'Asia/Kuwait'])->assertSuccessful()->json('data.id');
        $file = $this->actingAs($this->insider)->post("/api/v1/enterprise/companies/{$this->ownBooks->id}/files", ['source' => $source, 'kind' => 'cloud_invoice', 'file' => UploadedFile::fake()->createWithContent('may.csv', self::BILL)], ['Accept' => 'application/json'])->assertSuccessful()->json('data');
        self::assertNotContains('take', $file['may']);
        $file = $this->says($this->insider, $this->ownBooks, 'PUT', "files/{$file['id']}/shape", ['name' => 'Invented cloud', 'kind' => 'cloud_invoice', 'shape' => ['amounts' => 'point'] + array_diff_key($file['shape']['proposal'], ['version' => 1])])->assertOk()->json('data');
        $taken = $this->says($this->insider, $this->ownBooks, 'POST', "files/{$file['id']}/take", ['digest' => $file['digest'], 'acknowledged' => [], 'because' => 'Seen with the provider.'])->assertOk()->json('data');
        self::assertSame(3, $taken['rows']['fresh']);
    }

    /** Four sources speak of a Lantern. That it is one is asked, and a person says so. */
    private function theProjectsAreOne(): void
    {
        $this->artisan('premier:things-match')->assertSuccessful();
        $asked = 0;

        while (($question = $this->says($this->insider, $this->ownBooks, 'GET', 'matches?kind=project')->assertOk()->json('data.0')) !== null) {
            self::assertLessThan(10, ++$asked);
            $this->says($this->insider, $this->ownBooks, 'POST', "matches/{$question['id']}/confirm", ['why' => 'There is one Lantern.', 'lock_version' => $question['lock_version']])->assertOk();
        }

        self::assertGreaterThan(0, $asked, 'one name in several sources is asked about and not taken for granted');
    }

    /** Neither the books of the company nor a sale of goods is told where nobody told of them. */
    private function nothingIsMadeUp(): void
    {
        foreach (['profit_and_loss', 'balance_sheet'] as $statement) {
            $told = $this->callAs($this->insider, 'GET', "/api/v1/legal/entities/{$this->ownBooks->id}/books/statements/{$statement}?from=2026-05-01&to=2026-05-31")->assertOk()->json('data');
            self::assertSame([[], 'unavailable', null], [$told['rows'], $told['why_not']['state'], $told['why_not']['value']], $statement);
        }

        $selling = $this->sees($this->insider, 'commerce.selling', $this->may());
        self::assertSame(['unavailable', 'none: no_source_tells_it', 'none: no_cost_basis'], [$selling['state'], self::tilesOf($selling, 'at_a_glance')['store_sales'], self::tilesOf($selling, 'at_a_glance')['left']]);
    }

    private function eachSeesTheirOwn(): void
    {
        $sells = $this->letInto($this->userWith([P::STRATEGY_VIEW, P::ENTERPRISE_VIEW, P::REPORTS_EXPORT, P::ENTERPRISE_VIEW_COMMERCE], [$this->books['ours']->id]), $this->ownBooks);

        foreach (['technology.recurring', 'technology.clouds', 'technology.plans'] as $view) {
            foreach ([[$sells, 403], [$this->stranger, 404]] as [$who, $state]) {
                $this->callAs($who, 'GET', "/api/v1/enterprise/views/{$view}?".http_build_query($this->may()))->assertStatus($state);
                $this->callAs($who, 'POST', "/api/v1/enterprise/views/{$view}/file?".http_build_query($this->may()), ['format' => 'csv'] + self::MAY)->assertStatus($state);
            }
        }
    }

    /** @return array<string, string> */
    private function may(): array
    {
        return ['companies' => (string) $this->ownBooks->id] + self::MAY;
    }

    /** Four who pay since March, one of them until 5 May, one who came on 4 May and one who tries it. */
    private function theyHold(): void
    {
        $since = '2026-03-01T00:00:00Z';
        $subscribes = static fn (string $key, string $who, string $price, array $as = []): array => $as + [
            'key' => $key, 'customer' => $who, 'plan_key' => 'pro', 'state' => 'active', 'started_at' => $since, 'from_at' => '2026-05-01T00:00:00Z', 'to_at' => '2026-06-01T00:00:00Z',
            'price' => $price, 'currency' => 'KWD', 'every' => 'month', 'every_count' => 1, 'project_key' => 'Lantern', 'changed_at' => $since,
        ];
        $billed = static fn (string $key, string $of, string $who, string $day): array => [
            'key' => $key, 'subscription_key' => $of, 'customer' => $who, 'number' => $key, 'state' => 'paid', 'issued_at' => $day.'T08:00:00Z', 'paid_at' => $day.'T09:00:00Z',
            'total' => '20', 'tax' => '0', 'paid' => '20', 'currency' => 'KWD', 'changed_at' => $day.'T09:00:00Z',
        ];
        $this->at($this->ownBooks, 'invented_billing', 'Lantern', [
            'plans' => [['key' => 'pro', 'name' => 'Pro', 'project_key' => 'Lantern', 'price' => '20', 'currency' => 'KWD', 'every' => 'month', 'every_count' => 1, 'state' => 'on', 'changed_at' => $since]],
            'subscriptions' => [
                $subscribes('s-1', 'person-1', '20'), $subscribes('s-2', 'person-2', '20'), $subscribes('s-3', 'person-3', '240', ['every' => 'year', 'to_at' => '2027-03-01T00:00:00Z']),
                $subscribes('s-4', 'person-4', '20', ['state' => 'ended', 'ended_at' => '2026-05-05T00:00:00Z', 'end_reason' => 'too_dear', 'changed_at' => '2026-05-05T00:00:00Z']),
                $subscribes('s-5', 'person-5', '20', ['started_at' => '2026-05-04T00:00:00Z', 'changed_at' => '2026-05-04T00:00:00Z']),
                $subscribes('s-6', 'person-6', '20', ['state' => 'trial', 'started_at' => '2026-05-10T00:00:00Z', 'trial_ends_at' => '2026-06-10T00:00:00Z', 'changed_at' => '2026-05-10T00:00:00Z']),
            ],
            'bills' => [$billed('b-1', 's-1', 'person-1', '2026-05-01'), $billed('b-2', 's-2', 'person-2', '2026-05-01'), $billed('b-5', 's-5', 'person-5', '2026-05-04')],
        ]);
        $this->at($this->ownBooks, 'invented_cloud', 'cloud-1', [
            'cost_lines' => [['key' => 'l-1', 'on_day' => '2026-05-06', 'service' => 'Invented models', 'project_key' => 'Lantern', 'category' => 'ai', 'kind' => 'usage', 'amount' => '4', 'currency' => 'KWD', 'changed_at' => '2026-05-06T09:00:00Z']],
            'resources' => [['key' => 'srv-9', 'on_day' => '2026-05-31', 'kind' => 'server', 'name' => 'Invented server 9', 'state' => 'on', 'cpu' => '2', 'price_month' => '7', 'currency' => 'KWD', 'changed_at' => '2026-05-31T09:00:00Z']],
            'usage_days' => array_map(static fn (int $n): array => ['key' => "cpu-{$n}", 'on_day' => sprintf('2026-05-%02d', $n), 'measure' => 'cpu', 'value' => '1', 'resource_key' => 'srv-9', 'changed_at' => sprintf('2026-05-%02dT21:00:00Z', $n)], range(1, 31)),
        ]);
        $this->at($this->ownBooks, 'invented_code', 'Lantern', ['work_items' => array_map(static fn (int $n): array => [
            'key' => "w-{$n}", 'kind' => 'issue', 'project_key' => 'Lantern', 'number' => (string) $n, 'title' => 'Invented item '.$n, 'state' => $n <= 2 ? 'closed' : 'open', 'made_at' => '2026-05-02T08:00:00Z',
            ...$n <= 2 ? ['closed_at' => '2026-05-12T08:00:00Z'] : [], 'changed_at' => '2026-05-12T08:00:00Z',
        ], range(1, 5))]);
    }
}
