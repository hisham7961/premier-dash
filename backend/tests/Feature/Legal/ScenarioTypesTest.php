<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Simulation\LegalScenarioType;
use App\Domain\Legal\Simulation\ScenarioComparison;
use App\Domain\Legal\Simulation\ScenarioEntries;
use App\Models\ExpansionFact;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntityFact;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksAScenario;
use Tests\TestCase;

/**
 * What each type of scenario answers, asked over the wire against rules somebody approved.
 *
 * One situation per type, small enough to work out on paper, and beside each the same question put
 * to a place with no approved rule. The second half is the one that matters: every type has to say
 * "unknown" there, and none may let it read as "nothing".
 */
final class ScenarioTypesTest extends TestCase
{
    use AsksAScenario, RefreshDatabase;

    private Jurisdiction $here;

    private Jurisdiction $nowhere;

    /** @var list<int> */
    private array $companyIds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedPermissions();
        [, $first, $second] = $this->seedCompanies();
        $this->companyIds = [(int) $first->id, (int) $second->id];
        $this->here = $this->place('AE', 'Here');
        $this->nowhere = $this->place('SA', 'Nowhere');
    }

    // ───────────────────────────── a new company and a new branch ─────────────────────────────

    #[Test]
    public function a_new_company_is_told_what_it_would_cost_and_what_it_would_have_to_hold(): void
    {
        $formation = $this->pack($this->here, 'company_formation', [
            'formation.register' => [
                RuleOutcome::APPLICABILITY, [],
                ['in' => ['input' => 'entity_form', 'values' => ['free_zone_company', 'mainland_company']]],
                ['entity_form' => $this->supplied('string')],
            ],
            'formation.keep_minutes' => [
                RuleOutcome::RECORD_KEEPING, ['years' => 5],
                ['compare' => ['input' => 'entity_form', 'op' => '=', 'value' => 'mainland_company']],
                ['entity_form' => $this->supplied('string')],
            ],
        ]);
        $sales = $this->pack($this->here, 'value_added_tax', [
            'vat.registration' => [RuleOutcome::REGISTRATION_THRESHOLD, ['amount' => '300000', 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months']],
            'vat.return' => [RuleOutcome::FILING_REQUIREMENT, ['form' => 'V-1', 'frequency' => 'quarter']],
        ]);

        ExpansionFact::query()->create([
            'jurisdiction_id' => $this->here->id,
            'dimension' => 'formation_cost',
            'statement' => 'What forming a company costs.',
            'statement_ar' => 'تكلفة تأسيس شركة.',
            'amount_low' => '9000',
            'amount_high' => '12000',
            'currency' => 'AED',
            'as_of' => '2026-04-01',
            'provenance' => 'observed',
            'needs_expert_verification' => true,
            'recorded_at' => now(),
        ]);

        $answer = $this->answered($planner = $this->planner($this->companyIds), LegalScenarioType::NEW_ENTITY, [
            'jurisdiction_ids' => [$this->here->id],
            'entity_form' => 'free_zone_company',
            'supposed_turnover' => '320000',
            'currency' => 'AED',
        ]);

        // The registry, because the form supposed is one the rule names; the limit, because the
        // turnover supposed passes it; the return.
        $registry = $this->lineOf($answer['legal_impact'], $formation['formation.register']);
        self::assertSame('yes', $registry['applies']);
        self::assertSame(ScenarioEntries::REGISTRATION, $registry['category']);
        self::assertSame('AE.company_formation', $registry['pack']);
        self::assertNotSame([], $registry['source_version_ids'], 'a duty with no source behind it');
        self::assertTrue($this->lineOf($answer['legal_impact'], $sales['vat.registration'])['crossed']);
        self::assertNull($this->lineOf($answer['legal_impact'], $sales['vat.return'])['deadline'], 'a company that does not exist has no deadline');

        // Asked, and does not apply to this form. On its own list, so that the short one is short
        // for a reason.
        self::assertSame('no', $this->lineOf($answer['ruled_out'], $formation['formation.keep_minutes'])['applies']);

        $counts = array_column($answer['counts'], null, 'category');
        self::assertSame(2, $counts[ScenarioEntries::REGISTRATION]['would_apply']);
        self::assertEqualsCanonicalizing(
            [(int) $formation['formation.register']->id, (int) $sales['vat.registration']->id],
            $counts[ScenarioEntries::REGISTRATION]['would_apply_rule_version_ids'],
        );
        self::assertArrayNotHasKey(ScenarioEntries::RECORD_KEEPING, $counts);

        $cost = collect($answer['costs']['items'])->firstWhere('dimension', 'formation_cost');
        self::assertSame(Metric::RANGE, $cost['amount']['state']);
        self::assertSame('9000.00', $cost['amount']['low']);
        self::assertSame('12000.00', $cost['amount']['high']);
        self::assertSame('AED', $cost['currency']);
        self::assertSame('2026-04-01', $cost['as_of']);

        // Nobody has priced running it, which is not the same as running it for nothing.
        $running = collect($answer['costs']['items'])->firstWhere('dimension', 'operating_and_renewal_costs');
        self::assertSame(Unavailable::NOT_YET_MEASURED, $running['amount']['reason']);

        // No licensing pack exists here, and that is a line of its own.
        self::assertContains('licensing', array_column(array_filter($answer['legal_impact'], static fn (array $e): bool => $e['kind'] === 'coverage'), 'topic'));
        self::assertFalse($answer['is_a_decided_outcome']);

        $nothing = $this->answered($planner, LegalScenarioType::NEW_ENTITY, [
            'jurisdiction_ids' => [$this->nowhere->id],
            'entity_form' => 'free_zone_company',
        ]);

        self::assertSame([], $nothing['counts']);
        self::assertCount(2, $nothing['legal_impact']);

        foreach ($nothing['legal_impact'] as $line) {
            self::assertSame('unknown', $line['applies']);
            self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $line['unavailable']['reason']);
        }
    }

    #[Test]
    public function a_branch_is_set_beside_a_company_and_its_taxable_presence_is_always_answered(): void
    {
        $formation = $this->pack($this->here, 'company_formation', [
            'formation.incorporate' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'establishment_kind', 'op' => '=', 'value' => 'subsidiary']],
                ['establishment_kind' => $this->supplied('string')],
            ],
            'formation.register_branch' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'establishment_kind', 'op' => '=', 'value' => 'branch']],
                ['establishment_kind' => $this->supplied('string')],
            ],
            'formation.keep_accounts' => [RuleOutcome::RECORD_KEEPING, ['years' => 5]],
        ]);
        $tax = $this->pack($this->here, 'corporate_tax', [
            'corporate_tax.permanent_establishment.branch' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'establishment_kind', 'op' => '=', 'value' => 'branch']],
                ['establishment_kind' => $this->supplied('string')],
            ],
        ]);

        $planner = $this->planner($this->companyIds);
        $answer = $this->answered($planner, LegalScenarioType::NEW_BRANCH, ['jurisdiction_ids' => [$this->here->id]]);

        $presence = $this->lineOf($answer['legal_impact'], $tax['corporate_tax.permanent_establishment.branch']);
        self::assertSame(ScenarioEntries::PERMANENT_ESTABLISHMENT, $presence['category']);
        self::assertSame('yes', $presence['applies']);

        $rows = array_column($answer['comparisons'][0]['rows'], 'effect', 'rule_key');
        self::assertSame(ScenarioComparison::ONLY_FIRST, $rows['formation.register_branch']);
        self::assertSame(ScenarioComparison::ONLY_SECOND, $rows['formation.incorporate']);
        self::assertSame(ScenarioComparison::BOTH, $rows['formation.keep_accounts']);
        self::assertSame(ScenarioComparison::ONLY_FIRST, $rows['corporate_tax.permanent_establishment.branch']);

        // The same place, asked about a company instead: the answers are not the same answer.
        $company = $this->answered($planner, LegalScenarioType::NEW_ENTITY, ['jurisdiction_ids' => [$this->here->id], 'entity_form' => 'mainland_company']);
        self::assertSame('yes', $this->lineOf($company['legal_impact'], $formation['formation.incorporate'])['applies']);
        self::assertSame('no', $this->lineOf($company['ruled_out'], $formation['formation.register_branch'])['applies']);

        // With no rule about it, whether a branch is a taxable presence is said to be unknown.
        $nothing = $this->answered($planner, LegalScenarioType::NEW_BRANCH, ['jurisdiction_ids' => [$this->nowhere->id]]);
        $silent = collect($nothing['legal_impact'])->firstWhere('category', ScenarioEntries::PERMANENT_ESTABLISHMENT);
        self::assertSame('unknown', $silent['applies']);
        self::assertStringContainsString('is unknown', $silent['note']);
    }

    /** Two shapes of one business turn on the business: on its rates, and on no box of goods. */
    #[Test]
    public function what_goods_are_charged_at_a_border_does_not_leave_a_choice_of_shape_open(): void
    {
        $code = fn (string $value): array => [
            ['compare' => ['input' => 'classification_code', 'op' => '=', 'value' => $value]],
            ['classification_code' => $this->supplied('string')],
        ];
        $this->pack($this->here, 'customs_and_trade', [
            'customs.duty.dressings' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value'], ...$code('3005.90')],
            'customs.duty.zone' => [
                RuleOutcome::RATE, ['rate' => '0', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value'],
                ['compare' => ['input' => 'entity_form', 'op' => '=', 'value' => 'FZE']],
                ['entity_form' => $this->supplied('string')],
            ],
        ]);
        $this->pack($this->here, 'corporate_tax', [
            'corporate_tax.small' => [
                RuleOutcome::RATE, ['rate' => '0', 'unit' => 'percent', 'tax' => 'corporate_income', 'basis' => 'taxable_profit'],
                ['compare' => ['input' => 'headcount', 'op' => '<', 'value' => 10]],
                ['headcount' => $this->supplied('integer')],
            ],
        ]);

        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_BRANCH, ['jurisdiction_ids' => [$this->here->id]]);
        $rows = array_column($answer['comparisons'][0]['rows'], 'effect', 'rule_key');

        self::assertArrayNotHasKey('customs.duty.dressings', $rows);
        self::assertSame(ScenarioComparison::NOT_SETTLED, $rows['customs.duty.zone'], 'a charge that reads the form of the company is about the company');

        // Everything left open is a question its author can answer.
        self::assertSame(ScenarioComparison::NOT_SETTLED, $rows['corporate_tax.small']);
        self::assertEqualsCanonicalizing(['entity_form', 'headcount'], array_column($answer['open_questions'], 'input'));
    }

    // ─────────────────────── another activity and another legal form ──────────────────────────

    #[Test]
    public function an_added_activity_names_its_licence_or_says_that_no_rule_names_it(): void
    {
        $licences = $this->pack($this->here, 'licensing', [
            'licence.food' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'activity_code', 'op' => '=', 'value' => 'food_trading']],
                ['activity_code' => $this->supplied('string')],
            ],
            'licence.health' => [
                RuleOutcome::APPLICABILITY, [],
                ['any_in' => ['input' => 'activity_codes', 'values' => ['clinic', 'pharmacy']]],
                ['activity_codes' => $this->supplied('string', ['reads' => 'set'])],
            ],
            'licence.renewal' => [RuleOutcome::FILING_REQUIREMENT, ['form' => 'EXAMPLE-RENEWAL', 'frequency' => 'year']],
        ]);
        $books = $this->pack($this->here, 'accounting_and_audit', [
            'accounting.books' => [RuleOutcome::RECORD_KEEPING, ['years' => 5]],
        ]);

        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_ACTIVITY, [
            'jurisdiction_ids' => [$this->here->id],
            'activity_codes' => ['food_trading', 'astrology'],
        ]);

        // Owed for holding a licence at all, so it is on the list and is not put down to the activity.
        self::assertNull($this->lineOf($answer['legal_impact'], $licences['licence.renewal'])['because_of']);

        // Owed by every business here whatever it does, so adding an activity says nothing about it.
        self::assertNotContains($books['accounting.books'], array_column([...$answer['legal_impact'], ...$answer['ruled_out']], 'rule_version_id'));
        self::assertSame('1 duty would come with it', $answer['headline']['statement']);
        self::assertSame(["No approved rule names the activity \u{2068}astrology\u{2069}.", '1 duty is owed whatever the activity.'], array_column($answer['headline']['also'], 'en'));

        $food = $this->lineOf($answer['legal_impact'], $licences['licence.food']);
        self::assertSame('yes', $food['applies']);
        self::assertSame(ScenarioEntries::LICENCE, $food['category']);
        self::assertSame("\u{2068}food trading\u{2069}", $food['because_of'], 'a person reads a name and never the code');
        self::assertSame('no', $this->lineOf($answer['ruled_out'], $licences['licence.health'])['applies']);

        $unnamed = collect($answer['legal_impact'])->firstWhere('kind', 'activity_not_named');
        self::assertSame('astrology', $unnamed['activity']);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $unnamed['unavailable']['reason']);
        self::assertStringContainsString('unknown', $unnamed['note']);

        // A rule may ask what the business is recorded as doing instead, and names an activity all the same.
        $sector = $this->pack($this->here, 'sector_specific', [
            'supplements.register' => [
                RuleOutcome::RECORD_KEEPING, ['years' => 5],
                ['any_in' => ['input' => 'activities', 'values' => ['food_supplements']]],
                ['activities' => ['type' => 'string', 'source' => 'fact', 'fact_key' => LegalFactKey::ACTUAL_ACTIVITY, 'reads' => 'set']],
            ],
        ]);
        $supplements = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_ACTIVITY, [
            'jurisdiction_ids' => [$this->here->id], 'activity_codes' => ['food_supplements'],
        ]);
        self::assertSame("\u{2068}Food supplements\u{2069}", $this->lineOf($supplements['legal_impact'], $sector['supplements.register'])['because_of']);
        self::assertSame(['1 duty is owed whatever the activity.'], array_column($supplements['headline']['also'], 'en'));
        self::assertNull(collect($supplements['legal_impact'])->firstWhere('kind', 'activity_not_named'));
    }

    #[Test]
    public function an_activity_goes_by_its_name_and_a_duty_by_the_authority_whose_text_it_was_read_from(): void
    {
        $authority = LegalAuthority::query()->create([
            'code' => 'EX-LIC', 'name' => 'Example Licensing Office', 'name_ar' => 'مكتب الترخيص (مثال)', 'jurisdiction_id' => $this->here->id, 'kind' => 'regulator',
        ]);
        $licences = $this->pack($this->here, 'licensing', [
            'licence.cosmetics' => [
                RuleOutcome::APPLICABILITY, [],
                ['any_in' => ['input' => 'activity_codes', 'values' => ['cosmetics', '46.45']]],
                ['activity_codes' => $this->supplied('string', ['reads' => 'set'])],
            ],
        ]);
        $licences['licence.cosmetics']->sourceVersions()->firstOrFail()->source->forceFill(['authority_id' => $authority->id])->save();

        // What the reader's own file calls a code of the country's list, and what somebody else's does.
        $mine = $this->entityIn('Perfumes Co', $this->here, $this->companyIds[0], 'AED');
        $theirs = $this->entityIn('Elsewhere Co', $this->here, $this->companyIds[1], 'AED');

        foreach ([[$mine, 'Wholesale of perfumes'], [$theirs, 'A name nobody here may read']] as [$entity, $label]) {
            LegalEntityFact::query()->withoutLegalEntityScope()->create([
                'legal_entity_id' => $entity->id, 'fact_key' => LegalFactKey::LICENSED_ACTIVITY, 'value' => ['code' => '46.45', 'label' => $label],
                'provenance' => 'observed', 'effective_from' => '2020-01-01', 'recorded_at' => now(),
            ]);
        }

        $planner = $this->planner([$this->companyIds[0]]);
        $places = ['jurisdiction_ids' => [$this->here->id]];
        $list = static fn (string $comma, string ...$names): string => implode($comma, array_map(static fn (string $one): string => "\u{2068}{$one}\u{2069}", $names));
        $codes = $this->actingAs($planner)->getJson('/api/v1/legal/simulation-vocabulary?as_of=2026-06-15&jurisdiction_ids[]='.$this->here->id)->assertOk()->json('data.activity_codes');
        self::assertSame([['46.45', 'Wholesale of perfumes', 'Wholesale of perfumes'], ['cosmetics', 'Cosmetics and personal care', 'مستحضرات التجميل والعناية الشخصية']], array_map(static fn (array $one): array => [$one['code'], $one['label'], $one['label_ar']], $codes));

        $answer = $this->answered($planner, LegalScenarioType::NEW_ACTIVITY, [...$places, 'activity_codes' => ['cosmetics', '46.45', '01.11']]);
        $supposed = collect($answer['assumptions'])->firstWhere('input', 'activity_codes');
        self::assertSame(['cosmetics', '46.45', '01.11'], $supposed['value']);
        self::assertSame([
            $list(', ', 'Cosmetics and personal care', 'Wholesale of perfumes', '01.11'),
            $list('، ', 'مستحضرات التجميل والعناية الشخصية', 'Wholesale of perfumes', '01.11'),
        ], [$supposed['says'], $supposed['says_ar']]);
        self::assertStringNotContainsString('nobody here may read', (string) json_encode($answer));

        $duty = $this->lineOf($answer['legal_impact'], $licences['licence.cosmetics']);
        self::assertSame([['authority_id' => (int) $authority->id, 'name' => 'Example Licensing Office', 'name_ar' => 'مكتب الترخيص (مثال)']], $duty['issued_by']);
        self::assertSame(
            [$list(', ', 'Cosmetics and personal care', 'Wholesale of perfumes'), $list('، ', 'مستحضرات التجميل والعناية الشخصية', 'Wholesale of perfumes')],
            [$duty['because_of'], $duty['because_of_ar']],
            'a rule that reads the whole list is put down to the activities it names, and not to the last one asked about',
        );

        $unnamed = $this->answered($planner, LegalScenarioType::NEW_ACTIVITY, [...$places, 'activity_codes' => ['hosting']]);
        self::assertSame('No approved rule names the activity '.$list('', 'Hosting and data centres').'.', $unnamed['headline']['also'][0]['en']);
        self::assertStringContainsString('الاستضافة', $unnamed['headline']['also'][0]['ar']);
        self::assertStringContainsString('"'.$list('', 'Hosting and data centres').'"', collect($unnamed['legal_impact'])->firstWhere('kind', 'activity_not_named')['note']);
    }

    #[Test]
    public function a_change_of_form_says_what_would_begin_and_what_would_end_and_touches_no_entity(): void
    {
        $formation = $this->pack($this->here, 'company_formation', [
            'governance.auditor' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'entity_form', 'op' => '=', 'value' => 'public_company']],
                ['entity_form' => $this->supplied('string')],
            ],
            'governance.owner_register' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'entity_form', 'op' => '=', 'value' => 'private_company']],
                ['entity_form' => $this->supplied('string')],
            ],
        ]);
        $tax = $this->pack($this->here, 'corporate_tax', [
            'corporate_tax.group_rate' => [
                RuleOutcome::RATE, ['rate' => '4', 'unit' => 'percent', 'basis' => 'taxable_profit'],
                ['compare' => ['input' => 'is_in_a_tax_group', 'op' => '=', 'value' => true]],
                ['is_in_a_tax_group' => $this->supplied('boolean')],
            ],
        ]);

        $entity = $this->entityIn('Changing Co', $this->here, $this->companyIds[0], 'KWD');
        $planner = $this->planner($this->companyIds);
        $id = $this->saved($planner, LegalScenarioType::STRUCTURE_CHANGE, [
            'jurisdiction_ids' => [$this->here->id],
            'from_form' => 'private_company',
            'to_form' => 'public_company',
            'joins_a_tax_group' => true,
        ], ['legal_entity_id' => $entity->id], '?companies=all');

        $before = $this->restOfTheWorld();
        $answer = $this->outcomeOf($planner, $id, '?companies=all')->assertOk()->json('data');
        self::assertSame($before, $this->restOfTheWorld(), 'asking a scenario changed a record');

        $rows = array_column($answer['comparisons'][0]['rows'], 'effect', 'rule_key');
        self::assertSame(ScenarioComparison::ONLY_SECOND, $rows['governance.auditor']);
        self::assertSame(ScenarioComparison::ONLY_FIRST, $rows['governance.owner_register']);

        // The treatment changes with it, because the scenario joins a group.
        self::assertSame(ScenarioComparison::ONLY_SECOND, $rows['corporate_tax.group_rate']);
        self::assertSame((int) $tax['corporate_tax.group_rate']->id, $answer['tax']['rates'][0]['rule_version_id']);
        self::assertSame('4', $answer['tax']['rates'][0]['rate_percent']);
        self::assertNotNull($formation);
    }

    #[Test]
    public function a_relief_says_what_it_takes_off_and_is_offered_only_where_it_bears_on_the_scenario(): void
    {
        $this->pack($this->here, 'corporate_tax', [
            'corporate_tax.small_business' => [
                RuleOutcome::EXEMPTION, ['scope' => 'A company with fewer than ten people', 'full' => true],
                ['compare' => ['input' => 'headcount', 'op' => '<', 'value' => 10]], ['headcount' => $this->supplied('integer')],
            ],
            'corporate_tax.minimum' => [RuleOutcome::RATE, ['rate' => '1200', 'unit' => 'currency:AED', 'applies_per' => 'year']],
        ]);
        $this->pack($this->here, 'customs_and_trade', [
            'customs.duty' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value']],
        ]);

        $planner = $this->planner($this->companyIds);
        $here = ['jurisdiction_ids' => [$this->here->id], 'currency' => 'AED'];

        $company = $this->answered($planner, LegalScenarioType::NEW_ENTITY, [...$here, 'entity_form' => 'LLC', 'headcount' => 4]);
        $rates = array_column($company['tax']['rates'], null, 'rule_key');

        self::assertSame(['yes', 'full', null], [$rates['corporate_tax.small_business']['applies'], $rates['corporate_tax.small_business']['relief'], $rates['corporate_tax.small_business']['rate_percent']]);

        // A charge that is an amount of money is not a share, and says which money and how often.
        self::assertSame(
            [null, null, '1200', 'AED', 'year'],
            array_map(static fn (string $key): mixed => $rates['corporate_tax.minimum'][$key], ['relief', 'rate_percent', 'amount', 'amount_currency', 'per']),
        );
        self::assertSame(['corporate_tax.small_business'], array_column($company['optimization']['options'], 'rule_key'));

        // Relief from tax on profit takes nothing off what a container is charged at the border.
        $import = $this->answered($planner, LegalScenarioType::IMPORT, [...$here, 'customs_value' => '1000']);
        self::assertSame([], $import['optimization']['options']);
        self::assertSame('no_legal_coverage', $import['optimization']['coverage']['reason']);
    }

    #[Test]
    public function a_relief_that_says_what_the_sale_becomes_is_called_that(): void
    {
        $this->pack($this->here, 'value_added_tax', [
            'vat.exempt_services' => [RuleOutcome::EXEMPTION, ['scope' => 'Invented services', 'tax' => 'vat', 'treatment' => 'exempt']],
            'vat.exports' => [RuleOutcome::EXEMPTION, ['scope' => 'Invented exports', 'tax' => 'vat', 'treatment' => 'zero_rated']],
            'vat.books' => [RuleOutcome::EXEMPTION, ['scope' => 'Invented books', 'tax' => 'vat', 'treatment' => 'reduced', 'rate' => '2', 'unit' => 'percent']],
        ]);

        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_ENTITY, [
            'jurisdiction_ids' => [$this->here->id], 'currency' => 'AED', 'entity_form' => 'LLC', 'headcount' => 4,
        ]);
        $rates = array_column($answer['tax']['rates'], null, 'rule_key');

        // Neither bears a tax, and only one of them is still a taxable sale.
        self::assertSame(['full', 'Exempt'], [$rates['vat.exempt_services']['relief'], $rates['vat.exempt_services']['relief_label']]);
        self::assertSame(['full', 'Taxed at nought'], [$rates['vat.exports']['relief'], $rates['vat.exports']['relief_label']]);
        self::assertSame(['part', '2'], [$rates['vat.books']['relief'], $rates['vat.books']['rate_percent']]);
    }

    // ───────────────────────────── selling into other countries ───────────────────────────────

    #[Test]
    public function a_place_whose_tax_on_sales_goes_by_another_name_is_asked_too(): void
    {
        $this->pack($this->here, 'value_added_tax', [
            'sales.goods_and_services' => [RuleOutcome::RATE, ['rate' => '7', 'unit' => 'percent', 'tax' => 'gst']],
        ]);
        $this->pack($this->nowhere, 'value_added_tax', [
            'sales.state' => [RuleOutcome::RATE, ['rate' => '4', 'unit' => 'percent', 'tax' => 'sales_tax']],
        ]);

        [$first, $second] = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_MARKET, [
            'jurisdiction_ids' => [$this->here->id, $this->nowhere->id],
            'sales_by_jurisdiction' => [$this->here->id => '1000', $this->nowhere->id => '500'],
            'currency' => 'AED',
            'product_kind' => 'goods',
        ])['destinations'];

        self::assertSame(['7', '70.00'], [$first['rate_percent'], $first['tax']['value']]);
        self::assertSame(['4', '20.00'], [$second['rate_percent'], $second['tax']['value']]);
    }

    #[Test]
    public function each_destination_answers_for_itself_and_adding_one_does_not_cover_it(): void
    {
        $rules = $this->pack($this->here, 'value_added_tax', [
            'vat.registration' => [RuleOutcome::REGISTRATION_THRESHOLD, ['amount' => '100000', 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months']],
            'vat.standard' => [RuleOutcome::RATE, ['rate' => '7', 'unit' => 'percent', 'tax' => 'vat']],
        ]);

        // What importing them is charged is another tax on another value, and does not contest it.
        $this->pack($this->here, 'customs_and_trade', [
            'customs.import_tax' => [RuleOutcome::RATE, ['rate' => '3', 'unit' => 'percent', 'tax' => 'vat', 'basis' => 'customs_value_plus_duty']],
        ]);

        $planner = $this->planner($this->companyIds);
        $answer = $this->answered($planner, LegalScenarioType::NEW_MARKET, [
            'jurisdiction_ids' => [$this->here->id, $this->nowhere->id],
            'sales_by_jurisdiction' => [$this->here->id => '120000', $this->nowhere->id => '900000'],
            'currency' => 'AED',
            'product_kind' => 'goods',
        ]);

        [$covered, $merelyAdded] = $answer['destinations'];

        self::assertSame('yes', $covered['registration']);
        self::assertSame([(int) $rules['vat.registration']->id], $covered['registration_rule_version_ids']);
        self::assertSame('7', $covered['rate_percent']);
        self::assertSame(Metric::ESTIMATED, $covered['tax']['state']);
        self::assertSame('8400.00', $covered['tax']['value']);

        // Nine times the sales and not one approved rule. Unknown, not "no", and not nought.
        self::assertSame('unknown', $merelyAdded['registration']);
        self::assertSame([], $merelyAdded['registration_rule_version_ids']);
        self::assertNull($merelyAdded['tax']['value']);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $merelyAdded['tax']['reason']);

        // Two places are two answers, and never one figure.
        self::assertNull($answer['tax']['liability']['value']);
        self::assertSame(Unavailable::NOTHING_TO_COMPARE, $answer['tax']['liability']['reason']);
    }

    #[Test]
    public function a_digital_service_sold_abroad_is_answered_by_the_rule_for_digital_services(): void
    {
        $rules = $this->pack($this->here, 'value_added_tax', [
            'vat.digital' => [
                RuleOutcome::RATE, ['rate' => '9', 'unit' => 'percent', 'tax' => 'vat'],
                ['all' => [
                    ['compare' => ['input' => 'is_a_digital_service', 'op' => '=', 'value' => true]],
                    ['compare' => ['input' => 'customer_is_a_business', 'op' => '=', 'value' => false]],
                ]],
                ['is_a_digital_service' => $this->supplied('boolean'), 'customer_is_a_business' => $this->supplied('boolean')],
            ],
        ]);

        $planner = $this->planner($this->companyIds);
        $ask = fn (?bool $businesses): array => $this->answered($planner, LegalScenarioType::CROSS_BORDER_SAAS, [
            'jurisdiction_ids' => [$this->here->id],
            'sales_by_jurisdiction' => [$this->here->id => '50000.50'],
            'currency' => 'AED',
            ...($businesses === null ? [] : ['customers_are_businesses' => $businesses]),
        ]);

        $toPeople = $ask(false);
        self::assertSame('4500.05', $toPeople['tax']['liability']['value'], '9% of 50,000.50 is 4,500.045');
        self::assertSame((int) $rules['vat.digital']->id, $toPeople['tax']['trace'][0]['rule_version_id']);

        // Sold to businesses this rate does not apply, and no other rule says which one does.
        self::assertNull($ask(true)['tax']['liability']['value']);

        // Not said either way: the rate is not applied, and the question comes back to be answered.
        $unsaid = $ask(null);
        self::assertNull($unsaid['tax']['liability']['value']);
        self::assertSame(Unavailable::RATE_NOT_SETTLED, $unsaid['tax']['liability']['reason']);
        self::assertSame(['customer_is_a_business'], array_column($unsaid['open_questions'], 'input'));
        self::assertTrue($unsaid['open_questions'][0]['answerable']);
    }

    #[Test]
    public function a_question_offers_the_answers_its_rules_would_understand(): void
    {
        $this->pack($this->here, 'licensing', [
            'formation.register' => [
                RuleOutcome::APPLICABILITY, [],
                ['in' => ['input' => 'entity_form', 'values' => ['free_zone_company', 'mainland_company']]],
                ['entity_form' => $this->supplied('string')],
            ],
            'formation.minutes' => [
                RuleOutcome::APPLICABILITY, [],
                ['in' => ['input' => 'entity_form', 'values' => ['mainland_company', 'partnership']]],
                ['entity_form' => $this->supplied('string')],
            ],
            'formation.branch' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'establishment_kind', 'op' => '=', 'value' => 'branch']],
                ['establishment_kind' => $this->supplied('string')],
            ],
            'formation.board' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'headcount', 'op' => '>=', 'value' => 5]],
                ['headcount' => $this->supplied('integer')],
            ],
        ]);

        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_MARKET, [
            'jurisdiction_ids' => [$this->here->id],
            'supply_country' => 'KW',
            'product_kind' => 'service',
        ]);
        $asked = array_column($answer['open_questions'], null, 'input');

        // Codes of the law: what the rules compare with, each once. Another may still be typed.
        self::assertSame(['free_zone_company', 'mainland_company', 'partnership'], $asked['entity_form']['suggested']);
        self::assertSame([], $asked['entity_form']['values']);

        // Words of this platform: all of them, although the rule names only one, because "not a
        // branch" is an answer too.
        self::assertSame(['branch', 'subsidiary'], array_column($asked['establishment_kind']['values'], 'value'));
        self::assertSame(['فرع', 'شركة مستقلة'], array_column($asked['establishment_kind']['values'], 'ar'));
        self::assertSame([], $asked['establishment_kind']['suggested']);

        // A size a rule turns on is a limit, and offering it as the answer would invite the author to
        // state the limit as their own figure.
        self::assertSame([], $asked['headcount']['suggested']);

        $supposed = array_column($answer['assumptions'], null, 'input');
        self::assertSame(['Kuwait', 'الكويت'], [$supposed['supply_country']['says'], $supposed['supply_country']['says_ar']]);
        self::assertSame(['A service', 'خدمة'], [$supposed['product_kind']['says'], $supposed['product_kind']['says_ar']]);
    }

    #[Test]
    public function a_rule_about_another_subject_asks_nothing_and_does_not_hold_the_plan(): void
    {
        $asks = static fn (string $input): array => ['compare' => ['input' => $input, 'op' => '=', 'value' => 'x']];
        $rules = [
            ...$this->pack($this->here, 'payroll_and_social', [
                'payroll.register' => [RuleOutcome::APPLICABILITY, [], $asks('kind_of_work'), ['kind_of_work' => $this->supplied('string')]],
                'payroll.employer' => [RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'payroll', 'basis' => 'employer_salary']],
            ]),
            ...$this->pack($this->here, 'company_formation', [
                'formation.register' => [RuleOutcome::APPLICABILITY, [], $asks('entity_form'), ['entity_form' => $this->supplied('string')]],
            ]),
            ...$this->pack($this->here, 'customs_and_trade', [
                'customs.duty' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value'], $asks('classification_code'), ['classification_code' => $this->supplied('string')]],
            ]),
        ];

        $reader = $this->planner($this->companyIds);
        $scenario = $this->saved($reader, LegalScenarioType::HIRING, [
            'jurisdiction_ids' => [$this->here->id], 'currency' => 'AED',
            'salary_bands' => [['headcount' => 2, 'annual_salary' => '60000']],
        ]);
        $outcome = $this->outcomeOf($reader, $scenario);

        // What a company is called in the register, and what a parcel is called at the border, are
        // not asked of somebody who is thinking of hiring.
        self::assertSame(['kind_of_work'], array_column($outcome['data']['open_questions'], 'input'));

        // Nor would a change to either of those rules stop the plan from being read again.
        $rested = array_column($outcome['meta']['run']['rule_versions'], 'id');
        self::assertEqualsCanonicalizing([(int) $rules['payroll.register']->id, (int) $rules['payroll.employer']->id], $rested);
        self::assertEqualsCanonicalizing($rested, $outcome['meta']['scenario']['pinned_rule_versions']);
    }

    #[Test]
    public function a_penalty_that_names_no_duty_is_not_the_price_of_missing_one(): void
    {
        $rules = [
            ...$this->pack($this->here, 'licensing', [
                'licence.trade' => [RuleOutcome::APPLICABILITY, []],
                'licence.late' => [RuleOutcome::PENALTY, ['amount' => '250', 'unit' => 'currency:AED']],
            ]),
            ...$this->pack($this->here, 'company_formation', ['formation.minutes' => [RuleOutcome::APPLICABILITY, []]]),
            ...$this->pack($this->here, 'penalties', [
                'penalty.late_return' => [RuleOutcome::PENALTY, ['amount' => '100', 'unit' => 'currency:AED', 'per' => 'month', 'cap' => '1200']],
            ]),
        ];

        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_ENTITY, [
            'jurisdiction_ids' => [$this->here->id], 'entity_form' => 'WLL',
        ]);
        $risks = array_column($answer['risks'], null, 'topic');

        // Priced by the rule filed under its own subject, and by no other.
        self::assertSame('250.00', $risks['licensing']['potential_penalty']['value']);
        self::assertSame([(int) $rules['licence.late']->id], array_column($risks['licensing']['penalties'], 'rule_version_id'));

        // Nothing prices this one, and a penalty for late returns is not offered in its place.
        self::assertSame('no_legal_coverage', $risks['company_formation']['potential_penalty']['reason']);
        self::assertSame([], $risks['company_formation']['penalties']);

        // It is stated all the same, once, in the rule's own terms.
        self::assertCount(1, $answer['penalties_naming_no_duty']);
        $general = $answer['penalties_naming_no_duty'][0];
        self::assertSame((int) $rules['penalty.late_return']->id, $general['rule_version_id']);
        self::assertSame(['100.00', 'month', '1200.00'], [$general['terms']['amount_figure']['value'], $general['terms']['per'], $general['terms']['cap_figure']['value']]);
    }

    #[Test]
    public function what_the_author_answers_is_said_back_as_theirs_and_is_a_question_no_longer(): void
    {
        $rules = $this->pack($this->here, 'licensing', [
            'formation.branch' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'establishment_kind', 'op' => '=', 'value' => 'branch']],
                ['establishment_kind' => $this->supplied('string')],
            ],
            'formation.name' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'establishment_kind', 'op' => '=', 'value' => 'subsidiary']],
                ['establishment_kind' => $this->supplied('string')],
            ],
            'formation.passport' => [
                RuleOutcome::APPLICABILITY, [],
                ['in' => ['input' => 'manager_country', 'values' => ['LB', 'JO']]],
                ['manager_country' => ['type' => 'country_code', 'source' => 'supplied', 'label' => 'Country of the manager', 'label_ar' => 'دولة المدير']],
            ],
            'formation.seal' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'has_a_seal', 'op' => '=', 'value' => true]],
                ['has_a_seal' => $this->supplied('boolean')],
            ],
        ]);

        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::NEW_MARKET, [
            'jurisdiction_ids' => [$this->here->id],
            'answers' => ['establishment_kind' => 'branch', 'manager_country' => 'LB', 'has_a_seal' => false, 'colour_of_the_door' => 'blue', 'headcount' => 3],
        ]);
        $said = array_column($answer['answered'], null, 'input');

        self::assertSame([], $answer['open_questions']);
        self::assertEquals([
            'colour_of_the_door' => ['input' => 'colour_of_the_door', 'label' => 'Colour of the door', 'label_ar' => 'colour of the door'],
            'headcount' => ['input' => 'headcount', 'label' => 'Employees', 'label_ar' => 'عدد الموظفين'],
        ], array_column($answer['answers_nobody_asked_for'], null, 'input'));
        self::assertEqualsCanonicalizing(['establishment_kind', 'manager_country', 'has_a_seal'], array_keys($said));

        self::assertSame(['branch', 'Branch', 'فرع'], [$said['establishment_kind']['value'], $said['establishment_kind']['says'], $said['establishment_kind']['says_ar']]);
        self::assertSame(['Branch or separate company', 'فرع أم شركة مستقلة'], [$said['establishment_kind']['label'], $said['establishment_kind']['label_ar']]);
        self::assertSame(['Country of the manager', 'Lebanon', 'لبنان'], [$said['manager_country']['label'], $said['manager_country']['says'], $said['manager_country']['says_ar']]);

        // "No" is an answer, and it has no words of its own to be given.
        self::assertSame([false, null], [$said['has_a_seal']['value'], $said['has_a_seal']['says']]);

        // Two rules asked the first one, and it is still one answer.
        self::assertEqualsCanonicalizing(
            [(int) $rules['formation.branch']->id, (int) $rules['formation.name']->id],
            array_column($said['establishment_kind']['asked_by'], 'rule_version_id'),
        );
    }

    // ───────────────────────────────────── importing ──────────────────────────────────────────

    #[Test]
    public function an_import_is_charged_duty_and_then_tax_on_the_value_with_the_duty_in_it(): void
    {
        $rules = $this->pack($this->here, 'customs_and_trade', [
            'customs.duty.machinery' => [
                RuleOutcome::RATE, ['rate' => '5.5', 'unit' => 'percent', 'tax' => 'customs', 'basis' => 'customs_value'],
                ['compare' => ['input' => 'classification_code', 'op' => '=', 'value' => '8471.30']],
                ['classification_code' => $this->supplied('string')],
            ],
            'customs.import_tax' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'vat', 'basis' => 'customs_value_plus_duty']],
        ]);

        $planner = $this->planner($this->companyIds);
        $ask = fn (?string $code): array => $this->answered($planner, LegalScenarioType::IMPORT, [
            'jurisdiction_ids' => [$this->here->id],
            'customs_value' => '12345.67',
            'currency' => 'AED',
            'expected_on' => '2026-09-01',
            ...($code === null ? [] : ['classification_code' => $code]),
        ]);

        $answer = $ask('8471.30');
        [$duty, $tax] = $answer['tax']['components'];

        // 12,345.67 × 5.5% = 679.01185, and (12,345.67 + 679.01185) × 5% = 651.2340925.
        self::assertSame('679.01', $duty['amount']['value']);
        self::assertSame('651.23', $tax['amount']['value']);
        self::assertSame('1330.25', $answer['tax']['liability']['value'], '679.01185 and 651.2340925 make 1,330.2459425, rounded once');
        self::assertSame(
            [(int) $rules['customs.duty.machinery']->id, (int) $rules['customs.import_tax']->id],
            array_column($answer['tax']['trace'], 'rule_version_id'),
        );

        // Two payments, on the day the author gave and no other.
        self::assertSame(['duty', 'import_tax'], array_column($answer['outflows'], 'key'));
        self::assertSame(['2026-09-01', '2026-09-01'], array_column($answer['outflows'], 'on'));

        // The goods are not classified. The duty is unknown, so the tax on top of it is as well,
        // and neither is nought.
        $unclassified = $ask(null);

        foreach ($unclassified['tax']['components'] as $component) {
            self::assertNull($component['amount']['value'], $component['component']);
            self::assertNotNull($component['amount']['reason']);
        }

        self::assertNull($unclassified['tax']['liability']['value']);

        // Classified as something no rule here names. Unknown again.
        self::assertNull($ask('0101.21')['tax']['components'][0]['amount']['value']);
    }

    // ──────────────────────────────────────── hiring ──────────────────────────────────────────

    #[Test]
    public function hiring_adds_up_what_an_employer_pays_and_gives_no_total_with_a_piece_missing(): void
    {
        $rules = $this->pack($this->here, 'payroll_and_social', [
            'payroll.employer_social' => [RuleOutcome::RATE, ['rate' => '12.5', 'unit' => 'percent', 'tax' => 'payroll', 'basis' => 'employer_salary']],
            'payroll.employee_social' => [RuleOutcome::RATE, ['rate' => '5', 'unit' => 'percent', 'tax' => 'payroll', 'basis' => 'employee_salary']],
            'payroll.health_card' => [RuleOutcome::RATE, ['rate' => '40', 'unit' => 'currency:AED', 'tax' => 'payroll', 'basis' => 'employer_per_person', 'applies_per' => 'month']],
            'payroll.register' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'headcount', 'op' => '>=', 'value' => 1]],
                ['headcount' => $this->supplied('integer')],
            ],
        ]);
        $presence = $this->pack($this->here, 'corporate_tax', [
            'corporate_tax.permanent_establishment.staff' => [
                RuleOutcome::APPLICABILITY, [],
                ['compare' => ['input' => 'headcount', 'op' => '>=', 'value' => 3]],
                ['headcount' => $this->supplied('integer')],
            ],
        ]);

        $planner = $this->planner($this->companyIds);
        $bands = ['salary_bands' => [['headcount' => 2, 'annual_salary' => '60000'], ['headcount' => 1, 'annual_salary' => '90000.75']], 'currency' => 'AED'];
        $answer = $this->answered($planner, LegalScenarioType::HIRING, ['jurisdiction_ids' => [$this->here->id], ...$bands]);
        [$cost] = $answer['employment'];

        // 2 × 60,000 + 90,000.75 = 210,000.75. An eighth of it is 26,250.09375, and three cards at
        // 40 a month are 1,440. The employee's own five per cent is not the employer's cost.
        self::assertSame('210000.75', $cost['salaries']['value']);
        self::assertSame('27690.09', $cost['employer_contributions']['value']);
        self::assertSame('10500.04', $cost['employee_deductions']['value']);
        self::assertSame('237690.84', $cost['employer_cost']['value']);
        self::assertSame('2026-06-15', $cost['as_of']);
        self::assertSame('AED', $cost['employer_cost']['currency']);
        self::assertSame('yes', $this->lineOf($answer['legal_impact'], $rules['payroll.register'])['applies']);

        // Three people make a taxable presence under this rule, and that is a risk of its own.
        $staff = $this->lineOf($answer['legal_impact'], $presence['corporate_tax.permanent_establishment.staff']);
        self::assertSame('yes', $staff['applies']);
        self::assertSame(ScenarioEntries::PERMANENT_ESTABLISHMENT, $staff['category']);

        // Somewhere with no approved payroll rule: the salaries are what was typed, and what an
        // employer adds to them is unknown rather than nothing.
        [$elsewhere] = $this->answered($planner, LegalScenarioType::HIRING, ['jurisdiction_ids' => [$this->nowhere->id], ...$bands])['employment'];
        self::assertSame('210000.75', $elsewhere['salaries']['value']);
        self::assertNull($elsewhere['employer_cost']['value']);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $elsewhere['employer_cost']['reason']);
    }

    #[Test]
    public function one_contribution_nobody_can_settle_withholds_the_total_and_names_itself(): void
    {
        $rules = $this->pack($this->here, 'payroll_and_social', [
            'payroll.employer_social' => [RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'payroll', 'basis' => 'employer_salary']],
            // Who bears it is left open by a rule that says only that wages are taxed.
            'payroll.levy' => [RuleOutcome::RATE, ['rate' => '1', 'unit' => 'percent', 'tax' => 'payroll', 'taxable_base' => 'wages']],
        ]);

        [$cost] = $this->answered($this->planner($this->companyIds), LegalScenarioType::HIRING, [
            'jurisdiction_ids' => [$this->here->id],
            'salary_bands' => [['headcount' => 1, 'annual_salary' => '50000']],
            'currency' => 'AED',
        ])['employment'];

        // 5,000 is known. Printing 55,000 as the cost of hiring would be the lower of two figures
        // and the one somebody hires on.
        self::assertNull($cost['employer_cost']['value']);
        self::assertStringContainsString('1 of 2 contributions', $cost['employer_cost']['detail']);
        self::assertSame('5000.00', $this->lineOf($cost['contributions'], $rules['payroll.employer_social'])['amount']['value']);
        self::assertNull($this->lineOf($cost['contributions'], $rules['payroll.levy'])['amount']['value']);
    }

    // ───────────────────────────── distributing profits ───────────────────────────────────────

    #[Test]
    public function a_distribution_is_withheld_from_exactly_and_an_unknown_rate_is_not_nought(): void
    {
        $rules = $this->pack($this->here, 'withholding_tax', [
            'withholding.to_people' => [
                RuleOutcome::RATE, ['rate' => '7.5', 'unit' => 'percent', 'tax' => 'withholding'],
                ['compare' => ['input' => 'recipient_is_a_business', 'op' => '=', 'value' => false]],
                ['recipient_is_a_business' => $this->supplied('boolean')],
            ],
        ]);

        $planner = $this->planner($this->companyIds);
        $question = ['distribution_amount' => '1000000.01', 'currency' => 'AED', 'recipient_is_a_business' => false, 'expected_on' => '2026-12-31'];
        $answer = $this->answered($planner, LegalScenarioType::DIVIDENDS, ['jurisdiction_ids' => [$this->here->id], ...$question]);

        // 1,000,000.01 × 7.5% = 75,000.00075.
        self::assertSame('75000.00', $answer['tax']['liability']['value']);
        self::assertSame('925000.01', $this->lineOf($answer['legal_impact'], $rules['withholding.to_people'])['net_to_shareholder']['value']);
        self::assertSame('2026-12-31', $answer['outflows'][0]['on']);

        $nothing = $this->answered($planner, LegalScenarioType::DIVIDENDS, ['jurisdiction_ids' => [$this->nowhere->id], ...$question]);
        self::assertNull($nothing['tax']['liability']['value']);
        self::assertSame(Unavailable::NO_LEGAL_COVERAGE, $nothing['tax']['liability']['reason']);
        self::assertStringContainsString('not nought', $nothing['legal_impact'][0]['note']);

        // Somebody who may not see modelled exposure sees the rule and not the money, and is told
        // which permission the money needs.
        $clerk = $this->planner($this->companyIds, without: [Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE]);
        $seen = $this->answered($clerk, LegalScenarioType::DIVIDENDS, ['jurisdiction_ids' => [$this->here->id], ...$question]);
        self::assertNull($seen['tax']['liability']['value']);
        self::assertSame(Unavailable::NOT_PERMITTED, $seen['tax']['liability']['reason']);
        self::assertSame('7.5', $seen['tax']['trace'][0]['rate_percent']);
        self::assertNull($seen['tax']['trace'][0]['amount']);
        self::assertStringNotContainsString('75000', (string) json_encode($seen), 'the withheld amount is somewhere in the answer');
        self::assertStringNotContainsString('925000', (string) json_encode($seen));
    }

    // ─────────────────────────── passing a registration limit ─────────────────────────────────

    #[Test]
    public function a_monthly_pace_places_the_month_a_limit_is_passed_and_the_days_to_register(): void
    {
        $rules = $this->pack($this->here, 'value_added_tax', [
            'vat.register_within' => [RuleOutcome::DUE_DATE, ['anchor' => 'event_date', 'offset_days' => 30]],
            'vat.registration' => [RuleOutcome::REGISTRATION_THRESHOLD, ['amount' => '100000', 'unit' => 'currency:AED', 'measured_over' => 'rolling_12_months', 'dated_by' => 'vat.register_within']],
        ]);

        $answer = $this->answered($this->planner($this->companyIds), LegalScenarioType::THRESHOLD_CROSSING, [
            'jurisdiction_ids' => [$this->here->id],
            'supposed_turnover' => '180000',
            'supposed_monthly_turnover' => '15000',
            'currency' => 'AED',
        ]);

        $crossing = $this->lineOf($answer['legal_impact'], $rules['vat.registration'])['crossing'];

        // June is the first month; at 15,000 a month the seventh of them reaches 105,000.
        self::assertTrue($crossing['crosses']);
        self::assertSame('2026-12', $crossing['month']);
        self::assertSame(0, bccomp('105000', (string) $crossing['at_figure'], 2));

        // Thirty days from the first of December, or from the last: two dates, because a scenario
        // places a month and the rule counts from a day.
        self::assertSame('2026-12-31', $crossing['register_by']['from']);
        self::assertSame('2027-01-30', $crossing['register_by']['to']);
        self::assertSame((int) $rules['vat.register_within']->id, $crossing['register_by']['rule']['rule_version_id']);
    }
}
