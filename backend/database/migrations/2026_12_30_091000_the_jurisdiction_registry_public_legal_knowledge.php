<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V4 §6's jurisdiction registry, and the authorities that sit inside one.
 *
 * §6 asks for "a data-driven jurisdiction registry with parent-child hierarchy" and forbids
 * "country-specific hardcoded business branches". So a jurisdiction is a row, a sub-jurisdiction
 * is a row with a parent, and the only thing the code knows about Wyoming is that somebody added
 * it — there is no `if ($country === 'US')` anywhere downstream of this table, and
 * `JurisdictionRegistryTest` exists to keep it that way.
 *
 * ## These two tables are deliberately NOT company-scoped
 *
 * Every other table V4 adds carries `legal_entity_id` and is behind `LegalEntityScope`. These two
 * are not, and the reason is §29: "Public legal knowledge may be shared without company facts."
 * That Kuwait exists, that it has a tax authority, that a DMCC free zone sits inside Dubai which
 * sits inside the UAE — none of that is anybody's private information, and scoping it would mean
 * either copying the whole registry per legal entity or inventing an owner for a country.
 *
 * The boundary is exact and worth stating, because it is the one place in V4 where a table is
 * readable across scopes: a jurisdiction row holds **what the law is about**, never **who is
 * subject to it**. The moment a column would say which company registered where, it belongs in
 * `legal_entity_facts` or `legal_entity_registrations` instead. §29 again: "Jurisdiction filter is
 * not an authorization grant" — a reader may narrow by Kuwait and still see only the entities
 * their own grants reach.
 *
 * ## Overlapping, not only nested
 *
 * §6 asks for "overlapping jurisdictions where appropriate (federal, state, local, emirate, free
 * zone, regional)". `parent_id` gives the common case — a free zone inside an emirate inside a
 * federation — and `level` is carried separately rather than derived from depth, because depth and
 * kind are not the same thing: a US federal obligation and a US state obligation both hang off
 * rows whose country is `US`, and one is not the parent of the other. A legal entity may therefore
 * be subject to several jurisdictions at the same depth, which is why applicability is a set of
 * rows in M2 and not a walk up this tree.
 *
 * ## coverage_status defaults to unknown
 *
 * §4: "No coverage means unknown, not 100% compliance." A jurisdiction added to this registry has
 * had nothing researched about it, so it starts at `unknown` and is moved along by the research
 * and approval workflow in M2. Nothing in M1 may set it to `active`: there is no rule to activate
 * yet, and an `active` jurisdiction with no verified rules would read on the Control Tower as a
 * country this platform has certified.
 */
return new class extends Migration
{
    /**
     * §6's own list: "researched, draft, verified, reviewed, active, superseded, unavailable or
     * unsupported", with `unknown` added at the front as the state of a row nobody has looked at
     * yet. Kept as a CHECK constraint rather than a Postgres enum type so that M2 can extend it
     * with an ordinary migration instead of an `ALTER TYPE` that locks the table.
     *
     * @var list<string>
     */
    private const COVERAGE = [
        'unknown', 'researched', 'draft', 'verified', 'reviewed',
        'active', 'superseded', 'unavailable', 'unsupported',
    ];

    /**
     * The kinds of jurisdiction §6 names. `federal` and `country` are both here and are not
     * synonyms: `US` is the country, and a US federal obligation belongs to a `federal` row
     * beneath it, so that a state obligation and a federal one are siblings rather than one being
     * the other's parent.
     *
     * @var list<string>
     */
    private const LEVELS = [
        'country', 'federal', 'state', 'province', 'emirate', 'governorate',
        'region', 'free_zone', 'municipality', 'local', 'economic_bloc',
    ];

    public function up(): void
    {
        Schema::create('jurisdictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('jurisdictions')->nullOnDelete();

            // 'US', 'US-FED', 'US-WY', 'AE', 'AE-DU', 'AE-DU-DMCC'. Not an ISO code: ISO 3166-2
            // has no entry for a free zone, and §6 requires free zones as first-class rows.
            $table->string('code', 48)->unique();
            $table->string('level', 24);

            // The country every level rolls up to, so a query for "everything in the UAE" does not
            // have to walk the tree. Denormalised on purpose and asserted in the model's own tests.
            $table->string('country_code', 2);

            $table->string('name');
            $table->string('name_ar')->nullable();

            $table->string('currency_code', 3)->nullable();

            // IANA, e.g. 'Asia/Dubai'. §9 requires a deadline to carry "applicable local
            // calendar/timezone", and a deadline in a free zone is not a deadline in UTC.
            $table->string('timezone', 64)->nullable();

            // The statutory fiscal year, where one is fixed by law rather than chosen by the
            // entity. Nullable because in most jurisdictions the entity chooses, and a default of
            // January would be an invented legal fact.
            $table->unsignedTinyInteger('fiscal_year_start_month')->nullable();
            $table->unsignedTinyInteger('fiscal_year_start_day')->nullable();

            $table->string('coverage_status', 16)->default('unknown');
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('parent_id');
            $table->index('country_code');
            $table->index('level');
            $table->index('coverage_status');
        });

        $this->check('jurisdictions', 'jurisdictions_level_known', 'level', self::LEVELS);
        $this->check('jurisdictions', 'jurisdictions_coverage_known', 'coverage_status', self::COVERAGE);

        // Months and days that exist. A fiscal year starting on the 31st of February is not a
        // legal fact anybody meant to enter.
        Schema::getConnection()->statement(
            'ALTER TABLE jurisdictions ADD CONSTRAINT jurisdictions_fiscal_month_real '
            .'CHECK (fiscal_year_start_month IS NULL OR fiscal_year_start_month BETWEEN 1 AND 12)'
        );
        Schema::getConnection()->statement(
            'ALTER TABLE jurisdictions ADD CONSTRAINT jurisdictions_fiscal_day_real '
            .'CHECK (fiscal_year_start_day IS NULL OR fiscal_year_start_day BETWEEN 1 AND 31)'
        );

        // A jurisdiction is not its own parent. Deeper cycles are an application invariant with a
        // test of its own: Postgres cannot express "no cycle in this edge set" as a CHECK.
        Schema::getConnection()->statement(
            'ALTER TABLE jurisdictions ADD CONSTRAINT jurisdictions_not_own_parent '
            .'CHECK (parent_id IS NULL OR parent_id <> id)'
        );

        Schema::create('legal_authorities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained()->cascadeOnDelete();

            $table->string('code', 64);
            $table->string('kind', 24);
            $table->string('name');
            $table->string('name_ar')->nullable();

            // The authority's own site. Read by nothing in M1: §8's fetching is allowlisted,
            // separately authorised and arrives in M2. Stored here so the allowlist has somewhere
            // to be derived from rather than being a constant in code.
            $table->string('website')->nullable();
            $table->text('notes')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['jurisdiction_id', 'code']);
            $table->index('kind');
        });

        $this->check('legal_authorities', 'legal_authorities_kind_known', 'kind', [
            'tax', 'registrar', 'ministry', 'customs', 'labor', 'regulator',
            'court', 'municipality', 'central_bank', 'statistics', 'other',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_authorities');
        Schema::dropIfExists('jurisdictions');
    }

    /**
     * A CHECK that a column holds one of a known set.
     *
     * Values are interpolated rather than bound because a CHECK constraint is DDL and takes no
     * parameters. They are this file's own constants, never user input, and the method refuses
     * anything but lowercase letters and underscores so that it cannot become a hole later.
     *
     * @param  list<string>  $values
     */
    private function check(string $table, string $name, string $column, array $values): void
    {
        foreach ($values as $value) {
            if (preg_match('/^[a-z_]+$/', $value) !== 1) {
                throw new InvalidArgumentException("Refusing to build a CHECK from '{$value}'.");
            }
        }

        $list = implode(', ', array_map(static fn (string $v): string => "'".$v."'", $values));

        Schema::getConnection()->statement(
            "ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$column} IN ({$list}))"
        );
    }
};
