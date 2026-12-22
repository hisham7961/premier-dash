<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\JurisdictionRegistry;
use App\Domain\Legal\JurisdictionRetention;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Tests\TestCase;

/**
 * §6's jurisdiction registry, and the two sentences it has to keep.
 *
 * The first is about shape: the registry is **data, not code** — "no country-specific hardcoded
 * business branches" — so a hierarchy, a fiscal calendar and a set of authorities are rows, and the
 * rules below are about keeping those rows coherent enough for M3 to compute a deadline from.
 *
 * The second is about honesty: "a jurisdiction present in the table is not a jurisdiction that is
 * supported." §4 states the consequence — "No coverage means unknown, not 100% compliance" — and the
 * mechanism is that `coverage_status` cannot be written here at all. Several tests below exist only
 * to hold that one field shut.
 */
final class JurisdictionRegistryTest extends TestCase
{
    use RefreshDatabase;

    private ?User $curator = null;

    // ── The registry is a tree ───────────────────────────────────────────────────────

    #[Test]
    public function a_child_is_inside_its_parent_and_must_share_its_country(): void
    {
        $uae = $this->jurisdiction(['code' => 'AE', 'level' => 'country', 'country_code' => 'AE']);

        [$dubai, $none] = $this->registry()->create($this->attributes([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $uae->id,
        ]), $this->curator());

        self::assertSame([], $none);
        self::assertInstanceOf(Jurisdiction::class, $dubai);

        // An emirate of the UAE is in the UAE. A mismatch here would put a Kuwaiti free zone under
        // an Emirati parent, and every lineage walk, deadline and authority lookup beneath it would
        // answer for the wrong country.
        [$row, $problems] = $this->registry()->create($this->attributes([
            'code' => 'KW-SHU', 'level' => 'free_zone', 'country_code' => 'KW', 'parent_id' => $uae->id,
        ]), $this->curator());

        self::assertNull($row);
        self::assertContains('country_does_not_match_parent', $problems);
    }

    #[Test]
    public function an_economic_bloc_is_the_one_parent_whose_children_are_other_countries(): void
    {
        // A bloc's children are sovereign states with codes of their own, so the country check that
        // protects every other level would make a bloc unrepresentable.
        $bloc = $this->jurisdiction([
            'code' => 'GCC', 'level' => JurisdictionRegistry::BLOC, 'country_code' => 'SA',
            'name' => 'Gulf Cooperation Council', 'name_ar' => 'مجلس التعاون الخليجي',
        ]);

        foreach ([['AE', 'United Arab Emirates'], ['KW', 'Kuwait'], ['OM', 'Oman']] as [$code, $name]) {
            [$row, $problems] = $this->registry()->create($this->attributes([
                'code' => $code, 'level' => 'country', 'country_code' => $code,
                'name' => $name, 'name_ar' => $name,
                'parent_id' => $bloc->id,
            ]), $this->curator());

            self::assertSame([], $problems, $name);
            self::assertInstanceOf(Jurisdiction::class, $row);
        }
    }

    #[Test]
    public function a_bloc_inside_a_country_is_not_a_bloc(): void
    {
        $uae = $this->jurisdiction(['code' => 'AE', 'level' => 'country', 'country_code' => 'AE']);

        [$row, $problems] = $this->registry()->create($this->attributes([
            'code' => 'AE-BLOC', 'level' => JurisdictionRegistry::BLOC,
            'country_code' => 'AE', 'parent_id' => $uae->id,
        ]), $this->curator());

        self::assertNull($row);
        self::assertContains('a_bloc_has_no_parent', $problems);
    }

    #[Test]
    public function a_jurisdiction_may_not_be_moved_beneath_itself(): void
    {
        $country = $this->jurisdiction(['code' => 'AE', 'level' => 'country', 'country_code' => 'AE']);
        $emirate = $this->jurisdiction([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $country->id,
        ]);
        $zone = $this->jurisdiction([
            'code' => 'AE-DIFC', 'level' => 'free_zone', 'country_code' => 'AE', 'parent_id' => $emirate->id,
        ]);

        // One step: the database holds this too, as `jurisdictions_not_own_parent`.
        [$row, $problems] = $this->registry()->update($country, ['parent_id' => $country->id]);
        self::assertNull($row);
        self::assertContains('cannot_be_its_own_parent', $problems);

        // Two steps, which no CHECK constraint can see: a constraint compares two columns of one
        // row, and this cycle lives across three. Left in, every ancestor walk in V4 would either
        // loop or silently stop at an arbitrary depth.
        [$row, $problems] = $this->registry()->update($country, ['parent_id' => $zone->id]);
        self::assertNull($row);
        self::assertContains('cannot_be_beneath_itself', $problems);

        self::assertNull($country->fresh()?->parent_id, 'and nothing moved');
    }

    #[Test]
    public function a_parent_that_does_not_exist_is_reported_as_missing_rather_than_ignored(): void
    {
        [$row, $problems] = $this->registry()->create(
            $this->attributes(['parent_id' => 999999]),
            $this->curator(),
        );

        self::assertNull($row);
        self::assertSame(['unknown:parent'], $problems);
    }

    #[Test]
    public function the_lineage_reads_nearest_first_and_stops_at_the_root(): void
    {
        $country = $this->jurisdiction(['code' => 'AE', 'level' => 'country', 'country_code' => 'AE']);
        $emirate = $this->jurisdiction([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $country->id,
        ]);
        $zone = $this->jurisdiction([
            'code' => 'AE-DIFC', 'level' => 'free_zone', 'country_code' => 'AE', 'parent_id' => $emirate->id,
        ]);

        self::assertSame(
            ['AE-DIFC', 'AE-DU', 'AE'],
            array_map(static fn (Jurisdiction $j): string => (string) $j->code, $zone->fresh()?->lineage() ?? []),
        );

        // Read beside others, as a list of entities and their places is, nothing has loaded a parent.
        $among = Jurisdiction::query()->get()->firstWhere('code', 'AE-DIFC');
        self::assertSame(['AE-DIFC', 'AE-DU', 'AE'], array_column($among?->lineage() ?? [], 'code'));
    }

    // ── Coverage is not an opinion ───────────────────────────────────────────────────

    #[Test]
    public function coverage_starts_unknown_and_cannot_be_set_by_hand(): void
    {
        [$row] = $this->registry()->create($this->attributes(), $this->curator());

        self::assertInstanceOf(Jurisdiction::class, $row);
        self::assertSame(Jurisdiction::COVERAGE_UNKNOWN, $row->coverage_status);
        self::assertFalse($row->hasCoverage());

        // Refused rather than quietly dropped. A client that tried has misunderstood what the field
        // is, and silently ignoring it would leave the misunderstanding in place — and the next
        // screen would show a compliance figure for a country nobody has researched.
        foreach ([
            'at creation' => fn () => $this->registry()->create(
                $this->attributes(['code' => 'AE-2', 'coverage_status' => 'active']),
                $this->curator(),
            ),
            'on an edit' => fn () => $this->registry()->update($row, ['coverage_status' => 'active']),
        ] as $what => $attempt) {
            [$refused, $problems] = $attempt();

            self::assertNull($refused, $what);
            self::assertContains('coverage_is_not_set_by_hand', $problems, $what);
        }

        self::assertSame(Jurisdiction::COVERAGE_UNKNOWN, $row->fresh()?->coverage_status);
    }

    #[Test]
    public function only_three_of_the_nine_coverage_states_mean_a_figure_can_be_trusted(): void
    {
        $row = $this->jurisdiction();

        foreach (Jurisdiction::COVERAGE as $state) {
            $row->forceFill(['coverage_status' => $state])->save();

            self::assertSame(
                in_array($state, ['verified', 'reviewed', 'active'], true),
                $row->fresh()?->hasCoverage(),
                $state.' read the wrong way round',
            );
        }
    }

    // ── A fiscal calendar a deadline can be computed from ────────────────────────────

    #[Test]
    public function a_fiscal_year_start_is_a_month_and_a_day_or_neither(): void
    {
        // Unresearched is a legitimate state and null is how §6 says so. Half of one is not: M3
        // would have to guess the missing half, and a guessed date is §1's fabricated deadline.
        [$row, $none] = $this->registry()->create($this->attributes(), $this->curator());
        self::assertSame([], $none);
        self::assertInstanceOf(Jurisdiction::class, $row);
        self::assertNull($row->fiscal_year_start_month);

        foreach ([
            'a month with no day' => ['fiscal_year_start_month' => 4],
            'a day with no month' => ['fiscal_year_start_day' => 6],
        ] as $what => $half) {
            [$refused, $problems] = $this->registry()->create(
                $this->attributes(['code' => 'X-'.mb_strlen($what)] + $half),
                $this->curator(),
            );

            self::assertNull($refused, $what);
            self::assertContains('a_fiscal_year_start_needs_both_a_month_and_a_day', $problems, $what);
        }
    }

    #[Test]
    public function a_fiscal_year_cannot_start_on_a_date_that_some_years_do_not_have(): void
    {
        foreach ([
            'the 31st of a 30-day month' => [4, 31, 'not_a_date_every_year:fiscal_year_start_day'],
            'the 30th of February' => [2, 30, 'not_a_date_every_year:fiscal_year_start_day'],
            'the 29th of February' => [2, 29, 'not_a_date_every_year:fiscal_year_start_day'],
            'a thirteenth month' => [13, 1, 'out_of_range:fiscal_year_start_month'],
            'a zeroth day' => [1, 0, 'out_of_range:fiscal_year_start_day'],
        ] as $what => [$month, $day, $expected]) {
            [$row, $problems] = $this->registry()->create($this->attributes([
                'code' => 'X'.$month.$day,
                'fiscal_year_start_month' => $month,
                'fiscal_year_start_day' => $day,
            ]), $this->curator());

            self::assertNull($row, $what);
            self::assertContains($expected, $problems, $what);
        }

        // The 29th of February exists one year in four, which is exactly why it is refused: a fiscal
        // year start has to arrive every year.
        [$row, $none] = $this->registry()->create($this->attributes([
            'fiscal_year_start_month' => 2, 'fiscal_year_start_day' => 28,
        ]), $this->curator());

        self::assertSame([], $none);
        self::assertInstanceOf(Jurisdiction::class, $row);
    }

    #[Test]
    public function a_timezone_that_does_not_exist_is_refused_because_a_deadline_is_computed_in_it(): void
    {
        [$row, $problems] = $this->registry()->create(
            $this->attributes(['timezone' => 'Asia/Atlantis']),
            $this->curator(),
        );

        self::assertNull($row);
        self::assertSame(['not_a_timezone:timezone'], $problems);

        [$real, $none] = $this->registry()->create(
            $this->attributes(['timezone' => 'Asia/Dubai']),
            $this->curator(),
        );

        self::assertSame([], $none);
        self::assertInstanceOf(Jurisdiction::class, $real);
    }

    #[Test]
    public function a_currency_this_installation_does_not_track_is_still_accepted(): void
    {
        // §6 names Syria and Iraq as research targets. Refusing a jurisdiction because the
        // `currencies` table does not happen to hold its currency would block the very countries the
        // specification asks for, so the check is on the shape and not on membership.
        self::assertSame(0, DB::table('currencies')->where('code', 'SYP')->count());

        [$row, $none] = $this->registry()->create(
            $this->attributes(['country_code' => 'SY', 'code' => 'SY', 'currency_code' => 'syp']),
            $this->curator(),
        );

        self::assertSame([], $none);
        self::assertInstanceOf(Jurisdiction::class, $row);
        self::assertSame('SYP', $row->currency_code);

        [$refused, $problems] = $this->registry()->create(
            $this->attributes(['code' => 'SY-2', 'currency_code' => 'dollars']),
            $this->curator(),
        );

        self::assertNull($refused);
        self::assertSame(['not_a_currency_code:currency_code'], $problems);
    }

    // ── Identity ─────────────────────────────────────────────────────────────────────

    #[Test]
    public function a_code_is_unique_normalised_and_typeable(): void
    {
        $this->jurisdiction(['code' => 'AE']);

        [$row, $problems] = $this->registry()->create($this->attributes(['code' => 'ae']), $this->curator());
        self::assertNull($row, 'the code is uppercased on the way in, so this is the same code');
        self::assertSame(['already_taken:code'], $problems);

        foreach (['a space' => 'AE DU', 'a slash' => 'AE/DU', 'a leading dash' => '-AE'] as $what => $code) {
            [$refused, $problems] = $this->registry()->create(
                $this->attributes(['code' => $code]),
                $this->curator(),
            );

            self::assertNull($refused, $what);
            // A code is typed into a URL and into a rule pack. A slash in one is somebody else's
            // routing bug, found later and harder.
            self::assertSame(['malformed:code'], $problems, $what);
        }
    }

    #[Test]
    public function both_names_are_required_because_the_centre_is_bilingual(): void
    {
        foreach (['name', 'name_ar'] as $field) {
            $attributes = $this->attributes();
            unset($attributes[$field]);

            [$row, $problems] = $this->registry()->create($attributes, $this->curator());

            self::assertNull($row, $field);
            // A jurisdiction with no Arabic name renders as English inside an Arabic sentence, which
            // is the one place a reader cannot tell a missing translation from a deliberate one.
            self::assertSame(['missing:'.$field], $problems, $field);
        }
    }

    #[Test]
    public function an_update_names_only_what_it_changes(): void
    {
        $row = $this->jurisdiction(['code' => 'AE', 'name' => 'UAE', 'name_ar' => 'الإمارات']);

        [$updated, $none] = $this->registry()->update($row, ['notes' => 'Federal level is separate.']);

        self::assertSame([], $none, 'a partial payload must not be read as a missing name');
        self::assertInstanceOf(Jurisdiction::class, $updated);
        self::assertSame('UAE', $updated->name);
        self::assertSame('Federal level is separate.', $updated->notes);
        self::assertSame('AE', $updated->code);
    }

    // ── Authorities ──────────────────────────────────────────────────────────────────

    #[Test]
    public function an_authority_code_is_unique_within_its_jurisdiction_and_not_beyond_it(): void
    {
        $uae = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $kuwait = $this->jurisdiction(['code' => 'KW', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت']);

        [$first, $none] = $this->registry()->createAuthority($this->authorityAttributes([
            'jurisdiction_id' => $uae->id, 'code' => 'FTA',
        ]), $this->curator());

        self::assertSame([], $none);
        self::assertInstanceOf(LegalAuthority::class, $first);

        [$clash, $problems] = $this->registry()->createAuthority($this->authorityAttributes([
            'jurisdiction_id' => $uae->id, 'code' => 'fta',
        ]), $this->curator());

        self::assertNull($clash);
        self::assertSame(['already_taken:code'], $problems);

        // Two countries may both have a body called MOF, and refusing the second would be this
        // platform deciding what another government may name its ministry.
        [$elsewhere, $none] = $this->registry()->createAuthority($this->authorityAttributes([
            'jurisdiction_id' => $kuwait->id, 'code' => 'FTA',
        ]), $this->curator());

        self::assertSame([], $none);
        self::assertInstanceOf(LegalAuthority::class, $elsewhere);
    }

    #[Test]
    public function an_authority_website_is_held_to_the_same_standard_as_a_source_url(): void
    {
        $uae = $this->jurisdiction();

        foreach ([
            'a bare host' => 'https://localhost/vat',
            'a literal address' => 'https://169.254.169.254/latest/',
            'credentials in the authority' => 'https://real.example.gov:pass@evil.example.net/',
            'a scheme nobody would follow' => 'file:///etc/passwd',
        ] as $what => $website) {
            [$row, $problems] = $this->registry()->createAuthority($this->authorityAttributes([
                'jurisdiction_id' => $uae->id, 'code' => 'A'.mb_strlen($what), 'website' => $website,
            ]), $this->curator());

            self::assertNull($row, $what);
            self::assertSame(['not_a_url:website'], $problems, $what);
        }
    }

    #[Test]
    public function an_authority_may_be_moved_to_another_jurisdiction(): void
    {
        $country = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $emirate = $this->jurisdiction([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $country->id,
        ]);

        [$authority] = $this->registry()->createAuthority($this->authorityAttributes([
            'jurisdiction_id' => $country->id, 'code' => 'REG',
        ]), $this->curator());
        self::assertInstanceOf(LegalAuthority::class, $authority);

        // A registrar reassigned from a country to one of its emirates is a real correction, not a
        // new authority: the registrations it issued are still its registrations.
        [$moved, $none] = $this->registry()->updateAuthority($authority, ['jurisdiction_id' => $emirate->id]);

        self::assertSame([], $none);
        self::assertInstanceOf(LegalAuthority::class, $moved);
        self::assertSame((int) $emirate->id, (int) $moved->jurisdiction_id);
    }

    // ── Removal ──────────────────────────────────────────────────────────────────────

    #[Test]
    public function an_unused_jurisdiction_can_be_removed(): void
    {
        $row = $this->jurisdiction();

        [$removed, $problems] = $this->registry()->remove($row);

        self::assertTrue($removed);
        self::assertSame([], $problems);
        self::assertDatabaseMissing('jurisdictions', ['id' => $row->id]);
    }

    #[Test]
    public function removing_a_jurisdiction_is_refused_while_anything_names_it(): void
    {
        $country = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);

        // A child. Removing the parent would make this a top-level country of its own, which is a
        // change to the registry's shape that nothing in the answer would have mentioned.
        $this->jurisdiction([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $country->id,
        ]);

        [$removed, $problems] = $this->registry()->remove($country);

        self::assertFalse($removed);
        self::assertSame(['jurisdiction_is_in_use'], $problems);
        self::assertDatabaseHas('jurisdictions', ['id' => $country->id]);
    }

    #[Test]
    public function the_refusal_counts_every_kind_of_dependent_separately(): void
    {
        $country = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);

        $this->jurisdiction([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $country->id,
        ]);

        $this->registry()->createAuthority(
            $this->authorityAttributes(['jurisdiction_id' => $country->id]),
            $this->curator(),
        );

        LegalEntity::query()->withoutLegalEntityScope()->create([
            'kind' => LegalEntity::KIND_REGISTERED,
            'status' => 'active',
            'name' => 'An entity registered here',
            'country_code' => 'AE',
            'jurisdiction_id' => $country->id,
        ]);

        $inventory = JurisdictionRetention::inventory($country);

        // "This is in use" is not something an owner can act on. These counts are.
        self::assertSame(1, $inventory['children']);
        self::assertSame(1, $inventory['authorities']);
        self::assertSame(['legal_entities' => 1], $inventory['records']);
        self::assertSame(1, $inventory['records_total']);
        self::assertSame([], $inventory['knowledge']);
        self::assertSame([], $inventory['authorisations']);
    }

    #[Test]
    public function an_approval_granted_for_a_jurisdiction_keeps_that_jurisdiction_alive(): void
    {
        $country = $this->jurisdiction();

        Approval::query()->create([
            'operation' => 'legal.source_version.accept',
            'scope_kind' => Approval::SCOPE_GLOBAL,
            'jurisdiction_id' => $country->id,
            'payload' => ['anything' => 'at all'],
            'payload_digest' => str_repeat('a', 64),
            'status' => Approval::PENDING,
            'requested_by' => $this->curator()->id,
            'requested_at' => now(),
        ]);

        // The worst of the cascades, and the quietest: `approvals.jurisdiction_id` is ON DELETE SET
        // NULL, so removing the jurisdiction would leave a record of an authorisation that can no
        // longer say which jurisdiction it was granted for. §4 requires exactly that specificity and
        // §30 forbids rewriting the record of a decision. Nothing would have raised an error.
        [$removed, $problems] = $this->registry()->remove($country);

        self::assertFalse($removed);
        self::assertSame(['jurisdiction_is_in_use'], $problems);
        self::assertSame(1, JurisdictionRetention::inventory($country)['authorisations_total']);
    }

    #[Test]
    public function the_model_refuses_the_delete_too_so_a_script_meets_the_same_guard(): void
    {
        $country = $this->jurisdiction(['code' => 'AE', 'country_code' => 'AE']);
        $this->jurisdiction([
            'code' => 'AE-DU', 'level' => 'emirate', 'country_code' => 'AE', 'parent_id' => $country->id,
        ]);

        // The service refuses with a problem key; this is the backstop for every caller that is not
        // the service — a console command, a queued job, a tinker session.
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Refusing to delete jurisdiction');

        $country->delete();
    }

    #[Test]
    public function an_authority_that_issued_something_cannot_be_removed(): void
    {
        $country = $this->jurisdiction();

        [$authority] = $this->registry()->createAuthority(
            $this->authorityAttributes(['jurisdiction_id' => $country->id]),
            $this->curator(),
        );
        self::assertInstanceOf(LegalAuthority::class, $authority);

        [$removed] = $this->registry()->removeAuthority($authority);
        self::assertTrue($removed, 'an authority that issued nothing goes');

        [$second] = $this->registry()->createAuthority(
            $this->authorityAttributes(['jurisdiction_id' => $country->id, 'code' => 'FTA2']),
            $this->curator(),
        );
        self::assertInstanceOf(LegalAuthority::class, $second);

        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'kind' => LegalEntity::KIND_REGISTERED, 'status' => 'active',
            'name' => 'An entity', 'country_code' => 'AE',
        ]);

        DB::table('legal_entity_registrations')->insert([
            'legal_entity_id' => $entity->id,
            'authority_id' => $second->id,
            'kind' => 'tax',
            'number' => 'TRN-100',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        [$refused, $problems] = $this->registry()->removeAuthority($second->fresh());

        self::assertFalse($refused);
        self::assertSame(['authority_is_in_use'], $problems);
        self::assertSame(1, JurisdictionRetention::authorityInventory($second)['registrations']);
    }

    // ── Helpers ──────────────────────────────────────────────────────────────────────

    private function registry(): JurisdictionRegistry
    {
        return app(JurisdictionRegistry::class);
    }

    /**
     * The one curator every fixture here is attributed to.
     *
     * An instance property and not a `static`: PHPUnit keeps one process for the whole class while
     * `RefreshDatabase` empties the tables between tests, so a cached user would survive its own
     * row and every `created_by` after the first test would be a foreign key to nothing.
     */
    private function curator(): User
    {
        if ($this->curator === null) {
            $this->seedPermissions();
            $this->curator = $this->userWith([
                Permissions::LEGAL_VIEW,
                Permissions::LEGAL_MANAGE_JURISDICTIONS,
            ]);
        }

        return $this->curator;
    }

    /** @return array<string, mixed> */
    private function attributes(array $overrides = []): array
    {
        return $overrides + [
            'code' => 'AE',
            'level' => 'country',
            'country_code' => 'AE',
            'name' => 'United Arab Emirates',
            'name_ar' => 'الإمارات العربية المتحدة',
        ];
    }

    /** @return array<string, mixed> */
    private function authorityAttributes(array $overrides = []): array
    {
        return $overrides + [
            'code' => 'FTA',
            'kind' => 'tax',
            'name' => 'Federal Tax Authority',
            'name_ar' => 'الهيئة الاتحادية للضرائب',
        ];
    }

    private function jurisdiction(array $overrides = []): Jurisdiction
    {
        [$row, $problems] = $this->registry()->create($this->attributes($overrides), $this->curator());

        self::assertSame([], $problems, 'fixture refused: '.implode(', ', $problems));
        self::assertInstanceOf(Jurisdiction::class, $row);

        return $row;
    }
}
