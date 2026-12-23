<?php

declare(strict_types=1);

namespace Tests\Feature\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\GroupView;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\Risk\RiskRegister;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\CrossBorderDetermination;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\HoldsTwoEntities;
use Tests\TestCase;

/**
 * Several of the owner's entities beside each other: each with its own, and nothing for all of them.
 */
final class GroupComparisonTest extends TestCase
{
    use HoldsTwoEntities;
    use RefreshDatabase;

    private const PERIOD = 'from=2026-10-01&to=2026-12-31';

    protected function setUp(): void
    {
        parent::setUp();
        $this->startWithTwoEntities();
    }

    #[Test]
    public function a_group_comparison_publishes_no_group_level_liability(): void
    {
        $this->fine($this->entity, '300.250', 'KWD');
        $this->fine($this->sister, '900.50', 'AED');
        $this->duty($this->entity, LegalObligation::NON_COMPLIANT);
        $this->duty($this->entity, LegalObligation::UNKNOWN);
        $this->duty($this->sister, LegalObligation::NON_COMPLIANT);
        // One that was closed is over: the page this count leads to does not count it either.
        $this->duty($this->sister, LegalObligation::NON_COMPLIANT, ['lifecycle_state' => LegalObligation::CLOSED, 'closure_reason' => 'Settled with the authority.']);

        $answer = $this->compare($this->group())->assertOk();
        [$ours, $theirs] = [$this->column($answer->json('data'), $this->entity), $this->column($answer->json('data'), $this->sister)];

        self::assertCount(2, $answer->json('data'));
        self::assertSame(['300.250', 'KWD'], [$ours['penalties']['potential']['value'], $ours['penalties']['potential']['currency']]);
        self::assertSame(['900.50', 'AED'], [$theirs['penalties']['potential']['value'], $theirs['penalties']['potential']['currency']]);
        self::assertSame([1, 1, 1], [$ours['duties']['in_breach']['value'], $ours['duties']['unknown']['value'], $theirs['duties']['in_breach']['value']]);

        // No figure stands anywhere but under the entity that owes it.
        self::assertSame(['data', 'meta'], array_keys($answer->json()));

        foreach ($answer->json('meta') as $key => $value) {
            self::assertFalse(is_array($value) && array_key_exists('state', $value), "`{$key}` is a figure for all of them together");
        }

        self::assertFalse($answer->json('meta.is_consolidated'));
        self::assertTrue($answer->json('meta.intercompany_not_eliminated'));
        self::assertStringContainsString('no total', (string) $answer->json('meta.note'));
        self::assertNotSame($answer->json('meta.note'), $answer->json('meta.note_ar'));
    }

    #[Test]
    public function each_figure_is_the_one_its_own_page_gives(): void
    {
        $this->fine($this->entity, '300.250', 'KWD');
        $everything = $this->group([Permissions::FINANCE_VIEW_TAX]);
        $ours = $this->column($this->compare($everything)->assertOk()->json('data'), $this->entity);
        $page = fn (string $path): array => $this->ask($everything, 'GET', "entities/{$this->entity->id}/{$path}?".self::PERIOD.'&companies='.$this->company->id)->assertOk()->json('data');

        self::assertSame($page('tax-position')['figures']['tax_net'], $ours['sales_tax']['recorded']);
        self::assertSame($page('tax-position')['credits']['liability_after_credits'], $ours['sales_tax']['estimated']);
        self::assertSame($page('penalty-exposure')['potential'], $ours['penalties']['potential']);

        $others = $page('other-taxes')['taxes'];
        self::assertSame(array_keys($others), array_keys($ours['other_taxes']));
        self::assertSame($others['withholding']['credits']['liability_after_credits'], $ours['other_taxes']['withholding']);
    }

    #[Test]
    public function a_question_somebody_asked_is_open_until_a_rule_settles_it(): void
    {
        foreach ([[$this->here, 'FIX.here_vat'], [$this->there, 'FIX.there_vat']] as [$country, $pack]) {
            $this->treatmentRule($country, CrossBorderVocabulary::PLACE_OF_SUPPLY, 'destination_country', ['packCode' => $pack]);
        }

        $invoice = $this->document($this->party('AE'));
        $put = fn () => $this->ask($this->both, 'POST', "entities/{$this->entity->id}/crossings/documents/{$invoice}/determination?companies={$this->company->id}")->assertOk();

        // Asked once before anybody said where the goods went. The answers since then replace those.
        $put();
        $this->describe($invoice, ['supply_kind' => 'goods', 'dispatch_country' => 'KW', 'destination_country' => 'AE']);
        $put();

        // The rules of both countries settle where it is taxed, and no rule says anything about its customs.
        self::assertSame(
            [CrossBorderVocabulary::CUSTOMS_AND_ORIGIN => 'undetermined', CrossBorderVocabulary::PLACE_OF_SUPPLY => 'determined'],
            CrossBorderDetermination::query()->withoutLegalEntityScope()->standing()->orderBy('question')->pluck('status', 'question')->all(),
        );
        self::assertSame(1, $this->column($this->compare($this->group())->json('data'), $this->entity)['questions_open']['value']);
    }

    #[Test]
    public function an_entity_nobody_worked_anything_out_for_is_not_said_to_owe_nothing(): void
    {
        $this->duty($this->entity, LegalObligation::PENDING);
        LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Synthetic Plan', 'country_code' => 'AE', 'kind' => LegalEntity::KIND_PLANNED]);
        $withoutBooks = LegalEntity::query()->withoutLegalEntityScope()->create(['name' => 'Synthetic Holding', 'country_code' => 'KW']);

        $answer = $this->compare($this->userWith([], [], true))->assertOk();

        self::assertSame(['ok', 0], [$this->column($answer->json('data'), $this->entity)['duties']['in_breach']['state'], $this->column($answer->json('data'), $this->entity)['duties']['in_breach']['value']]);

        foreach (['in_breach', 'overdue', 'unknown'] as $count) {
            $figure = $this->column($answer->json('data'), $this->sister)['duties'][$count];
            self::assertSame(['unavailable', null, 'no_obligations_on_record'], [$figure['state'], $figure['value'], $figure['reason']]);
        }

        // Nobody asked anything about its business abroad either, which is not that all of it is settled.
        self::assertSame(['unavailable', 'not_yet_measured'], array_values(Arr::only($this->column($answer->json('data'), $this->sister)['questions_open'], ['state', 'reason'])));

        // The net tax of one whose books are not here is missing for that reason, and not because two sides differ.
        self::assertSame('no_company_in_scope', $this->column($answer->json('data'), $withoutBooks)['sales_tax']['recorded']['reason']);

        // A plan owes nobody anything, so it is counted and not compared.
        self::assertCount(3, $answer->json('data'));
        self::assertSame(1, $answer->json('meta.planned_left_out'));
    }

    #[Test]
    public function what_a_reader_may_not_see_is_withheld_for_every_entity_and_named(): void
    {
        $this->fine($this->entity, '300.250', 'KWD');
        $answer = $this->compare($this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED], $this->companyIds()))->assertOk();

        foreach ($answer->json('data') as $entity) {
            $money = [...array_values($entity['sales_tax']), ...array_values($entity['penalties']), $entity['other_taxes']['withholding']];
            self::assertSame(['not_permitted'], array_values(array_unique(array_column($money, 'reason'))));
        }

        self::assertStringNotContainsString('300.250', (string) $answer->getContent());
        self::assertFalse($answer->json('meta.may_read_exposure'));
        self::assertNull($answer->json('meta.estimate_note'));
        self::assertFalse($answer->json('meta.may_read_recorded'));
    }

    #[Test]
    public function comparing_several_costs_the_permission_to_combine_and_is_written_down(): void
    {
        $this->compare($this->both)->assertForbidden()->assertJsonPath('error', 'combined_scope_forbidden');
        self::assertSame(0, AuditLog::query()->where('action', GroupView::TAKEN)->count());

        $reader = $this->group();
        $this->compare($reader)->assertOk();

        $taken = AuditLog::query()->where('action', GroupView::TAKEN)->sole();
        self::assertSame((int) $reader->id, (int) $taken->user_id);
        self::assertEqualsCanonicalizing([(int) $this->entity->id, (int) $this->sister->id], $taken->context['legal_entity_ids']);
    }

    #[Test]
    public function one_entity_alone_carries_no_such_caveat_and_reaches_no_other(): void
    {
        // Asked for without naming several, and asked for all of them by somebody who holds one.
        $holdsOne = $this->userWith([Permissions::LEGAL_VIEW, Permissions::REPORTS_VIEW_COMBINED], [(int) $this->company->id]);

        foreach (['', '&entities=all'] as $asked) {
            $answer = $this->ask($holdsOne, 'GET', 'group-comparison?'.self::PERIOD.$asked)->assertOk();

            self::assertSame([(int) $this->entity->id], $answer->json('data.*.id'));
            self::assertFalse($answer->json('meta.intercompany_not_eliminated'));
            self::assertStringNotContainsString('Synthetic Sister', (string) $answer->getContent());
        }
    }

    private function compare(User $as): TestResponse
    {
        return $this->ask($as, 'GET', 'group-comparison?entities=all&'.self::PERIOD);
    }

    /** @param  list<string>  $more  Somebody who holds both and may read several together. */
    private function group(array $more = []): User
    {
        return $this->userWith(
            [Permissions::LEGAL_VIEW, Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE, Permissions::TAX_VIEW_EXPOSURE, Permissions::REPORTS_VIEW_COMBINED, ...$more],
            $this->companyIds(),
        );
    }

    /** @return list<int> */
    private function companyIds(): array
    {
        return array_map(static fn (Company $company): int => (int) $company->id, [$this->company, $this->otherCompany]);
    }

    /** @param  list<array<string, mixed>>  $entities */
    private function column(array $entities, LegalEntity $entity): array
    {
        return collect($entities)->firstWhere('id', $entity->id) ?? self::fail("Entity {$entity->id} is not in the comparison.");
    }

    /** @param  array<string, mixed>  $more */
    private function duty(LegalEntity $entity, string $status, array $more = []): void
    {
        static $sequence = 0;

        LegalObligation::query()->withoutLegalEntityScope()->create([
            'legal_entity_id' => $entity->id, 'jurisdiction_id' => $entity->jurisdiction_id,
            'obligation_key' => 'value_added_tax:fixture.duty_'.(++$sequence), 'period_key' => '2026-Q4', 'trigger_key' => '',
            'topic' => 'value_added_tax', 'recurrence' => 'periodic', 'origin' => LegalObligation::MANUAL,
            'manual_provenance' => 'Written by a fixture.', 'applicability' => 'yes', 'compliance_status' => $status,
            'lifecycle_state' => LegalObligation::DRAFT, 'determined_at' => now(), ...$more,
        ]);
    }

    /** What a rule says an entity might be charged, as its register holds it. */
    private function fine(LegalEntity $entity, string $amount, string $currency): void
    {
        app(CompanyContext::class)->resolve($this->both, $this->companyIds());
        app(LegalEntityContext::class)->resolveAll($this->both);

        [, $problems] = app(RiskRegister::class)->record([
            'legal_entity_id' => (int) $entity->id, 'jurisdiction_id' => (int) $entity->jurisdiction_id,
            'title' => 'A return filed late', 'title_ar' => 'إقرار قُدِّم متأخراً',
            'description' => 'Filed after the day it was due.', 'description_ar' => 'قُدِّم بعد موعده.',
            'severity' => RiskVocabulary::HIGH, 'likelihood' => RiskVocabulary::LIKELY, 'provenance' => 'observed', 'detected_on' => '2026-11-01',
            'penalty_amount' => $amount, 'penalty_currency' => $currency, 'penalty_basis' => RiskVocabulary::ESTIMATED_FROM_A_RULE,
        ], $this->both);

        self::assertSame([], $problems);
    }
}
