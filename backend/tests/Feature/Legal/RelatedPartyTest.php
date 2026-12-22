<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\AuditLog;
use App\Models\Partner;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\TestCase;

/**
 * Whom an entity is related to, who said so, and what its books hold with them.
 */
final class RelatedPartyTest extends TestCase
{
    use HoldsTwoEntities;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();
    }

    #[Test]
    public function a_counterparty_related_only_after_the_transaction_date_is_not_listed_for_that_period(): void
    {
        $before = $this->sale('100', '2026-10-05');
        $after = $this->sale('250', '2026-11-20');
        $this->declareParty($this->entity, $this->sisterAtOurs, 'Synthetic Sister', ['effective_from' => '2026-11-01']);

        $listed = $this->ask($this->both, 'GET', $this->registerOf($this->entity, 'transactions?from=2026-10-01&to=2026-12-31'))->assertOk();

        self::assertSame([$after], $listed->json('data.*.id'));
        self::assertNotContains($before, $listed->json('data.*.id'));

        // Nor is it in what the register says the period came to.
        $row = $this->ask($this->both, 'GET', $this->registerOf($this->entity, '?from=2026-10-01&to=2026-12-31'))->json('data.0');
        self::assertSame([['sold', 1, '250.000', 'KWD']], $this->broughtTo($row['dealings']));
    }

    #[Test]
    public function a_party_that_stopped_being_related_keeps_what_was_done_while_it_was(): void
    {
        $during = $this->sale('100', '2026-10-05');
        $this->sale('250', '2026-11-20');
        $party = $this->declareParty($this->entity, $this->sisterAtOurs);

        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/end"), ['last_day' => '2026-10-31'])->assertOk();

        self::assertSame([$during], $this->ask($this->both, 'GET', $this->registerOf($this->entity, 'transactions?from=2026-01-01&to=2026-12-31'))->json('data.*.id'));
        self::assertFalse($this->ask($this->both, 'GET', $this->registerOf($this->entity))->json('data.0.stands'));
    }

    #[Test]
    public function a_name_that_looks_the_same_is_nobody_related(): void
    {
        $this->declareParty($this->entity, $this->sisterAtOurs, 'Sister as a contact');
        $lookalike = $this->party('AE', 'Sister as a contact');
        $this->document($lookalike, '2026-11-10');

        self::assertSame([], $this->ask($this->both, 'GET', $this->registerOf($this->entity, 'transactions?from=2026-01-01&to=2026-12-31'))->json('data'));
    }

    #[Test]
    public function the_party_is_the_business_and_not_one_of_its_people(): void
    {
        $person = Partner::query()->withoutCompanyScope()->create([
            'odoo_connection_id' => $this->company->odoo_connection_id, 'odoo_id' => 990_001,
            'commercial_partner_odoo_id' => $this->sisterAtOurs->odoo_id, 'company_id' => $this->company->id,
            'name' => 'A person there', 'display_name' => 'A person there', 'is_company' => false, 'active' => true,
        ]);

        $party = $this->declareParty($this->entity, $person);

        self::assertSame((int) $this->sisterAtOurs->id, (int) DB::table('related_parties')->where('id', $party)->value('partner_id'));

        // A document addressed to that person is with the business all the same.
        $sold = $this->document($person, '2026-11-10');
        self::assertSame([$sold], $this->ask($this->both, 'GET', $this->registerOf($this->entity, 'transactions'))->json('data.*.id'));
    }

    #[Test]
    public function a_credit_note_takes_away_and_a_draft_adds_nothing(): void
    {
        $party = $this->declareParty($this->entity, $this->sisterAtOurs);
        $this->sale('900.500');
        $this->document($this->sisterAtOurs, '2026-11-12', 'out_refund', ['amount_total' => '100.250', 'currency_code' => 'KWD']);
        $this->sale('5000', more: ['state' => 'draft']);
        $this->sale('7000', more: ['state' => 'cancel']);
        $this->document($this->sisterAtOurs, '2026-11-13', 'out_invoice', ['amount_total' => '40', 'currency_code' => 'AED']);
        $this->payment($this->sisterAtOurs, '60');
        $this->payment($this->sisterAtOurs, '61', more: ['state' => 'draft']);
        $this->payment($this->sisterAtOurs, '62', more: ['is_internal_transfer' => true]);

        $dealings = $this->ask($this->both, 'GET', $this->registerOf($this->entity))->json('data.0.dealings');

        self::assertEqualsCanonicalizing([
            ['sold', 1, '40.00', 'AED'], ['sold', 2, '800.250', 'KWD'], ['received', 1, '60.000', 'KWD'],
        ], $this->broughtTo($dealings));

        self::assertCount(1, $this->ask($this->both, 'GET', $this->registerOf($this->entity, 'transactions?flow=received&party='.$party))->json('data'));
    }

    #[Test]
    public function a_reader_without_the_permissions_sees_neither_who_it_is_nor_how_much(): void
    {
        $this->sale('100');
        $this->declareParty($this->entity, $this->sisterAtOurs, 'Synthetic Sister', ['basis_note' => 'Owned by the same family']);

        $page = $this->ask($this->reader, 'GET', $this->registerOf($this->entity))->assertOk();
        $rows = $this->ask($this->reader, 'GET', $this->registerOf($this->entity, 'transactions'))->assertOk();

        self::assertTrue($page->json('meta.names_withheld') && $page->json('meta.amounts_withheld'));
        self::assertSame([null, true, null, null], [$page->json('data.0.name'), $page->json('data.0.name_withheld'), $page->json('data.0.basis_note'), $page->json('data.0.dealings.0.amount')]);
        self::assertSame([null, null], [$rows->json('data.0.party.name'), $rows->json('data.0.amount')]);

        foreach ([$page, $rows] as $answer) {
            self::assertStringNotContainsString('Sister', $answer->getContent());
            self::assertStringNotContainsString('family', $answer->getContent());
        }

        // A search of the contacts would hand out the names one page at a time.
        $this->ask($this->reader, 'GET', $this->registerOf($this->entity, 'counterparties?search=Sister'))->assertForbidden();
        $this->ask($this->holderOf([$this->company], [Permissions::LEGAL_VIEW_SENSITIVE_PARTIES]), 'GET', $this->registerOf($this->entity, 'counterparties?search=Sister'))->assertForbidden();
        self::assertSame(['Sister as a contact'], $this->ask($this->both, 'GET', $this->registerOf($this->entity, 'counterparties?search=Sister'))->assertOk()->json('data.*.name'));

        foreach (AuditLog::query()->where('action', 'like', 'legal.%')->get() as $kept) {
            self::assertStringNotContainsString('Sister', (string) json_encode([$kept->context, $kept->changes]));
        }
    }

    #[Test]
    public function a_correction_takes_the_place_of_the_entry_and_what_is_known_about_the_party_goes_with_it(): void
    {
        $party = $this->declareParty($this->entity, $this->sisterAtOurs, 'Mistyped');
        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/facts"), [
            'kind' => 'tax_residency', 'country_code' => 'AE', 'effective_from' => '2026-01-01', 'checked_against' => 'Certificate of 2026',
        ])->assertCreated()->assertJsonPath('data.facts.0.country_code', 'AE')->assertJsonPath('data.facts.0.is_confirmed', true);

        $corrected = $this->declareParty($this->entity, $this->sisterAtOurs, 'Synthetic Sister', ['replaces_id' => $party, 'checked_against' => 'Its licence']);
        $rows = $this->ask($this->both, 'GET', $this->registerOf($this->entity))->json('data');

        self::assertSame([[$corrected, 'Synthetic Sister', true, ['AE']]], array_map(static fn (array $row): array => [
            $row['id'], $row['name'], $row['is_confirmed'], array_column($row['facts'], 'country_code'),
        ], $rows));
        self::assertSame('Mistyped', DB::table('related_parties')->where('id', $party)->value('name'));

        // The entry it replaced takes nothing more.
        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/facts"), ['kind' => 'beneficial_owner', 'holds' => true, 'effective_from' => '2026-01-01'])->assertNotFound();
    }

    #[Test]
    public function whether_the_income_is_really_its_own_is_withheld_with_the_names(): void
    {
        $party = $this->declareParty($this->entity, $this->sisterAtOurs);
        $fact = $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/facts"), [
            'kind' => 'beneficial_owner', 'holds' => false, 'effective_from' => '2026-01-01',
        ])->assertCreated()->json('data.facts.0');

        self::assertSame([false, false, false], [$fact['holds'], $fact['withheld'], $fact['is_confirmed']]);
        $seen = $this->ask($this->reader, 'GET', $this->registerOf($this->entity))->json('data.0.facts.0');
        self::assertSame([null, true], [$seen['holds'], $seen['withheld']]);

        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/facts/{$fact['id']}/confirmation"), ['checked_against' => 'Signed statement'])
            ->assertOk()->assertJsonPath('data.facts.0.is_confirmed', true);
        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$party}/facts/{$fact['id']}/end"), ['last_day' => '2026-06-30'])
            ->assertOk()->assertJsonPath('data.facts.0.effective_to', '2026-06-30');
    }

    #[Test]
    public function what_a_model_suggests_relates_nobody_until_a_person_confirms_it(): void
    {
        $sold = $this->sale('100');
        $suggested = $this->declareParty($this->entity, $this->sisterAtOurs, 'Synthetic Sister', ['provenance' => 'ai_proposed', 'confidence' => 0.7]);

        $page = $this->ask($this->both, 'GET', $this->registerOf($this->entity));
        self::assertSame([[], [$suggested]], [$page->json('data'), $page->json('meta.proposals.*.id')]);
        self::assertSame([], $this->ask($this->both, 'GET', $this->registerOf($this->entity, 'transactions'))->json('data'));

        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$suggested}/confirmation"), ['checked_against' => 'The register of companies'])->assertOk();
        self::assertSame([$sold], $this->ask($this->both, 'GET', $this->registerOf($this->entity, 'transactions'))->json('data.*.id'));
    }

    #[Test]
    public function what_cannot_be_declared_is_refused_with_its_reason_in_both_languages(): void
    {
        $elsewhere = $this->party('AE', of: $this->otherCompany);
        $this->declareParty($this->entity, $this->sisterAtOurs);
        $body = ['name' => 'Somebody', 'basis' => 'control', 'effective_from' => '2026-01-01'];

        $refused = function (array $more, string $why) use ($body): void {
            $answer = $this->ask($this->both, 'POST', $this->registerOf($this->entity), [...$body, ...$more])->assertStatus(422);
            self::assertContains($why, $answer->json('problems'));
            self::assertNotSame($answer->json('reasons.0.text'), $answer->json('reasons.0.text_ar'));
        };

        $refused(['partner_id' => $this->sisterAtOurs->id], 'it_is_already_on_the_register');
        $refused(['partner_id' => $elsewhere->id], 'the_counterparty_is_not_in_these_books');
        $refused(['counterparty_legal_entity_id' => $this->entity->id], 'the_other_entity_was_not_found');
        $refused(['counterparty_legal_entity_id' => 999_999], 'the_other_entity_was_not_found');
        $refused(['effective_to' => '2025-12-31'], 'the_end_is_before_the_start');

        // Somebody who does not hold the other entity is told the same as if there were none.
        $answer = $this->ask($this->holderOf([$this->company]), 'POST', $this->registerOf($this->entity), [...$body, 'counterparty_legal_entity_id' => $this->sister->id])->assertStatus(422);
        self::assertSame(['the_other_entity_was_not_found'], $answer->json('problems'));

        // And may not write, or reach another entity's register at all, without the right to.
        $this->ask($this->reader, 'POST', $this->registerOf($this->entity), $body)->assertForbidden();
        $this->ask($this->holderOf([$this->company]), 'GET', $this->registerOf($this->sister))->assertNotFound();
        $theirs = $this->declareParty($this->sister, $this->oursAtSisters);
        $this->ask($this->both, 'POST', $this->registerOf($this->entity, "{$theirs}/end"), ['last_day' => '2026-12-01'])->assertNotFound();
        $this->ask($this->both, 'GET', $this->registerOf($this->entity, "{$theirs}/ledgers"))->assertNotFound();
    }

    /**
     * @param  list<array<string, mixed>>  $dealings
     * @return list<array{0: string, 1: int, 2: string, 3: string}>
     */
    private function broughtTo(array $dealings): array
    {
        return array_map(static fn (array $one): array => [$one['flow'], $one['count'], $one['amount']['amount'], $one['amount']['currency']], $dealings);
    }
}
