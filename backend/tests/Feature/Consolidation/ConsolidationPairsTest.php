<?php

declare(strict_types=1);

namespace Tests\Feature\Consolidation;

use App\Domain\Consolidation\Matching\MatchFinder;
use App\Domain\Consolidation\Matching\WithEachOther;
use App\Models\Company;
use App\Models\ConsolidationMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ConsolidatesAGroup;
use Tests\TestCase;

/**
 * Which two documents may be said to be one dealing inside the group, and what that is said of.
 *
 * The first company keeps its books in dinars in one Odoo account, the second in dollars in the other.
 * An invoice of 62 dinars and a bill of 200 dollars, which is 64 at February's 0.320 and 61 at the last
 * day's 0.305: with both in the figures, income 911.2 and expenses 296, and without them 849.2 and 232.
 */
final class ConsolidationPairsTest extends TestCase
{
    use ConsolidatesAGroup;
    use RefreshDatabase;

    private const BASE = '/api/v1/finance/consolidation';

    private const WITH_BOTH = ['assets' => '6065.1', 'liabilities' => '61', 'income' => '911.2', 'expenses' => '296', 'result' => '615.2'];

    private const WITHOUT = ['assets' => '6004.1', 'liabilities' => '0', 'income' => '849.2', 'expenses' => '232', 'result' => '615.2'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->openAGroup();
        $this->tradeForAQuarter();
    }

    // -------------------------------------------------------------- with whom

    /**
     * A sale to a customer outside and a purchase from a supplier outside are nobody's dealing inside the
     * group, however well their amounts would go together.
     */
    #[Test]
    public function two_documents_with_somebody_outside_are_no_dealing_of_the_group(): void
    {
        [$sold, $bought] = [$this->invoiceTo('An Outside Customer'), $this->billFrom('An Outside Supplier')];
        $this->approveTheBasis();
        $this->relatedOnTheRegister($this->head, $this->dollars);

        $this->together($sold, $bought)->assertUnprocessable()->assertJsonPath('problems', [WithEachOther::NOT_RECOGNISED])->assertJsonPath(
            'details.0.en', 'The contact on one of the two documents is not known as the other company. Correct it in Odoo, or record it as a related party of the company, with the legal entity it is.',
        );
        self::assertSame(0, ConsolidationMatch::query()->withoutGlobalScopes()->count());

        // One that is there already is not verified either, one at a time or with others.
        $there = $this->there($sold, $bought);
        $seen = $this->shown($there)->json('data.digest');
        $this->say($there, ['state' => ConsolidationMatch::VERIFIED, 'seen_digest' => $seen, 'note' => 'They belong together'])->assertUnprocessable()->assertJsonPath('problems', [WithEachOther::NOT_RECOGNISED]);
        $this->saySeveral([$there->id => $seen], 'They belong together')->assertOk()->assertJsonPath('data.done', [])->assertJsonPath('data.left.0.reasons.0.code', WithEachOther::NOT_RECOGNISED);

        self::assertSame(ConsolidationMatch::CANDIDATE, $there->fresh()->state);
        $this->assertTotals(self::WITH_BOTH, $this->report());
    }

    /** The bill is from the first company as it should be. The invoice is to the third company of the group, and not to the second. */
    #[Test]
    public function a_document_with_another_company_of_the_group_is_no_dealing_with_this_one(): void
    {
        [$sold, $bought] = [$this->invoiceTo('Beta First Company'), $this->billFrom('First Company')];
        $this->approveTheBasis();
        $this->relatedOnTheRegister($this->head, $this->dollars);

        $this->together($sold, $bought)->assertUnprocessable()->assertJsonPath('problems', [WithEachOther::SOMEBODY_ELSE]);
        $there = $this->there($sold, $bought);
        self::assertSame([WithEachOther::SOMEBODY_ELSE], array_column($this->shown($there)->json('data.remarks'), 'code'));
        $this->say($there, ['state' => ConsolidationMatch::VERIFIED, 'seen_digest' => $this->shownOf($there), 'note' => 'They belong together'])
            ->assertUnprocessable()->assertJsonPath('problems', [WithEachOther::SOMEBODY_ELSE]);
        $this->assertTotals(self::WITH_BOTH, $this->report());
    }

    /**
     * The books of the second company name their supplier in a way nothing recognises. The invoice names
     * the second company, and the register of legal entities has the two as related. So a person may
     * answer for it, in writing, and the report says that it rests on that.
     */
    #[Test]
    public function one_contact_nothing_recognises_takes_the_register_and_a_note(): void
    {
        [$sold, $bought] = [$this->invoiceTo('Beta Second Company'), $this->billFrom('Main office')];
        $this->approveTheBasis();
        $this->together($sold, $bought)->assertUnprocessable()->assertJsonPath('problems', [WithEachOther::NOT_RECOGNISED]);

        $this->relatedOnTheRegister($this->dollars, $this->head);
        $made = $this->together($sold, $bought)->assertCreated()->assertJsonPath('data.needs_note', true)->assertJsonPath('data.counts', false);
        self::assertSame(['the_currencies_differ', WithEachOther::NOT_RECOGNISED], array_column($made->json('data.remarks'), 'code'));
        $match = ConsolidationMatch::query()->withoutGlobalScopes()->sole();
        $said = ['state' => ConsolidationMatch::VERIFIED, 'seen_digest' => $made->json('data.digest')];

        foreach ([$said, ['note' => '   '] + $said] as $without) {
            $this->say($match, $without)->assertUnprocessable()->assertJsonPath('problems', ['say_why_it_is_inside']);
        }

        $this->say($match, ['note' => 'The main office is the first company'] + $said)->assertOk()->assertJsonPath('data.counts', true)->assertJsonPath('data.needs_note', false)
            ->assertJsonPath('data.decision_note', 'The main office is the first company');

        $run = $this->report();
        $this->assertTotals(self::WITHOUT, $run);
        self::assertTrue($run->is_reconciled);
        self::assertContains($this->onAWord(), $this->noted($run));
    }

    /**
     * The contact on the invoice carries the name of the second company without its legal form, so it may
     * be that company. Whoever verifies the pair answers for it, until somebody settles the contact.
     */
    #[Test]
    public function one_contact_that_waits_to_be_settled_takes_a_note_and_follows_what_is_settled(): void
    {
        $this->dollars->forceFill(['name' => 'Beta Second Trading W.L.L.'])->save();
        $this->invoiceTo('Beta Second Trading');
        $this->billFrom('First Company');
        $this->approveTheBasis();
        $match = $this->proposed();
        $said = ['state' => ConsolidationMatch::VERIFIED, 'seen_digest' => $this->shown($match)->assertJsonPath('data.needs_note', true)->json('data.digest')];

        $this->say($match, $said)->assertUnprocessable()->assertJsonPath('problems', ['say_why_it_is_inside']);
        $this->say($match, ['note' => 'Seen on the paper itself'] + $said)->assertOk();
        $run = $this->report();
        $this->assertTotals(self::WITHOUT, $run);
        self::assertContains($this->onAWord('Beta Second Trading W.L.L.'), $this->noted($run));

        // It is that company, and the pair no longer rests on anybody's word.
        $this->settle($this->dollars);
        self::assertSame(['the_currencies_differ'], array_column($this->shown($match)->assertJsonPath('data.counts', true)->json('data.remarks'), 'code'));
        $run = $this->report();
        $this->assertTotals(self::WITHOUT, $run);
        self::assertNotContains('taken_out_on_a_word', array_column($run->coverage['notes'], 'code'));

        // It is somebody outside after all, so the sale is one to somebody outside, and the report says that the pair fell away.
        $this->settle(null);
        self::assertContains(WithEachOther::SOMEBODY_ELSE, array_column($this->shown($match)->assertJsonPath('data.counts', false)->json('data.remarks'), 'code'));
        $run = $this->report();
        $this->assertTotals(self::WITH_BOTH, $run);
        self::assertContains('dealings_changed', $this->lacking($run, $this->dollars));
        self::assertFalse($run->is_complete);
    }

    /** What the finding proposed names the other company on both sides, and asks for nothing more. */
    #[Test]
    public function two_documents_that_name_each_other_take_no_note(): void
    {
        $this->oneInvoicesTheOther();
        $this->approveTheBasis();
        $match = $this->proposed();
        $shown = $this->shown($match)->assertJsonPath('data.needs_note', false);

        $this->say($match, ['state' => ConsolidationMatch::VERIFIED, 'seen_digest' => $shown->json('data.digest')])->assertOk()->assertJsonPath('data.counts', true);
        $run = $this->report();
        $this->assertTotals(self::WITHOUT, $run);
        self::assertNotContains('taken_out_on_a_word', array_column($run->coverage['notes'], 'code'));
    }

    // -------------------------------------------------------------- what was on the screen

    /** Between the reading and the word of whoever verifies it a synchronisation brought another amount. */
    #[Test]
    public function verifying_is_said_of_what_was_shown_and_of_nothing_else(): void
    {
        [, $bill] = $this->oneInvoicesTheOther();
        $this->headBooks->invoice('INV/2026/0002', '2026-02-20', ['untaxed' => '31', 'partner' => $this->headBooks->partner('Beta Second Company', ['vat' => null])]);
        $this->dollarBooks->bill('BILL/2026/0002', '2026-02-21', ['untaxed' => '100', 'partner' => $this->dollarBooks->partner('First Company'), 'ref' => 'INV/2026/0002']);
        $this->contextFor($this->preparer);
        self::assertSame(2, app(MatchFinder::class)->find($this->group, '2026-01-01', '2026-03-31', $this->preparer)['proposed']);
        $list = $this->actingAs($this->preparer)->getJson($this->at('/matches'))->assertOk()->json('data');
        $seen = array_column($list, 'digest', 'id');
        self::assertCount(2, array_unique($seen));
        $changes = ConsolidationMatch::query()->where('buyer_invoice_id', $bill->id)->sole();
        $stays = ConsolidationMatch::query()->whereKeyNot($changes->id)->sole();

        DB::table('invoices')->where('id', $bill->id)->update(['amount_untaxed' => '900', 'amount_total' => '900']);

        $verified = ['state' => ConsolidationMatch::VERIFIED];
        $this->say($changes, $verified)->assertUnprocessable()->assertJsonValidationErrorFor('seen_digest');
        $this->say($changes, $verified + ['seen_digest' => $seen[$changes->id]])->assertUnprocessable()->assertJsonPath('problems', ['it_changed_since_it_was_shown'])
            ->assertJsonPath('details.0.en', 'One of the two documents has changed since they were shown to you. Look at them again.');
        self::assertSame(ConsolidationMatch::CANDIDATE, $changes->fresh()->state);

        // Of several, what was shown is asked for each of them, and only the one that changed is left.
        $this->saySeveral([$stays->id => $seen[$stays->id]], ids: [$stays->id, $changes->id])->assertUnprocessable()->assertJsonValidationErrorFor('seen_digests');
        $this->saySeveral($seen)->assertOk()->assertJsonPath('data.done', [(int) $stays->id])
            ->assertJsonPath('data.left.0.id', (int) $changes->id)->assertJsonPath('data.left.0.reasons.0.code', 'it_changed_since_it_was_shown');

        // Shown again as it is now, it can be verified. Refusing one or taking it back is said of the pair and not of amounts.
        $this->say($changes, $verified + ['seen_digest' => $this->shown($changes)->json('data.digest')])->assertOk()->assertJsonPath('data.bought.untaxed.value', '900.00');
        $this->say($changes, ['state' => ConsolidationMatch::CANDIDATE])->assertOk();
        $this->say($changes, ['state' => ConsolidationMatch::REFUSED])->assertOk()->assertJsonPath('data.state.code', ConsolidationMatch::REFUSED);
    }

    // -------------------------------------------------------------- helpers

    private function invoiceTo(string $name): object
    {
        return $this->headBooks->invoice('INV/2026/0001', '2026-02-10', ['untaxed' => '62', 'partner' => $this->headBooks->partner($name)]);
    }

    private function billFrom(string $name): object
    {
        return $this->dollarBooks->bill('BILL/2026/0001', '2026-02-12', ['untaxed' => '200', 'partner' => $this->dollarBooks->partner($name), 'ref' => 'INV/2026/0001']);
    }

    /** A pair as somebody left it before anything was asked about its contacts. */
    private function there(object $sold, object $bought): ConsolidationMatch
    {
        return ConsolidationMatch::query()->withoutGlobalScopes()->create([
            'consolidation_group_id' => $this->group->id, 'seller_company_id' => $this->head->id, 'buyer_company_id' => $this->dollars->id,
            'seller_invoice_id' => $sold->id, 'buyer_invoice_id' => $bought->id, 'basis' => ConsolidationMatch::CHOSEN, 'remarks' => [], 'state' => ConsolidationMatch::CANDIDATE,
            'proposed_by' => $this->preparer->id,
        ]);
    }

    private function at(string $path): string
    {
        return self::BASE.'/groups/'.$this->group->id.$path;
    }

    private function together(object $sold, object $bought): TestResponse
    {
        return $this->actingAs($this->preparer)->postJson($this->at('/matches'), ['sold_id' => $sold->id, 'bought_id' => $bought->id]);
    }

    private function shown(ConsolidationMatch $match): TestResponse
    {
        return $this->actingAs($this->preparer)->getJson($this->at('/matches/'.$match->id))->assertOk();
    }

    /** @param  array<string, string>  $what */
    private function say(ConsolidationMatch $match, array $what): TestResponse
    {
        return $this->actingAs($this->preparer)->postJson($this->at('/matches/'.$match->id.'/decision'), $what);
    }

    /**
     * @param  array<int, string>  $seen
     * @param  list<int>|null  $ids
     */
    private function saySeveral(array $seen, ?string $note = null, ?array $ids = null): TestResponse
    {
        return $this->actingAs($this->preparer)->postJson($this->at('/matches/decisions'), [
            'ids' => $ids ?? array_keys($seen), 'state' => ConsolidationMatch::VERIFIED, 'note' => $note, 'seen_digests' => $seen,
        ]);
    }

    private function settle(?Company $company): void
    {
        $contact = $this->actingAs($this->preparer)->getJson($this->at('/matches/contacts'))->assertOk()->json('data.0.id');
        $this->actingAs($this->preparer)->postJson($this->at('/matches/contacts'), ['contact_id' => $contact, 'company_id' => $company?->id, 'note' => 'Asked their office'])->assertOk();
    }

    private function onAWord(string $other = 'Beta Second Company'): string
    {
        return 'Invoices of First Company to '.$other.' over 62.000 KWD are taken out on the word of whoever verified them, because the contact on one of the documents is not known for certain.';
    }
}
