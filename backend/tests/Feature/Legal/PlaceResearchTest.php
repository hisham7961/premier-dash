<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Models\AuditLog;
use App\Models\Currency;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/** What somebody found out about a place is kept with its day and its source, or not at all. */
final class PlaceResearchTest extends TestCase
{
    use RefreshDatabase;

    private Jurisdiction $place;

    private User $researcher;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 10:00:00');
        $this->seedPermissions();

        foreach (['KWD' => 3, 'AED' => 2] as $code => $decimals) {
            Currency::query()->updateOrCreate(['code' => $code], ['name' => $code, 'name_ar' => $code, 'symbol' => $code, 'decimal_places' => $decimals, 'is_active' => true]);
        }

        $this->place = Jurisdiction::query()->create(['code' => 'XA', 'level' => 'country', 'country_code' => 'XA', 'name' => 'Example', 'name_ar' => 'مثال', 'timezone' => 'Asia/Kuwait', 'coverage_status' => 'active']);
        $this->researcher = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]);
    }

    #[Test]
    public function what_was_found_is_kept_with_its_day_and_its_source_and_a_later_finding_replaces_it(): void
    {
        $this->record('formation_cost', ['amount' => '1450.500', 'currency' => 'KWD'])->assertOk()->assertJsonPath('data.as_of', '2026-06-01');

        $kept = ExpansionFact::query()->sole();
        self::assertSame(['1450.500000', 'KWD', 'Fee schedule, page 3', 'asserted'], [$kept->amount, $kept->currency, $kept->source_locator, $kept->provenance]);
        self::assertTrue($kept->needs_expert_verification, 'nobody has said an expert looked');

        $this->record('formation_cost', ['amount_low' => '1500', 'amount_high' => '1900', 'currency' => 'KWD', 'as_of' => '2026-09-01'])->assertOk();

        $later = ExpansionFact::query()->sole();
        self::assertSame([null, '1500.000000', '1900.000000'], [$later->amount, $later->amount_low, $later->amount_high]);

        $log = AuditLog::query()->where('action', 'legal.place_researched')->latest('id')->firstOrFail();
        self::assertSame($this->researcher->id, $log->user_id);
        self::assertEquals(['from' => '1450.500000', 'to' => null], $log->changes['amount'], 'what it said before is still on record');

        $this->refused($this->record('formation_cost', ['amount' => '1', 'currency' => 'KWD', 'as_of' => '2026-08-31']), 'something_newer_is_on_file');
    }

    /**
     * @param  array<string, mixed>  $given
     */
    #[Test]
    #[DataProvider('unusable')]
    public function a_finding_that_could_not_be_relied_on_is_refused(string $subject, array $given, string $why): void
    {
        $this->refused($this->record($subject, $given), $why);
        self::assertSame(0, ExpansionFact::query()->count());
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>, 2: string}> */
    public static function unusable(): iterable
    {
        yield 'no source' => ['banking', ['source_locator' => ' '], 'say_where_it_was_read'];
        yield 'no day' => ['banking', ['as_of' => null], 'say_the_day_it_was_read'];
        yield 'a day that does not exist' => ['banking', ['as_of' => '2026-02-30'], 'say_the_day_it_was_read'];
        yield 'a day yet to come' => ['banking', ['as_of' => '2999-01-01'], 'read_on_a_day_yet_to_come'];
        yield 'one language' => ['banking', ['statement_ar' => ''], 'say_what_was_found_in_both_languages'];
        yield 'an amount with no currency' => ['formation_cost', ['amount' => '10'], 'an_amount_needs_its_currency'];
        yield 'a range upside down' => ['formation_cost', ['amount_low' => '9', 'amount_high' => '3', 'currency' => 'KWD'], 'an_amount_or_a_range_from_low_to_high'];
        yield 'an amount below nought' => ['formation_cost', ['amount' => '-3', 'currency' => 'KWD'], 'an_amount_or_a_range_from_low_to_high'];
        yield 'a total beside its parts' => ['formation_cost', ['amount' => '3', 'currency' => 'KWD', 'items' => [['label' => 'Licence', 'label_ar' => 'رخصة', 'amount' => '3', 'currency' => 'KWD']]], 'give_an_amount_or_a_range_or_the_parts'];
        yield 'a part with no name' => ['formation_cost', ['items' => [['label' => 'Licence', 'amount' => '3', 'currency' => 'KWD']]], 'each_part_has_a_name_and_an_amount'];
        yield 'no answer' => ['foreign_ownership', [], 'choose_the_answer'];
        yield 'a limit with no share' => ['foreign_ownership', ['outcome' => 'capped'], 'a_limit_needs_its_share'];
        yield 'activities nobody named' => ['permitted_activities', ['outcome' => 'permitted'], 'say_which_activities'];
        yield 'an audit limit with no size' => ['audit_requirements', ['outcome' => 'permitted'], 'an_audit_limit_needs_its_size'];
        yield 'a tax rate' => ['taxes', [], 'taxes_come_from_the_approved_rules'];
        yield 'an answer only the assistant may give' => ['banking', ['provenance' => 'ai_proposed'], 'read_it_or_was_told_it'];
        yield 'a subject nobody compares' => ['weather', [], 'subject_not_known'];
    }

    #[Test]
    public function the_parts_of_a_cost_add_up_to_it_exactly(): void
    {
        $this->record('formation_cost', ['items' => [
            ['label' => 'Licence', 'label_ar' => 'رخصة', 'amount' => '900.105', 'currency' => 'KWD', 'as_of' => '2026-03-01'],
            ['label' => 'Notary', 'label_ar' => 'توثيق', 'amount' => '550.207', 'currency' => 'KWD'],
        ]])->assertOk();

        $kept = ExpansionFact::query()->sole();
        self::assertSame(['1450.312000', 'KWD'], [$kept->amount, $kept->currency]);
        self::assertSame(['2026-03-01', '2026-06-01'], array_column($kept->items, 'as_of'), 'a part with no day of its own was read with the rest');
    }

    /** The conditions are what a comparison is read by, so they come back in words. */
    #[Test]
    public function what_an_answer_holds_under_is_said_in_both_languages(): void
    {
        $this->record('audit_requirements', ['outcome' => 'permitted', 'turnover_threshold' => '300000', 'currency' => 'AED', 'headcount_threshold' => 50, 'zone' => 'free_zone', 'entity_form' => 'limited company'])->assertOk();
        $this->record('import_export', ['requirements' => [['statement' => 'A certificate of origin.', 'statement_ar' => 'شهادة منشأ.', 'markets' => ['iq']]]])->assertOk();

        $other = Jurisdiction::query()->create(['code' => 'XB', 'level' => 'country', 'country_code' => 'XB', 'name' => 'Other', 'name_ar' => 'آخر', 'timezone' => 'Asia/Kuwait', 'coverage_status' => 'unknown']);
        $writer = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES]);
        $study = $this->actingAs($writer)->postJson('/api/v1/legal/expansion-studies', [
            'title' => 'Where next', 'title_ar' => 'أين بعد ذلك', 'reporting_currency' => 'AED', 'jurisdiction_ids' => [$this->place->id, $other->id],
            'profile' => ['activities' => ['trading'], 'owner_nationalities' => ['LB'], 'intended_ownership_percent' => '100', 'target_markets' => ['IQ']],
        ])->assertCreated()->json('data.id');

        $rows = collect($this->getJson("/api/v1/legal/expansion-studies/{$study}/comparison")->assertOk()->json('data.dimensions'))->keyBy('dimension');
        $audit = collect($rows['audit_requirements']['cells'][$this->place->id]['holds_under'])->keyBy('key');

        self::assertSame(['In a free zone', 'في منطقة حرة'], [$audit['zone']['says'], $audit['zone']['says_ar']]);
        self::assertSame(['limited company', '50'], [$audit['entity_form']['says'], $audit['headcount_threshold']['says']]);
        self::assertStringContainsString('300,000.00', $audit['turnover_threshold']['says']);

        $trade = $rows['import_export']['cells'][$this->place->id];
        self::assertSame([], $trade['holds_under'], 'a requirement is shown with its market and not as a condition');
        self::assertSame('Iraq', $trade['for_these_markets']['requirements'][0]['triggered_by_named'][0]['name']);
    }

    #[Test]
    public function it_costs_the_key_that_writes_public_legal_knowledge(): void
    {
        $reader = $this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES]);

        $this->record('banking', [], $reader)->assertForbidden();
        self::assertSame(0, ExpansionFact::query()->count());
    }

    /** @param  array<string, mixed>  $given */
    private function record(string $subject, array $given, ?User $as = null): TestResponse
    {
        return $this->actingAs($as ?? $this->researcher)->putJson("/api/v1/legal/jurisdictions/{$this->place->id}/research/{$subject}", [
            'statement' => 'As the schedule has it.', 'statement_ar' => 'كما في الجدول.', 'as_of' => '2026-06-01', 'source_locator' => 'Fee schedule, page 3', ...$given,
        ]);
    }

    private function refused(TestResponse $answer, string $why): void
    {
        $answer->assertStatus(422);
        self::assertContains($why, $answer->json('problems'));
        self::assertNotSame('', (string) $answer->json('details.0.ar'));
    }
}
