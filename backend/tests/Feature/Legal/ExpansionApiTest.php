<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\ExpansionStudyVersion;
use App\Models\Currency;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * §19's expansion advisor on the wire — V4 R19.1, R19.3, R19.18.
 *
 * What these cases hold, beyond the engines already tested: that a study the reader may not open
 * answers 404 rather than 403 — because a 403 would confirm that somebody in this business is
 * thinking about where to put a company next — and that an unrunnable study is refused with its
 * reasons rather than answered with a partial matrix.
 */
final class ExpansionApiTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, Jurisdiction> */
    private array $jurisdictions = [];

    #[Test]
    public function the_dimension_catalogue_is_served_to_any_reader_of_the_centre(): void
    {
        $response = $this->actingAs($this->reader())->getJson('/api/v1/legal/expansion-dimensions');

        $response->assertOk();

        self::assertCount(16, $response->json('data'));
        self::assertSame(ExpansionDimension::SHAPES, $response->json('meta.shapes'));
        self::assertSame(ExpansionStudyVersion::CURRENT, $response->json('meta.definition_version'));
        self::assertStringContainsString('nothing is ranked', (string) $response->json('meta.note'));
        self::assertNotSame('', trim((string) $response->json('meta.note_ar')));
    }

    #[Test]
    public function a_study_is_saved_listed_and_read_back(): void
    {
        $writer = $this->writer();

        $created = $this->actingAs($writer)->postJson('/api/v1/legal/expansion-studies', $this->payload());

        $created->assertCreated();
        self::assertTrue($created->json('data.is_about_a_prospect'));
        self::assertSame(ExpansionStudyVersion::CURRENT, $created->json('data.definition_version'));

        $id = (int) $created->json('data.id');

        $this->actingAs($writer)
            ->getJson('/api/v1/legal/expansion-studies')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($writer)
            ->getJson('/api/v1/legal/expansion-studies/'.$id)
            ->assertOk()
            ->assertJsonPath('data.runnable', true)
            ->assertJsonPath('data.problems', []);
    }

    #[Test]
    public function another_readers_prospect_study_is_a_404_and_not_a_403(): void
    {
        /*
         * A 403 would confirm it exists, and what it would confirm is that somebody in this
         * business is thinking about where to put a company next.
         */
        $created = $this->actingAs($this->writer())
            ->postJson('/api/v1/legal/expansion-studies', $this->payload())
            ->assertCreated();

        $id = (int) $created->json('data.id');
        $colleague = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES]);

        $this->actingAs($colleague)->getJson('/api/v1/legal/expansion-studies/'.$id)->assertNotFound();
        $this->actingAs($colleague)->getJson('/api/v1/legal/expansion-studies/'.$id.'/comparison')->assertNotFound();
        $this->actingAs($colleague)->getJson('/api/v1/legal/expansion-studies')->assertOk()->assertJsonCount(0, 'data');
    }

    #[Test]
    public function saving_a_study_costs_the_key_that_names_which_legal_person_to_create(): void
    {
        $this->actingAs($this->reader())
            ->postJson('/api/v1/legal/expansion-studies', $this->payload())
            ->assertForbidden();
    }

    #[Test]
    public function the_comparison_answers_every_dimension_for_every_jurisdiction(): void
    {
        $writer = $this->writer();

        $id = (int) $this->actingAs($writer)
            ->postJson('/api/v1/legal/expansion-studies', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $response = $this->actingAs($writer)->getJson('/api/v1/legal/expansion-studies/'.$id.'/comparison');

        $response->assertOk();

        self::assertCount(16, $response->json('data.dimensions'));
        self::assertCount(2, $response->json('data.jurisdictions'));
        self::assertSame('KWD', $response->json('data.reporting_currency'));

        // R19.18, on the response rather than on a screen.
        self::assertStringContainsString('not legal or tax advice', (string) $response->json('data.notice'));
        self::assertNotSame('', trim((string) $response->json('data.notice_ar')));
    }

    #[Test]
    public function an_unrunnable_study_is_refused_with_its_reasons_and_not_half_a_matrix(): void
    {
        /*
         * A comparison missing a column answers a different question from the one asked, and the
         * column that went may be the one the owner was most interested in.
         */
        $writer = $this->writer();

        $id = (int) $this->actingAs($writer)
            ->postJson('/api/v1/legal/expansion-studies', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $gone = $this->jurisdiction('BH');
        Jurisdiction::query()->whereKey($gone->id)->delete();

        $refused = $this->actingAs($writer)->getJson('/api/v1/legal/expansion-studies/'.$id.'/comparison');

        $refused->assertStatus(422);
        self::assertContains('jurisdiction_is_gone:'.$gone->id, $refused->json('problems'));

        // And the study itself says so too, before anybody asks for a matrix.
        $this->actingAs($writer)
            ->getJson('/api/v1/legal/expansion-studies/'.$id)
            ->assertOk()
            ->assertJsonPath('data.runnable', false);
    }

    #[Test]
    public function a_study_naming_one_jurisdiction_is_refused_at_the_request(): void
    {
        $this->actingAs($this->writer())
            ->postJson('/api/v1/legal/expansion-studies', [
                ...$this->payload(),
                'jurisdiction_ids' => [(int) $this->jurisdiction('KW')->id],
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('jurisdiction_ids');
    }

    #[Test]
    public function a_study_with_no_activities_is_refused_because_every_eligibility_answer_needs_them(): void
    {
        // "Any activity" is not a question anybody asked, and every eligibility dimension is
        // answered against the activities.
        $payload = $this->payload();
        $payload['profile']['activities'] = [];

        $this->actingAs($this->writer())
            ->postJson('/api/v1/legal/expansion-studies', $payload)
            ->assertStatus(422)
            ->assertJsonValidationErrors('profile.activities');
    }

    #[Test]
    public function the_comparison_carries_the_itemised_total_and_the_narrowed_answer(): void
    {
        // The two things §19 is for, reaching the wire: an explainable cost and an answer to the
        // question this study actually asked.
        $writer = $this->writer();
        $kuwait = $this->jurisdiction('KW', 'active');
        $this->seedCurrency();

        ExpansionFact::query()->create([
            'jurisdiction_id' => $kuwait->id,
            'dimension' => ExpansionDimension::FORMATION_COST,
            'statement' => 'A commercial licence and a registration fee.',
            'statement_ar' => 'رخصة تجارية ورسم قيد.',
            'amount' => '750.000',
            'currency' => 'KWD',
            'items' => [
                ['label' => 'Licence', 'amount' => '500.000', 'currency' => 'KWD', 'as_of' => '2026-01-10'],
                ['label' => 'Registration', 'amount' => '250.000', 'currency' => 'KWD', 'as_of' => '2026-06-01'],
            ],
            'provenance' => 'observed',
            'as_of' => '2026-06-01',
            'recorded_at' => now(),
        ]);

        ExpansionFact::query()->create([
            'jurisdiction_id' => $kuwait->id,
            'dimension' => ExpansionDimension::FOREIGN_OWNERSHIP,
            'statement' => 'Foreign ownership capped at 49%.',
            'statement_ar' => 'الملكية الأجنبية مقيَّدة بنسبة 49%.',
            'outcome' => ExpansionDimension::CAPPED,
            'cap_percent' => '49.0000',
            'provenance' => 'observed',
            'as_of' => '2026-06-01',
            'recorded_at' => now(),
        ]);

        $id = (int) $this->actingAs($writer)
            ->postJson('/api/v1/legal/expansion-studies', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $response = $this->actingAs($writer)->getJson('/api/v1/legal/expansion-studies/'.$id.'/comparison');

        $response->assertOk();

        $rows = collect($response->json('data.dimensions'))->keyBy('dimension');
        $cost = $rows[ExpansionDimension::FORMATION_COST]['cells'][(string) $kuwait->id];
        $ownership = $rows[ExpansionDimension::FOREIGN_OWNERSHIP]['cells'][(string) $kuwait->id];

        self::assertSame('750.000', $cost['breakdown']['total']['value']);
        self::assertSame('2026-01-10', $cost['breakdown']['oldest_as_of']);
        self::assertCount(2, $cost['breakdown']['items']);

        self::assertSame(ExpansionDimension::CAPPED, $ownership['outcome']);
        self::assertSame(ExpansionDimension::CAPPED, $ownership['for_this_study']['outcome']);
        self::assertStringContainsString('above the 49.0000% cap', $ownership['for_this_study']['reason']);
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function payload(): array
    {
        return [
            'title' => 'Going east',
            'title_ar' => 'التوسع شرقاً',
            'reporting_currency' => 'KWD',
            'jurisdiction_ids' => [
                (int) $this->jurisdiction('KW', 'active')->id,
                (int) $this->jurisdiction('BH', 'active')->id,
            ],
            'profile' => [
                'activities' => ['trading'],
                'target_markets' => ['AE'],
                'owner_nationalities' => ['KW'],
                'intended_ownership_percent' => '100',
                'residence_needed' => true,
                'headcount' => 6,
                'turnover_band' => ['low' => '250000', 'high' => '400000'],
            ],
        ];
    }

    private function seedCurrency(): void
    {
        Currency::query()->firstOrCreate(['code' => 'KWD'], [
            'name' => 'KWD',
            'symbol' => 'KWD',
            'decimal_places' => 3,
            'is_active' => true,
        ]);

        cache()->forget('currency_codes');
    }

    private function jurisdiction(string $code, string $coverage = 'active'): Jurisdiction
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
            'coverage_status' => $coverage,
        ]);

        return $this->jurisdictions[$code] = $jurisdiction;
    }

    private function reader(): User
    {
        $this->seedPermissions();

        return $this->userWith([Permissions::LEGAL_VIEW]);
    }

    private ?User $writer = null;

    private function writer(): User
    {
        if ($this->writer !== null) {
            return $this->writer;
        }

        $this->seedPermissions();

        return $this->writer = $this->userWith([
            Permissions::LEGAL_VIEW,
            Permissions::LEGAL_MANAGE_ENTITIES,
        ]);
    }
}
