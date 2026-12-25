<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Staff;

use App\Domain\Access\Permissions as P;
use App\Domain\Workforce\Staff\RightsOfEmployees;
use App\Domain\Workforce\Staff\TemplateCatalogue;
use App\Domain\Workforce\Staff\Terms;
use App\Domain\Workforce\Staff\TermsCheck;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What an employee may do is checked before it is kept, whoever sends it, and read in one way. */
final class TermsTest extends TestCase
{
    use RefreshDatabase;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();

        $this->openTheOffices([P::WORKFORCE_STAFF]);
        $this->skillsAreThere();
    }

    #[Test]
    public function what_an_employee_may_never_be_given_is_refused_by_name(): void
    {
        $this->assertSame([], $this->wrongIn([]));

        foreach ([
            'term_not_known' => [['approves' => true], ['limits' => ['rows' => 3]]],
            'permission_is_for_people_only' => [
                ['permissions' => ['workforce.appoint']], ['permissions' => ['workforce.administer']], ['permissions' => ['workforce.stop']], ['permissions' => ['workforce.manage_budgets']],
                ['permissions' => ['strategy.approve']], ['permissions' => ['legal.approve']], ['permissions' => ['admin.manage_users']],
            ],
            'permission_not_known' => [['permissions' => ['everything.view']]],
            'a_secret_in_the_words' => [['instructions' => 'Use the password: Tr0ub4dor-invented'], ['duties' => [['en' => 'api_key=0123456789abcdef0123456789abcdef', 'ar' => 'مهمة']]]],
            'instructions_too_long' => [['instructions' => str_repeat('a', TermsCheck::MOST_INSTRUCTIONS + 1)]],
            'limit_out_of_bounds' => [['limits' => ['at_once' => 4]], ['limits' => ['pages' => 41]], ['limits' => ['tokens' => 200_001]], ['limits' => ['seconds' => -1]], ['limits' => ['depth' => '2']]],
            'budget_without_currency' => [['budget' => ['day' => '1.5']]],
            'budget_not_an_amount' => [['budget' => ['day' => '-1', 'currency' => 'KWD']], ['budget' => ['day' => 'a lot', 'currency' => 'KWD']]],
            'budget_out_of_order' => [['budget' => ['run' => '2', 'day' => '1', 'currency' => 'KWD']]],
            'begins_nothing_at_this_level' => [['level' => 2, 'may_begin' => ['open_task']], ['level' => 1, 'triggers' => ['sync_done']]],
            'trigger_not_understood' => [['level' => 2, 'triggers' => ['order.completed']], ['level' => 2, 'triggers' => [7]]],
            'act_not_known' => [['level' => 3, 'may_begin' => ['pay_somebody']]],
            'level_not_known' => [['level' => 5], ['level' => 0]],
            'sensitive_work_is_looked_at_by_a_person' => [['review' => ['sensitive' => 'checks']], ['review' => ['sensitive' => 'reviewer']]],
            'model_not_known' => [['model' => ['policy' => 'the_dearest']]],
            'schedule_not_understood' => [['level' => 2, 'schedules' => [['key' => 'daily', 'every' => 'minute', 'at' => '08:00', 'on' => null, 'skill' => 'financial_analysis']]]],
            'person_is_not_here' => [['results' => [['kind' => 'report', 'to' => $this->stranger->id]]]],
            'list_too_long' => [['duties' => array_fill(0, 60, ['en' => 'One more', 'ar' => 'مهمة أخرى'])], ['skills' => ['key' => 'financial_analysis']]],
        ] as $problem => $given) {
            foreach ($given as $terms) {
                $this->assertContains($problem, $this->wrongIn($terms), $problem.' '.json_encode($terms));
            }
        }
    }

    #[Test]
    public function a_brand_of_another_company_is_not_there_for_this_office(): void
    {
        $this->assertSame(['brand_is_not_here'], $this->wrongIn(['brands' => [999_999]]));
        $this->assertSame(['activity_not_known'], $this->wrongIn(['activities' => ['piracy']]));
    }

    #[Test]
    public function what_was_said_is_read_back_and_what_was_not_said_has_one_meaning(): void
    {
        $analyst = TemplateCatalogue::get('financial_analyst')->terms();
        $kept = $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(TermsCheck::class)->over([
            'level' => 3, 'may_begin' => ['open_task'], 'limits' => ['at_once' => 2], 'budget' => ['run' => '0.500', 'day' => '1.500', 'currency' => 'KWD'],
        ], $analyst, $this->oursOffice));
        $this->assertSame([], $kept[1]);
        $terms = Terms::read($kept[0]);

        $this->assertSame(3, $terms->level);
        $this->assertSame(['open_task'], $terms->mayBegin);
        $this->assertSame(2, $terms->limits['at_once']);
        // Nobody named these: they are those of the installation, and a budget nobody named is none.
        $this->assertSame(config('premier.workforce.ceilings.pages'), $terms->limits['pages']);
        $this->assertNull($terms->budget['month']);
        $this->assertSame('1.500', $terms->budget['day']);
        $this->assertSame($analyst['duties'], $terms->duties);

        // Lowered for the installation, it is lower for whoever was approved with more.
        config()->set('premier.workforce.ceilings.at_once', 1);
        $this->assertSame(1, Terms::read($kept[0])->limits['at_once']);

        $empty = Terms::read([]);
        $this->assertSame([1, [], [], []], [$empty->level, $empty->mayBegin, $empty->permissions, $empty->skills]);
    }

    #[Test]
    public function only_what_widens_an_employee_needs_its_tests_anew(): void
    {
        $before = TemplateCatalogue::get('financial_analyst')->terms();

        foreach ([['tone' => 'brief'], ['duties' => []], ['skills' => []], ['permissions' => []], ['limits' => ['at_once' => 1, 'pages' => 2]]] as $less) {
            $this->assertSame([], Terms::between($before, array_replace($before, $less))['material'], json_encode($less));
        }

        foreach ([
            'duties' => [['en' => 'Tell every figure in the first line', 'ar' => 'اذكر كل رقم في السطر الأول']], 'goals' => [['en' => 'More sales', 'ar' => 'مبيعات أكثر', 'measure' => null, 'target' => null]],
            'results' => [['kind' => 'report', 'to' => (int) $this->insider->id]], 'schedules' => [['key' => 'daily', 'every' => 'day', 'at' => '08:00', 'on' => null, 'skill' => null]],
            'training' => ['curriculum' => 'another_one', 'required' => []],
            'level' => 4, 'permissions' => [...$before['permissions'], P::LEGAL_VIEW], 'instructions' => 'Look at everything twice.', 'limits' => ['at_once' => 3], 'budget' => ['run' => '1', 'currency' => 'KWD'],
            'review' => ['routine' => 'checks', 'moderate' => 'checks', 'sensitive' => 'person'], 'escalate_to' => 'nobody', 'model' => ['policy' => 'careful'],
        ] as $key => $more) {
            $this->assertSame([$key], Terms::between($before, array_replace($before, [$key => $more]))['material'], $key);
        }
    }

    #[Test]
    public function every_permission_is_decided_to_be_for_people_or_for_employees_as_well(): void
    {
        $decided = [...RightsOfEmployees::MAY_HOLD, ...RightsOfEmployees::FOR_PEOPLE];
        $this->assertEqualsCanonicalizing(P::all(), $decided, 'Say in RightsOfEmployees whether an employee may hold it.');

        // To read how old the mirror is and what failed in it opens no act of an administrator.
        foreach (array_diff(RightsOfEmployees::MAY_HOLD, [P::ADMIN_VIEW_SYNC_HEALTH]) as $right) {
            $this->assertDoesNotMatchRegularExpression('/^admin\.|\.(?:approve|review_|record|administer|appoint|govern|stop|classify|manage_(?!jurisdictions|watchlists))/', $right);
        }

        foreach (RightsOfEmployees::FOR_PEOPLE as $right) {
            $this->assertContains('permission_is_for_people_only', $this->wrongIn(['permissions' => [$right]]), $right);
        }

        foreach (TemplateCatalogue::all() as $role) {
            $this->assertSame([], array_diff($role->terms()['permissions'], RightsOfEmployees::MAY_HOLD), $role->key);
        }
    }

    #[Test]
    public function an_amount_is_written_in_plain_digits_of_a_size_that_money_has(): void
    {
        $goal = static fn (string $target): array => ['goals' => [['en' => 'More', 'ar' => 'أكثر', 'measure' => TemplateCatalogue::get('financial_analyst')->measures()[0] ?? null, 'target' => $target]]];

        foreach (['1e3', '1e3000000', '1E9', '+5', '1234567890123', '1.1234567', '.5', "5\n", '٥'] as $not) {
            $this->assertContains('budget_not_an_amount', $this->wrongIn(['budget' => ['day' => $not, 'currency' => 'KWD']]), $not);
            $this->assertContains('target_not_a_number', $this->wrongIn($goal($not)), $not);
        }

        foreach (['0.250', '999999999999.999999', 12] as $is) {
            $this->assertSame([], $this->wrongIn(['budget' => ['day' => $is, 'currency' => 'KWD']]), (string) $is);
        }
    }

    /**
     * @param  array<string, mixed>  $given
     * @return list<string>
     */
    private function wrongIn(array $given): array
    {
        return $this->inOffice($this->oursOffice, $this->insider, fn (): array => app(TermsCheck::class)->over($given, TemplateCatalogue::get('financial_analyst')->terms(), $this->oursOffice)[1]);
    }
}
