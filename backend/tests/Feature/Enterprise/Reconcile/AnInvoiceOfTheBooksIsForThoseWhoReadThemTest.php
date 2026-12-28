<?php

declare(strict_types=1);

namespace Tests\Feature\Enterprise\Reconcile;

use App\Domain\Access\Permissions as P;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\EnterpriseWorld;
use Tests\Support\MoneyOnItsWay;
use Tests\TestCase;

/** A case about an invoice of the books: told to those who read the finances, and nowhere to those who read only the shops and the payments. */
final class AnInvoiceOfTheBooksIsForThoseWhoReadThemTest extends TestCase
{
    use EnterpriseWorld;
    use MoneyOnItsWay;
    use RefreshDatabase;

    #[Test]
    public function a_case_of_the_books_takes_the_right_to_the_finances_at_every_address(): void
    {
        $this->travelTo('2026-05-25 09:00:00');
        $this->openTheEnterprise([P::ENTERPRISE_VIEW_TREASURY, P::ENTERPRISE_VIEW_COMMERCE, P::FINANCE_VIEW]);
        $at = $this->sources($this->ours);
        $this->allWasRead();
        $less = $this->mirror('ours')->invoice('INV/2', '2026-05-11', ['untaxed' => '90']);
        DB::table('invoices')->where('id', $less->id)->update(['amount_residual' => '47.125', 'payment_state' => 'partial', 'odoo_id' => 7654321]);
        $this->ordered($at['store'], '1002', '90', '2026-05-10', ['refs' => ['invoice' => 'INV/2']]);
        $this->charged($at['gateway'], 'p-2', '90', '2026-05-10', ['order_number' => '1002']);
        $this->reconciled($this->ours, '2026-05-01', '2026-05-25');
        $case = $this->caseOf($this->ours, 'invoice_payment', '7654321');
        // As the same look says it once five payments of the books told how long one usually takes.
        DB::table('fabric_cases')->where('id', $case->id)->update(['reason' => 'discrepancy', 'state' => 'open']);
        $base = "/api/v1/enterprise/companies/{$this->ours->id}";
        $ways = [
            "{$base}/cases/{$case->id}", "{$base}/cases", "/api/v1/search?q=7654321&entities={$this->ours->id}",
            ...array_map(fn (string $one): string => "/api/v1/enterprise/views/{$one}?companies={$this->ours->id}", ['tower.alerts', 'tower.today', 'tower.report']),
        ];
        $told = function (string ...$holds) use ($ways): array {
            $reader = $this->userWith([P::ENTERPRISE_VIEW, P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_TREASURY, ...$holds], [$this->books['ours']->id])->fresh();

            return array_values(array_filter($ways, function (string $way) use ($reader): bool {
                $answer = $this->callAs($reader, 'GET', $way);
                self::assertLessThan(500, $answer->status(), $way);

                // A search says what was looked for beside what was found.
                return preg_match('/7654321|47\.125/', str_replace('"query":"7654321"', '', (string) $answer->getContent())) === 1;
            }));
        };

        self::assertSame([], $told());
        self::assertContains("{$base}/cases/{$case->id}", $told(P::FINANCE_VIEW));
    }
}
