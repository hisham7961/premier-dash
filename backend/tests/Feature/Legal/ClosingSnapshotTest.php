<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Closing\ClosingReadiness;
use App\Domain\Legal\Closing\ClosingScope;
use App\Domain\Legal\Closing\ClosingSnapshot;
use App\Domain\Legal\Closing\ClosingWorkspace;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Reporting\Statements\FinancialStatements;
use App\Domain\Support\CalculationArtifacts;
use App\Domain\Support\CanonicalJson;
use App\Models\Approval;
use App\Models\CalculationArtifact;
use App\Models\ClosingPeriod;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalEntityCompany;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\KeepsBooks;
use Tests\Support\NothingSoldBefore;
use Tests\TestCase;

/**
 * The figures behind a signature, kept so that they can be shown again exactly as they were.
 *
 * The books go on moving after a close is signed. What was signed has to be readable a year later
 * without them, by somebody who can check that it is the same bytes.
 */
final class ClosingSnapshotTest extends TestCase
{
    use BuildsAnApprovedRule;
    use KeepsBooks;
    use RefreshDatabase;

    private Company $company;

    private Company $other;

    private Jurisdiction $jurisdiction;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(CarbonImmutable::parse('2026-12-10 09:00:00', 'Asia/Kuwait'));
        $this->seedPermissions();
        [, $this->company, $this->other] = $this->seedCompanies();
        $this->owner = $this->userWith([], [], true);

        $this->jurisdiction = Jurisdiction::query()->create([
            'code' => 'KW', 'level' => 'country', 'country_code' => 'KW', 'name' => 'Kuwait', 'name_ar' => 'الكويت',
            'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN,
        ]);
        $entity = LegalEntity::query()->withoutLegalEntityScope()->create([
            'name' => 'Snapshot Fixture WLL', 'country_code' => 'KW',
            'jurisdiction_id' => $this->jurisdiction->id, 'functional_currency' => 'KWD',
        ]);
        LegalEntityCompany::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'company_id' => $this->company->id,
            'odoo_connection_id' => $this->company->odoo_connection_id, 'link_state' => LegalEntityCompany::VERIFIED,
            'verified_by' => $this->owner->id, 'verified_at' => now(),
        ]);
        NothingSoldBefore::of((int) $entity->id);

        $this->openBook($this->company);
        $this->booksRead($this->company, '2026-12-09 22:00:00');
        $this->journalEntry($this->company, '2026-11-02', [['1010', '9000', '0'], ['3000', '0', '9000']], 'bank');
        $this->document($this->company, '2026-11-05', '1000.000', '50.000');
        $this->document($this->company, '2026-11-12', '300.000', '15.000', 'in_invoice');
    }

    #[Test]
    public function what_a_signature_rests_on_is_stored_with_everything_needed_to_repeat_it(): void
    {
        $period = $this->november();
        $approval = $this->askForReview($period);

        $stored = CalculationArtifact::query()->sole();

        // The approval names the stored figures, and the stored figures are the bytes it names.
        self::assertSame($stored->payload_digest, $approval->payload['figures_digest']);
        self::assertSame($stored->payload_digest, hash('sha256', $stored->payload));

        self::assertSame(ClosingSnapshot::KIND, $stored->kind);
        self::assertSame(MetricRegistry::version(), $stored->engine_version);
        self::assertSame($approval->subject_version, $stored->scope_fingerprint);
        self::assertSame((int) $this->company->id, (int) $stored->company_id);
        self::assertSame('2026-12-09T22:00:00+00:00', $stored->as_of?->utc()->toIso8601String());
        self::assertSame(['2026-11-01', '2026-11-30'], [$stored->inputs['from'], $stored->inputs['to']]);

        // Every entry of the month is named, so the figures can be traced to records.
        self::assertCount(3, $stored->record_references['account.move']);

        // And so is every tax line of its working paper.
        self::assertCount(2, $stored->record_references['account.move.line']);

        $answer = $stored->answer();
        self::assertEqualsCanonicalizing(FinancialStatements::ALL, array_keys($answer['statements']));

        foreach ($answer['statements'] as $kind => $statement) {
            self::assertTrue($statement['drawn'], $kind.': '.$statement['reason']);
        }

        self::assertSame('50.000', $answer['tax']['recorded']['charged']['value']);
        self::assertSame('35.000', $answer['tax_working_paper']['totals']['tax_net']['value']);
        self::assertStringContainsString('not an audited financial statement', $answer['disclaimer']['en']);
    }

    /** Asked again over the same books, it is the same bytes in the same row. */
    #[Test]
    public function the_same_books_give_the_same_bytes(): void
    {
        $period = $this->november();
        $first = $this->take($period);

        $this->travel(3)->hours();
        $again = $this->take($period);

        self::assertSame((int) $first->id, (int) $again->id);
        self::assertSame($first->payload, $again->payload);
        self::assertSame(1, CalculationArtifact::query()->count());
        self::assertSame(CanonicalJson::encode($first->answer()), $first->payload);
    }

    #[Test]
    public function books_that_moved_are_stored_beside_what_was_signed(): void
    {
        $period = $this->november();
        $signed = $this->take($period);
        $bytes = $signed->payload;

        $this->document($this->company, '2026-11-28', '10.000', '0.500');
        $moved = $this->take($period);

        self::assertNotSame($signed->payload_digest, $moved->payload_digest);
        self::assertSame($bytes, CalculationArtifact::query()->findOrFail($signed->id)->payload);
        self::assertSame('50.500', $moved->answer()['tax']['recorded']['charged']['value']);
        self::assertSame('50.000', CalculationArtifact::query()->findOrFail($signed->id)->answer()['tax']['recorded']['charged']['value']);
    }

    /** Nothing in the books changed. What they are measured against did. */
    #[Test]
    public function a_new_rule_version_gives_a_new_artifact_and_leaves_the_old_one(): void
    {
        $period = $this->november();
        $before = $this->take($period);
        self::assertSame([], $before->rule_pack_versions);

        $version = $this->approvedRule(
            $this->jurisdiction, RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent'], key: 'vat.standard', packCode: 'FIX.vat',
        );
        $this->owner();

        $after = $this->take($period);

        self::assertNotSame((int) $before->id, (int) $after->id);
        self::assertNotSame($before->artifact_key, $after->artifact_key);
        self::assertSame([(int) $version->id], $after->rule_pack_versions[0]['rule_version_ids']);
        self::assertSame(2, CalculationArtifact::query()->count());
        self::assertSame($before->payload, CalculationArtifact::query()->findOrFail($before->id)->payload);
    }

    #[Test]
    public function a_stored_answer_cannot_be_rewritten(): void
    {
        $stored = $this->take($this->november());

        try {
            DB::transaction(static fn () => DB::table('calculation_artifacts')->where('id', $stored->id)->update(['payload' => '{}']));
            self::fail('The stored figures were rewritten.');
        } catch (QueryException $refused) {
            self::assertStringContainsString('calculation_artifacts', $refused->getMessage());
        }

        self::assertSame($stored->payload, CalculationArtifact::query()->findOrFail($stored->id)->payload);

        // Somebody's account can still be removed. The figures stay and lose only their name.
        DB::table('calculation_artifacts')->where('id', $stored->id)->update(['created_by' => null]);
        self::assertNull(CalculationArtifact::query()->findOrFail($stored->id)->created_by);
    }

    /**
     * The person who presses the button may not be allowed to see the profit. What is signed is
     * whole either way, or one close would mean two things.
     */
    #[Test]
    public function what_is_stored_does_not_depend_on_who_asked(): void
    {
        $period = $this->november();
        $whole = $this->take($period);

        $narrow = $this->userWith([
            Permissions::LEGAL_VIEW, Permissions::LEGAL_PREPARE_CLOSING,
        ], [(int) $this->company->id]);
        app(CompanyContext::class)->resolve($narrow);
        app(LegalEntityContext::class)->resolve($narrow);

        $approval = $this->askForReview($period, $narrow);

        self::assertSame($whole->payload_digest, $approval->payload['figures_digest']);

        // And they are not handed what they could not see: only its digest leaves the server.
        $shown = $this->actingAs($narrow)->getJson('/api/v1/legal/approvals/'.$approval->id)->assertOk()->getContent();
        self::assertFigureNowhere('9000', $shown);
        self::assertStringContainsString($whole->payload_digest, (string) $shown);
    }

    #[Test]
    public function another_company_never_finds_it(): void
    {
        $stored = $this->take($this->november());
        $stranger = $this->userWith([Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW], [(int) $this->other->id]);
        app(CompanyContext::class)->resolve($stranger);

        self::assertNull(CalculationArtifact::query()->find($stored->id));
        self::assertNull(app(CalculationArtifacts::class)->holding(Book::ofCompany($this->company), $stored->subject, $stored->payload_digest));
    }

    /** 0.1 has no exact binary form, so a digest over one could differ between two machines. */
    #[Test]
    public function a_float_is_never_part_of_a_digest(): void
    {
        $this->expectException(InvalidArgumentException::class);

        CanonicalJson::encode(['rate' => 0.1]);
    }

    // ── Fixtures ──────────────────────────────────────────────────────────────────────

    private function owner(): User
    {
        app(CompanyContext::class)->resolve($this->owner);
        app(LegalEntityContext::class)->resolve($this->owner);

        return $this->owner;
    }

    private function november(): ClosingPeriod
    {
        [$period, $problems] = app(ClosingWorkspace::class)->open(
            $this->company, ClosingScope::MONTH, CarbonImmutable::parse('2026-11-15'), $this->owner(),
        );
        self::assertInstanceOf(ClosingPeriod::class, $period, implode(',', $problems));

        return $period;
    }

    private function take(ClosingPeriod $period): CalculationArtifact
    {
        $this->owner();
        $period = $period->fresh() ?? $period;

        return app(ClosingSnapshot::class)->take($period, app(ClosingReadiness::class)->for($period), $this->owner);
    }

    private function askForReview(ClosingPeriod $period, ?User $by = null): Approval
    {
        [$approval, $problems] = app(ClosingWorkspace::class)->requestStage($period->fresh() ?? $period, 'legal.closing_period.review', $by ?? $this->owner());
        self::assertInstanceOf(Approval::class, $approval, implode(',', $problems));

        return $approval;
    }
}
