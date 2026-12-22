<?php

declare(strict_types=1);

namespace App\Domain\Legal;

use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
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

        /*
         * R10.18's provisions. Counted among the records, and this is the clearest case of the
         * four: a provision is a figure *this business* asserted about what it expects to owe
         * under a named country's law. It is not registry structure, it is not public legal
         * knowledge, and it is not somebody's authorisation — it is a number in the accounts.
         *
         * Which is why its jurisdiction is `RESTRICT` and not `CASCADE`: an owner removing a
         * jurisdiction they have booked a provision against should be told so and stopped, not
         * have the booking silently detached from the only law that explains it.
         */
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

        // A task is a record of somebody's work, not of the law, and its jurisdiction is copied from
        // whatever it is about. It is counted here rather than among the authorisations because
        // nulling it loses only a filter, where nulling an approval's rewrites a decision. It is
        // still counted: an owner removing a country should be told that work is open against it.
        'tasks',
    ];

    /**
     * Tables holding public legal knowledge, keyed by `jurisdiction_id`.
     *
     * `country_packs` restricts on delete in the database as well, unlike the nullable references
     * around it. That is deliberate duplication: a pack whose jurisdiction had been nulled would be
     * law belonging to no country, which is worse than a refused delete, and the one guard a
     * `DELETE` issued outside this class would still meet.
     *
     * @var list<string>
     */
    public const KNOWLEDGE_TABLES = ['country_packs', 'legal_sources'];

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
     * Tables keyed by `authority_id`.
     *
     * @var list<string>
     */
    public const AUTHORITY_TABLES = [
        // §21's case file: a matter before an authority names that authority, and removing it would
        // leave a case whose forum nobody can identify. Counted here beside the registrations for
        // the same reason — all three are records of what a named outside body did or is doing.
        'legal_cases',
        'legal_entity_registrations',
        'legal_governance_act_registrations',
        'legal_sources',

        // §16's registrations, licences and certificates. Each names the regulator that decided it,
        // and a decision whose decider nobody can identify is a decision a reader cannot check.
        'product_compliance_records',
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
     * What this authority is holding up.
     *
     * `total` sums the tables, so it counts every kind whether or not the breakdown below names it.
     * The named keys therefore have to keep up: a total larger than the sum of its parts tells the
     * owner their delete was refused and gives them nowhere to look.
     *
     * @return array{
     *     registrations: int,
     *     governance_proofs: int,
     *     cases: int,
     *     product_documents: int,
     *     sources: int,
     *     total: int,
     * }
     */
    public static function authorityInventory(LegalAuthority $authority): array
    {
        $counts = self::countsFor(self::AUTHORITY_TABLES, 'authority_id', (int) $authority->id);

        return [
            'registrations' => $counts['legal_entity_registrations'] ?? 0,
            'governance_proofs' => $counts['legal_governance_act_registrations'] ?? 0,
            'cases' => $counts['legal_cases'] ?? 0,
            // §16's registrations, licences and certificates.
            'product_documents' => $counts['product_compliance_records'] ?? 0,
            'sources' => $counts['legal_sources'] ?? 0,
            'total' => array_sum($counts),
        ];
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
            .'%d business records, %d legal sources and %d approvals reference it. '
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

        throw new RuntimeException(sprintf(
            'Refusing to delete legal authority %d (%s): %d entity registrations, %d governance '
            .'proofs, %d cases, %d product documents and %d legal sources name it. Deleting this '
            .'row would leave each of them with no issuing authority at all.',
            $authority->id,
            (string) $authority->code,
            $inventory['registrations'],
            $inventory['governance_proofs'],
            $inventory['cases'],
            $inventory['product_documents'],
            $inventory['sources'],
        ));
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, int>
     */
    private static function countsFor(array $tables, string $column, int $id): array
    {
        $counts = [];

        foreach ($tables as $table) {
            $count = (int) DB::table($table)->where($column, $id)->count();

            if ($count > 0) {
                $counts[$table] = $count;
            }
        }

        return $counts;
    }
}
