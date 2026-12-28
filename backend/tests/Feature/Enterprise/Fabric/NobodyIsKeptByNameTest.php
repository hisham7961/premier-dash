<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Fabric;

use App\Domain\Access\Permissions as P;
use App\Domain\Connect\Manifest\FieldTold;
use App\Domain\Connect\Reading\Words;
use App\Domain\Fabric\Contracts\Row;
use App\Domain\Fabric\Datasets\Datasets;
use App\Domain\Fabric\Datasets\Read;
use App\Domain\Fabric\Intake\Persons;
use App\Domain\Platform\EncryptedAtRest;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\FabricWorld;
use Tests\TestCase;

/** A person is a digest one company can make, whatever a source sends along. Everybody and every number here is invented. */
final class NobodyIsKeptByNameTest extends TestCase
{
    use FabricWorld;
    use RefreshDatabase;

    private const NAME = 'Zubaida Inventson';

    private const EMAIL = 'zubaida.inventson@mail.example';

    private const PHONE = '+965 5000 7788';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-03-10 09:00:00');
        $this->openTheFabric([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_BANK_DETAILS]);
    }

    #[Test]
    public function one_person_is_one_in_a_company_however_written_and_somebody_else_in_the_next(): void
    {
        self::assertSame($this->customer('A.Person@Mail.Example '), $this->customer('a.person@mail.example'));
        $persons = $this->app->make(Persons::class);
        $phone = fn (string $value): string => $persons->digest((int) $this->ours->id, 'phone', $value);
        self::assertSame('KW', $this->ours->country_code);
        self::assertCount(1, array_unique(array_map($phone, ['+965 5000 7788', '0096550007788', '50007788', '965-5000-7788', '٥٠٠٠٧٧٨٨'])));
        self::assertNotSame($this->customer(self::EMAIL), $this->customer(self::EMAIL, $this->theirs));
        self::assertNotSame($phone('50007788'), $phone('50007789'));
        self::assertMatchesRegularExpression('/^e[0-9a-f]{64}$/', $this->customer(self::EMAIL));
    }

    #[Test]
    public function a_number_of_a_shop_is_somebody_only_in_that_shop(): void
    {
        $order = $this->order(values: ['customer' => $this->customer('1001')]);
        $this->takeIn($this->shop, 'orders', $order);
        $this->takeIn($this->other, 'orders', $order);
        self::assertNotSame($this->fact($this->shop, 'orders', '1001')->customer, $this->fact($this->other, 'orders', '1001')->customer);
        self::assertStringStartsWith('s', $this->fact($this->shop, 'orders', '1001')->customer);
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $order));

        // One address is one customer in both shops of the company.
        $order = $this->order('1002', values: ['customer' => $this->customer(self::EMAIL)]);
        $this->takeIn($this->shop, 'orders', $order);
        $this->takeIn($this->other, 'orders', $order);
        self::assertSame($this->fact($this->shop, 'orders', '1002')->customer, $this->fact($this->other, 'orders', '1002')->customer);
    }

    #[Test]
    public function a_person_in_clear_is_turned_down_and_the_database_would_not_take_one_either(): void
    {
        foreach ([self::NAME, self::EMAIL, '50007788', str_repeat('a', 64)] as $clear) {
            $taken = $this->takeIn($this->shop, 'orders', $this->order(values: ['customer' => $clear]));
            self::assertSame([['key' => '1001', 'why' => 'person_in_clear', 'field' => 'customer']], $taken->refused);
        }

        $this->takeIn($this->shop, 'orders', $this->order());
        $this->expectException(QueryException::class);
        DB::table('fabric_orders')->where('legal_entity_id', $this->ours->id)->update(['customer' => 'Zubaida']);
    }

    /** A page that puts a person into every place it finds. */
    #[Test]
    public function a_hostile_page_leaves_no_trace_of_a_person(): void
    {
        $note = 'Call '.self::PHONE.' or 50007788 or write to '.self::EMAIL;
        $page = [
            new Row('1', CarbonImmutable::parse('2026-03-02T10:00:00Z'), [
                'placed_at' => '2026-03-02T09:00:00Z', 'state' => 'cancelled', 'total' => '1', 'currency' => 'KWD', 'cancel_reason' => $note, 'coupon' => self::EMAIL, 'city' => self::PHONE, 'came_campaign' => 'mailto:'.self::EMAIL,
                'refs' => ['invoice' => self::EMAIL, self::EMAIL => '1'], 'customer_name' => self::NAME, 'billing_address' => ['name' => self::NAME, 'phone' => self::PHONE], 'note' => $note,
            ], ['order_lines' => [['key' => 'a', 'quantity' => 1, 'name' => 'Engraved for '.self::EMAIL, 'message' => self::NAME]]]),
            new Row(self::EMAIL, null, ['placed_at' => '2026-03-02T09:00:00Z', 'state' => 'placed', 'total' => '1']),
            new Row('3', null, ['placed_at' => self::NAME, 'state' => self::NAME, 'total' => self::PHONE]),
        ];
        $taken = $this->takeIn($this->shop, 'orders', $page);
        $this->takeIn($this->shop, 'search_days', new Row('q', null, ['on_day' => '2026-03-02', 'query' => 'who is 5000 7788', 'page' => '/find?mail='.self::EMAIL]));
        $this->takeIn($this->shop, 'work_items', new Row('w', null, ['project_key' => 'p', 'kind' => 'issue', 'state' => 'open', 'made_at' => '2026-03-02T09:00:00Z', 'title' => $note, 'labels' => [self::EMAIL, 'urgent']]));
        self::assertSame(1, $taken->fresh);

        $all = json_encode([$taken->refused, ...array_map(static fn (string $table): array => DB::select("select * from {$table}"), $this->tables())], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

        foreach ([self::NAME, 'Zubaida', 'zubaida', 'inventson', '7788', '50007788'] as $trace) {
            self::assertStringNotContainsString($trace, $all);
        }

        self::assertStringContainsString('urgent', $all);
        self::assertStringContainsString('Engraved for', $all);
    }

    #[Test]
    public function no_column_of_the_facts_is_made_for_a_person(): void
    {
        foreach ([...$this->tables(), 'fabric_person_keys', 'fabric_keep_rules'] as $table) {
            self::assertSame([], preg_grep('/(?:^|_)(?:email|e_mail|phone|mobile|address|street|recipient|buyer|customer_name|person_name|first_name|last_name|message|note|ip|payload|raw)(?:_|$)/', Schema::getColumnListing($table)), $table);
        }

        foreach (Datasets::all() as $set) {
            foreach ([$set, ...array_values($set->children)] as $one) {
                self::assertSame([], preg_grep('/email|phone|address|^note|^message|recipient/', array_keys($one->fields)), $one->key);
            }
        }
    }

    #[Test]
    public function the_text_of_a_bank_is_sealed_left_out_and_opened_with_a_right_of_its_own(): void
    {
        $text = 'TRF FROM INVENTED TRADING CO';
        $row = static fn (string $about): Row => new Row('m1', null, ['state' => 'booked', 'booked_on' => '2026-03-02', 'amount' => '30', 'kind' => 'transfer', 'about' => $about]);
        $this->takeIn($this->shop, 'movements', $row($text));
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'movements', $row($text)));
        self::assertStringNotContainsString('INVENTED TRADING', json_encode([DB::table('fabric_records')->where('legal_entity_id', $this->ours->id)->get(), $this->fact($this->shop, 'movements', 'm1')], JSON_THROW_ON_ERROR));
        $id = (int) $this->fact($this->shop, 'movements', 'm1')->id;

        $this->unattended($this->ours, function () use ($id, $text): void {
            $read = Read::of('movements', [(int) $this->ours->id])->sole();
            self::assertArrayNotHasKey('about', $read->getAttributes());
            self::assertSame([$id => $text], Read::wordsOfTheBank([(int) $this->ours->id], [$id], $this->insider));
            self::assertSame([], Read::wordsOfTheBank([(int) $this->theirs->id], [$id], $this->insider));
            $this->expectException(AuthorizationException::class);
            Read::wordsOfTheBank([(int) $this->ours->id], [$id], User::factory()->create());
        });
    }

    #[Test]
    public function with_another_key_of_the_platform_a_customer_stays_who_they_were(): void
    {
        $order = fn (): Row => $this->order(values: ['customer' => $this->customer(self::EMAIL)]);
        $this->takeIn($this->shop, 'orders', $order());
        $this->takeIn($this->shop, 'movements', new Row('m1', null, ['state' => 'booked', 'booked_on' => '2026-03-02', 'amount' => '30', 'kind' => 'transfer', 'about' => 'Invented text']));
        $before = $this->customer(self::EMAIL);

        $old = config('app.key');
        config(['app.previous_keys' => [$old], 'app.key' => 'base64:'.base64_encode(random_bytes(32))]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstances();
        $this->app->make(EncryptedAtRest::class)->run(true);
        config(['app.previous_keys' => []]);
        $this->app->forgetInstance('encrypter');
        Crypt::clearResolvedInstances();
        $this->app->forgetInstance(Persons::class);

        self::assertSame($before, $this->customer(self::EMAIL));
        $this->assertTaken(['same' => 1], $this->takeIn($this->shop, 'orders', $order()));
    }

    /** @return list<string> */
    private function tables(): array
    {
        $tables = ['fabric_records'];

        foreach (Datasets::all() as $set) {
            $tables = [...$tables, $set->table(), ...array_map(static fn ($part): string => $part->table(), array_values($set->children))];
        }

        return $tables;
    }

    #[Test]
    public function a_dash_a_nought_or_a_word_for_nobody_is_nobody(): void
    {
        $persons = $this->app->make(Persons::class);
        $id = (int) $this->ours->id;

        foreach (['phone' => ['n/a', '-', '0', '000', 'none', '12345', '0000000', '+965', 'لا يوجد'], 'email' => ['', '-', '@', 'none', 'a@b', 'n/a'], 'account' => ['', '-', '0000', 'n/a'], 'number' => ['0', '-', 'Guest', 'زائر'], 'customer' => ['0', 'N/A', '--', '@']] as $kind => $values) {
            foreach ($values as $value) {
                self::assertNull($persons->digest($id, $kind, $value), "{$kind} {$value}");
            }
        }

        // In the way a source is read, an order of nobody has nobody.
        $words = new Words($persons, $id, 'UTC');
        $told = FieldTold::read(Datasets::get('orders')->fields['customer'], ['phone', 'person:phone']);
        self::assertNull($words->read($told, 'n/a', null));
        self::assertNotNull($words->read($told, '50007788', null));
    }

    #[Test]
    public function a_telephone_number_is_the_same_with_the_nought_that_is_dialled_only_at_home(): void
    {
        $persons = $this->app->make(Persons::class);
        $all = array_map(fn (string $value): ?string => $persons->digest((int) $this->ours->id, 'phone', $value), ['+966 0 55 123 4567', '+966 55 123 4567', '00966551234567', '٠٠٩٦٦٥٥١٢٣٤٥٦٧']);
        self::assertCount(1, array_unique($all));
        self::assertSame('t', $all[0][0]);
    }

    #[Test]
    public function somebody_is_taken_out_however_the_address_or_the_number_is_written(): void
    {
        $account = 'KW81CBKU0000000000001234560101';
        $this->takeIn($this->shop, 'search_days', new Row('q', null, ['on_day' => '2026-03-02', 'page' => '/thanks?email=zubaida%40mail.example&tel=%2B96550007788&n=zubaida＠mail.example&t=0096550007788&w=%2540x']));
        $this->takeIn($this->shop, 'orders', $this->order('1', values: ['city' => '00965 5000 7788', 'came_campaign' => '%2B965%205000%207788', 'cancel_reason' => 'Return it to '.$account, 'refs' => ['call' => '00965 5000 7788', 'parcel' => '0096512345678X']]));
        $this->takeIn($this->shop, 'payouts', new Row('p', null, ['state' => 'paid', 'made_on' => '2026-03-02', 'amount' => '5', 'account_hint' => $account, 'reference' => 'To '.$account]));
        $this->takeIn($this->shop, 'payouts', new Row('q', null, ['state' => 'paid', 'made_on' => '2026-03-02', 'amount' => '5', 'account_hint' => '•••• 0101']));
        $this->takeIn($this->shop, 'freights', new Row('f', null, ['mode' => 'sea', 'state' => 'planned', 'booked_on' => '2026-03-02', 'declaration' => '2026-1234567890']));

        $all = json_encode(array_map(static fn (string $table): array => DB::select("select * from {$table}"), $this->tables()), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        foreach (['zubaida', '7788', 'CBKU', 'cbku', '1234567890'] as $trace) {
            self::assertStringNotContainsString($trace, $all);
        }

        self::assertSame(['0101', '0101', '567890'], [$this->fact($this->shop, 'payouts', 'p')->account_hint, trim($this->fact($this->shop, 'payouts', 'q')->account_hint, '_'), $this->fact($this->shop, 'freights', 'f')->declaration]);
        self::assertStringContainsString('0096512345678X', $all);
    }

    #[Test]
    public function a_number_somebody_is_reached_by_is_no_number_of_a_thing(): void
    {
        $event = static fn (string $key, string $of): Row => new Row($key, null, ['process' => 'chat', 'case_key' => $of, 'activity' => 'asked', 'at' => '2026-03-02T09:00:00Z']);

        foreach (['+96550007788', 'zubaida%40mail.example', '00965 5000 7788', 'chat|+965 5000 7788'] as $said) {
            self::assertSame([['key' => null, 'why' => 'key_not_usable', 'field' => 'key']], $this->takeIn($this->shop, 'case_events', $event($said, '1'))->refused);
            self::assertSame([['key' => '1', 'why' => 'key_not_usable', 'field' => 'case_key']], $this->takeIn($this->shop, 'case_events', $event('1', $said))->refused);
        }

        self::assertSame([], $this->takeIn($this->shop, 'case_events', $event('0096512345678', 'A+1'))->refused);
    }
}
