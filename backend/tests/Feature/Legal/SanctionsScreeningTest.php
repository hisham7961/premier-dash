<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Modules\Sanctions\NameComparison;
use App\Domain\Legal\Modules\Sanctions\SanctionsScreening;
use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\SanctionsListVersion;
use App\Models\SanctionsPotentialMatch;
use App\Models\SanctionsScreeningRun;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Sanctions screening — V4 §24 (R24.10, R24.11).
 *
 * Every test here is a way of asking one question: can this module produce a result that reads as
 * "clear" without a real, dated list behind it? That is the failure that matters, because it is
 * indistinguishable on the screen from a real clean result and it is wrong in the reassuring
 * direction.
 *
 * The second half holds R24.11: that the platform publishes no identity conclusion of its own, that
 * every potential match waits for a named person with a recorded reason, and that no protected
 * characteristic can be used as a match criterion — the last of those at the database, because the
 * criteria arrive as JSON and a key added two releases from now would pass every review that was
 * not looking for it.
 *
 * All fixture names and list references here are synthetic. The repository is public.
 */
final class SanctionsScreeningTest extends TestCase
{
    use RefreshDatabase;

    // -----------------------------------------------------------------------------------
    // R24.10 — a screening is never clear against a list of unknown age
    // -----------------------------------------------------------------------------------

    #[Test]
    public function with_no_configured_list_a_screening_is_blocked_and_counts_nothing(): void
    {
        $entity = $this->entity();

        $run = $this->screening()->screen(
            (int) $entity->id,
            SanctionsVocabulary::SUBJECT_DIRECTOR,
            'Synthetic Director One',
            ['name' => 'Synthetic Director One', 'country_of_incorporation' => 'AE'],
        );

        self::assertSame(SanctionsVocabulary::BLOCKED, $run->outcome);
        self::assertFalse($run->isASearch());
        self::assertNull(
            $run->potential_matches,
            'A count of zero on a run that reached no list is the exact shape of a clean bill '
            .'issued by nobody.',
        );
        self::assertNull($run->sanctions_list_version_id);
        self::assertNotSame('', trim((string) $run->blocked_reason));
        self::assertNotSame('', trim((string) $run->blocked_reason_ar));
    }

    #[Test]
    public function the_blocked_reason_is_the_adapters_own_sentence(): void
    {
        // So the sentence a reader sees is the one the seam actually gave, and the two cannot drift
        // apart as a later session rewords one of them.
        $entity = $this->entity();
        $screening = $this->screening();

        $run = $screening->screen(
            (int) $entity->id,
            SanctionsVocabulary::SUBJECT_LEGAL_ENTITY,
            'Premier Synthetic Holding',
            [],
        );

        self::assertSame($screening->sourceState()->detail, $run->blocked_reason);
        self::assertSame($screening->sourceState()->detailAr, $run->blocked_reason_ar);
    }

    #[Test]
    public function a_list_with_no_publication_date_makes_the_run_stale_rather_than_completed(): void
    {
        // R24.10's own sentence, and the reason `published_at` is nullable at all.
        $entity = $this->entity();
        $list = $this->listVersion(publishedAt: null);

        $run = $this->screening()->screen(
            (int) $entity->id,
            SanctionsVocabulary::SUBJECT_SHAREHOLDER,
            'Synthetic Holder',
            ['name' => 'Synthetic Holder'],
            list: $list,
        );

        self::assertSame(SanctionsVocabulary::STALE, $run->outcome);
        self::assertFalse($run->isASearch());
        self::assertNull($run->potential_matches);
        // The list is still cited: it is what was looked at, and withholding it would hide which
        // undated list somebody relied on.
        self::assertSame((int) $list->id, (int) $run->sanctions_list_version_id);
        self::assertStringContainsString('no publication date', (string) $run->blocked_reason);
    }

    #[Test]
    public function a_list_published_one_day_past_the_bound_is_stale_and_one_day_inside_it_is_not(): void
    {
        // The boundary, from both sides. An off-by-one here is the difference between a screening
        // the business can rely on and one it only thinks it can.
        $entity = $this->entity();
        $asOf = CarbonImmutable::parse('2026-12-22T00:00:00Z');

        $inside = $this->listVersion(
            publishedAt: $asOf->subDays(SanctionsVocabulary::STALE_AFTER_DAYS)->toDateString(),
            key: 'inside',
        );
        $outside = $this->listVersion(
            publishedAt: $asOf->subDays(SanctionsVocabulary::STALE_AFTER_DAYS + 1)->toDateString(),
            key: 'outside',
        );

        self::assertFalse($inside->isStaleOn($asOf), 'Exactly at the bound is still inside it.');
        self::assertTrue($outside->isStaleOn($asOf));

        $good = $this->screening()->screen(
            (int) $entity->id,
            SanctionsVocabulary::SUBJECT_DIRECTOR,
            'Synthetic Director',
            [],
            list: $inside,
            asOf: $asOf,
        );

        $bad = $this->screening()->screen(
            (int) $entity->id,
            SanctionsVocabulary::SUBJECT_DIRECTOR,
            'Synthetic Director',
            [],
            list: $outside,
            asOf: $asOf,
        );

        self::assertSame(SanctionsVocabulary::COMPLETED, $good->outcome);
        self::assertSame(0, $good->potential_matches, 'A real search that found nothing counts nought.');
        self::assertSame(SanctionsVocabulary::STALE, $bad->outcome);
    }

    #[Test]
    public function the_database_refuses_a_count_on_a_run_that_searched_nothing(): void
    {
        // The service writes NULL. This asserts the schema would refuse a later caller that did not.
        $entity = $this->entity();

        $this->expectException(QueryException::class);

        SanctionsScreeningRun::query()->create([
            'legal_entity_id' => $entity->id,
            'subject_kind' => SanctionsVocabulary::SUBJECT_DIRECTOR,
            'subject_label' => 'Synthetic Director',
            'criteria' => [],
            'outcome' => SanctionsVocabulary::BLOCKED,
            'blocked_reason' => 'No list configured.',
            'blocked_reason_ar' => 'لا توجد قائمة مُهيَّأة.',
            'potential_matches' => 0,
            'ran_at' => now(),
        ]);
    }

    #[Test]
    public function the_database_refuses_a_completed_run_that_names_no_list(): void
    {
        $entity = $this->entity();

        $this->expectException(QueryException::class);

        SanctionsScreeningRun::query()->create([
            'legal_entity_id' => $entity->id,
            'sanctions_list_version_id' => null,
            'subject_kind' => SanctionsVocabulary::SUBJECT_DIRECTOR,
            'subject_label' => 'Synthetic Director',
            'criteria' => [],
            'outcome' => SanctionsVocabulary::COMPLETED,
            'potential_matches' => 0,
            'ran_at' => now(),
        ]);
    }

    #[Test]
    public function a_potential_match_cannot_be_recorded_against_a_run_that_searched_nothing(): void
    {
        $entity = $this->entity();
        $screening = $this->screening();

        $blocked = $screening->screen(
            (int) $entity->id,
            SanctionsVocabulary::SUBJECT_DIRECTOR,
            'Synthetic Director',
            [],
        );

        $this->expectException(\LogicException::class);

        $screening->recordPotentialMatch($blocked, 'SYNTH-LIST-1', 'Synthetic Listed Party', ['name']);
    }

    // -----------------------------------------------------------------------------------
    // R24.11 — a named human, and no protected characteristic
    // -----------------------------------------------------------------------------------

    #[Test]
    public function a_protected_characteristic_is_refused_as_a_match_criterion(): void
    {
        $entity = $this->entity();

        try {
            $this->screening()->screen(
                (int) $entity->id,
                SanctionsVocabulary::SUBJECT_DIRECTOR,
                'Synthetic Director',
                ['name' => 'Synthetic Director', 'nationality' => 'XX'],
            );

            self::fail('A nationality criterion was accepted.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('nationality', $e->getMessage());
        }

        self::assertSame(
            0,
            SanctionsScreeningRun::query()->count(),
            'The run must not be stored at all. A refusal that recorded the attempt would leave a '
            .'row whose criteria the schema also refuses.',
        );
    }

    #[Test]
    public function the_refusal_names_every_offending_key_rather_than_the_first(): void
    {
        // So whoever configured the run fixes it once instead of discovering them one at a time.
        self::assertSame(
            ['ethnicity', 'religion'],
            SanctionsVocabulary::protectedCharacteristicsIn([
                'name' => 'x', 'religion' => 'y', 'ethnicity' => 'z',
            ]),
        );
    }

    #[Test]
    public function the_database_refuses_a_protected_characteristic_even_if_the_service_is_bypassed(): void
    {
        // The service check is the first line. This is the one that holds when a later session
        // writes a run from somewhere else.
        $entity = $this->entity();
        $list = $this->listVersion(publishedAt: CarbonImmutable::now()->toDateString());

        $this->expectException(QueryException::class);

        SanctionsScreeningRun::query()->create([
            'legal_entity_id' => $entity->id,
            'sanctions_list_version_id' => $list->id,
            'subject_kind' => SanctionsVocabulary::SUBJECT_DIRECTOR,
            'subject_label' => 'Synthetic Director',
            'criteria' => ['religion' => 'any'],
            'outcome' => SanctionsVocabulary::COMPLETED,
            'potential_matches' => 0,
            'ran_at' => now(),
        ]);
    }

    #[Test]
    public function a_potential_match_starts_pending_and_is_neither_confirmed_nor_cleared(): void
    {
        [$run, $match] = $this->aMatch();

        self::assertSame(SanctionsVocabulary::PENDING, $match->adjudication);
        self::assertFalse($match->isAdjudicated());
        self::assertFalse($match->isCleared(), 'An unadjudicated match must never read as cleared.');
        self::assertNull($match->decided_by);
        self::assertFalse($run->fresh()?->isFullyAdjudicated());
        self::assertSame(1, (int) $run->fresh()?->potential_matches);
    }

    #[Test]
    public function an_adjudication_needs_a_person_and_a_reason(): void
    {
        [, $match] = $this->aMatch();
        $decider = $this->userWith([Permissions::LEGAL_APPROVE_ACTIONS]);

        try {
            $this->screening()->adjudicate($match, SanctionsVocabulary::DISMISSED, (int) $decider->id, '   ');

            self::fail('A blank reason was accepted.');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('reason', $e->getMessage());
        }

        self::assertSame(SanctionsVocabulary::PENDING, $match->fresh()?->adjudication);
    }

    #[Test]
    public function pending_is_a_state_a_decision_leaves_and_never_one_it_reaches(): void
    {
        [, $match] = $this->aMatch();
        $decider = $this->userWith([Permissions::LEGAL_APPROVE_ACTIONS]);

        $this->expectException(\InvalidArgumentException::class);

        $this->screening()->adjudicate(
            $match,
            SanctionsVocabulary::PENDING,
            (int) $decider->id,
            'Putting it back.',
        );
    }

    #[Test]
    public function an_inconclusive_decision_is_adjudicated_and_is_not_a_clearance(): void
    {
        // The distinction R24.11 turns on. A reviewer who looked and could not tell has done their
        // job; what they have not done is clear the party, and a "cleared" set that included this
        // is how an unresolved match ends up inside a clean count.
        [, $match] = $this->aMatch();
        $decider = $this->userWith([Permissions::LEGAL_APPROVE_ACTIONS]);

        $decided = $this->screening()->adjudicate(
            $match,
            SanctionsVocabulary::INCONCLUSIVE,
            (int) $decider->id,
            'The date of birth on the list entry is absent, so identity could not be settled.',
        );

        self::assertTrue($decided->isAdjudicated());
        self::assertFalse($decided->isCleared());
        self::assertSame([SanctionsVocabulary::DISMISSED], SanctionsVocabulary::CLEARED);
    }

    #[Test]
    public function the_database_refuses_a_decision_with_no_decider(): void
    {
        [$run] = $this->aMatch();

        $this->expectException(QueryException::class);

        SanctionsPotentialMatch::query()->create([
            'sanctions_screening_run_id' => $run->id,
            'legal_entity_id' => $run->legal_entity_id,
            'list_entry_reference' => 'SYNTH-LIST-2',
            'list_entry_label' => 'Synthetic Listed Party Two',
            'matched_on' => ['name'],
            'adjudication' => SanctionsVocabulary::CONFIRMED,
        ]);
    }

    #[Test]
    public function no_column_lets_the_platform_record_a_conclusion_of_its_own(): void
    {
        // R24.11's guarantee is an absence, so it is asserted as one. A column named for a verdict
        // is the thing a later session would fill in from a similarity threshold.
        $columns = array_map(
            static fn (object $row): string => (string) $row->column_name,
            DB::select(<<<'SQL'
                select column_name from information_schema.columns
                where table_schema = 'public' and table_name = 'sanctions_potential_matches'
            SQL),
        );

        foreach (['is_match', 'system_conclusion', 'auto_cleared', 'verdict', 'cleared'] as $forbidden) {
            self::assertNotContains(
                $forbidden,
                $columns,
                'sanctions_potential_matches.'.$forbidden.' would let this platform publish an '
                .'identity conclusion of its own, which R24.11 forbids.',
            );
        }
    }

    // -----------------------------------------------------------------------------------
    // The published position, and isolation
    // -----------------------------------------------------------------------------------

    #[Test]
    public function the_position_is_unavailable_when_nothing_real_was_searched(): void
    {
        $entity = $this->entity();
        $screening = $this->screening();

        $screening->screen((int) $entity->id, SanctionsVocabulary::SUBJECT_DIRECTOR, 'A', []);
        $screening->screen((int) $entity->id, SanctionsVocabulary::SUBJECT_SHAREHOLDER, 'B', []);

        $position = $screening->position((int) $entity->id);

        self::assertSame(Metric::UNAVAILABLE, $position->state);
        self::assertNull($position->value);
        self::assertSame(0, $position->meta['runs_that_searched_a_dated_list']);
        self::assertSame(2, $position->meta['runs_that_reached_no_usable_list']);
        self::assertFalse($position->meta['external_source_configured']);
        self::assertStringContainsString('not a clear one', (string) $position->detail);
    }

    #[Test]
    public function another_entitys_screening_is_not_in_this_readers_position(): void
    {
        [, $first, $second] = $this->seedCompanies();
        $jurisdiction = $this->jurisdiction();

        $mine = $this->linkedEntity($first, 'Mine', $jurisdiction);
        $theirs = $this->linkedEntity($second, 'Theirs', $jurisdiction);

        $list = $this->listVersion(publishedAt: CarbonImmutable::now()->toDateString());

        $this->scopeWith($second);
        $this->screening()->screen(
            (int) $theirs->id,
            SanctionsVocabulary::SUBJECT_DIRECTOR,
            'Their Synthetic Director',
            [],
            list: $list,
        );

        // Proving the fixture first: under its own reader the run is there and counts.
        self::assertSame(1, $this->screening()->position((int) $theirs->id)->meta['runs_that_searched_a_dated_list']);

        $this->scopeWith($first);

        $position = $this->screening()->position((int) $mine->id);

        self::assertSame(0, $position->meta['runs_that_searched_a_dated_list']);
        self::assertSame(0, $position->meta['runs_that_reached_no_usable_list']);

        // And asking for the other entity's id directly reaches nothing either: the scope is a
        // predicate on rows, not a courtesy applied to the id the caller passed.
        self::assertSame(
            0,
            $this->screening()->position((int) $theirs->id)->meta['runs_that_searched_a_dated_list'],
        );
    }

    #[Test]
    public function an_unknown_subject_kind_is_refused(): void
    {
        $entity = $this->entity();

        $this->expectException(\InvalidArgumentException::class);

        $this->screening()->screen((int) $entity->id, 'landlord', 'Synthetic Landlord', []);
    }

    // -----------------------------------------------------------------------------------
    // Fixtures — all synthetic. This repository is public.
    // -----------------------------------------------------------------------------------

    private function screening(): SanctionsScreening
    {
        return app(SanctionsScreening::class);
    }

    /** @return array{0: SanctionsScreeningRun, 1: SanctionsPotentialMatch} */
    private function aMatch(): array
    {
        $entity = $this->entity();
        $screening = $this->screening();

        $run = $screening->screen(
            (int) $entity->id,
            SanctionsVocabulary::SUBJECT_DIRECTOR,
            'Synthetic Director One',
            ['name' => 'Synthetic Director One'],
            list: $this->listVersion(publishedAt: CarbonImmutable::now()->toDateString()),
        );

        $match = $screening->recordPotentialMatch(
            $run,
            'SYNTH-LIST-1',
            'Synthetic Listed Party One',
            ['name'],
            '0.8700',
        );

        return [$run, $match];
    }

    private function listVersion(?string $publishedAt, string $key = 'synthetic'): SanctionsListVersion
    {
        /** @var SanctionsListVersion $list */
        $list = SanctionsListVersion::query()->create([
            'source_key' => 'sanctions_lists',
            'list_key' => $key,
            'publisher' => 'Synthetic Publishing Body',
            'publisher_ar' => 'جهة نشر اختبارية',
            'published_at' => $publishedAt,
            'retrieved_at' => now(),
            'entry_count' => 3,
            'content_digest' => hash('sha256', 'synthetic-list-'.$key.'-'.($publishedAt ?? 'undated')),
        ]);

        // A list is compared by its names. One held without any is blocked, not searched.
        $list->entries()->create([
            'entry_reference' => 'SYN-1',
            'name' => 'Zyxwv Qponm Trading',
            'compared_name' => NameComparison::reduce('Zyxwv Qponm Trading'),
        ]);

        return $list;
    }

    private function jurisdiction(): Jurisdiction
    {
        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->firstOrCreate(
            ['code' => 'AE'],
            [
                'level' => 'country',
                'country_code' => 'AE',
                'name' => 'AE Country',
                'name_ar' => 'دولة الإمارات',
                'timezone' => 'Asia/Dubai',
                'coverage_status' => 'active',
            ],
        );

        return $jurisdiction;
    }

    private function entity(): LegalEntity
    {
        [, $company] = $this->seedCompanies();

        $entity = $this->linkedEntity($company, 'Premier Synthetic Holding', $this->jurisdiction());

        $this->scopeWith($company);

        return $entity;
    }

    private function linkedEntity(Company $company, string $name, Jurisdiction $jurisdiction): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => $name,
            'country_code' => (string) $jurisdiction->country_code,
            'jurisdiction_id' => $jurisdiction->id,
        ]);

        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id,
            'company_id' => $company->id,
            'odoo_connection_id' => $company->odoo_connection_id,
            'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->userWith([], [], true)->id,
            'verified_at' => now(),
        ]);

        return $entity;
    }

    private function scopeWith(Company $company): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW], [(int) $company->id]);
        app(CompanyContext::class)->resolve($reader, [(int) $company->id]);
        app(LegalEntityContext::class)->resolve($reader);
    }
}
