<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Plans;

use App\Domain\Workforce\Contracts\Playbooks;
use App\Domain\Workforce\Plans\PlanCheck;
use App\Domain\Workforce\Work\Methods;
use App\Domain\Workforce\Work\PlanStep;
use App\Models\WorkforcePlan;
use App\Models\WorkforceProject;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\ProjectsInAnOffice;
use Tests\TestCase;

/** A kind of work has its risk and whoever decides on it wherever it is done: in a playbook, alone, or put into another plan. */
final class RiskOfAStepTest extends TestCase
{
    use ProjectsInAnOffice;
    use RefreshDatabase;

    public function test_legal_work_asked_for_alone_is_reviewed_and_decided_on_as_in_its_playbook(): void
    {
        $this->openTheProjects();
        $this->hire($this->rolesOf('compliance_health'), but: ['may_begin' => ['plan_work']]);
        $tax = $this->planned('What is our tax position', ['reviewer' => 'u'.$this->owner->id]);
        self::assertSame([['tax_position', 'moderate', $this->owner->id]], array_map(static fn (PlanStep $one): array => [$one->method, $one->risk, $one->reviewer], $tax->steps));
        self::assertSame('legal', $tax->understood['decides']);
        self::assertSame('person', $this->askFor('Check our risk register', ['reviewer' => 'u'.$this->owner->id])->decides);

        // The Chief of Staff may begin what is routine, and this is not.
        $project = $this->askFor('What is our tax position', ['reviewer' => 'u'.$this->owner->id], begins: true);
        self::assertSame([WorkforceProject::PROPOSED, WorkforcePlan::PROPOSED, 'legal', 'moderate'], [$project->state, $this->plan($project)->state, $project->decides, $project->risk]);
        self::assertSame([], $this->does('accept', $project, number: 1));
        self::assertSame([WorkforceProject::TO_DECIDE, 'lies_approval'], [($project = $this->workersCome($project))->state, $project->why]);
    }

    public function test_a_step_that_is_added_is_taken_for_no_less_than_its_kind_and_may_be_taken_for_more(): void
    {
        $this->openTheProjects();
        $this->hire(array_values(array_unique([...$this->rolesOf('quality_of_data'), 'tax_monitor'])));

        foreach ([[['risk' => 'routine'], 'moderate'], [[], 'moderate'], [['risk' => 'sensitive'], 'sensitive']] as [$said, $risk]) {
            $draft = $this->planned('How is our data quality?', ['reviewer' => 'u'.$this->owner->id, 'add' => [['key' => 'tax', 'method' => 'tax_position'] + $said]]);
            self::assertSame([$risk, 'legal'], [array_find($draft->steps, static fn (PlanStep $one): bool => $one->key === 'tax')->risk, $draft->understood['decides']]);
        }
    }

    public function test_no_plan_and_no_playbook_puts_the_risk_of_a_kind_of_work_down(): void
    {
        $step = new PlanStep('tax', ['en' => 'Tax', 'ar' => 'ضريبة'], null, role: 'tax_monitor', method: 'tax_position');
        self::assertSame(['risk_is_put_too_low'], app(PlanCheck::class)->problems([$step]));
        self::assertSame([], app(PlanCheck::class)->problems([$step->with(['risk' => 'moderate'])]));

        foreach (app(Playbooks::class)->all() as $book) {
            self::assertSame([], app(PlanCheck::class)->problems($book->steps), $book->key);
        }

        // Whatever belongs to the legal department is no routine work.
        foreach (['health_of_compliance', 'licences_and_papers', 'legal_question', 'search_for_the_law', 'tax_position', 'papers_for_a_filing', 'review_of_a_contract', 'draft_of_a_contract', 'rules_for_a_product', 'rules_of_a_country'] as $key) {
            self::assertSame(['moderate', 'legal'], [Methods::all()[$key]->risk, Methods::all()[$key]->decides], $key);
        }
    }
}
