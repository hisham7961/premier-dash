<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Knowledge;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions as P;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Strategy\Profile\Section;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Knowledge\KnowledgeDesk;
use App\Domain\Workforce\Knowledge\Known;
use App\Domain\Workforce\Knowledge\RecallLimits;
use App\Domain\Workforce\Knowledge\ToKeep;
use App\Models\Jurisdiction;
use App\Models\LegalCorrespondence;
use App\Models\LegalEntity;
use App\Models\StrategyDecision;
use App\Models\StrategyLesson;
use App\Models\StrategyPlan;
use App\Models\StrategyPlanVersion;
use App\Models\WorkforceEmployee;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceKnowledgeRead;
use App\Models\WorkforceOffice;
use App\Models\WorkforcePerson;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsAnApprovedRule;
use Tests\Support\RemembersInAnOffice;
use Tests\TestCase;

/** What somebody or an employee is told: of one office, by today's rights, the record before the memory. */
final class RecallTest extends TestCase
{
    use BuildsAnApprovedRule;
    use RefreshDatabase;
    use RemembersInAnOffice;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-06 08:00:00');
        $this->openTheMemory([P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT, P::SALES_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES]);
    }

    #[Test]
    public function one_persona_in_two_offices_is_told_in_each_only_what_that_office_keeps(): void
    {
        $here = $this->employ($this->oursOffice, as: ['kind' => WorkforceEmployee::SHARED]);
        $shared = $this->pastTheDoors(static fn (): WorkforceEmployee => WorkforceEmployee::query()->findOrFail($here->employee_id));
        $there = $this->employ($this->twoBooksOffice, employee: $shared);
        // The same product, the same number and the same brand, and another word about it in each.
        $about = 'Product 1001 of Rosalie';
        $this->kept($this->me($this->insider), new ToKeep('lesson', $about, 'Order it in March', layer: 'employee', deploymentId: (int) $here->id));
        $this->kept($this->me($this->insider, $this->twoBooksOffice), new ToKeep('lesson', $about, 'Order it in autumn', layer: 'employee', deploymentId: (int) $there->id));
        $this->kept($this->me($this->stranger, $this->theirsOffice), new ToKeep('lesson', $about, 'Never order it', layer: 'company'));

        $this->assertSame(['Order it in March'], $this->told($this->through($here, $this->insider), $about));
        $this->assertSame(['Order it in autumn'], $this->told($this->through($there, $this->insider, $this->twoBooksOffice), $about));
        $this->assertSame(['Order it in March'], $this->told($this->me($this->insider), $about));
        // The office of the group keeps its own and is no sum of the two.
        $this->assertSame([], $this->told($this->me($this->insider, $this->groupOffice), $about));
        $this->assertSame([], $this->told($this->me($this->insider, $this->theirsOffice), $about), 'an office of another owner told something');
    }

    #[Test]
    public function five_kinds_of_memory_stand_side_by_side_and_only_what_is_public_and_ones_own_wishes_go_into_another_company(): void
    {
        $this->insider->companies()->syncWithoutDetaching(CompanyAuthority::companiesBehind($this->twoBooksOffice->companyIds()[0]));
        $finance = $this->department('finance');
        $here = $this->employ($this->oursOffice, as: ['kind' => WorkforceEmployee::SHARED]);
        $this->pastTheDoors(static fn () => $here->forceFill(['department_id' => $finance->id])->save());
        $there = $this->employ($this->twoBooksOffice, employee: $this->pastTheDoors(static fn (): WorkforceEmployee => WorkforceEmployee::query()->findOrFail($here->employee_id)));
        $me = $this->me($this->insider);
        $this->kept($me, new ToKeep('lesson', 'Freight', 'Freight of the company'));
        $this->kept($me, new ToKeep('instruction', 'Freight', 'Freight of the department', layer: 'work', departmentId: (int) $finance->id));
        $this->kept($me, new ToKeep('lesson', 'Freight', 'Freight as she learned it', layer: 'employee', deploymentId: (int) $here->id));
        $this->callAs($this->insider, 'POST', '/api/v1/workforce/mine/preferences', ['kind' => 'format', 'text' => 'Short lines', 'office_id' => null])->assertSuccessful();
        $words = ['title_en' => 'Freight', 'title_ar' => 'الشحن', 'text_en' => 'Freight is what a carrier asks for.', 'text_ar' => 'الشحن هو ما يطلبه الناقل.'];
        $id = $this->callAs($this->insider, 'POST', '/api/v1/workforce/center/public-knowledge', ['kind' => 'concept', 'source_name' => 'A dictionary', 'source_url' => 'https://example.com/freight', 'as_of' => '2026-05-01'] + $words)->assertCreated()->json('data.id');
        $this->callAs($this->owner, 'POST', "/api/v1/workforce/center/public-knowledge/{$id}/decision", ['agrees' => true])->assertOk();

        $layers = fn (ActingFor $who, ?array $only = null): array => collect($this->recalled($who, 'freight', new RecallLimits(layers: $only)))->mapWithKeys(static fn (Known $one): array => [$one->text => $one->layer])->sortKeys()->all();
        $all = ['Freight as she learned it' => 'employee', 'Freight is what a carrier asks for.' => 'public', 'Freight of the company' => 'company', 'Freight of the department' => 'work', 'Short lines' => 'person'];
        $this->assertSame($all, $layers($this->through($here, $this->insider)));

        foreach ($all as $text => $layer) {
            $this->assertSame([$text => $layer], $layers($this->through($here, $this->insider), [$layer]), $layer);
        }

        // The same person and the same persona at work for the other company.
        $this->assertSame(['Freight is what a carrier asks for.' => 'public', 'Short lines' => 'person'], $layers($this->through($there, $this->insider, $this->twoBooksOffice)));
    }

    #[Test]
    public function an_employee_is_not_told_what_another_employee_of_the_office_learned(): void
    {
        $analyst = $this->employ($this->oursOffice);
        $clerk = $this->employ($this->oursOffice);
        $this->kept($this->me($this->insider), new ToKeep('lesson', 'Monthly close', 'Look at returns first', layer: 'employee', deploymentId: (int) $analyst->id));

        $this->assertSame(['Look at returns first'], $this->told($this->through($analyst, $this->insider), 'monthly close'));
        $this->assertSame([], $this->told($this->through($clerk, $this->insider), 'monthly close'));
    }

    #[Test]
    public function whoever_lost_the_company_or_the_center_is_told_nothing_from_that_moment(): void
    {
        $this->kept($this->me($this->insider), new ToKeep('instruction', 'Quotes', 'Quotes carry a date'));
        $deployment = $this->employ($this->oursOffice);
        $as = $this->me($this->member);
        $through = $this->through($deployment, $this->member);
        $this->assertSame(['Quotes carry a date'], $this->told($as, 'quotes'));

        $this->member->companies()->detach();
        $this->app->forgetScopedInstances();

        // The same objects a waiting job would still have in its hands.
        $this->assertSame([], $this->told($as, 'quotes'));
        $this->assertSame([], $this->told($through, 'quotes'));
        $this->member->forceFill(['is_active' => false])->save();
        $this->assertSame([], $this->told($as, 'quotes'));
    }

    #[Test]
    public function the_words_of_a_department_are_told_to_who_belongs_to_it_and_to_nobody_who_left(): void
    {
        $finance = $this->department('finance');
        $audit = $this->department('audit', $finance);
        $sales = $this->department('sales');
        $this->kept($this->me($this->insider), new ToKeep('instruction', 'Report layout', 'Totals stand first', layer: 'work', departmentId: (int) $finance->id));
        $this->assertSame([], $this->told($this->me($this->member), 'report layout'));

        // What holds above holds below it.
        $this->belongs($this->member, $audit);
        $this->assertSame(['Totals stand first'], $this->told($this->me($this->member), 'report layout'));

        // An employee of another department is not told it, whoever asks, and one of this department is.
        $seller = $this->employ($this->oursOffice);
        $accountant = $this->employ($this->oursOffice);
        $this->pastTheDoors(static function () use ($seller, $accountant, $sales, $finance): void {
            $seller->forceFill(['department_id' => $sales->id])->save();
            $accountant->forceFill(['department_id' => $finance->id])->save();
        });
        $this->assertSame([], $this->told($this->through($seller, $this->insider), 'report layout'));
        $this->assertSame(['Totals stand first'], $this->told($this->through($accountant, $this->member), 'report layout'));

        $this->belongs($this->member, $sales);
        $this->assertSame([], $this->told($this->me($this->member), 'report layout'));
        $this->assertSame([], $this->told($this->through($accountant, $this->member), 'report layout'), 'through the employee it was still told');
        $this->assertSame(1, $this->pastTheDoors(fn (): int => WorkforcePerson::query()->where('user_id', $this->member->id)->count()));
    }

    #[Test]
    public function an_item_that_rests_on_two_rights_is_told_to_nobody_who_lacks_one_of_them(): void
    {
        $this->kept($this->me($this->insider), new ToKeep('lesson', 'Margin of perfumes', 'It fell with the discount', restsOn: [P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]));
        $deployment = $this->employ($this->oursOffice);

        $this->assertSame([], $this->told($this->me($this->member), 'margin of perfumes'), 'the member holds one of the two');
        $this->assertCount(1, $this->recalled($this->me($this->insider), 'margin of perfumes'));
        // The person holds both and the terms of the employee name one.
        $this->assertSame([], $this->told($this->through($deployment, $this->insider, ceiling: [P::WORKFORCE_VIEW, P::FINANCE_VIEW]), 'margin of perfumes'));
        $this->assertCount(1, $this->recalled($this->through($deployment, $this->insider, ceiling: [P::WORKFORCE_VIEW, P::FINANCE_VIEW, P::FINANCE_VIEW_PROFIT]), 'margin of perfumes'));
        $this->assertSame([], $this->told($this->through($deployment, $this->owner, ceiling: [P::WORKFORCE_VIEW]), 'margin of perfumes'), 'an owner is no way round the terms');
    }

    #[Test]
    public function the_record_comes_before_the_memory_the_reviewed_before_the_concluded_and_the_new_before_the_old(): void
    {
        $this->profileOf($this->ours, [Section::GOALS => [self::says('goal:kuwait', ['name' => 'Open in Kuwait by spring', 'name_ar' => 'الافتتاح في الكويت قبل الربيع'])]]);
        $deployment = $this->employ($this->oursOffice);
        $me = $this->me($this->insider);
        $this->kept($me, new ToKeep('observation', 'Kuwait shop', 'Rents in Kuwait rose', observedOn: '2026-05-01'));
        $this->kept($me, new ToKeep('observation', 'Kuwait staff', 'Hiring in Kuwait takes long', observedOn: '2026-06-01'));
        $reviewed = $this->proposed($this->through($deployment, $this->insider), new ToKeep('inference', 'Kuwait demand', 'Kuwait asks for small bottles', layer: 'company', observedOn: '2026-04-01'));
        $this->assertSame([], $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(KnowledgeDesk::class)->decide($reviewed, true, $this->insider)));

        $this->assertSame(['Open in Kuwait by spring', 'Kuwait asks for small bottles', 'Hiring in Kuwait takes long', 'Rents in Kuwait rose'], $this->told($me, 'Kuwait'));
        // Asked in the other language the record is found by its other name.
        $arabic = $this->recalled($me, 'الكويت');
        $this->assertSame(['الافتتاح في الكويت قبل الربيع'], array_map(static fn (Known $one): ?string => $one->textAr, $arabic));
        $this->assertSame(['source', ['profile', $this->ours->id.':goal:kuwait']], [$arabic[0]->authority, [$arabic[0]->source['kind'], $arabic[0]->source['id']]]);
    }

    #[Test]
    public function two_that_contradict_each_other_are_both_told_with_their_days(): void
    {
        $me = $this->me($this->insider);
        $old = $this->kept($me, new ToKeep('fact', 'Delivery time of the supplier', 'Six weeks', observedOn: '2026-02-01'));
        $new = $this->kept($me, new ToKeep('observation', 'delivery time of the Supplier', 'It took nine weeks', observedOn: '2026-06-01'));
        $this->kept($me, new ToKeep('fact', 'Delivery time of the supplier', 'Two weeks', appliesTo: 'Bahrain', observedOn: '2026-01-01'));

        $told = $this->recalled($me, 'delivery time supplier', new RecallLimits(layers: ['company']));
        $byKey = array_column(array_map(static fn (Known $one): array => ['key' => $one->key, 'day' => $one->asOf, 'other' => $one->saysOtherwise], $told), null, 'key');

        $this->assertSame('2026-02-01', $byKey['knowledge:'.$old->id]['day']);
        $this->assertContains('knowledge:'.$new->id, $byKey['knowledge:'.$old->id]['other']);
        $this->assertContains('knowledge:'.$old->id, $byKey['knowledge:'.$new->id]['other']);
        // Where only one of them fits, neither is told alone.
        $this->assertSame([], $this->recalled($me, 'delivery time supplier', new RecallLimits(atMost: 1)));
    }

    #[Test]
    public function what_was_said_of_a_plan_says_that_the_plan_says_something_else_since(): void
    {
        $plan = $this->plan('Growth plan', 'Grow through own shops');
        $me = $this->me($this->insider);
        $summary = $this->kept($me, new ToKeep('observation', 'Summary of growth', 'Growth comes from shops, says the plan', ['kind' => 'plan', 'id' => $plan->id, 'title' => null]));
        $this->assertSame(['Growth plan', '1', [P::STRATEGY_VIEW]], [$summary->source_title, $summary->source_version, $summary->needs]);
        $this->assertNull(collect($this->recalled($me, 'growth'))->firstWhere('id', $summary->id)->outOfDate);

        $this->plan('Growth plan', 'Grow through partners', $plan);
        $told = $this->recalled($me, 'growth');

        $this->assertSame(['source', 'plan:'.$plan->id], [$told[0]->authority, $told[0]->key]);
        $this->assertStringContainsString('partners', $told[0]->text);
        $this->assertSame([Known::MOVED_ON, ['plan:'.$plan->id]], [$told[1]->outOfDate, $told[1]->saysOtherwise]);

        // Who may no longer open the plan is not told what was said of it either.
        $this->plan('Growth plan', 'Grow with less margin', $plan, [P::FINANCE_VIEW_PROFIT]);
        $this->assertSame([], $this->told($this->me($this->member), 'growth'));
    }

    #[Test]
    public function a_figure_somebody_noted_is_told_as_one_of_that_day_and_behind_all_that_holds(): void
    {
        $me = $this->me($this->insider);
        $this->kept($me, new ToKeep('observation', 'Cash', 'Cash covered two months', ['kind' => 'figure', 'id' => 'finance.cash', 'title' => null, 'on' => '2026-07-06']));
        $this->assertNull($this->recalled($me, 'cash')[0]->outOfDate);
        $this->travelTo('2026-07-07 08:00:00');
        $this->kept($me, new ToKeep('observation', 'Cash limit', 'The bank asks for one month of cash', observedOn: '2026-01-01'));

        $told = $this->recalled($me, 'cash');
        $this->assertSame([null, Known::FIGURES_OF_THEN], array_column($told, 'outOfDate'));
        $this->assertSame('2026-07-06', $told[1]->asOf);
    }

    #[Test]
    public function it_holds_through_its_last_day_on_the_clock_of_the_company(): void
    {
        // In Kuwait it is three hours later: the sixth ends at 21:00 UTC.
        $me = $this->me($this->insider);
        $this->kept($me, new ToKeep('instruction', 'Discounts', 'No discount this week', until: '2026-07-06'));
        $this->kept($me, new ToKeep('instruction', 'Discounts later', 'Discounts of ten from tomorrow', from: '2026-07-07'));

        $this->travelTo('2026-07-06 20:59:00');
        $this->assertSame(['No discount this week'], $this->told($me, 'discounts'));
        $this->travelTo('2026-07-06 21:01:00');
        $this->assertSame(['Discounts of ten from tomorrow'], $this->told($me, 'discounts'));
    }

    #[Test]
    public function the_lessons_and_decisions_of_the_company_are_read_where_they_live(): void
    {
        $this->unattended($this->ours, function (): void {
            $decision = StrategyDecision::query()->create(['legal_entity_id' => $this->ours->id, 'kind' => 'pricing', 'question' => 'Raise the price of soap', 'language' => 'en', 'severity' => 'low', 'state' => StrategyDecision::CLOSED, 'asked_by' => $this->owner->id, 'closed_on' => '2026-05-01', 'closed_note' => 'Done', 'needs' => []]);
            foreach ([['Soap buyers accept small steps', StrategyLesson::APPROVED, []], ['Soap is hopeless', StrategyLesson::PROPOSED, []], ['Soap earned less', StrategyLesson::APPROVED, [P::FINANCE_VIEW_PROFIT]]] as [$text, $state, $needs]) {
                StrategyLesson::query()->create(['legal_entity_id' => $this->ours->id, 'decision_id' => $decision->id, 'kind' => 'pricing', 'text' => $text, 'language' => 'en', 'state' => $state, 'written_by' => $this->owner->id, 'reviewed_by' => $this->owner->id, 'reviewed_at' => now(), 'needs' => $needs]);
            }
        });

        $this->assertEqualsCanonicalizing(['Soap buyers accept small steps', 'Soap earned less'], $this->told($this->me($this->insider), 'soap'));
        $this->assertSame(['Soap buyers accept small steps'], $this->told($this->me($this->member), 'soap'));
        $this->assertSame([], $this->told($this->me($this->insider, $this->twoBooksOffice), 'soap'));
        $this->assertSame(0, $this->pastTheDoors(static fn (): int => WorkforceKnowledge::query()->count()), 'it was copied');
    }

    #[Test]
    public function the_law_in_force_and_the_history_of_the_company_are_read_there_by_who_may_open_them(): void
    {
        $place = Jurisdiction::query()->create(['code' => 'ZZ', 'level' => 'country', 'country_code' => 'ZZ', 'name' => 'Invented place', 'name_ar' => 'مكان مخترع', 'coverage_status' => Jurisdiction::COVERAGE_UNKNOWN]);
        $rule = $this->approvedRule($place, RuleOutcome::RATE, ['rate' => '10', 'unit' => 'percent', 'tax' => 'vat'], key: 'vat.standard');
        $letter = $this->unattended($this->ours, function () use ($place): LegalCorrespondence {
            LegalEntity::query()->whereKey($this->ours->id)->update(['jurisdiction_id' => $place->id]);

            return LegalCorrespondence::query()->create(['legal_entity_id' => $this->ours->id, 'jurisdiction_id' => $place->id, 'direction' => 'incoming', 'classification' => 'information_request', 'subject' => 'Lease of the warehouse', 'subject_ar' => 'إيجار المستودع', 'received_on' => '2026-05-02', 'state' => 'received']);
        });
        $this->app->forgetScopedInstances();
        $me = $this->me($this->insider);

        [$law] = $this->recalled($me, 'fixture rule');
        $this->assertSame(['rule', 'source', '/legal/rules/versions/'.$rule->id, [P::LEGAL_VIEW]], [$law->source['kind'], $law->authority, $law->link, $law->restsOn]);
        $told = $this->recalled($me, 'warehouse lease');
        $this->assertSame([['history', '2026-05-02']], array_map(static fn (Known $one): array => [$one->source['kind'], $one->asOf], $told));

        // Noted from the letter, it costs what the letter costs.
        $noted = $this->kept($me, new ToKeep('observation', 'Warehouse', 'The owner wants an answer', ['kind' => 'history', 'id' => $told[0]->source['id'], 'title' => null]));
        $this->assertSame([P::LEGAL_VIEW, P::LEGAL_VIEW_SENSITIVE_PARTIES], $noted->needs);
        $this->assertCount(2, $this->recalled($me, 'warehouse'));
        $this->unattended($this->ours, static fn () => LegalCorrespondence::query()->whereKey($letter->id)->update(['subject' => 'Lease of the old warehouse']));
        $this->app->forgetScopedInstances();
        $this->assertSame(Known::MOVED_ON, collect($this->recalled($me, 'warehouse'))->firstWhere('id', $noted->id)->outOfDate);

        // Somebody who may read the law and not who a letter is about sees neither it nor what was made of it.
        $lawyer = $this->userWith([P::WORKFORCE_VIEW, P::LEGAL_VIEW], [$this->books['ours']->id]);
        $this->assertCount(1, $this->recalled($this->me($lawyer), 'fixture rule'));
        $this->assertSame([], $this->recalled($this->me($lawyer), 'warehouse'));

        foreach (['fixture rule', 'warehouse'] as $about) {
            $this->assertSame([], $this->recalled($this->me($this->member), $about), $about);
        }
    }

    #[Test]
    public function the_finished_work_of_an_employee_is_its_own_and_only_once_it_is_finished(): void
    {
        $analyst = $this->employ($this->oursOffice);
        $clerk = $this->employ($this->oursOffice);
        $this->order($this->oursOffice, $analyst, ['purpose' => 'Compare the freight quotes', 'stage' => 'completed', 'stage_at' => now()]);
        $this->order($this->oursOffice, $analyst, ['purpose' => 'Compare freight again', 'stage' => 'queued']);

        $this->assertSame(['Compare the freight quotes'], $this->told($this->through($analyst, $this->insider), 'freight'));
        $this->assertSame([], $this->told($this->through($clerk, $this->insider), 'freight'));
    }

    #[Test]
    public function an_employee_draws_on_what_its_terms_name_and_on_nothing_while_the_office_is_paused(): void
    {
        $this->profileOf($this->ours, [Section::GOALS => [self::says('goal:tea', ['name' => 'Sell more tea', 'name_ar' => 'بيع المزيد من الشاي'])]]);
        $this->kept($this->me($this->insider), new ToKeep('lesson', 'Tea', 'Tea sells in winter'));
        $all = $this->through($this->employ($this->oursOffice), $this->insider);

        $this->assertSame(['Sell more tea', 'Tea sells in winter'], $this->told($all, 'tea'));
        $this->assertSame(['Sell more tea'], $this->told($this->through($this->employ($this->oursOffice, ['sources' => ['profile']]), $this->insider), 'tea'));

        $this->putOffice($this->oursOffice, WorkforceOffice::PAUSED);
        $this->assertSame([], $this->told($all, 'tea'));
        $this->assertCount(2, $this->told($this->me($this->insider), 'tea'), 'a person still reads');
    }

    #[Test]
    public function every_recall_leaves_who_for_what_and_which_items_and_none_of_their_words(): void
    {
        $item = $this->kept($this->me($this->insider), new ToKeep('lesson', 'Packing', 'Glass goes in twice the paper'));
        $deployment = $this->employ($this->oursOffice);
        $order = $this->order($this->oursOffice, $deployment, ['stage' => 'queued']);
        $this->recalled(ActingFor::employee($deployment, $this->insider, $this->oursOffice, P::all(), $order), 'packing of glass');

        $left = $this->pastTheDoors(static fn (): array => WorkforceKnowledgeRead::query()->sole()->getAttributes());
        $this->assertSame([(int) $this->insider->id, (int) $deployment->id, (int) $order->id, 'recall', 'packing of glass', 1, ['knowledge:'.$item->id]],
            [$left['user_id'], $left['deployment_id'], $left['order_id'], $left['purpose'], $left['about'], $left['told'], json_decode($left['items'], true)]);
        $this->assertStringNotContainsString('twice the paper', (string) json_encode($left));
    }

    #[Test]
    public function it_brings_no_more_than_was_asked_for_and_leaves_room_beside_the_records(): void
    {
        $this->profileOf($this->ours, [Section::GOALS => array_map(static fn (int $n) => self::says('goal:'.$n, ['name' => 'Export goal '.$n, 'name_ar' => 'هدف '.$n]), range(1, 8))]);
        $this->kept($this->me($this->insider), new ToKeep('lesson', 'Export', 'Export papers take ten days'));

        $told = $this->recalled($this->me($this->insider), 'export', new RecallLimits(atMost: 3));
        $this->assertSame(['source', 'source', 'person'], array_column($told, 'authority'));
        $this->assertSame([], $this->recalled($this->me($this->insider), 'export', new RecallLimits(characters: 5)));
    }

    private function plan(string $name, string $summary, ?StrategyPlan $again = null, array $needs = []): StrategyPlan
    {
        return $this->unattended($this->ours, function () use ($name, $summary, $again, $needs): StrategyPlan {
            $plan = $again ?? StrategyPlan::query()->create(['legal_entity_id' => $this->ours->id, 'name' => $name, 'state' => 'draft', 'started_by' => $this->owner->id, 'needs' => []]);
            $again === null || StrategyPlanVersion::query()->where('strategy_plan_id', $plan->id)->update(['state' => StrategyPlanVersion::REPLACED]);
            StrategyPlanVersion::query()->create(['legal_entity_id' => $this->ours->id, 'strategy_plan_id' => $plan->id, 'version' => 1 + StrategyPlanVersion::query()->where('strategy_plan_id', $plan->id)->count(), 'state' => StrategyPlanVersion::IN_FORCE, 'origin' => StrategyPlanVersion::BY_A_PERSON, 'name' => $name, 'language' => 'en', 'summary' => $summary,
                'decided_by' => $this->owner->id, 'decided_at' => now(), 'submitted_by' => $this->owner->id, 'submitted_at' => now(), 'digest' => hash('sha256', $summary), 'needs' => $needs]);

            return $plan;
        });
    }
}
