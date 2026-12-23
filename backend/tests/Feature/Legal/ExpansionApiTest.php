<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Expansion\ExpansionDimension;
use App\Domain\Legal\Expansion\ExpansionStudyVersion;
use App\Models\Currency;
use App\Models\CurrencyRate;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\Permission;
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

    /** A person reads a country and an activity, never their codes, and in their own language. */
    #[Test]
    public function a_study_names_what_it_asks_about_and_the_form_offers_what_is_on_file(): void
    {
        $writer = $this->writer();
        $payload = $this->payload();
        ExpansionFact::query()->create([
            'jurisdiction_id' => $this->jurisdiction('KW', 'active')->id, 'dimension' => ExpansionDimension::PERMITTED_ACTIVITIES,
            'statement' => 'Open.', 'statement_ar' => 'متاح.', 'outcome' => ExpansionDimension::PERMITTED,
            'applicability' => ['activities' => ['medical_supplies', 'cosmetics']], 'provenance' => 'observed', 'as_of' => '2026-06-01', 'recorded_at' => now(),
        ]);

        $choices = $this->actingAs($writer)->getJson('/api/v1/legal/expansion-choices')->assertOk()->json('data');
        self::assertSame([
            ['value' => 'cosmetics', 'label' => 'Cosmetics and personal care', 'label_ar' => 'مستحضرات التجميل والعناية الشخصية'],
            ['value' => 'medical_supplies', 'label' => 'medical supplies', 'label_ar' => 'medical supplies'],
        ], $choices['activities'], 'one this platform lists goes by its own name in each language, and one nobody named by its code');
        self::assertContains(['value' => 'LB', 'label' => 'Lebanon', 'label_ar' => 'لبنان'], $choices['countries']);
        self::assertNotContains('GCC', array_column($choices['countries'], 'value'), 'a region is not somewhere an owner is from');
        self::assertContains('KWD', $choices['currencies']);

        $payload['profile'] = [...$payload['profile'], 'activities' => ['cosmetics', 'hosting'], 'owner_nationalities' => ['LB']];
        $payload['jurisdiction_ids'] = [(int) $this->jurisdiction('OM', 'unknown')->id, (int) $this->jurisdiction('KW')->id];
        $study = $this->actingAs($writer)->postJson('/api/v1/legal/expansion-studies', $payload)->assertCreated()->json('data');

        self::assertSame(['مستحضرات التجميل والعناية الشخصية', 'الاستضافة ومراكز البيانات'], array_column($study['named']['activities'], 'name_ar'));
        self::assertSame($study['named'], $this->getJson('/api/v1/legal/expansion-studies')->assertOk()->json('data.0.named'));
        self::assertSame([['code' => 'LB', 'name' => 'Lebanon', 'name_ar' => 'لبنان']], $study['named']['owner_nationalities']);
        self::assertSame([['OM', false], ['KW', true]], array_map(
            static fn (array $place): array => [$place['name'], $place['is_covered']],
            $study['places'],
        ), 'in the order they were written, each with whether anything reviewed is on file');

        // The comparison says them the same way, in what an answer holds under and in what it says of this study.
        $cells = collect($this->getJson('/api/v1/legal/expansion-studies/'.$study['id'].'/comparison')->assertOk()->json('data.dimensions'))
            ->firstWhere('dimension', ExpansionDimension::PERMITTED_ACTIVITIES)['cells'];
        $here = $cells[(string) $this->jurisdiction('KW')->id];
        self::assertSame("\u{2068}medical supplies\u{2069}، \u{2068}مستحضرات التجميل والعناية الشخصية\u{2069}", $here['holds_under'][0]['says_ar']);
        self::assertStringContainsString("Nobody has looked up \u{2068}Hosting and data centres\u{2069} here", $here['for_this_study']['reason']);
        self::assertStringContainsString('الاستضافة ومراكز البيانات', $here['for_this_study']['reason_ar']);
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

    /** The places of a study are kept as a list, so no key of the database holds them to the register. */
    #[Test]
    public function a_place_the_register_does_not_know_is_refused_and_no_study_is_kept(): void
    {
        $refused = $this->actingAs($this->writer())
            ->postJson('/api/v1/legal/expansion-studies', [
                ...$this->payload(),
                'jurisdiction_ids' => [(int) $this->jurisdiction('KW')->id, 987654],
            ])
            ->assertStatus(422);

        self::assertSame(['jurisdiction_not_found:987654'], $refused->json('problems'));
        self::assertSame('One of the places chosen is not on file.', $refused->json('details.0.en'));
        $this->assertDatabaseCount('expansion_studies', 0);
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
        self::assertStringContainsString('above the 49% limit', $ownership['for_this_study']['reason']);
    }

    /** Odoo keeps rates per company, so a company nobody has formed borrows its reader's, and says whose. */
    #[Test]
    public function a_cost_is_converted_at_the_rates_of_the_company_being_looked_at(): void
    {
        [$connection, $first, $second] = $this->seedCompanies();
        $writer = $this->writer();
        $writer->companies()->sync([$first->id, $second->id]);
        $kuwait = $this->jurisdiction('KW', 'active');

        ExpansionFact::query()->create([
            'jurisdiction_id' => $kuwait->id, 'dimension' => ExpansionDimension::DISSOLUTION,
            'statement' => 'Closing through an agent.', 'statement_ar' => 'الإغلاق عن طريق وكيل.',
            'amount' => '1000', 'currency' => 'USD', 'provenance' => 'observed', 'as_of' => '2026-06-01', 'recorded_at' => now(),
        ]);
        $id = (int) $this->actingAs($writer)->postJson('/api/v1/legal/expansion-studies', $this->payload())->assertCreated()->json('data.id');

        $read = function (int $company) use ($writer, $id, $kuwait): array {
            $answer = $this->actingAs($writer)->getJson("/api/v1/legal/expansion-studies/{$id}/comparison?companies={$company}")->assertOk()->json('data');
            $row = collect($answer['dimensions'])->firstWhere('dimension', ExpansionDimension::DISSOLUTION);

            return [$answer['converted_with'], $row['cells'][(string) $kuwait->id]['figure']];
        };

        // One company has a rate for the day the cost was read, and the other has none.
        CurrencyRate::query()->create([
            'odoo_connection_id' => $connection->id, 'company_id' => $first->id, 'currency_code' => 'USD',
            'base_currency_code' => 'KWD', 'rate_date' => '2026-05-20', 'rate' => '4', 'inverse_rate' => '0.25', 'source' => 'test',
        ]);

        [$whose, $figure] = $read($first->id);
        self::assertSame('First Company', $whose);
        self::assertSame(['estimated', '250.000', 'KWD'], [$figure['state'], $figure['value'], $figure['currency']]);

        [$whose, $figure] = $read($second->id);
        self::assertSame('Second Company', $whose);
        self::assertSame(['unavailable', 'missing_exchange_rate'], [$figure['state'], $figure['reason']]);
        self::assertSame('USD', $figure['meta']['native_currency']);
    }

    #[Test]
    public function a_reader_without_the_exposure_grant_is_told_a_figure_exists_and_not_that_it_is_zero(): void
    {
        /*
         * R19.22. A formation cost and a renewal schedule are what it costs this business to be
         * somewhere, which is the class of figure §4 gates wherever it appears. Withheld BY NAME,
         * not zeroed — zero would say the place is free — and not dropped, which would say nobody
         * had researched it. The cell's statement, conditions and date all still travel, so the
         * reader can see a number exists and ask for the grant.
         */
        $kuwait = $this->jurisdiction('KW', 'active');
        $this->seedCurrency();

        ExpansionFact::query()->create([
            'jurisdiction_id' => $kuwait->id,
            'dimension' => ExpansionDimension::FORMATION_COST,
            'statement' => 'A commercial licence and a registration fee.',
            'statement_ar' => 'رخصة تجارية ورسم قيد.',
            'amount' => '750.000',
            'currency' => 'KWD',
            'items' => [['label' => 'Licence', 'amount' => '750.000', 'currency' => 'KWD']],
            'provenance' => 'observed',
            'as_of' => '2026-06-01',
            'recorded_at' => now(),
        ]);

        $id = (int) $this->actingAs($this->writer())
            ->postJson('/api/v1/legal/expansion-studies', $this->payload())
            ->assertCreated()
            ->json('data.id');

        // The same study, read by somebody who may open it but may not read money. A colleague
        // cannot open a prospect study at all, so the grant is taken off the author instead.
        $narrowed = $this->withoutTheExposureGrant();

        $response = $this->actingAs($narrowed)
            ->getJson('/api/v1/legal/expansion-studies/'.$id.'/comparison');

        $response->assertOk();

        $rows = collect($response->json('data.dimensions'))->keyBy('dimension');
        $cost = $rows[ExpansionDimension::FORMATION_COST]['cells'][(string) $kuwait->id];

        // Withheld by name, with the grant the reader is missing.
        self::assertSame('unavailable', $cost['figure']['state']);
        self::assertSame('not_permitted', $cost['figure']['reason']);
        self::assertSame(
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            $cost['figure']['meta']['permission'] ?? null,
        );

        // Not zero, not absent, and no trace that leaks the figure around the gate.
        self::assertNull($cost['figure']['value']);
        self::assertNull($cost['breakdown']);
        self::assertStringNotContainsString('750', json_encode($cost, JSON_UNESCAPED_UNICODE) ?: '');

        // And everything that is not the number still travels, so the reader knows to ask.
        self::assertSame('A commercial licence and a registration fee.', $cost['statement']);
        self::assertSame('2026-06-01', $cost['as_of']);

        // A cost nobody looked up is not one that is being kept from them.
        $closing = $rows[ExpansionDimension::DISSOLUTION]['cells'][(string) $kuwait->id];
        self::assertNull($closing['figure']);
        self::assertSame('not_yet_measured', $closing['unavailable']['reason']);
    }

    #[Test]
    public function withholding_money_does_not_withhold_the_eligibility_answers(): void
    {
        // The gate is about money, and a reader without it is not a lesser reader of the law:
        // whether they may own 100% of a company is not a financial figure.
        $kuwait = $this->jurisdiction('KW', 'active');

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

        $id = (int) $this->actingAs($this->writer())
            ->postJson('/api/v1/legal/expansion-studies', $this->payload())
            ->assertCreated()
            ->json('data.id');

        $narrowed = $this->withoutTheExposureGrant();

        $rows = collect(
            $this->actingAs($narrowed)
                ->getJson('/api/v1/legal/expansion-studies/'.$id.'/comparison')
                ->assertOk()
                ->json('data.dimensions')
        )->keyBy('dimension');

        $cell = $rows[ExpansionDimension::FOREIGN_OWNERSHIP]['cells'][(string) $kuwait->id];

        self::assertSame(ExpansionDimension::CAPPED, $cell['outcome']);
        self::assertSame('49.0000', $cell['cap_percent']);
        self::assertSame(ExpansionDimension::CAPPED, $cell['for_this_study']['outcome']);
    }

    // ── fixtures ──────────────────────────────────────────────────────────────────────────────

    /**
     * The author, with the money grant taken away.
     *
     * The grant is taken off the AUTHOR rather than given to a colleague, because a colleague
     * cannot open a prospect study at all — the readability rule and the money gate are two
     * different walls, and this case is about the second one.
     */
    private function withoutTheExposureGrant(): User
    {
        $author = $this->writer();

        $author->permissionOverrides()->sync(
            Permission::query()
                ->whereIn('key', [Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES])
                ->pluck('id')
                ->all(),
        );

        return $author->fresh(['permissionOverrides']);
    }

    /** @return array<string, mixed> */
    private function payload(): array
    {
        // The reporting currency now goes through `Currency::codeRules()`, so a study cannot name
        // one this platform has no rates for — which means every case needs it on the books.
        $this->seedCurrency();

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

            // R19.22 puts the money cells behind this as well; a writer who could not read a
            // formation cost would be a reader of half the thing they just created.
            Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE,
            Permissions::TAX_VIEW_EXPOSURE,
        ]);
    }
}
