<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Currency;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\LegalRuleVersion;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\TestCase;

/**
 * Leaving a place step by step, and what could go wrong there. Every place, fee and rule is invented.
 */
final class PlaceExitAndRisksTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;

    private const EXPOSURE = [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE];

    private Jurisdiction $here;

    private Jurisdiction $there;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-01 10:00:00');
        $this->seedPermissions();
        Currency::query()->updateOrCreate(['code' => 'KWD'], ['name' => 'KWD', 'name_ar' => 'KWD', 'symbol' => 'KWD', 'decimal_places' => 3, 'is_active' => true]);
        cache()->forget('currency_codes');

        [$this->here, $this->there] = array_map(static fn (string $code): Jurisdiction => Jurisdiction::query()->create([
            'code' => $code, 'level' => 'country', 'country_code' => $code, 'name' => 'Example '.$code, 'name_ar' => 'مثال '.$code,
            'timezone' => 'Asia/Kuwait', 'coverage_status' => 'active',
        ]), ['XA', 'XB']);
    }

    #[Test]
    public function the_way_out_is_read_step_by_step_and_has_no_total_while_a_step_has_no_cost(): void
    {
        $notice = ['label' => 'Publish a notice to creditors', 'label_ar' => 'نشر إعلان للدائنين', 'days' => 30];
        $removal = ['label' => 'Strike the company off', 'label_ar' => 'شطب الشركة', 'amount' => '300', 'currency' => 'KWD', 'as_of' => '2026-05-10'];
        $this->record('dissolution', ['items' => [$notice, $removal], 'days_low' => 60, 'days_high' => 90])->assertOk();

        $cell = $this->cell('dissolution', self::EXPOSURE);

        self::assertSame(['Publish a notice to creditors', 'Strike the company off'], array_column($cell['steps'], 'label'));
        self::assertSame([30, null], array_column($cell['steps'], 'days'));
        self::assertSame(['2026-06-01', '2026-05-10'], array_column($cell['steps'], 'as_of'), 'a step with no day of its own was read with the rest');
        self::assertSame(['unavailable', 'not_yet_measured'], [$cell['steps'][0]['cost']['state'], $cell['steps'][0]['cost']['reason']]);
        self::assertSame('300.000', $cell['steps'][1]['cost']['value']);
        self::assertSame(['range', '60', '90'], [$cell['takes']['state'], $cell['takes']['low'], $cell['takes']['high']]);
        self::assertSame(['2026-06-01', 'Law of companies, article 9'], [$cell['as_of'], $cell['source_locator']]);

        // One step short is not a cheaper way out.
        self::assertNull($cell['figure']);
        self::assertSame(['unavailable', 'not_yet_measured'], [$cell['breakdown']['total']['state'], $cell['breakdown']['total']['reason']]);

        $this->record('dissolution', ['items' => [[...$notice, 'amount' => '150', 'currency' => 'KWD'], $removal], 'days_low' => 75, 'days_high' => 75])->assertOk();
        $known = $this->cell('dissolution', self::EXPOSURE);

        self::assertSame('450.000', $known['figure']['value']);
        self::assertSame(['estimated', 75], [$known['takes']['state'], $known['takes']['value']], 'the whole is stated and never added up from the steps');

        $nobodyLooked = $this->cell('dissolution', self::EXPOSURE, $this->there);
        self::assertSame([[], null, 'not_yet_measured'], [$nobodyLooked['steps'], $nobodyLooked['takes'], $nobodyLooked['unavailable']['reason']]);
    }

    #[Test]
    public function a_reader_who_may_not_see_costs_still_reads_the_steps(): void
    {
        $this->record('dissolution', ['items' => [
            ['label' => 'Strike the company off', 'label_ar' => 'شطب الشركة', 'amount' => '321', 'currency' => 'KWD', 'days' => 14],
        ]])->assertOk();

        $cell = $this->cell('dissolution', []);

        self::assertSame(['Strike the company off', 14], [$cell['steps'][0]['label'], $cell['steps'][0]['days']]);
        self::assertSame('not_permitted', $cell['steps'][0]['cost']['reason']);
        self::assertSame(['not_permitted', null], [$cell['figure']['reason'], $cell['breakdown']]);
        self::assertStringNotContainsString('321', (string) json_encode($cell));
    }

    /**
     * @param  array<string, mixed>  $given
     */
    #[Test]
    #[DataProvider('unusable')]
    public function what_could_not_be_checked_is_not_kept(string $subject, array $given, string $why): void
    {
        $refused = $this->record($subject, $given)->assertStatus(422);

        self::assertContains($why, $refused->json('problems'));
        self::assertNotSame([], $refused->json('details'));
        self::assertSame(0, ExpansionFact::query()->count());
    }

    /** @return iterable<string, array{0: string, 1: array<string, mixed>, 2: string}> */
    public static function unusable(): iterable
    {
        $risk = ['category' => 'licensing', 'severity' => 'high', 'statement' => 'A permit is needed.', 'statement_ar' => 'يلزم تصريح.', 'source_locator' => 'Circular 4'];

        yield 'a risk with no source' => ['risks', ['risks' => [[...$risk, 'source_locator' => ' ']]], 'each_risk_says_where_it_was_read'];
        yield 'a risk in one language' => ['risks', ['risks' => [[...$risk, 'statement_ar' => null]]], 'each_risk_is_in_both_languages'];
        yield 'a risk about nothing' => ['risks', ['risks' => [[...$risk, 'category' => 'weather']]], 'each_risk_has_a_subject_and_a_severity'];
        yield 'a risk that would do no harm' => ['risks', ['risks' => [[...$risk, 'severity' => 'none']]], 'each_risk_has_a_subject_and_a_severity'];
        yield 'an amount somebody typed' => ['risks', ['risks' => [[...$risk, 'amount' => '500']]], 'a_risk_takes_no_typed_amount'];
        yield 'a rule nobody approved' => ['risks', ['risks' => [[...$risk, 'legal_rule_id' => 999999]]], 'penalty_rule_not_in_force_there'];
        yield 'a step with no name' => ['dissolution', ['items' => [['label' => 'Notice', 'days' => 3]]], 'each_step_has_a_name'];
        yield 'one end of a length' => ['dissolution', ['days_low' => 30], 'a_length_has_two_ends'];
        yield 'a length upside down' => ['dissolution', ['days_low' => 90, 'days_high' => 30], 'a_length_has_two_ends'];
        yield 'half a day' => ['dissolution', ['days_low' => '1.5', 'days_high' => '3'], 'a_length_is_in_whole_days'];
    }

    #[Test]
    public function what_a_risk_could_cost_is_what_the_approved_rule_charges_and_nothing_else(): void
    {
        $rule = $this->penalty($this->here, 'penalty.no_permit', ['amount' => '25', 'unit' => 'currency:KWD', 'per' => 'day']);
        $elsewhere = $this->penalty($this->there, 'penalty.other', ['amount' => '99', 'unit' => 'currency:KWD']);
        $risk = ['category' => 'licensing', 'statement_ar' => 'يلزم تصريح.', 'source_locator' => 'Circular 4'];

        self::assertContains('penalty_rule_not_in_force_there', $this->record('risks', ['risks' => [
            [...$risk, 'severity' => 'high', 'statement' => 'A permit is needed.', 'legal_rule_id' => $elsewhere->legal_rule_id],
        ]])->assertStatus(422)->json('problems'), 'another place\'s rule prices nothing here');

        $this->record('risks', ['risks' => [
            [...$risk, 'severity' => 'low', 'statement' => 'Labels are checked.'],
            [...$risk, 'severity' => 'critical', 'statement' => 'A permit is needed.', 'legal_rule_id' => $rule->legal_rule_id],
        ]])->assertOk();

        [$worst, $least] = $this->cell('risks', self::EXPOSURE)['risks'];

        self::assertSame(['critical', 'low'], [$worst['severity'], $least['severity']]);
        self::assertSame([true, true], [$worst['potential'], $least['potential']]);
        self::assertSame([(int) $rule->id, '25.000', 'day'], [$worst['penalty']['rule_version_id'], $worst['penalty']['terms']['amount_figure']['value'], $worst['penalty']['terms']['per']]);
        self::assertNull($least['penalty'], 'nothing states what this one could cost');

        // Named to everybody, priced to whoever may see exposure.
        $withheld = $this->cell('risks', [])['risks'][0]['penalty'];
        self::assertSame([(int) $rule->id, null, 'not_permitted'], [$withheld['rule_version_id'], $withheld['terms'], $withheld['unavailable']['reason']]);

        // Before the rule was the law there is a risk and no amount.
        $before = $this->cell('risks', self::EXPOSURE, on: '2025-12-31')['risks'][0]['penalty'];
        self::assertSame([null, null, 'rules_do_not_settle_it'], [$before['rule_version_id'], $before['terms'], $before['unavailable']['reason']]);
    }

    /** The table holds it too, whoever writes to it. */
    #[Test]
    public function a_risk_with_an_amount_of_its_own_cannot_be_stored(): void
    {
        $this->expectException(QueryException::class);

        ExpansionFact::query()->create([
            'jurisdiction_id' => $this->here->id, 'dimension' => 'risks', 'statement' => 'Checked.', 'statement_ar' => 'روجع.',
            'provenance' => 'observed', 'as_of' => '2026-06-01', 'recorded_at' => now(),
            'risks' => [['source_locator' => 'Circular 4', 'amount' => '500']],
        ]);
    }

    /** @param  array<string, mixed>  $outcome */
    private function penalty(Jurisdiction $place, string $key, array $outcome): LegalRuleVersion
    {
        return $this->approvedRule($place, RuleOutcome::PENALTY, $outcome, key: $key, packCode: $place->code.'.penalties', topic: 'penalties');
    }

    /** @param  array<string, mixed>  $given */
    private function record(string $subject, array $given): TestResponse
    {
        return $this->actingAs($this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_JURISDICTIONS]))
            ->putJson("/api/v1/legal/jurisdictions/{$this->here->id}/research/{$subject}", $given + [
                'statement' => 'What was read.', 'statement_ar' => 'ما قُرئ.', 'as_of' => '2026-06-01',
                'source_locator' => 'Law of companies, article 9', 'provenance' => 'observed',
            ]);
    }

    /**
     * What a study of the two places says on one subject, to somebody with these keys beside the
     * ones a study needs.
     *
     * @param  list<string>  $keys
     * @return array<string, mixed>
     */
    private function cell(string $subject, array $keys, ?Jurisdiction $place = null, ?string $on = null): array
    {
        $this->actingAs($this->userWith([Permissions::LEGAL_VIEW, Permissions::LEGAL_MANAGE_ENTITIES, ...$keys]));

        $study = $this->postJson('/api/v1/legal/expansion-studies', [
            'title' => 'Where next', 'title_ar' => 'أين بعد ذلك', 'reporting_currency' => 'KWD', 'jurisdiction_ids' => [$this->here->id, $this->there->id],
            'profile' => ['activities' => ['trading'], 'owner_nationalities' => ['LB'], 'intended_ownership_percent' => '100', 'target_markets' => ['XA']],
        ])->assertCreated()->json('data.id');

        $rows = $this->getJson("/api/v1/legal/expansion-studies/{$study}/comparison".($on === null ? '' : '?as_of='.$on))->assertOk()->json('data.dimensions');

        return collect($rows)->firstWhere('dimension', $subject)['cells'][($place ?? $this->here)->id];
    }
}
