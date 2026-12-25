<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use App\Jobs\Workforce\CarryARun;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;
use App\Models\AiSpend;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceRunStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\EvaluatesModels;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\SpendsOnResearch;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What a model is given of a result, where it may read masked names only, and what the step says where it is given nothing. */
final class WordsOfAModelTest extends TestCase
{
    use AsksTheAssistant;
    use EvaluatesModels;
    use PaysForTheWorkforce;
    use RefreshDatabase;
    use SpendsOnResearch;
    use WorkforceWorld;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheOffices([P::WORKFORCE_ASSIGN]);
        $this->checksSay(true);
        $this->reviewsAreKept();
        Queue::fake([CarryARun::class]);
        $this->switchTheAssistantOn();

        foreach ([$this->ours, $this->twoBooks] as $company) {
            $this->budgetFor($company, ['paid_sources' => ['scripted', 'cheap']]);
        }

        foreach ([P::AI_USE, P::WORKFORCE_USE_AI] as $one) {
            $this->insider->permissionOverrides()->syncWithoutDetaching([DB::table('permissions')->where('key', $one)->value('id') => ['granted' => true]]);
        }

        $this->answererWith(array_map($this->modelSays(...), array_fill(0, 3, 'Both stand well.')), app(ToolRegistry::class));
        $this->instance(AiChat::class, new AiChat($this->gateway));
    }

    #[Test]
    public function no_company_of_the_office_and_nobody_a_finding_names_leaves_in_clear(): void
    {
        $this->budget($this->groupOffice, '100.00', ['paid_sources' => ['scripted']]);
        [$one, $two] = [(string) $this->ours->displayName('en'), (string) $this->twoBooks->displayName('en')];
        $step = $this->words(new SkillResult(SkillResult::DONE, figures: [self::sales($one, '10.000'), self::sales($two, '20.000')], findings: [
            ['key' => 'late', 'words' => ['en' => 'Invented Customer owes the most.', 'ar' => 'Invented Customer'], 'severity' => 'urgent', 'rests_on' => []],
        ]));
        self::assertSame('done', $step->state, (string) $step->why);

        $sent = (string) json_encode($this->sentToTheModel(), JSON_UNESCAPED_UNICODE);
        self::assertStringContainsString('Net sales', $sent);

        foreach ([$one, $two, 'Invented Customer'] as $name) {
            self::assertStringNotContainsString($name, $sent);
        }
    }

    #[Test]
    public function what_the_words_cost_is_paid_by_the_employee_their_department_and_the_work(): void
    {
        $this->budget($this->groupOffice, '100.00', ['paid_sources' => ['scripted']]);
        $step = $this->words(new SkillResult(SkillResult::DONE, figures: [self::sales('Any', '10.000')]));
        self::assertSame('done', $step->state, (string) $step->why);

        $run = $step->run()->withoutGlobalScopes()->sole();
        $paid = AiSpend::query()->where('workforce_run_id', $run->id)->sole();
        self::assertSame(
            [(int) $run->order_id, (int) $run->deployment_id, (int) WorkforceDeployment::query()->withoutGlobalScopes()->findOrFail($run->deployment_id)->department_id],
            [(int) $paid->workforce_order_id, (int) $paid->workforce_deployment_id, (int) $paid->workforce_department_id],
        );
    }

    #[Test]
    public function where_only_names_could_be_told_no_model_is_asked_and_the_step_says_so(): void
    {
        $this->budget($this->groupOffice, '100.00', ['paid_sources' => ['scripted']]);
        $step = $this->words(new SkillResult(SkillResult::DONE, findings: [['key' => 'late', 'words' => ['en' => 'Invented Customer owes the most.', 'ar' => 'Invented Customer'], 'severity' => 'urgent', 'rests_on' => []]]));
        self::assertSame(['skipped', 'its_names_may_not_leave', 0], [$step->state, $step->why, count($this->sentToTheModel())]);
    }

    #[Test]
    public function without_a_budget_the_step_names_the_budget(): void
    {
        $step = $this->words(new SkillResult(SkillResult::DONE, figures: [self::sales('Any', '10.000')]));
        self::assertSame(['skipped', 'budget', 0], [$step->state, $step->why, count($this->sentToTheModel())]);
    }

    #[Test]
    public function the_words_are_asked_of_the_cheaper_model_that_was_shown_to_be_good_enough(): void
    {
        $this->budget($this->groupOffice, '100.00', ['paid_sources' => ['scripted', 'cheap']]);
        [$first, $cheap] = [AiModel::query()->sole(), $this->model('cheap')];
        $cheap->provider->forceFill(['approved_at' => now()])->save();
        $cheap->forceFill(['supports_tools' => true, 'supports_json' => true])->save();
        AiRoutingProfile::query()->where('key', 'chat')->sole()->steps()->create(['ai_model_id' => $cheap->id, 'position' => 2]);
        $asked = function (array $allowed = []): string {
            $step = $this->words(new SkillResult(SkillResult::DONE, figures: [self::sales('Any', '10.000')]), $allowed);
            self::assertSame('done', $step->state, (string) $step->why);

            return (string) last($this->sentToTheModel())['model'];
        };

        self::assertSame('test-model', $asked(), 'Nobody evaluated the cheaper one');
        $this->evaluated($first, 'reporting', right: 36, of: 40, cost: 9000);
        $this->evaluated($cheap, 'reporting', right: 36, of: 40, cost: 1000);
        self::assertSame('cheap-model', $asked());
        // What the version of the employee does not name is not taken, however cheap.
        self::assertSame('test-model', $asked(['test-model']));
    }

    private static function sales(string $of, string $value): Figure
    {
        return new Figure('net_sales@'.$of, ['en' => 'Net sales, '.$of, 'ar' => 'صافي المبيعات، '.$of], $value, 'money', 'KWD', 'before_tax', '2027-07-04', 'odoo');
    }

    /** @param  list<string>  $allowed */
    private function words(SkillResult $result, array $allowed = []): WorkforceRunStep
    {
        $this->skillsDo(['sales' => $result]);
        $order = $this->queued($this->groupOffice, terms: ['model' => ['policy' => 'balanced', 'allowed' => $allowed]], order: ['expects' => ['result' => 'What was earned', 'words' => true, 'language' => 'en']]);
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();

        return $this->lastRun($order)->steps->firstWhere('kind', 'words');
    }
}
