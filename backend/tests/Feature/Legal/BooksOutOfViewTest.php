<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Tax\TaxDomain;
use App\Domain\Legal\Tax\TaxType;
use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsReceipts;
use Tests\Support\OpensAWorkpaper;
use Tests\Support\PreparesFilings;
use Tests\TestCase;

/**
 * One entity answers for two companies, its reader holds both, and their lists are showing the other.
 *
 * A page that opens a set of books by its name says what is on record of those books. Read by the
 * companies on the screen, a tax that was paid is one nobody paid, a return that was handed in is
 * still missing, and an advisor is told that none was ever prepared.
 *
 * Today is 10 December 2026. November's tax came to 39 and was due on the 1st. It was paid on the 9th
 * and the return was handed in this morning.
 */
final class BooksOutOfViewTest extends TestCase
{
    use HoldsReceipts;
    use OpensAWorkpaper;
    use PreparesFilings;
    use RefreshDatabase;

    private const PAYMENT = ['amount' => '39.000', 'currency' => 'KWD', 'paid_on' => '2026-12-09', 'reference' => 'FIX-1'];

    private Company $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedAFilingDesk();
        $asks = $this->approvedRule($this->jurisdiction, RuleOutcome::FILING_REQUIREMENT, [
            'form' => 'FX-1', 'frequency' => 'month', 'tax' => TaxType::VAT,
        ], key: 'vat.return', packCode: 'FIX.filing', topic: 'governance_and_filings');
        DB::table('legal_obligations')->where('id', $this->duty->id)->update([
            'determined_rule_version_id' => $asks->id, 'due_rule_version_id' => $asks->id, 'due_on' => '2026-12-01', 'due_timezone' => 'Asia/Kuwait',
        ]);
        $this->approvedRule($this->jurisdiction, RuleOutcome::PENALTY, [
            'amount' => '10', 'unit' => 'currency:KWD', 'per' => 'day', 'tax' => TaxType::VAT, 'breach' => RuleOutcome::LATE_FILING,
        ], key: 'vat.late', packCode: 'FIX.penalties', topic: 'penalties');
        $this->handedIn($this->approvedFiling())->assertCreated();

        // The second company joins the entity afterwards. The return is of the first one's books.
        $this->other = Company::query()->whereKeyNot($this->company->id)->sole();
        $this->link($this->entity, $this->other);
        $this->owner->companies()->attach($this->other->id);
        $this->owner = $this->owner->fresh();

        $this->ask('POST', $this->of('tax-payments'), [...$this->november(), ...self::PAYMENT, 'document_id' => $this->receiptOf($this->entity)], looking: $this->company)->assertCreated();
    }

    #[Test]
    public function a_book_says_the_same_whichever_company_the_lists_are_showing(): void
    {
        $told = [];

        foreach (['tax-settlements', 'tax-lateness', 'tax-reconciliation', 'tax-registrations'] as $page) {
            $asked = $this->of($page).'?'.http_build_query([
                'company_id' => $this->company->id, 'from' => '2026-11-01', 'to' => '2026-11-30', 'until' => '2027-02-20',
            ]);
            $told[$page] = $this->ask('GET', $asked)->assertOk()->json('data');

            self::assertSame($this->ask('GET', $asked, looking: $this->company)->assertOk()->json('data'), $told[$page], $page);
        }

        $tax = collect($told['tax-settlements']['balances'])->where('tax', TaxType::VAT)->sole();
        self::assertSame(['filed', '39.000', '39.000', '0.000'], [
            $tax['basis'], $tax['due']['value'], $tax['paid']['value'], $tax['outstanding']['value'],
        ]);
        self::assertSame(['FIX-1'], array_column($told['tax-settlements']['payments'], 'reference'));

        // Nine days late and no longer, though the question looks ahead to February: it was handed in.
        $late = collect($told['tax-lateness']['late'])->sole()['delays'][0];
        self::assertSame(['2026-12-10', 9, false, '90.000'], [
            $late['until'], $late['days_late'], $late['goes_on'], $late['charges'][0]['figure']['value'],
        ]);

        $payments = collect($told['tax-registrations']['domains'])->firstWhere('domain', TaxDomain::PAYMENTS);
        self::assertSame(['on_record', 1], [$payments['state'], $payments['recorded']]);
    }

    /** What is there already is known to be there, or the database refuses it with nothing to read. */
    #[Test]
    public function what_is_written_about_a_book_is_written_once_and_comes_off_again(): void
    {
        $this->ask('POST', $this->of('tax-payments'), [...$this->november(), ...self::PAYMENT])
            ->assertUnprocessable()->assertJsonPath('problems', ['already_recorded']);

        ['payment' => $payment, 'claim' => $claim, 'entry' => $entry] = $this->oneOfEach();

        $this->ask('POST', $this->of('tax-book-entries'), [...$this->november(), 'number' => 'TAX/2026/11'])
            ->assertUnprocessable()->assertJsonPath('problems', ['already_named']);

        $step = ['state' => 'claimed', 'happened_on' => '2026-12-10'];
        $this->ask('POST', "tax-refund-claims/{$claim}/steps", $step)->assertCreated()->assertJsonPath('data.state', 'claimed');
        // The step before this one was read, so the same one again is out of turn.
        $this->ask('POST', "tax-refund-claims/{$claim}/steps", $step)
            ->assertUnprocessable()->assertJsonPath('problems', ['not_a_step_from_here']);

        foreach (["tax-payments/{$payment}", "tax-book-entries/{$entry}"] as $record) {
            $this->ask('DELETE', $record, ['reason' => 'It was recorded against the wrong month.'])->assertNoContent();
            $this->ask('DELETE', $record, ['reason' => 'It was recorded against the wrong month.'])->assertConflict();
        }
    }

    #[Test]
    public function a_working_that_was_kept_is_listed_and_opens_again(): void
    {
        $kept = $this->oneOfEach()['working'];

        self::assertSame([$kept], array_column($this->ask('GET', $this->of('tax-workings'))->assertOk()->json('data'), 'id'));
        $this->ask('GET', "tax-workings/{$kept}")->assertOk()
            ->assertJsonPath('data.agrees', true)->assertJsonPath('data.company_id', (int) $this->company->id);
    }

    #[Test]
    public function an_advisor_is_given_the_return_that_was_handed_in(): void
    {
        $pack = $this->ask('POST', $this->of('advisor-packs'), ['purpose' => 'audit', 'from' => '2026-11-01', 'to' => '2026-11-30'])
            ->assertCreated()->json('data.id');
        $returns = self::rowsOf($this->filesOf((int) $pack), '02-filings.csv');

        self::assertSame([['2026-11-01', '2026-11-30']], array_map(static fn (array $row): array => [$row['Period from'], $row['Period to']], $returns));
    }

    /** A company nobody gave this reader is no address for them, whichever they say they are looking at. */
    #[Test]
    public function whoever_does_not_hold_the_book_finds_nothing_of_it(): void
    {
        ['payment' => $payment, 'claim' => $claim, 'entry' => $entry, 'working' => $kept] = $this->oneOfEach();
        $reader = $this->userWithEverything([(int) $this->other->id]);
        $asked = '?'.http_build_query(['company_id' => $this->company->id, 'from' => '2026-11-01', 'to' => '2026-11-30']);
        $before = $this->standing();

        // The entity itself is theirs to open, through its other company.
        $this->ask('GET', $this->of('tax-reconciliation').$asked, by: $reader)->assertOk()
            ->assertJsonPath('data.books.*.company.id', [(int) $this->other->id])->assertJsonPath('data.every_book_is_here', false);

        foreach ([$this->other, $this->company] as $looking) {
            foreach ([
                ['GET', $this->of('tax-settlements').$asked, []],
                ['GET', $this->of('tax-lateness').$asked, []],
                ['GET', "tax-workings/{$kept}", []],
                ['POST', "tax-refund-claims/{$claim}/steps", ['state' => 'claimed', 'happened_on' => '2026-12-10']],
                ['DELETE', "tax-payments/{$payment}", ['reason' => 'It is not mine to take off.']],
                ['DELETE', "tax-book-entries/{$entry}", ['reason' => 'It is not mine to take off.']],
            ] as [$method, $path, $body]) {
                $this->ask($method, $path, $body, $reader, $looking)->assertNotFound();
            }
        }

        self::assertSame($before, $this->standing());
    }

    /** @return array<string, int> how many of each kind stand on record */
    private function standing(): array
    {
        return [
            'payments' => DB::table('legal_tax_payments')->whereNull('withdrawn_at')->count(),
            'entries' => DB::table('legal_tax_book_entries')->whereNull('withdrawn_at')->count(),
            'steps' => DB::table('legal_tax_refund_steps')->count(),
        ];
    }

    /**
     * A second payment, a claim, the entry of the books and a working, all recorded for the first
     * company while the second is on the screen.
     *
     * @return array{payment: int, claim: int, entry: int, working: int}
     */
    private function oneOfEach(): array
    {
        $this->journalEntry($this->company, '2026-12-08', [['2200', '39.000', '0'], ['2100', '0', '39.000']], name: 'TAX/2026/11');

        return array_map(fn (array $one): int => (int) $this->ask('POST', $this->of($one[0]), $one[1])->assertCreated()->json('data.id'), [
            'payment' => ['tax-payments', [...$this->november(), ...self::PAYMENT, 'reference' => 'FIX-2']],
            'claim' => ['tax-refund-claims', [...$this->november(), 'amount' => '39.000', 'currency' => 'KWD', 'basis' => 'The same tax was paid twice.']],
            'entry' => ['tax-book-entries', [...$this->november(), 'number' => 'TAX/2026/11']],
            'working' => ['tax-workings', ['kind' => 'vat_return', 'company_id' => $this->company->id, 'from' => '2026-11-01', 'to' => '2026-11-30']],
        ]);
    }

    /** @return array<string, int|string> */
    private function november(): array
    {
        return [
            'company_id' => (int) $this->company->id, 'jurisdiction_id' => (int) $this->jurisdiction->id, 'tax' => TaxType::VAT,
            'period_from' => '2026-11-01', 'period_to' => '2026-11-30',
        ];
    }

    private function of(string $page): string
    {
        return 'entities/'.$this->entity->id.'/'.$page;
    }

    /**
     * Asked while looking at the second company, unless it says otherwise.
     *
     * @param  array<string, mixed>  $body
     */
    private function ask(string $method, string $path, array $body = [], ?User $by = null, ?Company $looking = null): TestResponse
    {
        return $this->callAs(
            $by ?? $this->owner, $method,
            '/api/v1/legal/'.$path.(str_contains($path, '?') ? '&' : '?').'companies='.($looking ?? $this->other)->id,
            $body,
        );
    }
}
