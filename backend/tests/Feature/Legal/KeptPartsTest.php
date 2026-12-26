<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\ControlTower;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tower\KeptParts;
use App\Domain\Legal\Tower\ReadinessForAudit;
use App\Domain\Legal\Tower\RestsOn;
use App\Domain\Legal\Tower\TaxInScope;
use App\Domain\Legal\Tower\TowerScope;
use App\Domain\Money\Money;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CompanyTaxSetting;
use App\Models\Jurisdiction;
use App\Models\LegalAccountingEntry;
use App\Models\LegalEntity;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Cache\Events\KeyWritten;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\LinksALegalEntity;
use Tests\Support\WritesDatedLegalRecords;
use Tests\TestCase;

/** What is kept of a company's taxes and its readiness for an audit: for whom, until what changes, and never for longer. */
final class KeptPartsTest extends TestCase
{
    use BuildsAnApprovedRule, LinksALegalEntity, RefreshDatabase, WritesDatedLegalRecords;

    /** What the parts read that is copied from Odoo, whose version the copying moves. */
    private const COPIED = [
        'accounting_accounts', 'accounting_entry_lines', 'accounting_entries', 'currencies', 'currency_rates', 'fiscal_positions', 'invoice_items', 'invoice_taxes', 'invoices',
        'partners', 'payments', 'product_categories', 'products', 'taxes', 'journals',
    ];

    /** What the key names in another way than by the versions of its rows. */
    private const NAMED_OTHERWISE = ['companies', 'legal_entities', 'audit_logs', 'sync_checkpoints', 'odoo_capabilities', 'odoo_connections'];

    private Company $first;

    private Company $second;

    private Jurisdiction $place;

    private LegalRuleVersion $rule;

    private LegalEntity $here;

    private LegalEntity $there;

    private User $reader;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-15 09:00:00');
        $this->seedPermissions();
        [, $this->first, $this->second] = $this->seedCompanies();
        $this->place = Jurisdiction::query()->create([
            'code' => 'ZZ', 'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Place ZZ', 'name_ar' => 'مكان ZZ', 'timezone' => 'Asia/Kuwait',
        ]);
        $this->rule = $this->approvedRule($this->place, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent']);
        $this->here = $this->legalEntity($this->first, ['country_code' => 'ZZ', 'jurisdiction_id' => $this->place->id]);
        $this->there = $this->legalEntity($this->second, ['country_code' => 'ZZ', 'jurisdiction_id' => $this->place->id]);
        $this->reader = $this->holderOf(array_keys(Permissions::catalogue()));
    }

    /** @param list<string> $permissions */
    private function holderOf(array $permissions): User
    {
        return $this->userWith($permissions, [(int) $this->first->id, (int) $this->second->id]);
    }

    /** As one request after another sees it. */
    private function scope(?User $reader = null): TowerScope
    {
        app()->forgetScopedInstances();
        $reader = ($reader ?? $this->reader)->fresh();
        app(CompanyContext::class)->resolve($reader, $reader->companies->map(static fn (Company $one): int => (int) $one->id)->all());
        app(LegalEntityContext::class)->resolveAll($reader);

        return TowerScope::read(CarbonImmutable::now(), $reader, $reader->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE));
    }

    /** @return array<int, string> */
    private function rests(?User $reader = null): array
    {
        $scope = $this->scope($reader);

        return app(RestsOn::class)->of($scope);
    }

    /** @return array{tax: array<string, mixed>, readiness: array<string, mixed>} */
    private function kept(?User $reader = null): array
    {
        $scope = $this->scope($reader);

        return ['tax' => app(KeptParts::class)->tax($scope), 'readiness' => app(KeptParts::class)->readiness($scope)];
    }

    /** @param Closure(): mixed $change */
    private function assertMoves(string $what, Closure $change, bool $here = true, bool $there = false): void
    {
        $before = $this->rests();
        $change();
        $after = $this->rests();

        self::assertSame($here, $before[$this->here->id] !== $after[$this->here->id], "{$what}: the company it is about");
        self::assertSame($there, $before[$this->there->id] !== $after[$this->there->id], "{$what}: the other company");
    }

    #[Test]
    public function what_is_kept_is_told_again_as_it_was_and_says_since_when(): void
    {
        $this->accountingPeriod($this->first, '2026-11-01', '2026-11-30');
        $first = $this->kept();
        $this->travel(5)->minutes();
        $again = $this->kept();

        self::assertEquals($first, $again);
        self::assertSame('2026-12-15T09:00:00+00:00', CarbonImmutable::parse($again['tax']['worked_out_at'])->utc()->toIso8601String());
        self::assertSame($again['tax']['worked_out_at'], $again['tax']['recorded']->meta['worked_out_at']);
        self::assertSame($again['readiness']['worked_out_at'], $again['readiness']['figure']->meta['worked_out_at']);

        // And it is what is worked out where nothing is kept.
        $scope = $this->scope();
        $tax = app(TaxInScope::class)->of($scope, $scope->entities->map(static fn (LegalEntity $one): array => app(TaxInScope::class)->twoOf($one, $scope))->all());
        self::assertEquals($tax['recorded']->withMeta(['worked_out_at' => $again['tax']['worked_out_at']]), $again['tax']['recorded']);

        // Nothing is told for longer than this, whatever says that nothing changed.
        $this->travel(KeptParts::SECONDS)->seconds();
        self::assertNotSame($first['tax']['worked_out_at'], $this->kept()['tax']['worked_out_at']);
    }

    #[Test]
    public function only_plain_data_is_kept_and_nothing_a_reader_could_be_known_by(): void
    {
        $written = [];
        Event::listen(static function (KeyWritten $kept) use (&$written): void {
            if (str_starts_with($kept->key, 'legal-kept:')) {
                $written[$kept->key] = $kept->value;
            }
        });
        $this->kept();

        self::assertCount(4, $written, 'two parts of two companies');
        array_walk_recursive($written, static fn (mixed $value) => self::assertTrue($value === null || is_scalar($value)));
        self::assertStringNotContainsString($this->here->name, json_encode(array_keys($written), JSON_THROW_ON_ERROR));
        self::assertStringNotContainsString($this->reader->email, json_encode($written, JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function a_figure_comes_out_of_what_is_kept_as_it_went_in(): void
    {
        foreach ([
            Metric::ok(Money::of('12.345', 'KWD'), ['a' => ['b' => 1]]),
            Metric::ok(BigDecimal::of('0.10'), ['method' => 'x']),
            Metric::ok(7),
            Metric::unavailable('not_yet_measured', 'Not measured.'),
        ] as $figure) {
            $plain = $figure->toKept();
            array_walk_recursive($plain, static fn (mixed $value) => self::assertTrue($value === null || is_scalar($value)));
            self::assertSame($figure->jsonSerialize(), Metric::fromKept(json_decode(json_encode($plain, JSON_THROW_ON_ERROR), true, 512, JSON_THROW_ON_ERROR))->jsonSerialize());
        }
    }

    /** Written straight into the tables, as a job, an import or a repair can: no model, no time stamp and no audit entry. */
    #[Test]
    public function whatever_is_written_about_a_company_and_by_whoever_moves_that_company_and_no_other(): void
    {
        $duty = $this->duty($this->here, $this->place, null, '2027-01-10');
        $period = $this->accountingPeriod($this->first, '2026-11-01', '2026-11-30');

        $this->assertMoves('nothing', static fn () => null, here: false);
        $this->assertMoves('a fact', fn () => DB::table('legal_entity_facts')->insert(['legal_entity_id' => $this->here->id, 'fact_key' => LegalFactKey::MARKET, 'value' => '{"country":"ZZ"}', 'provenance' => 'asserted', 'effective_from' => '2026-01-01']));
        $this->assertMoves('a duty', static fn () => DB::table('legal_obligations')->where('id', $duty->id)->update(['due_on' => '2027-01-11']));
        $this->assertMoves('a duty written over with what it was', static fn () => DB::table('legal_obligations')->where('id', $duty->id)->update(['due_on' => '2027-01-11']));
        $this->assertMoves('a period of the books', static fn () => DB::table('legal_closing_periods')->where('id', $period->id)->update(['period_end' => '2026-11-29']));
        $this->assertMoves('a sensitive account', fn () => DB::table('legal_book_sensitive_accounts')->insert(['legal_entity_id' => $this->here->id, 'account' => '6100', 'by_code' => true, 'name' => 'Pay', 'marked_at' => now()]));
        $this->assertMoves('the company itself', fn () => DB::table('legal_entities')->where('id', $this->here->id)->update(['name' => 'Another name']));
        $this->assertMoves('the company in Odoo behind it', fn () => DB::table('companies')->where('id', $this->first->id)->update(['currency_code' => 'USD']));
        $this->assertMoves('what an employee of its AI office did', fn () => AuditLog::query()->create(['action' => 'workforce.order.given', 'legal_entity_id' => $this->here->id, 'created_at' => now()]), here: false);
        $this->assertMoves('a file made of what is recorded', fn () => AuditLog::query()->create(['action' => 'export.created', 'legal_entity_id' => $this->here->id, 'created_at' => now()]), here: false);
        $this->assertMoves('an entry of its trail', fn () => AuditLog::query()->create(['action' => 'legal.fixture', 'legal_entity_id' => $this->here->id, 'created_at' => now()]));
        $this->assertMoves('somebody let in or out', fn () => DB::table('user_legal_entity_access')->insert(['user_id' => $this->reader->id, 'legal_entity_id' => $this->here->id]), there: true);
    }

    #[Test]
    public function the_law_a_rate_and_a_setting_move_every_company(): void
    {
        $every = fn (string $what, Closure $change) => $this->assertMoves($what, $change, there: true);

        $every('a rule', fn () => DB::table('legal_rules')->where('id', $this->rule->legal_rule_id)->update(['updated_at' => now()]));
        $every('a setting', static fn () => DB::table('app_settings')->insert(['key' => 'legal.fixture', 'value' => '1']));
        $every('a place', fn () => DB::table('jurisdictions')->where('id', $this->place->id)->update(['timezone' => 'Asia/Dubai']));
    }

    #[Test]
    public function the_books_move_the_companies_of_their_own_account_when_they_are_read_again(): void
    {
        $this->assertMoves('a step of reading them', function (): void {
            DB::table('sync_checkpoints')->insert(['odoo_connection_id' => $this->first->odoo_connection_id, 'model' => 'account.move', 'step_key' => 'fixture', 'last_success_at' => now()]);
        }, there: $this->first->odoo_connection_id === $this->second->odoo_connection_id);
        $this->assertMoves('what Odoo can answer', function (): void {
            DB::table('odoo_capabilities')->insert(['odoo_connection_id' => $this->first->odoo_connection_id, 'model' => 'account.fixture']);
        }, there: $this->first->odoo_connection_id === $this->second->odoo_connection_id);
    }

    #[Test]
    public function the_next_day_is_another_question(): void
    {
        $this->assertMoves('a day', fn () => $this->travelTo('2026-12-16 09:00:00'), there: true);
    }

    #[Test]
    public function two_readers_share_a_part_only_as_one_and_the_same_reader(): void
    {
        $theirs = $this->rests();
        $colleague = $this->holderOf(array_keys(Permissions::catalogue()));
        self::assertSame([], array_intersect($theirs, $this->rests($colleague)), 'somebody else is told what was kept for the first');

        // A permission taken away is not outlived by what was kept with it.
        $lesser = $this->rests($colleague);
        $colleague->permissionOverrides()->detach(DB::table('permissions')->where('key', Permissions::TAX_VIEW_EXPOSURE)->value('id'));
        self::assertSame([], array_intersect($lesser, $this->rests($colleague)));

        // Nor is a company.
        $both = $this->rests($colleague);
        $colleague->companies()->detach($this->second->id);
        $one = $this->rests($colleague);
        self::assertArrayNotHasKey($this->there->id, $one);
        self::assertNotContains($one[$this->here->id], $both);
    }

    #[Test]
    public function what_is_kept_is_not_told_to_whoever_may_no_longer_see_the_taxes(): void
    {
        $this->kept();
        $this->reader->permissionOverrides()->detach(DB::table('permissions')->whereIn('key', [Permissions::TAX_VIEW_EXPOSURE, Permissions::FINANCE_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE])->pluck('id')->all());
        $told = $this->kept()['tax'];

        self::assertSame(['not_permitted', 'not_permitted'], [$told['estimated']->jsonSerialize()['reason'], $told['recorded']->jsonSerialize()['reason']]);
    }

    /** A table nobody named here is one whose change would be told too late. */
    #[Test]
    public function every_table_the_two_parts_read_is_named_in_what_they_rest_on(): void
    {
        $this->duty($this->here, $this->place, $this->rule, '2027-01-10');
        $this->accountingPeriod($this->first, '2026-11-01', '2026-11-30');
        $this->letter($this->here);
        $this->paper($this->here, '2027-02-01');
        $scope = $this->scope();
        $read = [];
        DB::listen(static function ($query) use (&$read): void {
            preg_match_all('/(?:from|join) "([a-z_]+)"/', $query->sql, $found);
            $read = [...$read, ...$found[1]];
        });

        foreach ($scope->entities as $entity) {
            app(TaxInScope::class)->twoOf($entity, $scope);
            app(ReadinessForAudit::class)->ofOne($entity, $scope);
        }

        $named = array_map(
            static fn (string $class): string => (new $class)->getTable(),
            [...RestsOn::OF_A_COMPANY, ...RestsOn::OF_ITS_BOOKS, ...RestsOn::OF_EVERYBODY, LegalAccountingEntry::class],
        );
        // Who may see what is in the key by what it comes to, for this reader.
        $rights = [
            'permissions', 'permission_user', 'permission_role', 'roles', 'user_company_access', 'user_company_permissions',
            // Asked only for whether this person enters the office of a group, whose requests are no part of one company.
            'workforce_offices',
        ];

        self::assertNotSame([], $read);
        self::assertSame([], array_values(array_diff(array_unique($read), $named, self::COPIED, self::NAMED_OTHERWISE, $rights)));
        self::assertContains((new CompanyTaxSetting)->getTable(), $named);
    }

    #[Test]
    public function every_list_names_records_that_carry_what_they_are_listed_by(): void
    {
        foreach ([[RestsOn::OF_A_COMPANY, 'legal_entity_id'], [RestsOn::OF_ITS_BOOKS, 'company_id'], [RestsOn::OF_EVERYBODY, 'id']] as [$classes, $column]) {
            foreach ($classes as $class) {
                self::assertTrue(is_subclass_of($class, Model::class) && DB::getSchemaBuilder()->hasColumn((new $class)->getTable(), $column), "{$class} has no {$column}");
            }
        }
    }

    #[Test]
    public function the_morning_works_out_no_year_of_books_and_no_state_of_affairs(): void
    {
        $scoped = $this->scope();
        $asked = [];
        DB::listen(static function ($query) use (&$asked): void {
            $asked[] = $query->sql;
        });
        $whole = app(ControlTower::class)->figures(null, true, null, $scoped->reader);
        $of = static fn (array $asked, string $table): int => count(array_filter($asked, static fn (string $sql): bool => str_contains($sql, "\"{$table}\"")));
        self::assertGreaterThan(0, $of($asked, 'legal_tax_credits') + $of($asked, 'supply_classifications'));

        $scoped = $this->scope();
        $asked = [];
        $brief = app(ControlTower::class)->figures(null, true, null, $scoped->reader, whole: false);

        self::assertSame(0, $of($asked, 'legal_tax_credits') + $of($asked, 'supply_classifications'));
        self::assertEquals($whole['attention'], $brief['attention'], 'what wants somebody is another list');
        self::assertSame('unavailable', $brief['figures']['tax_recorded']->jsonSerialize()['state'], 'a figure nobody asked for says a number');
    }
}
