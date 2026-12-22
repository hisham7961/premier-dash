<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\ExpansionProfile;
use App\Domain\Legal\Expansion\ExpansionStudyVersion;
use App\Domain\Legal\Expansion\StudyLibrary;
use App\Models\ExpansionStudy;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * An expansion study holds the question and never the answer — V4 §19 R19.1, R19.20.
 *
 * The two things these cases are about:
 *
 * - **A stored answer would go stale invisibly.** A comparison is computed from the country packs,
 *   the rule versions in force and the sources behind them, every one of which moves. A formation
 *   cost two years old is indistinguishable on screen from a current one, which is why the row
 *   holds the profile and the jurisdictions and the answer is replayed.
 * - **A study writes nothing that exists.** The point of one is a company nobody has formed, and the
 *   moment it can change a company that HAS been formed, the owner's register of what they own
 *   stops being a record and becomes a draft.
 */
final class ExpansionStudyTest extends TestCase
{
    use RefreshDatabase;

    private ?User $author = null;

    #[Test]
    public function the_sixteen_dimensions_are_declared_once_with_a_shape_and_both_languages(): void
    {
        // R19.2. Sixteen, exactly, because the owner enumerated sixteen — and a dimension that
        // existed in an engine and not in the catalogue would be a column no screen could name.
        $catalogue = ExpansionDimension::catalogue();

        self::assertCount(16, $catalogue);
        self::assertSame(ExpansionDimension::ALL, array_keys($catalogue));

        foreach ($catalogue as $key => $spec) {
            self::assertContains($spec['shape'], ExpansionDimension::SHAPES, $key.' has no declared shape');
            self::assertNotSame('', trim($spec['en']), $key.' has no English name');
            self::assertNotSame('', trim($spec['ar']), $key.' has no Arabic name');
            self::assertNotSame('', trim($spec['note']), $key.' says nothing about what it is not');
            self::assertNotSame('', trim($spec['note_ar']), $key.' says nothing in Arabic');
            self::assertNotSame($spec['en'], $spec['ar'], $key.' has the same text in both languages');
        }
    }

    #[Test]
    public function the_evaluated_dimensions_are_derived_from_their_shape_and_not_restated(): void
    {
        /*
         * A dimension is answered against the study's own profile exactly when its shape is a
         * permission — R19.11's four. Derived rather than flagged per entry, because two lists of
         * one fact is how the flag and the shape come to disagree.
         */
        self::assertSame([
            ExpansionDimension::FOREIGN_OWNERSHIP,
            ExpansionDimension::PERMITTED_ACTIVITIES,
            ExpansionDimension::RESIDENCE,
            ExpansionDimension::AUDIT_REQUIREMENTS,
        ], ExpansionDimension::evaluated());

        foreach (ExpansionDimension::evaluated() as $key) {
            self::assertSame(ExpansionDimension::PERMISSION, ExpansionDimension::shapeOf($key));
        }
    }

    #[Test]
    public function a_study_is_saved_reloaded_and_replayed_from_the_question_alone(): void
    {
        // R19.1's own acceptance: save it, reload it, replay it — and find no stored figure, because
        // there is nowhere for one to be.
        [$study, $problems] = $this->library()->save($this->attributes(), $this->author());

        self::assertSame([], $problems, var_export($problems, true));
        self::assertInstanceOf(ExpansionStudy::class, $study);
        self::assertSame(ExpansionStudyVersion::CURRENT, (int) $study->definition_version);

        app(LegalEntityContext::class)->resolve($this->author());
        $reloaded = ExpansionStudy::query()->whereKey($study->id)->sole();
        $replay = $this->library()->replay($reloaded);

        self::assertTrue($replay['runnable']);
        self::assertSame([], $replay['problems']);
        self::assertCount(2, $replay['jurisdictions']);
        self::assertSame(['trading'], $replay['profile']->activities);
        self::assertSame(['AE', 'SA'], $replay['profile']->targetMarkets);

        // And no figure is stored anywhere on the row: the columns are the question.
        self::assertSame(
            ['id', 'legal_entity_id', 'title', 'title_ar', 'profile', 'jurisdiction_ids',
                'definition_version', 'reporting_currency', 'created_by', 'recorded_at',
                'created_at', 'updated_at', 'revises_id'],
            array_map(
                static fn (object $c): string => (string) $c->column_name,
                DB::select("SELECT column_name FROM information_schema.columns WHERE table_name = 'expansion_studies' ORDER BY ordinal_position"),
            ),
        );
    }

    #[Test]
    public function saving_and_replaying_a_study_writes_nothing_that_already_exists(): void
    {
        /*
         * R19.20, and the reason it is a requirement rather than an observation: an expansion study
         * is a question about a company that may never be formed, and the moment it can change a
         * company that HAS been formed, the register of what the owner actually owns stops being a
         * record.
         */
        $entity = $this->entity();
        [, $company] = $this->seedCompanies();

        $before = [
            'legal_entities' => DB::table('legal_entities')->orderBy('id')->get()->toJson(),
            'companies' => DB::table('companies')->orderBy('id')->get()->toJson(),
            'invoices' => DB::table('invoices')->count(),
            'legal_entity_companies' => DB::table('legal_entity_companies')->orderBy('id')->get()->toJson(),
        ];

        [$study] = $this->library()->save(
            [...$this->attributes(), 'legal_entity_id' => (int) $entity->id],
            $this->author(),
        );

        self::assertInstanceOf(ExpansionStudy::class, $study);

        $this->library()->replay($study);

        self::assertSame($before['legal_entities'], DB::table('legal_entities')->orderBy('id')->get()->toJson());
        self::assertSame($before['companies'], DB::table('companies')->orderBy('id')->get()->toJson());
        self::assertSame($before['invoices'], DB::table('invoices')->count());
        self::assertSame($before['legal_entity_companies'], DB::table('legal_entity_companies')->orderBy('id')->get()->toJson());
        self::assertSame((int) $company->id, (int) DB::table('companies')->orderBy('id')->value('id'));
    }

    #[Test]
    public function a_study_may_be_about_a_company_nobody_has_formed(): void
    {
        // R19.20's first half. The point of a study is a company that does not exist, so the scope
        // column is nullable — the one place in this module where that is right.
        [$study, $problems] = $this->library()->save($this->attributes(), $this->author());

        self::assertSame([], $problems);
        self::assertTrue($study?->isAboutAProspect());
        self::assertNull($study?->legal_entity_id);
    }

    #[Test]
    public function a_study_about_a_prospect_is_readable_by_its_author_and_nobody_else(): void
    {
        /*
         * What bounds a study with no entity. Not "everybody with legal.view": a question about
         * where to put a company next is one an owner may not have asked their staff, and the scope
         * column cannot answer it because there is no entity to scope to.
         */
        [$mine] = $this->library()->save($this->attributes(), $this->author());

        $colleague = $this->userWith([Permissions::LEGAL_VIEW]);

        self::assertInstanceOf(ExpansionStudy::class, $mine);
        self::assertSame([(int) $mine->id], $this->studiesSeenBy($this->author()));
        self::assertSame([], $this->studiesSeenBy($colleague));

        // The owner reaches it, as the owner reaches everything; nobody at all reaches nothing.
        self::assertSame([(int) $mine->id], $this->studiesSeenBy($this->userWith([], isOwner: true)));
        self::assertSame([], $this->studiesSeenBy(null));
    }

    #[Test]
    public function a_study_about_an_entity_is_readable_by_whoever_may_read_that_entity(): void
    {
        $entity = $this->entity();

        [$study] = $this->library()->save(
            [...$this->attributes(), 'legal_entity_id' => (int) $entity->id],
            $this->author(),
        );

        self::assertInstanceOf(ExpansionStudy::class, $study);

        // Somebody else who holds the entity reads it; somebody who holds nothing does not.
        $colleague = $this->userWith([Permissions::LEGAL_VIEW]);
        UserLegalEntityAccess::query()->create(['user_id' => $colleague->id, 'legal_entity_id' => $entity->id]);

        self::assertSame([(int) $study->id], $this->studiesSeenBy($colleague->fresh()));

        $stranger = $this->userWith([Permissions::LEGAL_VIEW]);

        self::assertSame([], $this->studiesSeenBy($stranger));
    }

    #[Test]
    public function a_comparison_of_one_jurisdiction_is_not_a_comparison(): void
    {
        // R19.3 asks for a matrix over two or more. One column has nothing to be read against,
        // which makes it a profile rather than a study — refused by name, and by the database.
        [$refused, $problems] = $this->library()->save(
            [...$this->attributes(), 'jurisdiction_ids' => [(int) $this->jurisdiction('KW')->id]],
            $this->author(),
        );

        self::assertNull($refused);
        self::assertContains('fewer_than_two_jurisdictions', $problems);

        $this->expectException(QueryException::class);

        ExpansionStudy::query()->create([
            'title' => 'One place',
            'title_ar' => 'مكان واحد',
            'profile' => [],
            'jurisdiction_ids' => [1],
            'definition_version' => ExpansionStudyVersion::CURRENT,
            'reporting_currency' => 'KWD',
            'recorded_at' => now(),
        ]);
    }

    #[Test]
    public function a_jurisdiction_that_has_gone_makes_the_study_unrunnable_by_name(): void
    {
        /*
         * A comparison quietly missing a column answers a different question from the one asked —
         * and the column that went may be the one the owner was most interested in. So the study is
         * reported unrunnable WITH the id, rather than run over whatever is left.
         */
        $kuwait = $this->jurisdiction('KW');
        $bahrain = $this->jurisdiction('BH');
        $oman = $this->jurisdiction('OM');

        [$study] = $this->library()->save([
            ...$this->attributes(),
            'jurisdiction_ids' => [(int) $kuwait->id, (int) $bahrain->id, (int) $oman->id],
        ], $this->author());

        self::assertInstanceOf(ExpansionStudy::class, $study);

        Jurisdiction::query()->whereKey($oman->id)->delete();

        $replay = $this->library()->replay($study->fresh() ?? $study);

        self::assertFalse($replay['runnable']);
        self::assertSame(['jurisdiction_is_gone:'.$oman->id], $replay['problems']);

        // The two that remain are still named, so a reader can see what the study was about.
        self::assertSame([(int) $kuwait->id, (int) $bahrain->id], $replay['jurisdictions']);
    }

    #[Test]
    public function a_study_written_against_a_catalogue_nobody_replays_is_unrunnable_not_broken(): void
    {
        // The question it holds is still readable, and is still what the owner typed. What the
        // version says is that no comparison may be published from it until somebody looks.
        [$study] = $this->library()->save($this->attributes(), $this->author());

        self::assertInstanceOf(ExpansionStudy::class, $study);

        // Written around the registry, as a migration or an import would.
        DB::table('expansion_studies')->where('id', $study->id)->update(['definition_version' => 1]);
        DB::statement('ALTER TABLE expansion_studies DROP CONSTRAINT expansion_studies_version_is_known');
        DB::table('expansion_studies')->where('id', $study->id)->update(['definition_version' => 99]);

        $replay = $this->library()->replay($study->fresh() ?? $study);

        self::assertFalse($replay['runnable']);
        self::assertContains('definition_version_no_longer_replayable:99', $replay['problems']);
        self::assertSame('Going east', $replay['study']->title);
    }

    #[Test]
    public function the_catalogue_version_is_stamped_by_the_server_and_never_asked_for(): void
    {
        /*
         * A study claiming a version it was not written against is a study that will be replayed
         * under rules it never saw — and the claim would be believed, because the version is the
         * only record of which catalogue the question was written for. Negative check 199 is why
         * this is written: removing the stamp left every other case green.
         */
        [$study, $problems] = $this->library()->save(
            [...$this->attributes(), 'definition_version' => 99],
            $this->author(),
        );

        self::assertSame([], $problems);
        self::assertSame(ExpansionStudyVersion::CURRENT, (int) $study?->definition_version);
        self::assertNotSame(99, (int) $study?->definition_version);
    }

    #[Test]
    public function a_profile_names_everything_wrong_with_it_and_keeps_what_was_readable(): void
    {
        /*
         * A study whose headcount is unreadable still has activities and markets, and refusing the
         * whole question over one field would lose the rest of what somebody typed.
         */
        $profile = ExpansionProfile::fromArray([
            'activities' => ['trading'],
            'target_markets' => ['AE', 'SA'],
            'owner_nationalities' => [],
            'intended_ownership_percent' => 140,
            'headcount' => -3,
            'turnover_band' => ['low' => 900, 'high' => 100],
            'something_this_version_does_not_read' => 'kept, and used in nothing',
        ]);

        self::assertFalse($profile->isUsable());
        self::assertEqualsCanonicalizing([
            'missing:owner_nationalities',
            'malformed:intended_ownership_percent',
            'malformed:headcount',
            'turnover_band_runs_low_to_high',
        ], $profile->problems);

        // And what was readable survived.
        self::assertSame(['trading'], $profile->activities);
        self::assertSame(['AE', 'SA'], $profile->targetMarkets);

        // A field this version does not read is kept and used in nothing.
        self::assertSame(
            ['something_this_version_does_not_read' => 'kept, and used in nothing'],
            $profile->extra,
        );
    }

    #[Test]
    public function the_profile_survives_a_round_trip_through_the_column(): void
    {
        // A study is replayed, so a profile that was valid when stored must still read when
        // replayed — which only holds if what goes in comes back.
        $original = ExpansionProfile::fromArray([
            'activities' => ['trading', 'cosmetics'],
            'target_markets' => ['ae', 'sa'],
            'owner_nationalities' => ['kw'],
            'intended_ownership_percent' => '100',
            'residence_needed' => true,
            'headcount' => 12,
            'premises_needed' => true,
            'warehousing_needed' => false,
            'turnover_band' => ['low' => '250000', 'high' => '400000'],
        ]);

        self::assertTrue($original->isUsable());

        $again = ExpansionProfile::fromArray($original->toArray());

        self::assertTrue($again->isUsable());
        self::assertEquals($original->toArray(), $again->toArray());

        // Country codes are upper-cased once, on the way in, so a market typed in lower case does
        // not become a second market on replay.
        self::assertSame(['AE', 'SA'], $again->targetMarkets);
        self::assertSame(['KW'], $again->ownerNationalities);
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    /** @return list<int> */
    private function studiesSeenBy(?User $reader): array
    {
        app(LegalEntityContext::class)->resolve($reader);

        return ExpansionStudy::query()->orderBy('id')->pluck('id')->map(intval(...))->all();
    }

    private function library(): StudyLibrary
    {
        return app(StudyLibrary::class);
    }

    /** @return array<string, mixed> */
    private function attributes(): array
    {
        return [
            'title' => 'Going east',
            'title_ar' => 'التوسع شرقاً',
            'reporting_currency' => 'KWD',
            'jurisdiction_ids' => [(int) $this->jurisdiction('KW')->id, (int) $this->jurisdiction('BH')->id],
            'profile' => [
                'activities' => ['trading'],
                'target_markets' => ['AE', 'SA'],
                'owner_nationalities' => ['KW'],
                'intended_ownership_percent' => '100',
                'residence_needed' => true,
                'headcount' => 6,
                'premises_needed' => true,
                'warehousing_needed' => true,
                'turnover_band' => ['low' => '250000', 'high' => '400000'],
            ],
        ];
    }

    /** @var array<string, Jurisdiction> */
    private array $jurisdictions = [];

    private function jurisdiction(string $code): Jurisdiction
    {
        if (isset($this->jurisdictions[$code])) {
            return $this->jurisdictions[$code];
        }

        /** @var Jurisdiction $jurisdiction */
        $jurisdiction = Jurisdiction::query()->create([
            'code' => $code,
            'level' => 'country',
            'country_code' => $code,
            'name' => $code,
            'name_ar' => $code,
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);

        return $this->jurisdictions[$code] = $jurisdiction;
    }

    private function entity(): LegalEntity
    {
        /** @var LegalEntity $entity */
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Cedarline Trading FZ-LLC',
            'name_ar' => 'سيدارلاين للتجارة',
            'country_code' => 'KW',
            'status' => 'active',
        ]);

        UserLegalEntityAccess::query()->create([
            'user_id' => $this->author()->id,
            'legal_entity_id' => $entity->id,
        ]);

        app(LegalEntityContext::class)->resolve($this->author()->fresh());

        return $entity;
    }

    private function author(): User
    {
        if ($this->author !== null) {
            return $this->author;
        }

        $this->seedPermissions();

        return $this->author = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES]);
    }
}
