<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Domain\Intelligence\Audit\Link;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilitySwitches;
use App\Domain\Legal\Products\SoldAgainstFiles;
use App\Models\Jurisdiction;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsProductFiles;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * What is sold and in stock of a product, beside the files kept of it.
 *
 * The figures are the reports' own and are shown to whoever may see them there. What is added is that a
 * product goes where no file of it is in force, and that is said on the product, in the list of products
 * and by the audit of the books. Every name, number and place is invented.
 */
final class ProductTradeTest extends TestCase
{
    use KeepsProductFiles;
    use RefreshDatabase;

    private const CHECK = 'sold_without_a_product_file';

    private MirroredBooks $books;

    /** May read the centre, the sales and the stock. */
    private User $trader;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-07-15 09:00:00', 'Asia/Kuwait'));
        $this->startWithOneProduct();
        $this->books = (new MirroredBooks($this->company, 70000))->readEverything();
        $this->trader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::INVENTORY_VIEW], [(int) $this->company->id]);
    }

    #[Test]
    public function each_file_has_beside_it_what_was_sold_in_its_country_and_what_its_company_has(): void
    {
        $here = $this->registeredFile();
        $there = $this->registeredFile($this->there);
        $this->sell($this->books, ['KW' => '12', 'AE' => '4']);
        $this->sell($this->books, ['AE' => '1'], kind: 'out_refund');
        $this->sell($this->books, [null => '2']);
        $this->stock($this->company->id, '140');

        $answer = $this->ask($this->trader, 'GET', "products/{$this->product->id}")->assertOk();
        $files = array_column($answer->json('data.files'), 'trade', 'id');

        self::assertSame(['from' => '2025-07-16', 'to' => '2026-07-15', 'read_from' => null, 'withheld' => null, 'unread' => []], $answer->json('data.trade.sales'));
        self::assertSame(['12', '140', null], [$files[$here]['sold']['value'], $files[$here]['stock']['value'], $files[$here]['flag']]);
        self::assertSame(['3', '140', null], [$files[$there]['sold']['value'], $files[$there]['stock']['value'], $files[$there]['flag']], 'What came back is taken off.');
        self::assertSame([['KW', '12', null], ['AE', '3', null], [null, '2', null]], self::plain($answer->json('data.trade.countries')), 'and a customer without a country is in none.');

        $alone = $this->ask($this->trader, 'GET', "product-files/{$here}")->assertOk()->json('data.trade');
        self::assertSame(['12', '140'], [$alone['sold']['value'], $alone['stock']['value']], 'The page of the file says the same.');
    }

    #[Test]
    public function a_product_sold_where_no_file_is_in_force_is_flagged_on_its_page_and_in_the_list(): void
    {
        $oman = $this->market('OM', 'Oman', 'عُمان');
        $bloc = $this->place('EU', 'economic_bloc', 'BE');
        $this->place('FR', 'country', 'FR', $bloc);
        $lapsed = $this->registeredFile($oman, ['expires_on' => '2026-06-30']);
        $part = $this->registeredFile($this->place('AE-DU', 'emirate', 'AE', $this->there));
        $this->registeredFile($bloc);
        $this->registeredFile();
        $this->sell($this->books, ['KW' => '12', 'OM' => '9', 'AE' => '7', 'FR' => '3', 'SA' => '5', 'QA' => '6']);
        $this->sell($this->books, ['QA' => '6'], kind: 'out_refund');

        $page = $this->ask($this->trader, 'GET', "products/{$this->product->id}")->assertOk()->json('data.trade.countries');
        $flags = array_column(array_map(static fn (array $line): array => [$line['country']['code'], $line['flag'], $line['file']['id'] ?? null], $page), null, 0);

        self::assertSame(['OM', SoldAgainstFiles::NOT_IN_FORCE, $lapsed], $flags['OM']);
        self::assertSame(['AE', SoldAgainstFiles::ONLY_IN_PART, $part], $flags['AE'], 'The books do not say in which part of the country a customer is.');
        self::assertSame(['SA', SoldAgainstFiles::NO_FILE, null], $flags['SA']);
        self::assertSame([['KW', null, null], ['FR', null, null], ['QA', null, null]], [$flags['KW'], $flags['FR'], $flags['QA']], 'In force, in force for the whole bloc, and all of it given back.');

        $list = $this->ask($this->trader, 'GET', 'products')->assertOk()->json('data.0.sold_without');
        self::assertEqualsCanonicalizing(['OM', 'AE', 'SA'], array_column(array_column($list, 'country'), 'code'), 'Only what there is something to say about.');
        self::assertSame('2026-06-30', collect($list)->firstWhere('country.code', 'OM')['file']['expires_on']);

        // A service has nothing to register.
        $this->product->update(['product_type' => 'service']);
        self::assertSame([], $this->ask($this->trader, 'GET', 'products')->json('data.0.sold_without'));
    }

    #[Test]
    public function who_may_not_see_the_figures_is_told_what_opens_them_and_learns_nothing_from_the_rest(): void
    {
        $file = $this->registeredFile();
        $this->sell($this->books, ['KW' => '7419', 'SA' => '8527']);
        $this->stock($this->company->id, '6381');

        foreach (["products/{$this->product->id}", 'products', "product-files/{$file}", 'product-priorities'] as $path) {
            $answer = $this->ask($this->reader, 'GET', $path)->assertOk();

            foreach (['7419', '8527', '6381', '"SA"', SoldAgainstFiles::NO_FILE] as $told) {
                self::assertStringNotContainsString($told, (string) $answer->getContent(), $path);
            }
        }

        $page = $this->ask($this->reader, 'GET', "products/{$this->product->id}")->json('data.trade');
        self::assertStringContainsString('View finance', $page['sales']['withheld']['en']);
        self::assertStringContainsString('View inventory', $page['stock']['withheld']['en']);
        self::assertSame([], $page['countries']);
        self::assertNull($this->ask($this->reader, 'GET', 'products')->json('data.0.sold_without'), 'Not an empty list, which would say that there is nothing.');

        $storekeeper = $this->userWith([Permissions::LEGAL_VIEW, Permissions::INVENTORY_VIEW], [(int) $this->company->id]);
        $beside = $this->ask($storekeeper, 'GET', "products/{$this->product->id}")->json('data.files.0.trade');
        self::assertSame([null, '6381'], [$beside['sold'], $beside['stock']['value']]);
    }

    #[Test]
    public function books_that_were_never_read_say_so_and_are_not_nought(): void
    {
        $this->registeredFile();
        DB::table('sync_checkpoints')->whereIn('step_key', ['invoice_items', 'quants'])->delete();

        $answer = $this->ask($this->trader, 'GET', "products/{$this->product->id}")->assertOk();

        self::assertSame([(int) $this->company->id], array_column($answer->json('data.trade.sales.unread'), 'id'));
        self::assertSame(['unavailable', 'unavailable'], [$answer->json('data.files.0.trade.sold.state'), $answer->json('data.files.0.trade.stock.state')]);
        self::assertSame([null, null], [$answer->json('data.files.0.trade.sold.value'), $answer->json('data.files.0.trade.stock.value')]);
    }

    /** Whoever looks at one entity alone may not be told that another's file is missing: it may only be out of view. */
    #[Test]
    public function a_file_that_may_be_out_of_view_is_never_said_to_be_missing(): void
    {
        $second = $this->entityFor($this->otherCompany, 'Synthetic Second Trading', $this->there);
        $this->sell((new MirroredBooks($this->otherCompany, 90000))->readEverything(), ['AE' => '7']);
        $companies = [(int) $this->company->id, (int) $this->otherCompany->id];
        $both = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW, Permissions::REPORTS_VIEW_COMBINED], $companies);

        $seen = fn (string $more = ''): array => self::plain($this->ask($both, 'GET', "products/{$this->product->id}?companies=".implode(',', $companies).$more)
            ->assertOk()->json('data.trade.countries'));

        self::assertSame([['AE', '7', SoldAgainstFiles::NO_FILE]], $seen());
        self::assertSame([['AE', '7', SoldAgainstFiles::NO_FILE]], $seen('&entities='.$second->id));
        self::assertSame([['AE', '7', null]], $seen('&entities='.$this->entity->id), 'The figure stays, and nothing is said of a file.');
    }

    #[Test]
    public function another_company_and_another_account_are_neither_added_nor_named(): void
    {
        [, , , $beta, $betaFirst] = $this->seedTwoConnections();
        Product::query()->withoutCompanyScope()->create(['odoo_connection_id' => $beta->id, 'odoo_id' => $this->product->odoo_id, 'name' => 'Same number elsewhere', 'active' => true]);
        $file = $this->registeredFile();
        $this->sell($this->books, ['KW' => '12']);
        $this->sell((new MirroredBooks($this->otherCompany, 90000))->readEverything(), ['KW' => '7419', 'SA' => '8527']);
        $this->sell((new MirroredBooks($betaFirst, 70000))->readEverything(), ['KW' => '6381']);
        $this->stock($this->company->id, '140');
        $this->stock($this->otherCompany->id, '9999');

        $answer = $this->ask($this->trader, 'GET', "products/{$this->product->id}")->assertOk();

        self::assertSame([['KW', '12', null]], self::plain($answer->json('data.trade.countries')));
        self::assertSame('140', array_column($answer->json('data.files'), 'trade', 'id')[$file]['stock']['value']);

        foreach (['7419', '8527', '6381', '9999', 'Second Company'] as $foreign) {
            self::assertStringNotContainsString($foreign, (string) $answer->getContent());
        }
    }

    // ─── The audit of the books ───

    #[Test]
    public function the_audit_finds_what_was_sold_on_days_without_a_file_in_force(): void
    {
        $oman = $this->market('OM', 'Oman', 'عُمان');
        $this->registeredFile($oman, ['expires_on' => '2026-05-31']);
        $this->registeredFile($this->place('AE-DU', 'emirate', 'AE', $this->there));
        $this->registeredFile();
        $this->sell($this->books, ['KW' => '1', 'AE' => '1', 'SA' => '5', 'QA' => '6', 'OM' => '9'], '2026-05-10');
        $this->sell($this->books, ['QA' => '6'], '2026-05-12', 'out_refund');
        $this->sell($this->books, ['OM' => '3'], '2026-06-20');
        $this->sell($this->books, [null => '2'], '2026-06-20');
        $this->sell($this->books, ['SA' => '2'], '2026-06-20', product: $this->mirrored($this->company, 777));

        $found = $this->audited();
        $rows = array_column($found->evidence, null, 'condition');

        self::assertSame([CheckResult::FOUND, 2], [$found->status, $found->affected]);
        self::assertSame(['Synthetic cream 501', '2026-05-10', ['2026-05']], [$rows['no_file_for_the_country']['reference'], $rows['no_file_for_the_country']['date'], $rows['no_file_for_the_country']['months']]);
        self::assertSame(['Saudi Arabia', '1', '2026-05-10', '2026-05-10'], array_column($rows['no_file_for_the_country']['values'], 'value'));
        self::assertSame(['Oman', '1', '2026-06-20', '2026-06-20', '2026-05-31'], array_column($rows['no_file_in_force_on_the_day']['values'], 'value'), 'What was sold there in May was sold under a registration.');
        self::assertSame(['type' => Link::PRODUCT, 'id' => (int) $this->product->id], $rows['no_file_in_force_on_the_day']['link']);

        // Nobody is accused of what the records cannot tell: no country, a part of a country, a product nobody opened a file of.
        self::assertSame([1, 1, 1], array_column($found->unjudged, 'count'));
    }

    #[Test]
    public function the_audit_answers_this_only_to_who_may_read_both_the_books_and_the_files(): void
    {
        $this->registeredFile();
        $this->sell($this->books, ['SA' => '5'], '2026-05-10');
        $audit = app(BooksAudit::class);
        $scope = new AuditScope([(int) $this->company->id], DateRange::of('2026-01-01', '2026-06-30'));

        foreach ([[Permissions::LEGAL_VIEW], [Permissions::FINANCE_VIEW]] as $one) {
            $half = $this->userWith($one, [(int) $this->company->id]);
            self::assertNotContains(self::CHECK, $audit->readableBy($half));
            self::assertContains(self::CHECK, $audit->run($scope, $half, [self::CHECK])['withheld']);
        }

        self::assertSame([], $audit->run($scope, $this->trader, [self::CHECK])['withheld']);
        self::assertSame([self::CHECK], array_column($audit->run($scope, $this->trader, [self::CHECK])['findings'], 'check'));

        $stranger = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->otherCompany->id]);
        self::assertStringNotContainsString('Synthetic cream', json_encode($audit->run($scope, $stranger, [self::CHECK]), JSON_THROW_ON_ERROR));
    }

    /** One company's file is no answer for another's sales, in the audit no more than on the page. */
    #[Test]
    public function a_company_without_a_file_is_not_said_to_have_been_checked(): void
    {
        $this->registeredFile();
        $this->entityFor($this->otherCompany, 'Synthetic Second Trading', $this->there);
        $this->sell((new MirroredBooks($this->otherCompany, 90000))->readEverything(), ['SA' => '5'], '2026-05-10');

        $found = $this->audited((int) $this->otherCompany->id);

        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::NOT_CLASSIFIED], [$found->status, $found->code]);
    }

    #[Test]
    public function files_of_a_part_that_is_turned_off_are_held_against_nothing(): void
    {
        $this->registeredFile();
        $this->sell($this->books->readEverything(), ['SA' => '5'], '2026-05-10');
        self::assertSame(CheckResult::FOUND, $this->audited()->status);

        self::assertSame([], app(CapabilitySwitches::class)->decide(CapabilityRegister::PRODUCTS, false, $this->userWith([], isOwner: true), (int) $this->entity->id));

        $found = $this->audited();
        self::assertSame([CheckResult::NOT_CHECKED, CheckResult::SOURCE_NOT_HELD], [$found->status, $found->code]);
    }

    private function audited(?int $company = null): CheckResult
    {
        $audit = app(BooksAudit::class);

        return $audit->examine($audit->check(self::CHECK), new AuditScope([$company ?? (int) $this->company->id], DateRange::of('2026-01-01', '2026-06-30'), 10));
    }

    /** @param  array<string, string>  $quantities  by the country of the customer, and by nothing for one without */
    private function sell(MirroredBooks $books, array $quantities, string $day = '2026-06-20', string $kind = 'out_invoice', ?Product $product = null): void
    {
        foreach ($quantities as $country => $quantity) {
            $books->document($kind, null, $day, [
                'partner' => $books->partner('Fixture customer', ['country_code' => $country === '' ? null : $country]),
                'product' => (int) ($product ?? $this->product)->odoo_id,
                'quantity' => $quantity,
            ]);
        }
    }

    private function stock(int $company, string $quantity): void
    {
        DB::table('inventory_balances')->insert([
            'odoo_connection_id' => $this->connection->id, 'odoo_id' => 60000 + $company, 'company_id' => $company, 'synced_at' => now(),
            'product_id' => $this->product->id, 'product_odoo_id' => $this->product->odoo_id, 'location_odoo_id' => 8,
            'location_usage' => 'internal', 'quantity' => $quantity, 'value' => '1', 'currency_code' => 'KWD',
        ]);
    }

    private function place(string $code, string $level, string $country, ?Jurisdiction $within = null): Jurisdiction
    {
        return Jurisdiction::query()->create([
            'code' => $code, 'level' => $level, 'country_code' => $country, 'name' => 'Place '.$code, 'name_ar' => 'مكان '.$code,
            'coverage_status' => 'active', 'is_active' => true, 'parent_id' => $within?->id,
        ]);
    }

    /**
     * @param  list<array<string, mixed>>  $lines
     * @return list<array{0: string|null, 1: string|null, 2: string|null}>
     */
    private static function plain(array $lines): array
    {
        return array_map(static fn (array $line): array => [$line['country']['code'] ?? null, $line['quantity']['value'], $line['flag']], $lines);
    }
}
