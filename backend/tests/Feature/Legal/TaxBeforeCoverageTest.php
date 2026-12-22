<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Tax\OtherTaxPosition;
use App\Domain\Legal\Tax\TaxDisclosure;
use App\Domain\Legal\Tax\TaxPosition;
use App\Domain\Legal\Tax\TaxType;
use App\Domain\Reporting\Statements\RecordedTax;
use App\Domain\Reporting\Statements\TaxWorkingPaper;
use App\Models\Company;
use App\Models\SyncCheckpoint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * Tax over days that Odoo has not been read back to is unknown.
 *
 * What is held of such a period is its newest part, and it adds up like any other figure. Nothing
 * about the number says that it is short.
 */
final class TaxBeforeCoverageTest extends TestCase
{
    use PreparesFilings;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedAFilingDesk();
    }

    #[Test]
    public function the_tax_position_of_a_period_read_in_part_has_no_figures(): void
    {
        self::assertSame('45.000', $this->shown('tax_collected'));

        $this->onlyBackTo('2026-11-10');

        foreach ($this->position()['figures'] as $name => $figure) {
            self::assertNull($figure->jsonSerialize()['value'], $name);
            // The net and the difference are made from the others, and may say so instead.
            self::assertContains($figure->reason, [Unavailable::BEFORE_COVERAGE, Unavailable::NOTHING_TO_COMPARE], $name);
        }

        self::assertSame(Unavailable::BEFORE_COVERAGE, $this->position()['figures']['tax_estimated']->reason);
        self::assertStringContainsString('10 نوفمبر 2026', (string) $this->position()['figures']['tax_collected']->detailAr);

        // The kinds of sale that are held are still listed, and none of them has an amount.
        $shapes = $this->position()['classification']['shapes'];
        self::assertNotSame([], $shapes);
        self::assertSame([null], array_values(array_unique(array_map(
            static fn (array $shape): ?string => $shape['base']->jsonSerialize()['value'],
            $shapes,
        ))));
    }

    /** From the first day that was read, the figures are whole. */
    #[Test]
    public function the_day_the_reading_reached_is_inside_it(): void
    {
        $this->onlyBackTo('2026-11-01');
        self::assertSame('45.000', $this->shown('tax_collected'));

        $this->onlyBackTo('2026-11-02');
        self::assertNull($this->shown('tax_collected'));
    }

    /** Another Odoo account still on its way back says nothing about how far this one has been read. */
    #[Test]
    public function another_accounts_reading_holds_nothing_here(): void
    {
        [, , $elsewhere] = $this->seedTwoConnections();
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $elsewhere->odoo_connection_id, 'company_id' => null, 'step_key' => 'invoices', 'model' => 'account.move',
            'last_success_at' => now(), 'backfill_complete' => false, 'backfill_oldest_date' => '2026-12-01',
        ]);
        self::assertNotSame((int) $this->company->odoo_connection_id, (int) $elsewhere->odoo_connection_id);

        self::assertSame('45.000', $this->shown('tax_collected'));
    }

    /** The ledger and the documents are read apart: the first can be finished and the second not. */
    #[Test]
    public function a_whole_ledger_does_not_vouch_for_the_documents(): void
    {
        $this->onlyBackTo('2026-11-10');
        SyncCheckpoint::query()->where('step_key', 'ledger_lines')->update(['backfill_complete' => true, 'backfill_oldest_date' => null]);

        $recorded = app(RecordedTax::class)->of($this->company, '2026-11-01', '2026-11-30')['figures'];

        foreach ([RecordedTax::CHARGED, RecordedTax::COLLECTED, RecordedTax::RECOVERABLE] as $name) {
            self::assertSame(Unavailable::BEFORE_COVERAGE, $recorded[$name]->reason, $name);
        }

        // Read off the ledger, which is all there.
        self::assertSame(Metric::OK, $recorded[RecordedTax::OUTSTANDING]->state);
        self::assertSame(Unavailable::BEFORE_COVERAGE, app(TaxWorkingPaper::class)->of($this->company, '2026-11-01', '2026-11-30')['unavailable']?->reason);

        $return = $this->callAs($this->owner, 'GET', '/api/v1/reports/vat_return?range=custom&start=2026-11-01&end=2026-11-30')->assertOk();
        self::assertSame([], $return->json('data.rows'));
        self::assertStringContainsString('10 November 2026', (string) json_encode($return->json(), JSON_THROW_ON_ERROR));
    }

    /** Books that were connected and never read have no tax, which is not the same as none being due. */
    #[Test]
    public function books_that_were_never_read_have_no_tax_to_state(): void
    {
        $other = Company::query()->whereKeyNot($this->company->id)->firstOrFail();
        $entity = $this->anEntityOwning($other, 'Another business');
        $this->contextFor($this->userWithEverything([(int) $other->id]));
        SyncCheckpoint::query()->delete();
        $all = new TaxDisclosure(recorded: true, modelled: true);
        $this->contextFor($this->userWithEverything([(int) $other->id]));

        self::assertSame(Unavailable::NEVER_SYNCED, (new TaxPosition)->for($entity, '2026-11-01', '2026-11-30', $all)['figures']['tax_collected']->reason);
        self::assertSame(Unavailable::NEVER_SYNCED, (new OtherTaxPosition)->for($entity, '2026-11-01', '2026-11-30', $all)['taxes'][TaxType::WITHHOLDING]['base']->reason);

        // Another Odoo account having been read is not these books having been read.
        [, , $elsewhere] = $this->seedTwoConnections();
        SyncCheckpoint::query()->create([
            'odoo_connection_id' => $elsewhere->odoo_connection_id, 'company_id' => null, 'step_key' => 'invoices', 'model' => 'account.move',
            'last_success_at' => now(), 'backfill_complete' => true,
        ]);
        self::assertSame(Unavailable::NEVER_SYNCED, (new TaxPosition)->for($entity, '2026-11-01', '2026-11-30', $all)['figures']['tax_collected']->reason);

        // Once they have been read and hold nothing, nought is the answer.
        $this->booksRead($other, '2026-12-09 22:00:00');
        self::assertSame(Metric::OK, (new TaxPosition)->for($entity, '2026-11-01', '2026-11-30', $all)['figures']['tax_collected']->state);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────────────

    private function onlyBackTo(string $day): void
    {
        $this->booksRead($this->company, '2026-12-09 22:00:00', heldFrom: $day);
    }

    /** @return array<string, mixed> */
    private function position(): array
    {
        $this->contextFor($this->owner);

        return (new TaxPosition)->for($this->entity, '2026-11-01', '2026-11-30', new TaxDisclosure(recorded: true, modelled: true));
    }

    private function shown(string $figure): ?string
    {
        return $this->position()['figures'][$figure]->jsonSerialize()['value'];
    }
}
