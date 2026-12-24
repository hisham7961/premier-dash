<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * What a jurisdiction or an authority is holding up, and why removing one is refused.
 *
 * Until M1c nothing could delete either: there was no API, so the foreign keys below were latent.
 * Adding the Country Builder's administration is what makes them live, so the guard arrives with it.
 *
 * ## What an unguarded delete would actually do
 *
 * Every key pointing at `jurisdictions` is `ON DELETE SET NULL` except its own `parent_id` (also
 * SET NULL) and `legal_authorities.jurisdiction_id`, which is `CASCADE`. So `$jurisdiction->delete()`
 * would, in one statement and without a word:
 *
 * - orphan every child jurisdiction into a root, because `parent_id` becomes null;
 * - delete every authority of that jurisdiction, and SET NULL the `authority_id` of every
 *   registration and every legal source those authorities had issued or published;
 * - detach every legal entity, establishment, registration and source from the jurisdiction they
 *   are in;
 * - **and null `approvals.jurisdiction_id`**, which is the worst of them: §4 requires an approval be
 *   "specific to recipient, payload, company, jurisdiction, version, expiry and operation", and an
 *   approval whose jurisdiction has silently become null is no longer specific to anything. It is a
 *   record of an authorisation that can no longer say what it authorised, which is precisely what
 *   §30 forbids.
 *
 * None of that is recoverable, and none of it would have produced an error. So this refuses.
 *
 * ## Why the lists are explicit
 *
 * The same reason {@see ConnectionRetention}'s are, and with the same architecture test behind them:
 * `JurisdictionRetentionTest::the_table_list_covers_every_table_keyed_by_a_jurisdiction` compares the
 * union of these lists against the live schema, so a table added in M2 or later cannot escape the
 * inventory by nobody remembering it. **If you add a column referencing `jurisdictions.id` or
 * `legal_authorities.id`, name its table in one of these lists or the build fails.**
 */
final class JurisdictionRetention
{
    /**
     * Tables whose rows are legal knowledge about the jurisdiction itself.
     *
     * A child jurisdiction and an authority are parts of the registry entry, not users of it. They
     * are counted separately because the honest sentence differs: "this country has three emirates
     * beneath it" is a different thing to tell the owner than "two companies are registered here".
     *
     * @var list<string>
     */
    public const STRUCTURE_TABLES = ['jurisdictions', 'legal_authorities'];

    /**
     * Tables holding somebody's business facts, keyed by `jurisdiction_id`.
     *
     * @var list<string>
     */
    public const RECORD_TABLES = [
        'legal_entities',
        'legal_entity_establishments',
        'legal_entity_registrations',
        // §18's proof that an authority registered a governance act. Counted among the records
        // rather than the authorisations even though it names an approval, because the row is a
        // transcription of somebody's certificate and the jurisdiction on it is where the registrar
        // sits. Detaching it loses that and nothing else — the counterpart's own name is
        // transcribed in `external_party`, which is why a registered outcome cannot do without it.
        'legal_governance_act_registrations',
        'legal_obligations',

        // What the owner decided this platform should do about breaches under one country's law.
        // Removed with the country, a refusal somebody relied on would stop without a word.
        'legal_guardrail_policies',

        // Which parts of the centre are on there. Removed with the place, a part somebody turned off
        // would be on again without a word.
        'legal_module_switches',
        'legal_module_decisions',

        // What was filed under this country's law, with whom and when.
        'legal_filings',

        /*
         * §10's three tax registers. Counted among the records, and they are the clearest case of
         * the set: each row is a figure *this business* asserted about its own tax under a named
         * country's law. That is not registry structure, not public legal knowledge and not
         * somebody's authorisation — it is a number in the accounts.
         *
         * Which is why their jurisdiction is `RESTRICT` and not `CASCADE`: an owner removing a
         * jurisdiction they have booked a provision, claimed a credit or recorded a result against
         * should be told so and stopped, not have the entry silently detached from the only law
         * that explains it.
         */
        'legal_tax_adjustments',
        'legal_tax_credits',
        'legal_tax_period_results',
        'legal_tax_place_figures',
        'legal_tax_provisions',

        // §21's register. Counted among the records because a risk is a statement about somebody's
        // own conduct under a named country's law, and detaching it from that country leaves a
        // finding nobody can place — an owner removing a jurisdiction should be told there are
        // open risks under it before the list goes quiet.
        'legal_risks',

        // §21's case file, for the same reason one step on: a case is a matter under a named
        // country's law, before a forum that sits in it. An owner removing a jurisdiction should
        // be told there are live matters under it before the list goes quiet.
        'legal_cases',

        // A bank was asked for an account there. The answer belongs to a place as the account does.
        'legal_bank_openings',

        // What the legal officer suggested about a gap there, and what somebody decided about it.
        'legal_officer_proposals',

        // Where an adviser may practise. A licence of no country is a licence to do nothing.
        'advisor_standings',

        /*
         * §19's comparison content. Counted among the RECORDS rather than the knowledge, and the
         * distinction is worth stating: a country pack is knowledge about a jurisdiction's law, and
         * an expansion fact is a figure somebody read out of that jurisdiction's own fee schedule on
         * a named day. Detaching it would leave a formation cost belonging to no country — and the
         * owner removing the jurisdiction is exactly the person who should be told the research
         * they commissioned is about to be orphaned.
         */
        'expansion_facts',

        /*
         * §16's product compliance file. Counted among the records because the row IS the finding:
         * what this product needs in this market, in this role, researched by a named person on a
         * named day. Detaching it from the market would leave a registration number, an expiry and
         * a marketable status belonging to no country — and an owner removing a jurisdiction is
         * exactly the person who should be told that products are on sale under it.
         */
        'product_compliance_profiles',

        // Where somebody was harmed, and where a product is being taken back. Neither can be read
        // once the country has gone from it.
        'product_adverse_events',
        'product_recall_markets',

        // What an entity has on the ground in a country, and what a rule made of a supply there.
        'cross_border_presences',
        'cross_border_determinations',

        // What was paid to an authority of this country and what was asked back from one.
        'legal_tax_payments',
        'legal_tax_book_entries',
        'legal_tax_refund_claims',
        // And what it assessed, charged, reversed or cancelled.
        'legal_tax_liability_events',

        /*
         * §22's document cabinet and §23's correspondence. Records rather than knowledge, and the
         * reason is the same one that puts `expansion_facts` here: a commercial licence is not law
         * about a jurisdiction, it is a paper that jurisdiction issued to this business, and a
         * penalty notice is a letter one of its authorities sent. Both refuse the delete rather
         * than detaching, like `legal_cases` beside them — a licence belonging to no country is a
         * document nobody can say which law it was issued under, and an owner tidying a country out
         * of the list is exactly the person who should be told the filing cabinet still points at
         * it.
         */
        'legal_documents',
        'legal_correspondence',

        // The compliance registers: a permit, a breach or a requirement is held under a named
        // country's rules, and a counted deadline is that country's own calendar.
        'compliance_records',
        'compliance_record_deadlines',
        'compliance_requirements',
        'compliance_notices',

        // A task is a record of somebody's work, not of the law, and its jurisdiction is copied from
        // whatever it is about. It is counted here rather than among the authorisations because
        // nulling it loses only a filter, where nulling an approval's rewrites a decision. It is
        // still counted: an owner removing a country should be told that work is open against it.
        'tasks',

        // A part of a country a company looks at as a market, with what somebody wrote down of it.
        'strategy_markets',
    ];

    /**
     * Tables that name a second place beside the one they are under, and the column it stands in.
     *
     * @var array<string, string>
     */
    public const SECOND_PLACE = [
        // Where the tax was paid that is claimed against one here.
        'legal_tax_credits' => 'taxed_in_id',
    ];

    /**
     * Tables holding public legal knowledge, keyed by `jurisdiction_id`.
     *
     * `country_packs` restricts on delete in the database as well, unlike the nullable references
     * around it. That is deliberate duplication: a pack whose jurisdiction had been nulled would be
     * law belonging to no country, which is worse than a refused delete, and the one guard a
     * `DELETE` issued outside this class would still meet.
     *
     * `tax_treaty_parties` restricts for the same reason: a treaty with one country left in it is
     * between nobody and nobody.
     *
     * @var list<string>
     */
    public const KNOWLEDGE_TABLES = [
        'country_packs', 'legal_sources', 'legal_holiday_years', 'legal_holidays', 'tax_treaty_parties',
        'legal_form_definitions', 'legal_form_layouts', 'legal_taxonomies',
        // Its own exchange rates: a rate published by nobody could not be checked by anybody.
        'legal_exchange_rate_lists', 'legal_exchange_rates',
        // What a model was asked about its law, over which texts, and what came of it.
        'legal_rule_research_runs',
        // And where it was looked for on the web.
        'legal_source_searches',
        // The sites its public bodies publish on, and the walks through them.
        'legal_host_rules', 'legal_discoveries',
    ];

    /**
     * Tables holding a record of an authorisation, keyed by `jurisdiction_id`.
     *
     * Separate from the rest because an approval is the one row here that must not change after the
     * fact at all. §4 binds it to its jurisdiction; nulling that is rewriting it.
     *
     * @var list<string>
     */
    public const AUTHORISATION_TABLES = ['approvals'];

    /**
     * Tables keyed by `authority_id`: the inventory key each is counted under, and what it is called
     * in the refusal.
     *
     * A map and not a list, so that a table cannot be counted without being named. The breakdown used
     * to be written out by hand beside a list, and every table added to the list alone produced a
     * refusal whose total was larger than the sum of its parts — "you cannot delete this", and
     * nowhere to look.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    public const AUTHORITY_TABLES = [
        'legal_entity_registrations' => ['registrations', 'entity registrations'],
        'legal_governance_act_registrations' => ['governance_proofs', 'governance proofs'],

        // §21's case file: a matter before an authority names that authority, and removing it would
        // leave a case whose forum nobody can identify. Counted here beside the registrations for
        // the same reason — all three are records of what a named outside body did or is doing.
        'legal_cases' => ['cases', 'cases'],

        // §16's registrations, licences and certificates. Each names the regulator that decided it,
        // and a decision whose decider nobody can identify is a decision a reader cannot check.
        'product_compliance_records' => ['product_documents', 'product documents'],
        'product_site_certificates' => ['site_certificates', 'site certificates'],

        // §22 and §23. A licence names the ministry that issued it and a notice names the one
        // that sent it; an authority removed from under either leaves a document whose issuer
        // nobody can identify, which is the same hole a registration without its registrar is.
        'legal_documents' => ['documents', 'legal documents'],
        'legal_correspondence' => ['correspondence', 'letters'],

        // Whoever issued a permit or a certificate, and whoever a notice is drafted for.
        'compliance_records' => ['compliance_records', 'compliance register entries'],
        'compliance_notices' => ['compliance_notices', 'compliance notices'],
        // A payment names who was paid, and a claim who was asked to give something back.
        'legal_tax_payments' => ['tax_payments', 'tax payments'],
        'legal_tax_refund_claims' => ['tax_refund_claims', 'tax refund claims'],
        'legal_tax_liability_events' => ['tax_liability_events', 'assessments and other changes to a tax'],

        // A filing names who it was handed to, and a form, a layout and a taxonomy who published them. The
        // address of its system goes with an authority, and is counted so that the refusal says so.
        'legal_filings' => ['filings', 'filings'],
        'legal_form_definitions' => ['forms', 'filing forms'],
        'legal_form_layouts' => ['layouts', 'layouts of a form’s file'],
        'legal_taxonomies' => ['taxonomies', 'taxonomies'],
        'legal_filing_endpoints' => ['connections', 'connections'],

        'legal_sources' => ['sources', 'legal sources'],
    ];

    /**
     * What this jurisdiction is holding up: table name to row count, zeroes omitted.
     *
     * @return array{
     *     children: int,
     *     authorities: int,
     *     records: array<string, int>,
     *     knowledge: array<string, int>,
     *     authorisations: array<string, int>,
     *     records_total: int,
     *     knowledge_total: int,
     *     authorisations_total: int,
     * }
     */
    public static function inventory(Jurisdiction $jurisdiction): array
    {
        $id = (int) $jurisdiction->id;

        $records = self::countsFor(self::RECORD_TABLES, 'jurisdiction_id', $id);
        $knowledge = self::countsFor(self::KNOWLEDGE_TABLES, 'jurisdiction_id', $id);
        $authorisations = self::countsFor(self::AUTHORISATION_TABLES, 'jurisdiction_id', $id);

        return [
            'children' => (int) DB::table('jurisdictions')->where('parent_id', $id)->count(),
            'authorities' => (int) DB::table('legal_authorities')->where('jurisdiction_id', $id)->count(),
            'records' => $records,
            'knowledge' => $knowledge,
            'authorisations' => $authorisations,
            'records_total' => array_sum($records),
            'knowledge_total' => array_sum($knowledge),
            'authorisations_total' => array_sum($authorisations),
        ];
    }

    /**
     * What this authority is holding up: every kind by its own key, noughts included, and the total.
     *
     * @return array<string, int>
     */
    public static function authorityInventory(LegalAuthority $authority): array
    {
        $counts = self::countsFor(array_keys(self::AUTHORITY_TABLES), 'authority_id', (int) $authority->id);

        $inventory = [];

        foreach (self::AUTHORITY_TABLES as $table => [$key]) {
            $inventory[$key] = $counts[$table] ?? 0;
        }

        return [...$inventory, 'total' => array_sum($inventory)];
    }

    /** Whether anything at all would be changed or lost by removing this jurisdiction. */
    public static function isHeldUp(Jurisdiction $jurisdiction): bool
    {
        $inventory = self::inventory($jurisdiction);

        return $inventory['children'] > 0
            || $inventory['authorities'] > 0
            || $inventory['records_total'] > 0
            || $inventory['knowledge_total'] > 0
            || $inventory['authorisations_total'] > 0;
    }

    /** Whether anything would lose its issuing authority. */
    public static function authorityIsHeldUp(LegalAuthority $authority): bool
    {
        return self::authorityInventory($authority)['total'] > 0;
    }

    /**
     * Refuse the delete while anything depends on it.
     *
     * A model event, registered in `LegalServiceProvider::boot()`, so the guard holds on every path:
     * an endpoint, a console script, a queued job, a tinker session. The controller checks the same
     * thing first and answers 409 with the counts, so that the owner meets a sentence rather than a
     * 500 — this is the backstop for every caller that is not that controller.
     *
     * It does **not** hold against a raw `DELETE` or against a cascade from elsewhere, because an
     * Eloquent event cannot. Nothing cascades into `jurisdictions` today, and the architecture test
     * named in this class's docblock is what keeps that true.
     */
    public static function assertSafeToDelete(Jurisdiction $jurisdiction): void
    {
        if (! self::isHeldUp($jurisdiction)) {
            return;
        }

        $inventory = self::inventory($jurisdiction);

        throw new RuntimeException(sprintf(
            'Refusing to delete jurisdiction %d (%s): %d child jurisdictions, %d authorities, '
            .'%d business records, %d packs, legal sources, holiday lists and exchange rates and %d approvals reference it. '
            .'Reassign or remove them first; deleting this row would detach every one of them silently.',
            $jurisdiction->id,
            (string) $jurisdiction->code,
            $inventory['children'],
            $inventory['authorities'],
            $inventory['records_total'],
            $inventory['knowledge_total'],
            $inventory['authorisations_total'],
        ));
    }

    /** The same refusal, for an authority. */
    public static function assertAuthoritySafeToDelete(LegalAuthority $authority): void
    {
        if (! self::authorityIsHeldUp($authority)) {
            return;
        }

        $inventory = self::authorityInventory($authority);
        $named = [];

        foreach (self::AUTHORITY_TABLES as [$key, $words]) {
            if ($inventory[$key] > 0) {
                $named[] = $inventory[$key].' '.$words;
            }
        }

        throw new RuntimeException(sprintf(
            'Refusing to delete legal authority %d (%s). Still naming it: %s. Deleting this row would '
            .'leave each of them with no issuing authority at all.',
            $authority->id,
            (string) $authority->code,
            implode(', ', $named),
        ));
    }

    /** The rows of one of these tables that name this place or authority, in whichever of their columns. */
    public static function naming(string $table, string $column, int $id): Builder
    {
        $second = $column === 'jurisdiction_id' ? self::SECOND_PLACE[$table] ?? null : null;

        return DB::table($table)->where(static fn (Builder $either): Builder => $either->where($column, $id)
            ->when($second !== null, static fn (Builder $or): Builder => $or->orWhere((string) $second, $id)));
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, int>
     */
    private static function countsFor(array $tables, string $column, int $id): array
    {
        $counts = [];

        foreach ($tables as $table) {
            $count = (int) self::naming($table, $column, $id)->count();

            if ($count > 0) {
                $counts[$table] = $count;
            }
        }

        return $counts;
    }
}
