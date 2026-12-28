<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Connect;

use App\Domain\Connect\Adapters\Known;
use App\Domain\Connect\Contracts\Call;
use App\Domain\Connect\Contracts\GivesManifests;
use App\Domain\Connect\Contracts\MakesAReport;
use App\Domain\Connect\Contracts\Page;
use App\Domain\Connect\Contracts\ReadsASource;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\Reply;
use App\Domain\Connect\Contracts\Wanted;
use App\Domain\Connect\Manifest\Manifest;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Manifest\ShippedManifests;
use App\Domain\Connect\Reading\Exact;
use App\Domain\Connect\Reading\FirstLook;
use App\Domain\Connect\Reading\FoundSource;
use App\Domain\Connect\Reading\SmallestUnit;
use App\Domain\Connect\Reading\Table;
use App\Domain\Fabric\Contracts\Row;
use App\Models\ConnectAccount;
use App\Models\ConnectSource;
use Carbon\CarbonImmutable;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use JsonException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\PlaysAProvider;
use Tests\TestCase;

/** From the first page to the last, again from the middle, and every way a whole that is none is told apart from a whole. */
final class TheReaderTest extends TestCase
{
    use EnterpriseWorld;
    use PlaysAProvider;
    use RefreshDatabase;

    private Manifest $shop;

    private ConnectSource $source;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-23 12:00:00');
        $this->openTheEnterprise();
        $this->openTheWire();
        $this->shop = $this->shape('shape_shop');
        [, $this->source] = $this->connected($this->shop, $this->ours, to: $this->ownBooks);
        $this->provider($this->shop);
    }

    #[Test]
    public function only_the_new_is_asked_for_with_a_little_before_it(): void
    {
        $this->readOut($this->source, 'orders', new Wanted('incremental', since: CarbonImmutable::parse('2026-12-23T10:00:00Z')));
        self::assertStringContainsString('updated_at_min=2026-12-23T09%3A50%3A00Z', $this->sent[0]->url());
        // The next page is asked with the words the provider gave and with nothing of ours that contradicts them.
        self::assertSame('https://my-shop.shape-shop.example/api/v2/orders.json?limit=2&page_info=p2', $this->sent[1]->url());

        $this->provider($this->shop);
        $refused = $this->readOut($this->source, 'orders', new Wanted('backfill', since: CarbonImmutable::parse('2026-09-01')))['refused'];
        self::assertSame('before_its_history', $refused?->detail);
        self::assertSame([], $this->sent);
    }

    /** A run that was cut goes on where it stood, and the two halves are the whole. */
    #[Test]
    public function reading_goes_on_from_where_it_stood(): void
    {
        $whole = $this->keys($this->readOut($this->source, 'orders')['pages']);
        $this->provider($this->shop);
        $first = $this->readOut($this->source, 'orders', new Wanted('incremental', since: now()->subDay()->toImmutable(), mostRows: 1))['pages'];
        $cursor = array_last($first)->cursor;
        self::assertNotNull($cursor);
        self::assertFalse(array_last($first)->isLast);
        self::assertSame($cursor, json_decode((string) json_encode($cursor), true), 'it is kept as text between two runs');
        self::assertStringNotContainsString('Noor', (string) json_encode($cursor));
        $second = $this->readOut($this->source, 'orders', new Wanted('incremental', since: now()->subDay()->toImmutable(), cursor: $cursor))['pages'];
        self::assertSame($whole, array_values(array_unique([...$this->keys($first), ...$this->keys($second)])));
        self::assertTrue(array_last($second)->isLast);
    }

    #[Test]
    public function a_long_span_of_days_is_asked_in_parts_and_each_part_to_its_end(): void
    {
        $ads = $this->shape('shape_ads');
        [, $source] = $this->connected($ads, $this->ours);
        $this->provider($ads, ['ad_days' => [static fn (Request $request): PromiseInterface => Http::response(['data' => [], 'paging' => ['has_more' => false]])]]);
        $read = $this->readOut($source, 'ad_days', new Wanted('backfill', since: CarbonImmutable::parse('2026-12-08')));
        self::assertNull($read['refused'], (string) $read['refused']?->getMessage());
        $asked = array_values(array_filter(array_map(static fn (Request $one): array => $one->data(), $this->sent), static fn (array $one): bool => isset($one['level'])));
        self::assertSame([['2026-12-06', '2026-12-12'], ['2026-12-13', '2026-12-19'], ['2026-12-20', '2026-12-23']], array_map(static fn (array $one): array => [$one['from'], $one['to']], $asked));
        self::assertSame([false, false, true], array_map(static fn (Page $one): bool => $one->isLast, $read['pages']));
    }

    #[Test]
    public function a_whole_that_does_not_add_up_is_not_called_one(): void
    {
        $page = static fn (int $total, int ...$ids): PromiseInterface => Http::response(['meta' => ['total' => $total, 'currency' => 'KWD'], 'orders' => [['id' => 1, 'returns' => array_map(static fn (int $id): array => ['id' => $id, 'stage' => 'open', 'at' => 1_798_000_000, 'amount' => 1], $ids)]]]);

        foreach ([[[$page(5, 1, 2), $page(5, 3), $page(5)], 'total_does_not_fit'], [[$page(9, 1, 2)], 'page_repeats']] as [$answers, $why]) {
            $this->provider($this->shop, ['returns' => $answers]);
            $read = $this->readOut($this->source, 'returns');
            self::assertSame($why, $read['refused']?->detail);
            self::assertNotSame([], $read['pages'], 'what came is kept');
            self::assertFalse(array_last($read['pages'])->isLast, 'and nothing missing from it is taken for gone');
        }

        $this->provider($this->shop, ['returns' => [$page(3, 1, 2), $page(3, 3)]]);
        $read = $this->readOut($this->source, 'returns');
        self::assertNull($read['refused']);
        self::assertSame(['1', '2', '3'], $this->keys($read['pages']));
        self::assertSame(3, array_last($read['pages'])->toldTotal);
    }

    /** The provider says that there is nothing more, or it is not known. What is silent about it is another answer. */
    #[Test]
    public function an_end_nobody_told_is_no_end(): void
    {
        $page = static fn (array $meta, int ...$ids): PromiseInterface => Http::response(['meta' => $meta + ['currency' => 'KWD'], 'orders' => [['id' => 1, 'returns' => array_map(static fn (int $id): array => ['id' => $id, 'stage' => 'open', 'at' => 1_798_000_000, 'amount' => 1], $ids)]]]);
        $pages = ['kind' => 'number', 'from' => 1, 'of' => 'meta.pages', 'of_is' => 'pages'];

        foreach ([
            'an empty page before the last' => [$pages, [$page(['pages' => 5], 1, 2), $page(['pages' => 5])], 'total_does_not_fit', 1],
            'the number of pages under another name' => [$pages, [$page(['page_count' => 9], 1, 2)], 'other_shape', 0],
            'the number of rows under another name' => [['of' => 'meta.total', 'of_is' => 'rows'] + $pages, [$page(['count' => 9], 1)], 'other_shape', 0],
            'the last of three' => [$pages, [$page(['pages' => 3], 1, 2), $page(['pages' => 3], 3, 4), $page(['pages' => 3], 5)], null, 3],
            'nothing at all' => [$pages, [$page(['pages' => 0])], null, 1],
        ] as $what => [$told, $answers, $why, $came]) {
            $source = $this->told('shape_shop', ['datasets.returns.pages' => $told], ['returns' => $answers]);
            $read = $this->readOut($source, 'returns');
            self::assertSame([$why, $came], [$read['refused']?->detail, count($read['pages'])], $what);
            self::assertSame($why === null, array_last($read['pages'])?->isLast ?? false, $what);
        }

        foreach ([
            'more, and not from where' => [['has_more' => true], 'other_shape'],
            'from where, and not whether' => [['after' => 'c2'], 'other_shape'],
            'neither yes nor no' => [['after' => 'c2', 'has_more' => null], 'other_shape'],
            'no more, though a mark stands there' => [['after' => 'c2', 'has_more' => false], null],
        ] as $what => [$paging, $why]) {
            $source = $this->told('shape_ads', [], ['ad_days' => [Http::response(['data' => [], 'paging' => $paging])]]);
            $read = $this->readOut($source, 'ad_days');
            self::assertSame([$why, $why === null ? 1 : 0], [$read['refused']?->detail, count($read['pages'])], $what);
        }
    }

    /** Whoever looks for sources sits in front of it, and a part of a list would say of the rest that it is not there. */
    #[Test]
    public function looking_for_sources_ends_with_all_of_them_or_says_why_not(): void
    {
        $one = static fn (int $id): array => ['id' => "act-{$id}", 'name' => "Account {$id}", 'currency' => 'KWD', 'zone' => 'Asia/Kuwait'];
        $list = ['sources.list.pages' => ['kind' => 'cursor', 'next' => 'paging.after', 'of' => 'paging.total']];
        $turn = 0;

        foreach ([
            'empty pages without an end' => [[], [static function () use (&$turn): PromiseInterface {
                $turn++;

                return Http::response(['data' => [], 'paging' => ['after' => "c{$turn}"]]);
            }], 'too_many_pages', 50],
            'more than can be shown' => [[], [Http::response(['data' => array_map($one, range(1, 1_001)), 'paging' => ['after' => 'c1']])], 'too_many_sources', 1],
            'fewer than were told' => [$list, [Http::response(['data' => array_map($one, [1, 2]), 'paging' => ['total' => 3]])], 'total_does_not_fit', 1],
        ] as $what => [$changes, $answers, $why, $asked]) {
            $source = $this->told('shape_ads', $changes, ['sources' => $answers]);

            try {
                app(FirstLook::class)->sources($source->account()->withoutGlobalScopes()->sole());
                self::fail($what);
            } catch (Refused $refused) {
                self::assertSame($why, $refused->detail, $what);
                self::assertCount($asked, array_filter($this->sent, static fn (Request $sent): bool => str_contains($sent->url(), '/v9/accounts')), $what);
            }
        }

        $source = $this->told('shape_ads', $list, ['sources' => [Http::response(['data' => array_map($one, [1, 2]), 'paging' => ['total' => 3, 'after' => 'c1']]), Http::response(['data' => [$one(3)], 'paging' => ['total' => 3]])]]);
        self::assertSame(['act-1', 'act-2', 'act-3'], array_column(app(FirstLook::class)->sources($source->account()->withoutGlobalScopes()->sole()), 'key'));
    }

    /** The currency of the source is that of a row only where the manifest says so. */
    #[Test]
    public function an_amount_whose_currency_nobody_told_is_laid_aside(): void
    {
        $orders = [self::order(['id' => 1, 'currency' => 'USD']), self::order(['id' => 2, 'currency' => null]), array_diff_key(self::order(['id' => 3]), ['currency' => 1]), self::order(['id' => 4, 'currency' => ''])];
        $this->provider($this->shop, ['orders' => [Http::response(['orders' => $orders])]]);
        $page = $this->readOut($this->source, 'orders')['pages'][0];
        self::assertSame([['1', 'USD', '9.00']], array_map(static fn ($row): array => [$row->key, $row->values['currency'], $row->children['order_lines'][0]['unit_price']], $page->rows));
        self::assertSame([['2', 'currency_unknown', 'currency'], ['3', 'currency_unknown', 'currency'], ['4', 'currency_unknown', 'currency']], array_map(static fn (array $one): array => [$one['key'], $one['why'], $one['field']], $page->refused));

        // One that is gone says nothing but that, and is not kept from saying it.
        $source = $this->told('shape_shop', ['datasets.orders.map.is_gone' => 'deleted'], ['orders' => [Http::response(['orders' => [self::order(['currency' => null, 'deleted' => true])]])]]);
        $page = $this->readOut($source, 'orders')['pages'][0];
        self::assertSame([[], true], [$page->refused, $page->rows[0]->isGone]);

        // Where the manifest says that it is that of the source, it is.
        $source = $this->told('shape_shop', ['datasets.orders.map.currency' => ['source']], ['orders' => [Http::response(['orders' => [self::order(['currency' => null])]])]]);
        $page = $this->readOut($source, 'orders')['pages'][0];
        self::assertSame(['KWD', '0.900'], [$page->rows[0]->values['currency'], $page->rows[0]->children['order_lines'][0]['unit_price']]);
    }

    /** A place the answer does not have says nothing about its field, also where the field is made of several. There and empty, it is told to be unknown. */
    #[Test]
    public function what_is_no_longer_told_is_left_out_and_named(): void
    {
        $gone = ['goods', 'refs', 'order_lines'];
        $before = array_diff_key(self::order(), ['goods' => 1, 'lines' => 1, 'refs' => 1]);

        foreach ([
            'all of it told' => [self::order(), ['goods' => '9', 'refs' => ['till' => 'A1']], []],
            'nothing of it told' => [$before, [], $gone],
            'a part of a sum' => [self::order(['goods' => ['food' => '7']]), ['refs' => ['till' => 'A1']], ['goods']],
            'told and empty' => [self::order(['goods' => ['food' => '7', 'other' => null], 'refs' => null]), ['goods' => null, 'refs' => null], []],
        ] as $what => [$order, $told, $missing]) {
            $this->provider($this->shop, ['orders' => [Http::response(['orders' => [$order]])]]);
            $page = $this->readOut($this->source, 'orders')['pages'][0];
            self::assertEquals($told, array_intersect_key($page->rows[0]->values, ['goods' => 1, 'refs' => 1]), $what);
            self::assertEqualsCanonicalizing($missing, array_values(array_intersect($gone, $page->missing)), $what);
            self::assertSame(isset($order['lines']), isset($page->rows[0]->children['order_lines']), $what);
        }

        // Lines that are not spoken of are not gone.
        $this->takeIn($this->source, 'orders', $page->rows);
        $this->provider($this->shop, ['orders' => [Http::response(['orders' => [['updated_at' => '2026-12-22T10:05:00Z'] + $before]])]]);
        $this->takeIn($this->source, 'orders', $this->readOut($this->source, 'orders')['pages'][0]->rows);
        self::assertSame(1, DB::table('fabric_order_lines')->count());
    }

    #[Test]
    public function the_next_page_is_taken_only_at_the_same_place(): void
    {
        $body = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/_shape/shape_shop/orders-1.json')), true);

        foreach (['https://elsewhere.example/api/v2/orders.json?page_info=p2', 'http://my-shop.shape-shop.example/api/v2/orders.json?page_info=p2', 'https://my-shop.shape-shop.example/api/v2/customers.json?page_info=p2', 'https://my-shop.shape-shop.example:8443/api/v2/orders.json?page_info=p2', 'https://u:p@my-shop.shape-shop.example/api/v2/orders.json?page_info=p2', 'file:///etc/passwd', '//elsewhere.example/api/v2/orders.json?page_info=p2'] as $next) {
            $this->provider($this->shop, ['orders' => [Http::response($body, 200, ['Link' => "<{$next}>; rel=\"next\""])]]);
            $read = $this->readOut($this->source, 'orders');
            self::assertNotNull($read['refused'], $next);
            self::assertCount(1, $this->sent, $next);
        }
    }

    /** One bad row does not take the others with it, and none is quietly made good. */
    #[Test]
    public function a_row_that_cannot_be_read_is_laid_aside_with_its_reason(): void
    {
        $good = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/_shape/shape_shop/orders-2.json')), true)['orders'][0];
        $bad = ['not_an_amount' => ['total' => '12,50'], 'not_a_currency' => ['currency' => 'KD'], 'key_missing' => ['id' => null], 'not_a_moment' => ['created_at' => 'yesterday'], 'field_missing' => ['total' => null]];
        $orders = [];

        foreach (array_values($bad) as $nth => $change) {
            $orders[] = $change + ['id' => 600 + $nth] + $good;
        }

        $orders[] = ['id' => 700, 'total' => 'NaN'] + $good;
        $orders[] = ['id' => 701, 'state' => 'teleported', 'paid' => 'in shells'] + $good;
        $orders[] = 'a text';
        $this->provider($this->shop, ['orders' => [Http::response(['orders' => $orders])]]);
        $read = $this->readOut($this->source, 'orders');
        self::assertNull($read['refused']);
        $page = $read['pages'][0];
        self::assertSame(['701'], $this->keys($read['pages']));
        self::assertSame('unknown', $page->rows[0]->values['payment_state']);
        self::assertCount(7, $page->refused);
        self::assertEqualsCanonicalizing([...array_keys($bad), 'not_an_amount'], array_map(static fn (array $one): string => $one['why'], array_slice($page->refused, 0, 6)));
        self::assertStringNotContainsString('other@customer.example', (string) json_encode([$page->refused, $page->unknownWords]), 'a person in the reason');
        self::assertStringContainsString('teleported', (string) json_encode($page->unknownWords));
    }

    #[Test]
    public function an_amount_goes_from_their_text_to_ours_without_a_binary_number(): void
    {
        self::assertSame([3, 2, 0, 3, 2], array_map(SmallestUnit::places(...), ['KWD', 'USD', 'JPY', 'BHD', 'AED']));
        $told = Exact::json('{"a":0.1,"b":1234567890123456789012.10,"c":1e3,"d":"0.1","e":-0.30,"f":[1.005],"g":"\\"1.5\\" x 2.5","h":12345678901234567890}');
        self::assertSame(['0.1', '1234567890123456789012.10', '1e3', '0.1', '-0.30', ['1.005'], '"1.5" x 2.5', '12345678901234567890'], array_map(static fn (mixed $one): mixed => is_int($one) ? (string) $one : $one, array_values($told)));

        foreach (['{"a":1', '{a:1}', "\xB1\x31", str_repeat('[', 600).str_repeat(']', 600), '{"a":.5}', '{"a":1.}'] as $broken) {
            try {
                Exact::json($broken);
                self::fail(substr($broken, 0, 20));
            } catch (JsonException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    #[Test]
    public function a_table_is_read_as_it_was_written(): void
    {
        self::assertSame([['A' => '=1+1', 'B' => "two\nlines"], ['A' => '', 'B' => 'x']], Table::rows("\xEF\xBB\xBFA,B\r\n=1+1,\"two\nlines\"\r\n,x\r\n\r\n"));
        self::assertSame([['اسم' => 'شاي']], Table::rows((string) iconv('UTF-8', 'CP1256', "اسم\r\nشاي\r\n"), ['encoding' => 'windows-1256']));
    }

    /** The source can be taken back while its pages are being read. */
    #[Test]
    public function nothing_more_is_read_once_the_source_is_taken_back(): void
    {
        $pages = [];

        try {
            foreach (app(ReadsASource::class)->pages($this->source, 'orders', new Wanted('incremental', since: now()->subDay()->toImmutable())) as $page) {
                $pages[] = $page;
                ConnectSource::query()->withoutLegalEntityScope()->whereKey($this->source->id)->update(['state' => ConnectSource::FOUND, 'legal_entity_id' => $this->ours->id, 'given_at' => null]);
            }

            self::fail('it was read on');
        } catch (Refused $refused) {
            self::assertSame('source_of_no_company', $refused->detail);
        }

        self::assertCount(1, $pages);
        self::assertCount(1, $this->sent);
    }

    #[Test]
    public function one_row_is_asked_by_its_key(): void
    {
        $order = json_decode((string) file_get_contents(base_path('tests/Fixtures/connect/_shape/shape_shop/orders-2.json')), true)['orders'][0];
        $this->provider($this->shop, ['orders.one' => [Http::response(['order' => $order])]]);
        $read = $this->readOut($this->source, 'orders', new Wanted('one', key: '503'));
        self::assertNull($read['refused'], (string) $read['refused']?->getMessage());
        self::assertSame([], $read['pages'][0]->refused);
        self::assertSame(['503'], $this->keys($read['pages']));
        self::assertSame('/api/v2/orders/503.json', parse_url($this->sent[0]->url(), PHP_URL_PATH));
        $refused = $this->readOut($this->source, 'orders', new Wanted('one', key: '../../admin'))['refused'];
        self::assertNull($refused, 'it is escaped, so it stays one name and leads nowhere else');
        self::assertStringEndsWith('/orders/..%2F..%2Fadmin.json', $this->sent[1]->url());
        self::assertSame('question_not_named', $this->readOut($this->source, 'returns', new Wanted('one', key: '1'))['refused']?->detail);
    }

    /** A report that is ordered, looked for and taken from an address the provider made: ordered once, however often it is looked for. */
    #[Test]
    public function a_report_is_ordered_once_and_taken_when_it_is_ready(): void
    {
        $told = require base_path('tests/Fixtures/connect/_shape/shape_shop.php');
        $orders = $told['datasets']['orders'];
        $told['key'] = 'shape_reports';
        $told['datasets'] = ['orders' => [
            'report' => ['kind' => 'invented_reports', 'asks' => [
                'order' => ['method' => 'POST', 'path' => '/api/v2/reports', 'reading' => 'It writes a report and changes nothing: https://docs.shape-shop.example/reports', 'body' => ['since' => '{since}']],
                'look' => ['path' => '/api/v2/reports/{key}.json'],
                'address' => ['path' => '/api/v2/files/{key}.json'],
                'take' => ['host' => 'files.shape-shop.example', 'path' => '*', 'bare' => true, 'answer' => 'csv', 'packed' => 'gzip'],
            ]],
            'rows' => '', 'by' => ['kind' => 'changed'], 'zone' => 'Asia/Kuwait',
            'map' => ['key' => 'id', 'state' => ['is' => 'placed'], 'placed_at' => ['at', 'moment:Y-m-d H:i'], 'currency' => 'currency', 'total' => ['total', 'money']],
        ]];
        unset($told['messages'], $orders);
        $this->app->bind(Known::REPORT.'invented_reports', fn (): MakesAReport => new class implements MakesAReport
        {
            public function order(string $dataset, Wanted $wanted, array $settings): Call
            {
                return new Call("{$dataset}.order", 'POST', "{$settings['shop']}.shape-shop.example", '/api/v2/reports', [], ['since' => $wanted->since?->toIso8601ZuluString()]);
            }

            public function look(string $dataset, Reply $ordered): Call
            {
                return new Call("{$dataset}.look", 'GET', 'my-shop.shape-shop.example', "/api/v2/reports/{$ordered->body['number']}.json");
            }

            public function take(string $dataset, Reply $looked): ?Call
            {
                if (isset($looked->body['address'])) {
                    $at = parse_url($looked->body['address']);
                    parse_str($at['query'], $query);

                    return new Call("{$dataset}.take", 'GET', $at['host'], $at['path'], $query);
                }

                return ($looked->body['ready'] ?? false) ? new Call("{$dataset}.address", 'GET', 'my-shop.shape-shop.example', "/api/v2/files/{$looked->body['file']}.json") : null;
            }

            public function rows(string $dataset, Reply $taken): iterable
            {
                return Table::rows($taken->body);
            }
        });
        $folder = sys_get_temp_dir().'/wire-'.bin2hex(random_bytes(4));
        mkdir($folder);
        file_put_contents("{$folder}/shape_reports.php", '<?php return '.var_export($told, true).';');

        try {
            $this->app->instance(Manifests::class, new Manifests([new ShippedManifests($folder)]));
            $manifest = Manifest::of($told);
            [, $source] = $this->connected($manifest, $this->ours);
            $this->provider($manifest, [
                'orders.order' => [Http::response(['number' => 'r1'])],
                'orders.look' => [Http::response(['ready' => false]), Http::response(['ready' => true, 'file' => 'f1'])],
                'orders.address' => [Http::response(['address' => 'https://files.shape-shop.example/a/b.gz?sig=x%2Fy'])],
                'orders.take' => [Http::response((string) gzencode("id,at,currency,total\n9,2026-12-22 10:00,KWD,1.250\n"), 200, ['Content-Type' => 'application/octet-stream'])],
            ]);
            $wanted = new Wanted('incremental', since: CarbonImmutable::parse('2026-12-22'));
            $first = $this->readOut($source, 'orders', $wanted);
            self::assertSame('report_not_ready', $first['refused']?->detail);
            self::assertTrue($first['refused']->mayPass());
            $second = $this->readOut($source, 'orders', new Wanted('incremental', since: $wanted->since, cursor: array_last($first['pages'])->cursor));
            self::assertNull($second['refused'], (string) $second['refused']?->getMessage());
            self::assertSame(['9'], $this->keys($second['pages']));
            self::assertSame('1.250', array_last($second['pages'])->rows[0]->values['total']);
            self::assertSame(['/api/v2/reports', '/api/v2/reports/r1.json', '/api/v2/reports/r1.json', '/api/v2/files/f1.json', '/a/b.gz'], array_map(static fn (Request $one): string => (string) parse_url($one->url(), PHP_URL_PATH), $this->sent));
            // The address of the file is the right to it; ours stays here.
            self::assertSame([], array_last($this->sent)->header('X-Shop-Token'));

            // Packed small and huge once opened.
            $this->provider($manifest, ['orders.order' => [Http::response(['number' => 'r1'])], 'orders.look' => [Http::response(['ready' => true, 'file' => 'f1'])], 'orders.address' => [Http::response(['address' => 'https://files.shape-shop.example/a/b.gz?sig=x'])], 'orders.take' => [Http::response((string) gzencode(str_repeat('0', 12_000_000)), 200, ['Content-Type' => 'application/octet-stream'])]]);
            self::assertSame('too_large', $this->readOut($source, 'orders', $wanted)['refused']?->detail);
        } finally {
            unlink("{$folder}/shape_reports.php");
            rmdir($folder);
        }
    }

    #[Test]
    public function what_stands_in_an_account_is_found_and_belongs_to_nobody(): void
    {
        $look = app(FirstLook::class);
        $account = ConnectAccount::query()->withoutLegalEntityScope()->find($this->source->connect_account_id);
        self::assertSame('Invented shop', $look->name($account));
        self::assertSame(['read_orders', 'read_products'], $look->rights($account));
        self::assertEquals([new FoundSource('store', '9001', 'Invented shop', 'KWD', 'Asia/Kuwait', true)], $look->sources($account));

        $ads = $this->shape('shape_ads');
        [$account] = $this->connected($ads, $this->ours);
        $this->provider($ads);
        self::assertNull($look->rights($account), 'there is nowhere to ask');
        self::assertSame(['act-1' => 'KWD', 'act-2' => 'SAR'], array_column($look->sources($account), 'currency', 'key'));
        $this->provider($ads, ['sources' => [Http::response(['data' => []])]]);
        self::assertSame([], $look->sources($account));
    }

    /**
     * @param  list<Page>  $pages
     * @return list<string>
     */
    private function keys(array $pages): array
    {
        return array_merge(...array_map(static fn (Page $page): array => array_map(static fn (Row $row): string => $row->key, $page->rows), $pages));
    }

    /**
     * A source of an invented provider that differs from the one of its folder in some places.
     *
     * @param  array<string, mixed>  $changes
     * @param  array<string, list<mixed>>  $answers
     */
    private function told(string $shape, array $changes, array $answers): ConnectSource
    {
        static $nth = 0;
        $told = require base_path("tests/Fixtures/connect/_shape/{$shape}.php");

        foreach (['key' => 'changed_'.(++$nth)] + $changes as $place => $value) {
            data_set($told, $place, $value);
        }

        $manifest = Manifest::of($told);
        $this->app->instance(Manifests::class, new Manifests([new class($told) implements GivesManifests
        {
            /** @param  array<string, mixed>  $told */
            public function __construct(private readonly array $told) {}

            public function origin(): string
            {
                return ConnectAccount::SHIPPED;
            }

            public function all(?int $company = null): array
            {
                return [$this->told];
            }

            public function find(string $provider, ?int $version, int $company): ?array
            {
                return $provider === $this->told['key'] ? $this->told : null;
            }
        }]));
        [, $source] = $this->connected($manifest, $this->ours);
        $this->provider($manifest, $answers, folder: base_path("tests/Fixtures/connect/_shape/{$shape}"));

        return $source;
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private static function order(array $more = []): array
    {
        return $more + ['id' => 9, 'name' => '9', 'created_at' => '2026-12-22T09:00:00Z', 'updated_at' => '2026-12-22T09:05:00Z', 'state' => 'open', 'paid' => 'paid', 'currency' => 'KWD', 'total' => '9.000', 'goods' => ['food' => '4', 'other' => '5'], 'refs' => ['till' => 'A1'], 'test' => false, 'lines' => [['id' => 1, 'sku' => 'A', 'quantity' => 1, 'price_minor' => 900, 'total' => '9']]];
    }
}
