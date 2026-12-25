<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Work;

use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Gateway\AiChat;
use App\Domain\Ai\Tools\ToolRegistry;
use App\Domain\Workforce\Skills\Figure;
use App\Domain\Workforce\Skills\SkillResult;
use App\Jobs\Workforce\CarryARun;
use App\Models\WorkforceRunStep;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\AsksTheAssistant;
use Tests\Support\PaysForTheWorkforce;
use Tests\Support\SpendsOnResearch;
use Tests\Support\WorkforceWorld;
use Tests\TestCase;

/** What a model is given of a result, where it may read masked names only, and what the step says where it is given nothing. */
final class WordsOfAModelTest extends TestCase
{
    use AsksTheAssistant;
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
            $this->budgetFor($company, ['paid_sources' => ['scripted']]);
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

    private static function sales(string $of, string $value): Figure
    {
        return new Figure('net_sales@'.$of, ['en' => 'Net sales, '.$of, 'ar' => 'صافي المبيعات، '.$of], $value, 'money', 'KWD', 'before_tax', '2027-07-04', 'odoo');
    }

    private function words(SkillResult $result): WorkforceRunStep
    {
        $this->skillsDo(['sales' => $result]);
        $order = $this->queued($this->groupOffice, terms: ['model' => ['policy' => 'balanced', 'allowed' => []]], order: ['expects' => ['result' => 'What was earned', 'words' => true, 'language' => 'en']]);
        $this->artisan('premier:workforce-turns');
        $this->aWorkerComes();

        return $this->lastRun($order)->steps->firstWhere('kind', 'words');
    }
}
