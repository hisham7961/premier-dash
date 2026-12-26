<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Costs;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\Router;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;
use App\Models\AiSpend;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceDeploymentVersion;
use App\Models\WorkforceOrder;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Context;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PaysForTheWorkforce;
use Tests\TestCase;

/** The models the terms of an employee name are the only ones it is answered by, whoever asks on its way and wherever. */
final class WhichModelsAnEmployeeMayUseTest extends TestCase
{
    use PaysForTheWorkforce;
    use RefreshDatabase;

    private AiModel $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheBooksOfCost();
        $this->other = $this->pricedModel('another');
        $this->budget($this->oursOffice, '10', ['paid_sources' => ['invented', 'another']]);
    }

    #[Test]
    public function no_money_is_held_for_a_model_its_terms_do_not_name_and_a_person_is_held_to_no_terms(): void
    {
        $narrow = $this->with(['policy' => 'balanced', 'allowed' => ['invented-model']]);
        $this->paid($this->employeeFor($this->oursOffice, $narrow), '0.10');
        self::assertSame(BudgetKeeper::ANOTHER_THAN_ITS_TERMS_NAME['en'], $this->refused(fn () => $this->held($this->employeeFor($this->oursOffice, $narrow), model: $this->other)));

        $none = $this->with(['policy' => 'none', 'allowed' => []]);
        self::assertSame(BudgetKeeper::ANOTHER_THAN_ITS_TERMS_NAME['en'], $this->refused(fn () => $this->held($this->employeeFor($this->oursOffice, $none))));

        $wide = $this->with(['policy' => 'balanced', 'allowed' => []]);
        $this->paid($this->employeeFor($this->oursOffice, $wide), '0.10', model: $this->other);
        $this->paid($this->employeeFor($this->oursOffice, null), '0.10', model: $this->other);
        self::assertSame(3, AiSpend::query()->count());
    }

    #[Test]
    public function terms_narrowed_since_hold_for_work_that_was_begun_before_and_terms_widened_since_do_not(): void
    {
        $layla = $this->with(['policy' => 'balanced', 'allowed' => ['another-model']]);
        $order = $this->order($this->oursOffice, $layla);
        $this->newTerms($layla, ['policy' => 'balanced', 'allowed' => ['invented-model', 'another-model']]);
        $begun = fn (WorkforceOrder $order) => $this->employeeFor($this->oursOffice, $layla->refresh(), $order);
        $this->refused(fn () => $this->held($begun($order)));
        $this->paid($begun($order), '0.10', model: $this->other);

        $this->newTerms($layla, ['policy' => 'balanced', 'allowed' => ['invented-model']]);
        $this->refused(fn () => $this->held($begun($order)));
        $this->refused(fn () => $this->held($begun($order), model: $this->other));
    }

    #[Test]
    public function a_provider_that_is_down_is_followed_by_the_next_model_its_terms_name_and_by_no_other(): void
    {
        $third = $this->pricedModel('third');
        $profile = AiRoutingProfile::query()->create(['key' => 'chat', 'name' => 'Chat', 'name_ar' => 'محادثة', 'purpose' => 'chat', 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true]);

        foreach ([$this->priced, $this->other, $third] as $at => $model) {
            $model->update(['supports_tools' => true]);
            $profile->steps()->create(['ai_model_id' => $model->id, 'position' => $at + 1]);
        }
        $layla = $this->employeeFor($this->oursOffice, $this->with(['policy' => 'balanced', 'allowed' => ['invented-model', 'third-model']]));
        $chosen = fn (): string => $this->atWork($layla, static fn (): string => (string) app(Router::class)->choose('chat', Classification::INTERNAL)->model->gateway_name);

        self::assertSame('invented-model', $chosen());
        $this->priced->provider->update(['is_enabled' => false]);
        self::assertSame('third-model', $chosen());
        self::assertSame('another-model', (string) app(Router::class)->choose('chat', Classification::INTERNAL)->model->gateway_name, 'Outside the workforce the profile decides as before.');

        $third->provider->update(['is_enabled' => false]);

        try {
            $chosen();
            self::fail('A model its terms do not name was chosen.');
        } catch (AiGatewayException $refused) {
            self::assertSame([AiFailure::NO_APPROVED_MODEL, BudgetKeeper::ANOTHER_THAN_ITS_TERMS_NAME['ar']], [$refused->failure, $refused->describe()['ar']]);
        }
    }

    #[Test]
    public function what_it_has_a_job_do_is_held_to_the_same_models(): void
    {
        config(['queue.default' => 'database']);
        $layla = $this->with(['policy' => 'balanced', 'allowed' => ['another-model']]);
        $this->atWork($this->employeeFor($this->oursOffice, $layla), function (): void {
            AsksOneModel::dispatch((int) $this->priced->id, (int) $this->insider->id);
            AsksOneModel::dispatch((int) $this->other->id, (int) $this->insider->id);
        });
        $this->app->forgetScopedInstances();
        Context::flush();
        // A worker ends itself above its limit of memory, which a long run of tests in one process passes.
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => PHP_INT_MAX]);

        self::assertSame([[(int) $this->other->id, (int) $layla->id]], AiSpend::query()->get()->map(static fn (AiSpend $one): array => [$one->ai_model_id, $one->workforce_deployment_id])->all());
    }

    /** @param  array{policy: string, allowed: list<string>}  $model */
    private function with(array $model): WorkforceDeployment
    {
        return $this->employ($this->oursOffice, ['model' => $model]);
    }

    /** @param  array{policy: string, allowed: list<string>}  $model */
    private function newTerms(WorkforceDeployment $employee, array $model): void
    {
        $this->pastTheDoors(function () use ($employee, $model): void {
            $next = WorkforceDeploymentVersion::query()->findOrFail($employee->version_id)->replicate();
            $next->forceFill(['number' => $next->number + 1, 'terms' => ['model' => $model], 'digest' => hash('sha256', (string) json_encode($model))])->save();
            $employee->forceFill(['version_id' => $next->id])->save();
        });
    }
}

final class AsksOneModel implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public function __construct(private readonly int $model, private readonly int $person) {}

    public function handle(BudgetKeeper $keeper): void
    {
        $keeper->settle($keeper->reserve(AiModel::query()->with('provider')->findOrFail($this->model), User::query()->findOrFail($this->person), 1_000, 0, 'workforce'), '0.01', 1_000, 0);
    }
}
