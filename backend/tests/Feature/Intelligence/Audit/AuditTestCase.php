<?php

declare(strict_types=1);

namespace Tests\Feature\Intelligence\Audit;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Intelligence\Audit\AuditScope;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\CheckResult;
use App\Models\AccountingAccount;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\OdooConnection;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\MirroredBooks;
use Tests\TestCase;

/**
 * Two Odoo accounts whose ids collide, a clock that stands still, and one check at a time.
 *
 * `$home` keeps its books in dinars and `$other` belongs to a second account that numbers its
 * records from the same place. A check that joins on an Odoo id alone therefore fails here before
 * it fails in front of an owner with two databases.
 */
abstract class AuditTestCase extends TestCase
{
    use RefreshDatabase;

    protected const NOW = '2026-07-15 09:00:00';

    protected OdooConnection $connection;

    /** In dinars, three decimals. */
    protected Company $home;

    /** In dirhams, in the same Odoo account as `$home`. */
    protected Company $sister;

    /** In another Odoo account, with the same Odoo ids. */
    protected Company $other;

    protected MirroredBooks $books;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow(self::NOW);
        $this->travelTo(CarbonImmutable::parse(self::NOW));
        $this->seedPermissions();
        [$this->connection, $this->home, $this->sister, , $this->other] = $this->seedTwoConnections();
        $this->books = (new MirroredBooks($this->home))->readEverything();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        parent::tearDown();
    }

    /** @param  list<Company>|null  $companies */
    protected function scope(?array $companies = null, string $from = '2026-01-01', string $to = '2026-06-30', int $limit = 5): AuditScope
    {
        return new AuditScope(
            array_map(static fn (Company $company): int => (int) $company->id, $companies ?? [$this->home]),
            DateRange::of($from, $to),
            $limit,
        );
    }

    /**
     * One check, asked directly: what it says before anybody's permission is considered.
     *
     * @param  list<Company>|null  $companies
     */
    protected function examine(string $key, ?array $companies = null, string $from = '2026-01-01', string $to = '2026-06-30', int $limit = 5): CheckResult
    {
        $audit = app(BooksAudit::class);
        $check = $audit->check($key);
        self::assertNotNull($check, "No check answers to {$key}.");

        return $audit->examine($check, $this->scope($companies, $from, $to, $limit));
    }

    /** @return list<string> */
    protected function references(CheckResult $result): array
    {
        return array_map(static fn (array $row): string => (string) $row['reference'], $result->evidence);
    }

    /** @return array<string, int> condition => how many records meet it */
    protected function conditions(CheckResult $result): array
    {
        return array_column($result->figures['conditions'] ?? [], 'affected', 'condition');
    }

    /**
     * The rows of a table without its keys, each amount without its trailing noughts.
     *
     * @param  list<array<string, ?string>>  $rows
     * @return list<list<?string>>
     */
    protected static function plain(array $rows): array
    {
        return array_map(static fn (array $row): array => array_map(self::bare(...), array_values($row)), $rows);
    }

    protected static function bare(?string $value): ?string
    {
        return is_numeric($value) ? (string) BigDecimal::of($value)->strippedOfTrailingZeros() : $value;
    }

    /**
     * What stands behind one piece of evidence, without its labels.
     *
     * @param  array<string, mixed>  $row
     * @return list<?string>
     */
    protected static function values(array $row): array
    {
        return array_column($row['values'], 'value');
    }

    /**
     * An answer as the text a reader would search.
     *
     * Plain `json_encode()` writes `INV\/1` and `\u0644`, so an assertion that a document number or
     * an Arabic word is absent passes whatever the answer holds.
     */
    protected static function written(mixed $answer): string
    {
        return (string) json_encode($answer, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }

    /** Somebody verified that these companies keep the books of this entity, and so may be set side by side. */
    protected function ofOneEntity(LegalEntity $entity, Company ...$companies): LegalEntity
    {
        foreach ($companies as $company) {
            DB::table('legal_entity_companies')->insert([
                'legal_entity_id' => $entity->id,
                'company_id' => $company->id,
                'odoo_connection_id' => $company->odoo_connection_id,
                'link_state' => 'verified',
                'verified_by' => $this->userWith([])->id,
                'verified_at' => now(),
            ]);
        }

        return $entity;
    }

    /** Somebody said what kind of cost is posted to an account. */
    protected function classify(object $account, string $category, ?Company $company = null): void
    {
        ExpenseClassification::assign($company ?? $this->home, AccountingAccount::query()->withoutGlobalScopes()->findOrFail($account->id), $category);
    }

    /** @return list<string> every permission a check of this engine asks for, and the ones those refine */
    protected function everyPermission(): array
    {
        $asked = [];

        foreach (app(BooksAudit::class)->checks() as $check) {
            foreach (BooksAudit::needs($check) as $permission) {
                array_push($asked, ...Permissions::figuresNeed($permission));
            }
        }

        return array_values(array_unique([
            Permissions::FINANCE_VIEW, ...$asked, ...array_filter(array_map(Permissions::refines(...), $asked)),
        ]));
    }
}
