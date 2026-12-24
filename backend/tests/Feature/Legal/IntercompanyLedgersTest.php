<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Models\Approval;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\IntercompanyRelationship;
use App\Models\LegalAccountingImport;
use App\Models\LegalEntityCompany;
use App\Models\RelatedParty;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClassConstant;
use Tests\Support\HoldsTwoEntities;
use Tests\Support\KeepsBooksByHand;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * Two of the owner's entities side by side: who may put them there, what is compared, and what a
 * reader of one side is told of the other.
 */
final class IntercompanyLedgersTest extends TestCase
{
    use HoldsTwoEntities;
    use KeepsBooksByHand;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();
    }

    #[Test]
    public function a_revoked_intercompany_relationship_stops_the_link_on_the_next_read(): void
    {
        $party = $this->nameEachOther();
        $sale = $this->sale('1000');
        $purchase = $this->purchase('1000', more: ['ref' => $this->numberOf($sale)]);
        $pair = ['what' => 'document', 'ours' => $sale, 'theirs' => $purchase];

        self::assertFalse($this->ledgers($party)->json('data.other_side.is_open'));
        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), $pair)->assertForbidden();

        $link = $this->linkTheTwo();
        $open = $this->ledgers($party);
        self::assertTrue($open->json('data.other_side.is_open'));
        self::assertSame(['same_reference', $purchase], [$open->json('data.flows.0.rows.0.basis'), $open->json('data.flows.0.rows.0.theirs.id')]);
        $made = $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), $pair)->assertCreated()->json('data.id');
        self::assertSame('linked_by_a_person', $this->ledgers($party)->json('data.flows.0.rows.0.basis'));

        // Only the relationship is touched. The pair somebody made under it is still there.
        $this->ask($this->both, 'POST', "intercompany-links/{$link}/revocation", ['because' => 'The mandate ended.'])
            ->assertOk()->assertJsonPath('data.state', 'revoked');

        $closed = $this->ledgers($party);
        self::assertFalse($closed->json('data.other_side.is_open'));
        self::assertStringNotContainsString($this->numberOf($purchase), $closed->getContent());
        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), $pair)->assertForbidden();
        $this->ask($this->both, 'DELETE', $this->registerOf($this->entity, "{$party}/pairs/{$made}"))->assertForbidden();
        self::assertSame(1, DB::table('intercompany_links')->count());

        // Linked again, it is another mandate, and what was paired under the first is not carried over.
        $this->linkTheTwo();
        self::assertSame('same_reference', $this->ledgers($party)->json('data.flows.0.rows.0.basis'));

        // Who can see what has changed three times, and each is on the trail a security review reads.
        $watched = (new ReflectionClassConstant(AuditLogger::class, 'SECURITY_ACTIONS'))->getValue();

        foreach (['legal.intercompany_relationship_approved' => 2, 'legal.intercompany_relationship_revoked' => 1] as $action => $times) {
            self::assertContains($action, $watched);
            self::assertSame($times, AuditLog::query()->where('action', $action)->count(), $action);
        }
    }

    #[Test]
    public function a_reader_holding_one_side_sees_no_counterparty_fact(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        $sale = $this->sale('1000');
        $purchase = $this->purchase('1190', more: ['ref' => $this->numberOf($sale)]);
        $unseen = $this->purchase('77.125');
        $one = $this->holderOf([$this->company]);

        $ledgers = $this->ledgers($party, $one);
        $row = $ledgers->json('data.flows.0.rows.0');

        self::assertSame([$sale, null, null, null, []], [$row['ours']['id'], $row['theirs'], $row['basis'], $row['link_id'], $row['why']]);
        self::assertSame([null, null], [$ledgers->json('data.flows.0.theirs'), $ledgers->json('data.flows.0.differences')]);
        self::assertSame([null, null], [$ledgers->json('data.flows.0.ours.0.unmatched'), $ledgers->json('data.flows.0.ours.0.unmatched_count')]);
        self::assertSame(0, $ledgers->json('data.flows.0.to_look_at'));

        $register = $this->ask($one, 'GET', $this->registerOf($this->entity))->assertOk();
        self::assertSame([null, true, null, null], [$register->json('data.0.name'), $register->json('data.0.name_withheld'), $register->json('data.0.entity'), $register->json('data.0.link')]);

        $transactions = $this->ask($one, 'GET', $this->registerOf($this->entity, 'transactions'))->assertOk();
        $links = $this->ask($one, 'GET', 'intercompany-links')->assertOk();
        self::assertSame([], $links->json('data'));

        foreach ([$ledgers, $register, $transactions, $links] as $answer) {
            foreach (['Synthetic Sister', $this->numberOf($purchase), $this->numberOf($unseen), '1190', '77.125'] as $secret) {
                self::assertStringNotContainsString($secret, $answer->getContent());
            }
        }

        // The same page, for somebody who holds both, has all of it.
        self::assertStringContainsString('1190.000', $this->ledgers($party)->getContent());
    }

    #[Test]
    public function the_withholding_shape_does_not_distinguish_missing_relationship_from_missing_company(): void
    {
        $party = $this->nameEachOther();
        $this->sale('1000');
        $this->purchase('1000');
        $ask = ['what' => 'document', 'ours' => 1, 'theirs' => 1];
        $one = $this->holderOf([$this->company]);

        // Holding both, with no link.
        $noLink = $this->ledgers($party)->assertOk()->json();
        $noLinkRefusal = $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), $ask)->assertForbidden()->json();

        // Holding both entities, and not every company of the other one.
        $this->linkTheTwo();
        $noCompany = $this->ledgers($party, $one)->assertOk()->json();
        $noCompanyRefusal = $this->ask($one, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), $ask)->assertForbidden()->json();

        self::assertSame($noLink, $noCompany);
        self::assertSame($noLinkRefusal, $noCompanyRefusal);

        // And a party that is nobody's entity reads the same but for its own rows.
        $outsider = $this->declareParty($this->entity, $this->party('AE'), 'Somebody else');
        $nobody = $this->ledgers($outsider)->assertOk()->json();
        self::assertSame([$noLink['data']['other_side'], $noLink['meta']], [$nobody['data']['other_side'], $nobody['meta']]);
    }

    #[Test]
    public function an_unmatched_intercompany_balance_is_reported_not_eliminated(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        $paired = $this->sale('1000');
        $this->purchase('1000', more: ['ref' => $this->numberOf($paired)]);
        $alone = $this->sale('250.500', '2026-11-20');
        $short = $this->sale('300', '2026-12-01');
        $this->purchase('290', '2026-12-02', ['ref' => $this->numberOf($short)]);

        $sold = $this->ledgers($party)->json('data.flows.0');

        self::assertSame('sold', $sold['flow']);
        self::assertSame(['1550.500', 3, '250.500', 1], [$sold['ours'][0]['recorded']['amount'], $sold['ours'][0]['count'], $sold['ours'][0]['unmatched']['amount'], $sold['ours'][0]['unmatched_count']]);
        self::assertSame(['1290.000', 2, '0.000', 0], [$sold['theirs'][0]['recorded']['amount'], $sold['theirs'][0]['count'], $sold['theirs'][0]['unmatched']['amount'], $sold['theirs'][0]['unmatched_count']]);
        self::assertSame(['KWD', 'ok', '260.500'], [$sold['differences'][0]['currency'], $sold['differences'][0]['difference']['state'], $sold['differences'][0]['difference']['value']]);

        // What needs somebody comes first, and says what is the matter.
        self::assertSame([[$short, ['the_amounts_differ']], [$alone, ['not_found_on_the_other_side']], [$paired, []]],
            array_map(static fn (array $row): array => [$row['ours']['id'], $row['why']], $sold['rows']));
        self::assertSame([2, 3], [$sold['to_look_at'], $sold['total']]);

        // From the other end it is the same story with the sides exchanged.
        $theirRow = (int) DB::table('related_parties')->where('legal_entity_id', $this->sister->id)->value('id');
        $bought = $this->ask($this->both, 'GET', $this->registerOf($this->sister, "{$theirRow}/ledgers"))->assertOk()->json('data.flows.1');
        self::assertSame(['bought', '1290.000', '1550.500', '-260.500'], [$bought['flow'], $bought['ours'][0]['recorded']['amount'], $bought['theirs'][0]['recorded']['amount'], $bought['differences'][0]['difference']['value']]);
    }

    #[Test]
    public function nothing_in_the_ledger_is_written_by_the_reconciliation(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        [$sale, $purchase] = [$this->sale('1000'), $this->purchase('990')];
        [$in, $out] = [$this->payment($this->sisterAtOurs, '500'), $this->payment($this->oursAtSisters, '500', 'outbound', of: $this->otherCompany)];
        DB::table('accounting_entry_lines')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 1, 'company_id' => $this->company->id,
            'move_odoo_id' => 1, 'invoice_id' => $sale, 'move_state' => 'posted', 'date' => '2026-11-10', 'debit' => '1000',
            'balance' => '1000', 'company_currency_code' => 'KWD', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $before = $this->booksAsTheyAre();
        $this->ledgers($party)->assertOk();

        foreach ([['document', $sale, $purchase], ['payment', $in, $out]] as [$what, $ours, $theirs]) {
            $made = $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), ['what' => $what, 'ours' => $ours, 'theirs' => $theirs])
                ->assertCreated()->json('data.id');
        }

        $flows = collect($this->ledgers($party)->json('data.flows'))->keyBy('flow');
        self::assertSame(['the_amounts_differ'], $flows['sold']['rows'][0]['why']);
        self::assertSame(['linked_by_a_person', []], [$flows['received']['rows'][0]['basis'], $flows['received']['rows'][0]['why']]);
        $this->ask($this->both, 'DELETE', $this->registerOf($this->entity, "{$party}/pairs/{$made}"))->assertOk();
        self::assertSame('same_amount_and_near_date', collect($this->ledgers($party)->json('data.flows'))->firstWhere('flow', 'received')['rows'][0]['basis']);

        self::assertSame($before, $this->booksAsTheyAre());
    }

    #[Test]
    public function two_rows_are_paired_only_when_they_are_two_ends_of_one_movement_between_the_two(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        $sale = $this->sale('1000');
        $purchase = $this->purchase('1000');
        $theirSale = $this->document($this->oursAtSisters, '2026-11-10', 'out_invoice', of: $this->otherCompany);
        $stranger = $this->document($this->party('AE', of: $this->otherCompany), '2026-11-10', 'in_invoice', of: $this->otherCompany);

        $refused = function (int $ours, int $theirs, string $why) use ($party): void {
            $answer = $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), ['what' => 'document', 'ours' => $ours, 'theirs' => $theirs])->assertStatus(422);
            self::assertSame([$why], $answer->json('problems'));
        };

        $refused($sale, $stranger, 'that_row_is_not_between_these_two');
        $refused($sale, $theirSale, 'they_are_not_two_ends_of_one_movement');
        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/pairs"), ['what' => 'document', 'ours' => $sale, 'theirs' => $purchase])->assertCreated();
        $refused($sale, $this->purchase('1000'), 'one_of_them_is_already_paired');

        // Somebody who may not keep records of the entity may not say so either.
        $this->ask($this->holderOf([$this->company, $this->otherCompany], [Permissions::LEGAL_MANAGE_OBLIGATIONS]), 'POST',
            $this->registerOf($this->entity, "{$party}/pairs"), ['what' => 'document', 'ours' => $sale, 'theirs' => $purchase])->assertForbidden();
    }

    #[Test]
    public function a_side_kept_in_two_accounts_is_totalled_twice_and_never_together(): void
    {
        $party = $this->nameEachOther();
        $elsewhere = $this->connection->replicate(['id']);
        $elsewhere->forceFill(['name' => 'Another account', 'base_url' => 'https://another-account.example.test'])->save();
        $third = Company::query()->create([
            'odoo_connection_id' => $elsewhere->id, 'odoo_id' => 1, 'name' => 'Sister in another account',
            'currency_code' => 'AED', 'country_code' => 'AE', 'is_active' => true, 'sequence' => 3,
        ]);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $this->sister->id, 'company_id' => $third->id, 'odoo_connection_id' => $elsewhere->id,
            'link_state' => LegalEntityCompany::VERIFIED, 'verified_by' => $this->both->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $this->sister->id);
        $some = $this->holderOf([$this->company, $this->otherCompany]);
        $this->both->companies()->sync([$this->company->id, $this->otherCompany->id, $third->id]);
        $oursThere = $this->party('KW', 'Trading there', of: $third);
        $this->declareParty($this->sister, $oursThere, 'Synthetic Trading', ['counterparty_legal_entity_id' => $this->entity->id]);
        $this->linkTheTwo();

        $this->sale('700');
        $this->purchase('300');
        $this->document($oursThere, '2026-11-10', 'in_invoice', ['amount_total' => '400', 'currency_code' => 'KWD'], $third);

        $sold = $this->ledgers($party)->json('data.flows.0');

        self::assertSame(['300.000', '400.000'], array_map(static fn (array $one): string => $one['recorded']['amount'], $sold['theirs']));
        self::assertCount(2, array_unique(array_map(static fn (array $one): int => $one['odoo_connection']['id'], $sold['theirs'])));
        self::assertSame(['unavailable', 'nothing_to_compare'], [$sold['differences'][0]['difference']['state'], $sold['differences'][0]['difference']['reason']]);
        self::assertStringContainsString('more than one Odoo account', $sold['differences'][0]['difference']['detail']);

        // Whoever holds one of its companies and not the other holds that side in part, which is not at all.
        self::assertFalse($this->ledgers($party, $some)->json('data.other_side.is_open'));
        self::assertSame([], $this->ask($some, 'GET', 'intercompany-links')->json('data'));
    }

    #[Test]
    public function a_side_that_names_nobody_is_not_a_side_with_nothing(): void
    {
        // Only our side has said who the other is in its books.
        $party = $this->declareParty($this->entity, $this->sisterAtOurs, 'Synthetic Sister', ['counterparty_legal_entity_id' => $this->sister->id]);
        $this->linkTheTwo();
        $this->sale('1000');
        $this->purchase('1000');

        $answer = $this->ledgers($party);
        $sold = $answer->json('data.flows.0');

        self::assertSame([['theirs', 'theirs_names_nobody']], array_map(static fn (array $one): array => [$one['side'], $one['key']], $answer->json('data.not_known')));
        self::assertNull($sold['theirs']);
        self::assertSame([null, [], 'nothing_to_compare'], [$sold['ours'][0]['unmatched'], $sold['rows'][0]['why'], $sold['differences'][0]['difference']['reason']]);

        // Held by a grant of its own, with no company behind it: there is no ledger on that side at all.
        LegalEntityCompany::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->sister->id)->update([
            'link_state' => 'unlinked', 'unlinked_by' => $this->both->id, 'unlinked_at' => now(), 'reason' => 'Sold.',
        ]);
        LegalAccountingImport::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->sister->id)->delete();
        UserLegalEntityAccess::query()->create(['user_id' => $this->both->id, 'legal_entity_id' => $this->sister->id]);
        self::assertSame(['theirs_has_no_books'], $this->ledgers($party)->json('data.not_known.*.key'));
    }

    /** An entry of its own books names nobody, so there is nothing of that side for ours to agree with. */
    #[Test]
    public function a_side_that_is_not_on_odoo_neither_agrees_nor_disagrees_and_says_why(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        $sale = $this->sale('1000');
        $this->purchase('1000', more: ['ref' => $this->numberOf($sale)]);
        $both = $this->ledgers($party)->json('data.flows.0');
        self::assertSame([0, 1, 1], [$both['to_look_at'], $both['agree'], $both['total']]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->sister->id)->update([
            'link_state' => 'unlinked', 'unlinked_by' => $this->both->id, 'unlinked_at' => now(), 'reason' => 'It left Odoo.',
        ]);
        UserLegalEntityAccess::query()->create(['user_id' => $this->both->id, 'legal_entity_id' => $this->sister->id]);
        // Typed by somebody who may read every entry of its books.
        $writes = $this->userWith([], isOwner: true);
        $this->counted($this->ask($writes, 'POST', "entities/{$this->sister->id}/books/entries", [
            'entry_date' => '2026-11-10', 'amount' => '1000', 'currency' => 'KWD', 'source_note' => 'Bill',
            'debit_name' => 'Purchases', 'debit_type' => 'expense', 'credit_name' => 'Owed to suppliers', 'credit_type' => 'liability',
        ]), $writes);

        $here = $this->ledgers($party);
        $sold = $here->json('data.flows.0');
        self::assertSame([['theirs', 'theirs_is_not_on_odoo', true]], self::whatIsMissing($here));
        self::assertSame([null, 0, 0, 1], [$sold['theirs'], $sold['to_look_at'], $sold['agree'], $sold['total']]);

        // Seen from that side it is its own ledger that cannot be shown, and never shown as nothing.
        $mirror = RelatedParty::query()->withoutLegalEntityScope()->where('legal_entity_id', $this->sister->id)->value('id');
        $there = $this->ask($this->both, 'GET', $this->registerOf($this->sister, "{$mirror}/ledgers"));
        $bought = collect($there->json('data.flows'))->firstWhere('total', 1);
        self::assertSame([['ours', 'ours_is_not_on_odoo', true]], self::whatIsMissing($there));
        self::assertSame([null, 0, 'nothing_to_compare'], [$bought['ours'], $bought['agree'], $bought['differences'][0]['difference']['reason']]);
        self::assertSame(['own_entries', false], [$there->json('meta.books.read_from'), $there->json('meta.books.are_there')]);
    }

    #[Test]
    public function books_last_read_before_the_period_ended_are_said_to_be(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        $this->sale('1000');

        foreach (['invoices' => '2026-12-09 03:00:00', 'payments' => '2026-12-21 03:00:00'] as $step => $read) {
            DB::table('sync_checkpoints')->insert([
                'odoo_connection_id' => $this->company->odoo_connection_id, 'company_id' => $this->otherCompany->id, 'step_key' => $step, 'model' => 'account.move',
                'last_success_at' => $read, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $not = $this->ledgers($party)->json('data.not_known.0');
        self::assertSame(['theirs', 'theirs_was_read_before_the_end'], [$not['side'], $not['key']]);
        self::assertStringContainsString('2026-12-09', $not['text']);
        self::assertStringContainsString('2026-12-09', $not['text_ar']);

        // A period that ended before then was read to its end.
        self::assertSame([], $this->ledgers($party, path: '?from=2026-11-01&to=2026-11-30')->json('data.not_known'));
    }

    /** One of two sources of the same side was read, and the other never was. */
    #[Test]
    public function what_was_read_does_not_vouch_for_what_was_not(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        $sale = $this->sale('1000');
        $this->purchase('400');

        $read = fn (string $step): bool => DB::table('sync_checkpoints')->insert([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'company_id' => $this->otherCompany->id, 'step_key' => $step, 'model' => 'account.move',
            'last_success_at' => '2026-12-21 03:00:00', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $read('invoices');

        $answer = $this->ledgers($party, path: '?from=2026-11-01&to=2026-11-30');
        self::assertSame(['theirs_is_read_in_part'], $answer->json('data.not_known.*.key'));
        // What was found there is still added up. What was not found there is not called missing.
        $sold = $answer->json('data.flows.0');
        self::assertSame(['400.000', null, 'nothing_to_compare'], [$sold['theirs'][0]['recorded']['amount'], $sold['ours'][0]['unmatched'], $sold['differences'][0]['difference']['reason']]);
        self::assertSame([[null, ['not_found_on_this_side']], [$sale, []]], array_map(static fn (array $row): array => [$row['ours']['id'] ?? null, $row['why']], $sold['rows']));

        $read('payments');
        self::assertSame([], $this->ledgers($party, path: '?from=2026-11-01&to=2026-11-30')->json('data.not_known'));
    }

    #[Test]
    public function amounts_are_withheld_and_the_count_of_what_needs_somebody_is_not(): void
    {
        $party = $this->nameEachOther();
        $this->linkTheTwo();
        $this->sale('1234');

        $answer = $this->ledgers($party, $this->holderOf([$this->company, $this->otherCompany], [Permissions::FINANCE_VIEW]));
        $sold = $answer->json('data.flows.0');

        self::assertTrue($answer->json('meta.amounts_withheld'));
        self::assertSame([null, 1, null, 'not_permitted'], [$sold['ours'][0]['recorded'], $sold['to_look_at'], $sold['rows'][0]['ours']['amount'], $sold['differences'][0]['difference']['reason']]);
        self::assertFigureNowhere('1234', $answer->getContent());
    }

    #[Test]
    public function a_period_with_more_than_can_be_compared_is_refused_and_not_cut_short(): void
    {
        $party = $this->nameEachOther();
        $row = (array) DB::table('invoices')->where('id', $this->sale('1'))->first();
        unset($row['id']);
        $rows = array_map(static fn (int $n): array => [...$row, 'odoo_id' => 5_000_000 + $n], range(1, 2000));

        foreach (array_chunk($rows, 500) as $some) {
            DB::table('invoices')->insert($some);
        }

        $answer = $this->ledgers($party)->assertStatus(422);
        self::assertSame(['the_period_holds_too_many_documents'], $answer->json('problems'));
    }

    #[Test]
    public function two_entities_are_linked_only_by_somebody_with_both_and_with_an_approval_for_exactly_that(): void
    {
        $body = ['legal_entity_id' => $this->sister->id, 'counterparty_legal_entity_id' => $this->entity->id, 'purpose' => 'Agree the balances.'];
        $one = $this->holderOf([$this->company]);

        $refusal = $this->ask($one, 'POST', 'intercompany-links', $body)->assertStatus(422);
        self::assertSame(['choose_two_entities_you_hold'], $refusal->json('problems'));
        self::assertSame($refusal->json('problems'), $this->ask($one, 'POST', 'intercompany-links', [...$body, 'legal_entity_id' => 999_999])->json('problems'));
        $this->ask($this->holderOf([$this->company, $this->otherCompany], [Permissions::LEGAL_MANAGE_ENTITIES]), 'POST', 'intercompany-links', $body)->assertForbidden();

        // The two can be named whichever company is selected, and by nobody who holds one of them.
        $nameable = fn (User $by): array => array_column($this->ask($by, 'GET', "intercompany-links?companies={$this->company->id}")->assertOk()->json('meta.entities'), 'id');
        self::assertSame([[$this->entity->id, $this->sister->id], [$this->entity->id]], [$nameable($this->both), $nameable($one)]);

        $asked = $this->ask($this->both, 'POST', 'intercompany-links', $body)->assertStatus(202)->json('data');
        self::assertSame(['a_request_is_already_waiting'], $this->ask($this->both, 'POST', 'intercompany-links', $body)->assertStatus(422)->json('problems'));

        // One row for the pair whichever side asked, and it opens nothing while it waits.
        $row = IntercompanyRelationship::query()->withoutGlobalScopes()->findOrFail($asked['id']);
        self::assertSame([$this->entity->id, $this->sister->id, 'requested'], [(int) $row->legal_entity_id, (int) $row->counterparty_legal_entity_id, $row->state]);
        self::assertFalse($this->ledgers($this->nameEachOther())->json('data.other_side.is_open'));
        $this->ask($this->both, 'POST', "intercompany-links/{$row->id}/approval", ['approval_id' => $asked['approval_id']])->assertStatus(422);
        $waitsOn = fn (): array => $this->ask($this->both, 'GET', 'intercompany-links')->json('data.0');
        self::assertSame([$asked['approval_id'], 'pending'], [$waitsOn()['approval_id'], $waitsOn()['approval']['status']]);

        $this->decided($asked['approval_id'], $this->both);
        self::assertSame(['id' => $asked['approval_id'], 'status' => 'approved'], $waitsOn()['approval']);

        // Words changed after they were approved are other words.
        DB::table('intercompany_relationships')->where('id', $row->id)->update(['purpose' => 'Something else.']);
        $this->ask($this->both, 'POST', "intercompany-links/{$row->id}/approval", ['approval_id' => $asked['approval_id']])->assertStatus(422);
        DB::table('intercompany_relationships')->where('id', $row->id)->update(['purpose' => $body['purpose']]);

        $this->ask($one, 'POST', "intercompany-links/{$row->id}/approval", ['approval_id' => $asked['approval_id']])->assertNotFound();
        $done = $this->ask($this->both, 'POST', "intercompany-links/{$row->id}/approval", ['approval_id' => $asked['approval_id']])->assertOk();
        self::assertSame($asked['approval_id'], $done->json('data.approval_id'));
        self::assertNotNull(Approval::query()->withoutGlobalScopes()->findOrFail($asked['approval_id'])->consumed_at);
        self::assertSame(['the_two_are_already_linked'], $this->ask($this->both, 'POST', 'intercompany-links', $body)->json('problems'));

        // Taken back, it can be asked for again and starts from nothing.
        $this->ask($this->both, 'POST', "intercompany-links/{$row->id}/revocation", ['because' => 'Finished.'])->assertOk();
        self::assertSame(['it_was_already_taken_back'], $this->ask($this->both, 'POST', "intercompany-links/{$row->id}/revocation", ['because' => 'Again.'])->assertStatus(422)->json('problems'));
        $this->ask($this->both, 'POST', 'intercompany-links', $body)->assertStatus(202);
        self::assertSame(['requested', 'revoked'], $this->ask($this->both, 'GET', 'intercompany-links')->json('data.*.state'));
    }

    /** @return list<array{string, string, bool}> */
    private static function whatIsMissing(TestResponse $answer): array
    {
        return array_map(static fn (array $one): array => [$one['side'], $one['key'], $one['is_silent']], $answer->json('data.not_known'));
    }

    private function ledgers(int $party, ?User $as = null, string $path = ''): TestResponse
    {
        return $this->ask($as ?? $this->both, 'GET', $this->registerOf($this->entity, "{$party}/ledgers{$path}"));
    }

    /** @return array<string, string> a fingerprint of every table of the books these screens read */
    private function booksAsTheyAre(): array
    {
        return array_map(static fn (string $table): string => (string) DB::table($table)
            ->selectRaw("md5(coalesce(string_agg({$table}::text, '|' order by id), '')) as print")->value('print'),
            ['invoices' => 'invoices', 'items' => 'invoice_items', 'payments' => 'payments', 'entries' => 'accounting_entry_lines', 'partners' => 'partners']);
    }
}
