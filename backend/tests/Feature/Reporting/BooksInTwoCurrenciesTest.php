<?php

declare(strict_types=1);

namespace Tests\Feature\Reporting;

use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Reporting\Statements\LedgerBalances;
use App\Domain\Reporting\Statements\StatementBooks;
use App\Models\Company;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooks;
use Tests\TestCase;

/**
 * Books that changed their currency have no statement over the change, and one up to the day before.
 *
 * What decides it is every posted line up to the last day asked about: not a draft, not a line Odoo no
 * longer has, not a later one and not another company's.
 */
final class BooksInTwoCurrenciesTest extends TestCase
{
    use KeepsBooks;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        [, $this->company, $this->other] = $this->seedCompanies();

        foreach ([$this->company, $this->other] as $company) {
            $this->openBook($company);
            $this->booksRead($company, '2026-12-09 22:00:00');
        }

        foreach (['2026-10-01', '2026-11-05', '2026-12-01'] as $day) {
            $this->journalEntry($this->company, $day, [['1010', '10', '0'], ['3000', '0', '10']], 'bank');
        }

        $this->journalEntry($this->other, '2026-10-01', [['1010', '10', '0'], ['3000', '0', '10']], 'bank');
    }

    /** @return list<string> */
    private function heldUpTo(string $day, ?Company $company = null): array
    {
        return (new LedgerBalances)->currencies((int) ($company ?? $this->company)->id, $day);
    }

    private function restated(string $day, array $with = []): void
    {
        DB::table('accounting_entry_lines')->where('company_id', $this->company->id)->where('date', $day)
            ->update(['company_currency_code' => 'USD', ...$with]);
    }

    #[Test]
    public function the_day_a_second_currency_appears_ends_the_statements_and_not_the_ones_before_it(): void
    {
        self::assertSame(['KWD'], $this->heldUpTo('2026-12-31'));

        $this->restated('2026-11-05');

        self::assertSame(['KWD'], $this->heldUpTo('2026-11-04'));
        self::assertSame(['KWD', 'USD'], $this->heldUpTo('2026-11-05'));
        self::assertSame(['AED'], $this->heldUpTo('2026-12-31', $this->other));
        self::assertSame([], $this->heldUpTo('2026-09-30'));

        self::assertSame('KWD', StatementBooks::of($this->company, '2026-10-01', '2026-10-31', balances: true)->currency);
        self::assertSame(
            Unavailable::MISSING_EXCHANGE_RATE,
            StatementBooks::of($this->company, '2026-11-01', '2026-11-30', balances: true)->problem['reason'] ?? null,
        );
    }

    #[Test]
    public function a_draft_and_a_line_odoo_no_longer_has_are_not_the_books(): void
    {
        $this->restated('2026-11-05', ['move_state' => 'draft']);
        $this->restated('2026-12-01', ['removed_at' => now()]);

        self::assertSame(['KWD'], $this->heldUpTo('2026-12-31'));
    }
}
