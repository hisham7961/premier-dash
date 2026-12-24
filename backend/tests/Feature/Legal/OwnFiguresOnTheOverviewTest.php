<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\RecordsALegalEntity;
use Tests\TestCase;

/**
 * What a company's own books come to, on its overview: income, expenses and result say how far the books
 * are known to be complete, as the turnover beside them does.
 */
final class OwnFiguresOnTheOverviewTest extends TestCase
{
    use KeepsBooksByHand;
    use RecordsALegalEntity;
    use RefreshDatabase;

    private const PARTS = ['income', 'expenses', 'net'];

    private LegalEntity $entity;

    private User $clerk;

    protected function setUp(): void
    {
        parent::setUp();

        CarbonImmutable::setTestNow('2026-06-20 10:00:00');
        $this->seedPermissions();
        $this->entity = $this->entityOf(null, ['name' => 'Example Consulting', 'formation_date' => '2026-03-01', 'functional_currency' => 'AED']);
        $this->clerk = $this->granted([Permissions::LEGAL_VIEW, ...self::KEEPS_OWN_BOOKS], $this->entity);
        $this->factOn($this->entity, 'fiscal_period', ['start_month' => 1, 'start_day' => 1]);

        $this->entered('2026-03-04', '1200.00', ['Bank', 'asset'], ['Fees', 'income']);
        $this->entered('2026-03-09', '300.00', ['Rent', 'expense'], ['Bank', 'asset']);
    }

    #[Test]
    public function figures_of_months_nobody_approved_are_estimates_and_say_why(): void
    {
        $position = $this->on('2026-03-31');
        $own = $position['own_books']['currencies'][0];

        // 1,200.00 in, 300.00 out, 900.00 left.
        $this->assertSame(['1200.00', '300.00', '900.00'], array_map(static fn (string $part): string => $own[$part]['value'], self::PARTS));

        foreach (self::PARTS as $part) {
            $this->assertSame('estimated', $own[$part]['state'], $part);
            $this->assertSame([__('legal_books.completeness.said.unverified', [], 'en'), __('legal_books.completeness.said.unverified', [], 'ar')], [$own[$part]['basis'], $own[$part]['basis_ar']]);
        }

        // The turnover of the same books gives the same reason, after what it says of its own.
        $turnover = collect($position['figures'])->pluck('metric')->firstWhere('value', '1200.00');
        $this->assertSame('estimated', $turnover['state']);
        $this->assertStringContainsString($own['income']['basis'], $turnover['basis']);
        $this->assertStringContainsString($own['income']['basis_ar'], $turnover['basis_ar']);
    }

    #[Test]
    public function books_that_agree_with_their_papers_are_an_estimate_until_somebody_approves_them_and_none_after(): void
    {
        $this->agreesWithItsPapers($this->entity, '2026-03', 'Bank', '900.00', 'AED');
        $own = $this->on('2026-03-31')['own_books']['currencies'][0];
        $this->assertSame(['estimated', __('legal_books.completeness.said.reconciled', [], 'en')], [$own['net']['state'], $own['net']['basis']]);

        $this->saidToBeComplete($this->entity, '2026-03');
        $own = $this->on('2026-03-31')['own_books']['currencies'][0];
        $this->assertSame([['ok', '1200.00'], ['ok', '300.00'], ['ok', '900.00']], array_map(static fn (string $part): array => [$own[$part]['state'], $own[$part]['value']], self::PARTS));
        $this->assertSame([], array_filter(array_map(static fn (string $part): ?string => $own[$part]['basis'] ?? null, self::PARTS)));
    }

    #[Test]
    public function an_approved_month_does_not_vouch_for_the_months_after_it(): void
    {
        $this->agreesWithItsPapers($this->entity, '2026-03', 'Bank', '900.00', 'AED');
        $this->saidToBeComplete($this->entity, '2026-03');

        // Nobody said anything of April and May.
        $own = $this->on('2026-05-31')['own_books']['currencies'][0];

        foreach (self::PARTS as $part) {
            $this->assertSame('estimated', $own[$part]['state'], $part);
            $this->assertStringContainsString('April 2026', $own[$part]['basis']);
            $this->assertStringContainsString('May 2026', $own[$part]['basis']);
        }
    }

    /** @param  array{0: string, 1: string}  $debit @param  array{0: string, 1: string}  $credit */
    private function entered(string $on, string $amount, array $debit, array $credit): void
    {
        $this->counted($this->actingAs($this->clerk)->postJson($this->entityUrl($this->entity, 'books/entries'), [
            'entry_date' => $on, 'amount' => $amount, 'debit_name' => $debit[0], 'debit_type' => $debit[1], 'credit_name' => $credit[0], 'credit_type' => $credit[1],
            'evidence_document_id' => (int) $this->paperOf($this->entity, 'bank_document', 'Receipt')->id,
        ]), $this->clerk);
    }

    /** @return array<string, mixed> where the company stood at the end of a day */
    private function on(string $day): array
    {
        return $this->actingAs($this->clerk)->getJson($this->entityUrl($this->entity, 'twin', 'as_of='.$day))->assertOk()->json('data.position');
    }
}
