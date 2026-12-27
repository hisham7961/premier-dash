<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Legal\JurisdictionRetention;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * The inventory behind the refusal, held against the live schema.
 *
 * `JurisdictionRetention` refuses a delete by counting what points at the row. A count is only as
 * honest as its list of tables, and a list of tables written by hand goes stale the moment M2 adds
 * one. So the lists are compared against `information_schema` here: a new column referencing
 * `jurisdictions.id` or `legal_authorities.id` fails this test until somebody names its table.
 *
 * Without it the failure is silent in the worst way. An unlisted table is counted as nothing, the
 * guard decides the row is unused, the delete goes through, and the cascade detaches the rows the
 * list forgot. The owner is told the jurisdiction was removed and nothing else — §30's record of a
 * decision, quietly wrong.
 *
 * The behaviour of the refusal itself lives in `JurisdictionRegistryTest`; this file is about the
 * schema the refusal is computed from.
 */
final class JurisdictionRetentionTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Every foreign key in the database, with the table it points at and what a delete does to it.
     *
     * One query rather than four: the three tests below ask different questions of the same facts,
     * and a single shape keeps them asking about the same schema.
     *
     * @return list<object{child: string, column: string, parent: string, delete_rule: string}>
     */
    private function foreignKeys(): array
    {
        // Out of the catalogue itself: the views of the standard over it take minutes once there are some hundred tables.
        return DB::select(<<<'SQL'
            select child.relname  as child,
                   a.attname      as column,
                   parent.relname as parent,
                   case c.confdeltype
                     when 'a' then 'NO ACTION'
                     when 'r' then 'RESTRICT'
                     when 'c' then 'CASCADE'
                     when 'n' then 'SET NULL'
                     when 'd' then 'SET DEFAULT'
                   end            as delete_rule
            from pg_constraint c
            join pg_class child on child.oid = c.conrelid
            join pg_class parent on parent.oid = c.confrelid
            join pg_attribute a on a.attrelid = c.conrelid and a.attnum = any (c.conkey)
            where c.contype = 'f'
              and c.connamespace = 'public'::regnamespace
        SQL);
    }

    /**
     * @param  list<string>  $parents
     * @return list<string>
     */
    private function tablesPointingAt(array $parents): array
    {
        $tables = [];

        foreach ($this->foreignKeys() as $key) {
            if (in_array($key->parent, $parents, true)) {
                $tables[$key->child] = true;
            }
        }

        $names = array_keys($tables);
        sort($names);

        return $names;
    }

    #[Test]
    public function the_table_list_covers_every_table_keyed_by_a_jurisdiction(): void
    {
        $listed = collect([
            ...JurisdictionRetention::STRUCTURE_TABLES,
            ...JurisdictionRetention::RECORD_TABLES,
            ...JurisdictionRetention::KNOWLEDGE_TABLES,
            ...JurisdictionRetention::AUTHORISATION_TABLES,
        ])->unique()->sort()->values()->all();

        self::assertSame(
            $this->tablesPointingAt(['jurisdictions']),
            $listed,
            'Every table referencing jurisdictions.id must be named in one of JurisdictionRetention\'s '
                .'four lists: the registry\'s own structure, somebody\'s business records, public legal '
                .'knowledge, or the record of an authorisation. A table missing from all four is counted '
                .'as nothing, so the delete is allowed and the cascade detaches it in silence.',
        );
    }

    #[Test]
    public function the_authority_list_covers_every_table_keyed_by_an_authority(): void
    {
        $listed = collect(array_keys(JurisdictionRetention::AUTHORITY_TABLES))->sort()->values()->all();

        self::assertSame(
            $this->tablesPointingAt(['legal_authorities']),
            $listed,
            'Every table referencing legal_authorities.id must be named in '
                .'JurisdictionRetention::AUTHORITY_TABLES. A registration or a source whose table is '
                .'missing from it would lose its issuing authority with no error and no record.',
        );
    }

    /**
     * A place or an authority nobody registered cannot be written down anywhere.
     *
     * The two lists above start from the keys the database has, so a column that names a place and is
     * no key would be on neither, and would keep whatever number it was given.
     */
    #[Test]
    public function every_column_that_names_a_place_or_an_authority_is_a_key_into_the_register(): void
    {
        $keys = [];

        foreach ($this->foreignKeys() as $key) {
            $keys[$key->child.'.'.$key->column] = $key->parent;
        }

        $named = [];

        foreach (DB::select(<<<'SQL'
            select table_name || '.' || column_name as "column",
                   case when column_name ~ 'jurisdiction' then 'jurisdictions' else 'legal_authorities' end as register
            from information_schema.columns
            where table_schema = 'public' and column_name ~ '(^|_)(jurisdiction|authority)_ids?$'
            order by 1
        SQL) as $row) {
            $named[$row->column] = $row->register;
        }

        // A list of places is no key. Each is looked up when a study is saved, and again when it is asked,
        // which `ExpansionApiTest::a_place_the_register_does_not_know_is_refused_and_no_study_is_kept` holds.
        self::assertSame('jurisdictions', $named['expansion_studies.jurisdiction_ids'] ?? null);
        unset($named['expansion_studies.jurisdiction_ids']);

        // Which source a company believes for a fact is an authority of another kind, and leads to its own table.
        self::assertSame('fabric_authorities', $keys['fabric_authority_voices.fabric_authority_id'] ?? null);
        unset($named['fabric_authority_voices.fabric_authority_id']);

        self::assertGreaterThan(40, count($named));
        self::assertSame([], array_diff_assoc($named, $keys), 'Make these columns foreign keys to the register they name.');
    }

    /** A second table of countries or of authorities would be a second answer to which there are. */
    #[Test]
    public function there_is_one_register_of_places_and_one_of_authorities(): void
    {
        $tables = array_column(DB::select(<<<'SQL'
            select table_name from information_schema.tables
            where table_schema = 'public' and table_type = 'BASE TABLE'
              and table_name ~ '(^|_)(country|countries|jurisdictions?|authority|authorities|territory|territories|regions?)(_|$)'
            order by 1
        SQL), 'table_name');

        // What a place asks for is kept in packs, and each names the row of the register it is about. The two of the
        // connectivity center say which source is believed for a fact, and name no office of any state.
        self::assertSame(['country_pack_dry_runs', 'country_pack_versions', 'country_packs', 'fabric_authorities', 'fabric_authority_voices', 'jurisdictions', 'legal_authorities'], $tables);
    }

    #[Test]
    public function nothing_cascades_into_a_jurisdiction_so_its_guard_always_fires(): void
    {
        // `assertSafeToDelete` is an Eloquent `deleting` event, and an Eloquent event cannot see a row
        // the database removes by cascade. So the guard holds only while nothing deletes a
        // jurisdiction on another table's behalf. The day somebody makes a key into `jurisdictions`
        // CASCADE, the refusal becomes decorative and this test is the only thing that would say so.
        //
        // `legal_authorities` deliberately is not covered here: `legal_authorities.jurisdiction_id`
        // IS a cascade, so deleting a jurisdiction would take its authorities without
        // `LegalAuthority::deleting` ever running. That hole is closed one level up instead — a
        // jurisdiction with even one authority is refused outright, so the cascade is unreachable.
        // `JurisdictionRegistryTest::removing_a_jurisdiction_is_refused_while_anything_names_it` and
        // `::the_refusal_counts_every_kind_of_dependent_separately` are what hold that.
        $cascades = [];

        foreach ($this->foreignKeys() as $key) {
            if ($key->child === 'jurisdictions' && $key->delete_rule === 'CASCADE') {
                $cascades[] = $key->child.'.'.$key->column.' -> '.$key->parent;
            }
        }

        self::assertSame([], $cascades, 'These keys would delete a jurisdiction without the guard running: '
            .implode(', ', $cascades));
    }

    #[Test]
    public function the_delete_rules_are_what_the_refusal_was_written_against(): void
    {
        // The refusal exists because of what these rules do, so the rules are pinned rather than
        // described. Changing one is a legitimate decision; changing one by accident, while reading
        // `JurisdictionRetention`'s docblock as still true, is not.
        $rules = [];

        foreach ($this->foreignKeys() as $key) {
            if (in_array($key->parent, ['jurisdictions', 'legal_authorities'], true)) {
                $rules[$key->child.'.'.$key->column.' -> '.$key->parent] = $key->delete_rule;
            }
        }

        ksort($rules);

        // Key order is the sorted order, because `assertSame` compares it: this is one fact per line,
        // not a set. Everything but the one CASCADE detaches rather than deletes, which is why a count
        // is not enough on its own — nothing would error, the rows would simply stop saying where they
        // are.
        self::assertSame([
            // A licence to practise is one country's, and says nothing once the country has gone.
            'advisor_standings.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'approvals.jurisdiction_id -> jurisdictions' => 'SET NULL',

            // The compliance registers refuse too: a permit or a counted deadline that belongs to no
            // country is one nobody can check against a rule.
            'compliance_notices.authority_id -> legal_authorities' => 'RESTRICT',
            'compliance_notices.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'compliance_record_deadlines.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'compliance_records.authority_id -> legal_authorities' => 'RESTRICT',
            'compliance_records.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'compliance_requirements.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // Refused by the database itself. A pack whose jurisdiction had been nulled would be a
            // body of law belonging to no country — still readable, still cited, and answering for nowhere.
            'country_packs.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // An answer about a supply, and what an entity has on the ground, are about a country or
            // about nothing.
            'cross_border_determinations.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'cross_border_presences.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            /*
             * §19's comparison content: a figure somebody read out of a jurisdiction's own fee
             * schedule on a named day. Restricted, because detaching it leaves a formation cost
             * belonging to no country — and the owner removing the jurisdiction is the person who
             * should be told the research they commissioned is about to be orphaned.
             */
            'expansion_facts.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'jurisdictions.parent_id -> jurisdictions' => 'SET NULL',

            // The one CASCADE, and the reason a jurisdiction holding an authority is refused outright:
            // this cascade would delete the authority rows without `LegalAuthority::deleting` ever
            // running, so the guard has to stop the jurisdiction first.
            'legal_authorities.jurisdiction_id -> jurisdictions' => 'CASCADE',

            'legal_bank_openings.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            /*
             * §21's case file, restricted twice over. Its jurisdiction is the law the matter is
             * under, and its authority is the forum the matter is BEFORE — nulling either leaves a
             * live case nobody can place or find the file of. Both are nullable, because a dispute
             * between the parties is before nobody; once named, both are load-bearing.
             */
            'legal_cases.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_cases.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            /*
             * §23's government exchange, restricted on both for §21's reason one step on. The
             * jurisdiction is the law the letter is under and the authority is the body that sent
             * or will receive it; a penalty notice detached from either is a demand from nobody,
             * and a severity chip still on the screen above it would be a severity about nothing.
             * Both are nullable — an internal draft addressed to no one yet names neither.
             */
            'legal_correspondence.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_correspondence.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            /*
             * §22's cabinet, restricted for the same pair of reasons. A commercial licence's
             * jurisdiction is the law it was issued under and its authority is the ministry that
             * issued it: nulling the first leaves a licence valid nowhere, and nulling the second
             * leaves one nobody can identify the issuer of — and a renewal is filed with an issuer.
             * Not SET NULL, which `legal_entity_registrations` uses, because a registration's own
             * number survives detachment and a document's claim to be *this authority's* licence
             * does not.
             */
            // A walk through what its public bodies publish.
            'legal_discoveries.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_documents.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_documents.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            'legal_entities.jurisdiction_id -> jurisdictions' => 'SET NULL',
            'legal_entity_establishments.jurisdiction_id -> jurisdictions' => 'SET NULL',
            'legal_entity_registrations.authority_id -> legal_authorities' => 'SET NULL',
            'legal_entity_registrations.jurisdiction_id -> jurisdictions' => 'SET NULL',
            // Nor may a published rate stop saying whose it is.
            'legal_exchange_rate_lists.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_exchange_rates.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            /*
             * A filing, and what it is filled in on. Restricted on both: a filing is one duty, under
             * one country's law, handed to one authority, and a form or a taxonomy is that
             * authority's own publication. Detached from either, none of them says anything.
             */
            'legal_filing_endpoints.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_filings.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_filings.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_form_definitions.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_form_definitions.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_form_layouts.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_form_layouts.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // §18's proof that an authority registered a governance act. SET NULL like every other
            // reference here and deliberately **not** RESTRICT, which the first draft of that
            // migration used: the counterpart's own name is transcribed into `external_party` and a
            // registered outcome cannot exist without it, so detaching the foreign key loses this
            // installation's bookkeeping and not the proof. The owner is told the count instead,
            // which is why the table is in `AUTHORITY_TABLES` and `RECORD_TABLES` as well.
            'legal_governance_act_registrations.authority_id -> legal_authorities' => 'SET NULL',
            'legal_governance_act_registrations.jurisdiction_id -> jurisdictions' => 'SET NULL',

            // A guardrail about one country's law. Removing the country would switch it off.
            'legal_guardrail_policies.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // A list of holidays that belonged to nowhere would answer for nowhere.
            'legal_holiday_years.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_holidays.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            // A site somebody named as one of its public bodies'.
            'legal_host_rules.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_module_decisions.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_module_switches.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // The second RESTRICT, and for the same reason as the first. An obligation's jurisdiction
            // is part of its identity — the unique index that deduplicates obligations is keyed on it
            // — so the column cannot be nulled, and an obligation detached from the country whose law
            // imposed it would be a duty owed nowhere. The jurisdiction guard refuses the delete and
            // the inventory tells the owner how many obligations are holding it up.
            'legal_obligations.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // A suggestion that a place has no law, or that a duty is late there, says nothing without it.
            'legal_officer_proposals.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // The third, and §21's own reason. A risk is a statement about somebody's conduct
            // *under a named country's law*: nulled, it becomes a finding nobody can place, and
            // the severity still on the screen would be a severity about nothing. The column is
            // nullable — a risk need not be about a country at all — and once it names one, that
            // name is load-bearing.
            'legal_risks.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // What a model was asked about one country's law, and which of its texts it was shown.
            'legal_rule_research_runs.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // What the web was searched for about one country's law, and what somebody made of the finds.
            'legal_source_searches.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            'legal_sources.authority_id -> legal_authorities' => 'SET NULL',
            'legal_sources.jurisdiction_id -> jurisdictions' => 'SET NULL',
            /*
             * §10's three tax registers. Restricted for the plainest reason of the set: each row is
             * a figure in this business's own accounts, asserted under a named country's law, and
             * one whose jurisdiction had been detached would be an amount the business says it
             * owes, claims or lost, with no way left to say under what.
             */
            'legal_tax_adjustments.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_tax_book_entries.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_tax_credits.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            // Where the tax a credit rests on was paid, which is the reason there is a credit.
            'legal_tax_credits.taxed_in_id -> jurisdictions' => 'RESTRICT',
            'legal_tax_liability_events.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_tax_liability_events.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_tax_payments.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_tax_payments.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_tax_period_results.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_tax_place_figures.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_tax_provisions.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'legal_tax_refund_claims.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_tax_refund_claims.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // A task's jurisdiction is a filter, copied from its subject, so detaching it loses a
            // column on a board rather than a fact about the law. The subject still knows, and the
            // guard still counts the task, so an owner is told before it comes to this.

            // The codes an authority takes a filing in are that authority's.
            'legal_taxonomies.authority_id -> legal_authorities' => 'RESTRICT',
            'legal_taxonomies.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // Where somebody was harmed. The market may be unknown, and once known it stays.
            'product_adverse_events.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            /*
             * §16's product compliance file RESTRICTS, with `country_packs` and the risk register.
             * A file whose market had been nulled would carry a registration number, an expiry and
             * a marketable status for nowhere, which is the one shape §16 exists to prevent — the
             * same product reading as registered in a country the installation no longer knows.
             */
            'product_compliance_profiles.jurisdiction_id -> jurisdictions' => 'RESTRICT',

            // And its documents detach from a removed regulator rather than going with it: an
            // approval that happened is still an approval, and `MarketStatus::regulatorIsKnown()`
            // is what makes the missing regulator visible instead of blank.
            'product_compliance_records.authority_id -> legal_authorities' => 'SET NULL',

            // The market a product is being taken back from, and the body that certified a factory.
            'product_recall_markets.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'product_site_certificates.authority_id -> legal_authorities' => 'RESTRICT',

            // A part of a country a company looks at as a market, with what it wrote down of it.
            'strategy_markets.jurisdiction_id -> jurisdictions' => 'RESTRICT',
            'tasks.jurisdiction_id -> jurisdictions' => 'SET NULL',

            // A treaty with one of its two countries gone is between nobody and nobody.
            'tax_treaty_parties.jurisdiction_id -> jurisdictions' => 'RESTRICT',
        ], $rules);
    }

    #[Test]
    public function an_empty_inventory_counts_zero_rather_than_guessing(): void
    {
        // Every table in the lists must actually exist and be countable. A typo in one of them would
        // otherwise surface as a 500 at the moment an owner tries to remove a jurisdiction, which is
        // the worst possible moment to discover it.
        $jurisdiction = Jurisdiction::query()->create([
            'code' => 'ZZ',
            'level' => 'country',
            'country_code' => 'ZZ',
            'name' => 'Nowhere',
            'name_ar' => 'لا مكان',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        $inventory = JurisdictionRetention::inventory($jurisdiction);

        self::assertSame(0, $inventory['children']);
        self::assertSame(0, $inventory['authorities']);
        self::assertSame(0, $inventory['records_total']);
        self::assertSame(0, $inventory['knowledge_total']);
        self::assertSame(0, $inventory['authorisations_total']);
        self::assertFalse(JurisdictionRetention::isHeldUp($jurisdiction));

        $authority = LegalAuthority::query()->create([
            'jurisdiction_id' => $jurisdiction->id,
            'code' => 'NONE',
            'kind' => 'tax',
            'name' => 'An authority that issued nothing',
            'name_ar' => 'جهة لم تُصدر شيئاً',
        ]);

        self::assertSame(
            [
                'registrations' => 0,
                'governance_proofs' => 0,
                'cases' => 0,
                'product_documents' => 0,
                'site_certificates' => 0,
                'documents' => 0,
                'correspondence' => 0,
                'compliance_records' => 0,
                'compliance_notices' => 0,
                'tax_payments' => 0,
                'tax_refund_claims' => 0,
                'tax_liability_events' => 0,
                'filings' => 0,
                'forms' => 0,
                'layouts' => 0,
                'taxonomies' => 0,
                'connections' => 0,
                'sources' => 0,
                'total' => 0,
            ],
            JurisdictionRetention::authorityInventory($authority),
        );
        self::assertFalse(JurisdictionRetention::authorityIsHeldUp($authority));

        // And the jurisdiction is now held up by that authority alone.
        self::assertSame(1, JurisdictionRetention::inventory($jurisdiction)['authorities']);
        self::assertTrue(JurisdictionRetention::isHeldUp($jurisdiction));
    }
}
