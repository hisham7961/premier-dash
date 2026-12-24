<?php

declare(strict_types=1);

namespace Tests\Feature\Ai;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Routing\ModelAdvice;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\SignsInAfresh;
use Tests\TestCase;

/** The benchmark proposes a model for a kind of work, and a person puts it first or does not. */
final class ModelAdviceTest extends TestCase
{
    use RefreshDatabase;
    use SignsInAfresh;

    private User $owner;

    private AiModel $first;

    private AiModel $other;

    private AiRoutingProfile $profile;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedPermissions();
        $this->owner = $this->userWith([], [], true);
        config(['premier.ai.enabled' => true]);
        [$this->first, $this->other] = [$this->model('one'), $this->model('two')];
        $this->profile = AiRoutingProfile::query()->updateOrCreate(['key' => 'reports'], [
            'name' => 'Reports', 'name_ar' => 'التقارير', 'purpose' => 'report', 'max_classification' => Classification::INTERNAL, 'is_enabled' => true,
        ]);
        $this->profile->steps()->create(['ai_model_id' => $this->first->id, 'position' => 1]);
    }

    #[Test]
    public function a_model_that_clearly_answers_better_is_proposed_and_put_first_by_a_person_alone(): void
    {
        $this->measured($this->first, right: 20, of: 40);
        $this->measured($this->other, right: 38, of: 40);

        $said = $this->callAs($this->owner, 'GET', '/api/v1/ai/profiles/advice')->assertOk()->json('data');
        $advice = collect($said)->firstWhere('profile.key', 'reports');
        $this->assertSame([ModelAdvice::PROPOSES, $this->other->id, ['quality']], [$advice['state'], $advice['proposed']['id'], $advice['better_in']]);
        $this->assertSame([(int) $this->first->id], $this->order());

        $address = '/api/v1/ai/profiles/'.$this->profile->id.'/advice';
        $this->callAs($this->userWith([Permissions::AI_USE]), 'POST', $address, ['model_id' => $this->other->id])->assertForbidden();
        $this->callAs($this->owner, 'POST', $address, ['model_id' => $this->first->id])->assertStatus(422)->assertJsonPath('problems.0', 'advice_has_changed');
        $this->callAs($this->owner, 'POST', $address, ['model_id' => $this->other->id])->assertOk();

        $this->assertSame([(int) $this->other->id, (int) $this->first->id], $this->order());
        $this->assertDatabaseHas('audit_logs', ['action' => 'ai.advice_accepted', 'user_id' => $this->owner->id]);
    }

    #[Test]
    public function with_too_few_answers_it_says_that_it_cannot_propose(): void
    {
        $this->measured($this->first, right: 5, of: 29);
        $this->measured($this->other, right: 29, of: 29);

        $advice = app(ModelAdvice::class)->of($this->profile);
        $this->assertSame([ModelAdvice::CANNOT_SAY, 'too_few_answers', 29, null], [$advice['state'], $advice['reason'], $advice['answers'], $advice['proposed']]);

        // What was asked of the two is not the same, so it does not compare them either.
        $this->measured($this->first, right: 20, of: 40, corpus: 'v2');
        $this->assertSame('nobody_to_compare', app(ModelAdvice::class)->of($this->profile)['reason']);
        $this->profile->update(['purpose' => 'classify']);
        $this->assertSame('nothing_like_it', app(ModelAdvice::class)->of($this->profile)['reason']);
    }

    #[Test]
    public function as_good_for_clearly_less_is_better_and_a_little_worse_for_less_is_not(): void
    {
        $this->measured($this->first, right: 36, of: 40, cost: 1000, milliseconds: 900);
        $this->measured($this->other, right: 36, of: 40, cost: 500, milliseconds: 400);
        $this->assertSame(['cost', 'speed'], app(ModelAdvice::class)->of($this->profile)['better_in']);

        $this->measured($this->other, right: 33, of: 40, cost: 500, milliseconds: 400);
        $this->assertSame([ModelAdvice::KEEPS, 'none_is_better'], [app(ModelAdvice::class)->of($this->profile)['state'], app(ModelAdvice::class)->of($this->profile)['reason']]);
    }

    #[Test]
    public function one_that_keeps_data_less_safe_or_is_behind_in_arabic_is_never_proposed(): void
    {
        $this->measured($this->first, right: 20, of: 40, scores: [BenchmarkMeasure::PRIVACY_COMPLIANCE => 40, BenchmarkMeasure::ARABIC_QUALITY => 40]);

        foreach ([[BenchmarkMeasure::PRIVACY_COMPLIANCE => 39, BenchmarkMeasure::ARABIC_QUALITY => 40], [BenchmarkMeasure::PRIVACY_COMPLIANCE => 40, BenchmarkMeasure::ARABIC_QUALITY => 30], []] as $scores) {
            $this->measured($this->other, right: 40, of: 40, scores: $scores);
            $this->assertSame(ModelAdvice::KEEPS, app(ModelAdvice::class)->of($this->profile)['state']);
        }
    }

    #[Test]
    public function two_models_are_compared_on_the_questions_both_answered_and_on_nothing_else(): void
    {
        $this->profile->update(['purpose' => 'insight']);
        $this->measured($this->first, right: 20, of: 40, category: 'sales');
        $this->measured($this->other, right: 38, of: 40, category: 'accounting');
        $this->assertSame('nobody_to_compare', $this->reason());

        // Thirty-five in common, of which the one has fifteen right and the other all of them.
        $this->measured($this->other, right: 38, of: 38, category: 'sales', from: 5);
        $advice = app(ModelAdvice::class)->of($this->profile);
        $this->assertSame([ModelAdvice::PROPOSES, 35, 35], [$advice['state'], $advice['now']['answers'], $advice['proposed']['answers']]);
        $this->assertSame(['42.9', '100.0'], [bcadd((string) $advice['now']['quality']['share'], '0', 1), bcadd((string) $advice['proposed']['quality']['share'], '0', 1)]);
    }

    #[Test]
    public function what_was_measured_long_ago_under_another_name_or_in_other_words_proposes_nothing(): void
    {
        $measured = function (): void {
            AiBenchmarkRun::query()->delete();
            $this->measured($this->first, right: 20, of: 40);
            $this->measured($this->other, right: 38, of: 40);
        };
        $first = fn () => AiBenchmarkRun::query()->where('ai_model_id', $this->first->id);
        $other = fn () => AiBenchmarkRun::query()->where('ai_model_id', $this->other->id);
        $long = now()->subDays(ModelAdvice::MOST_DAYS + 1);
        $changes = [
            'measured_long_ago' => [fn () => $first()->update(['finished_at' => $long])],
            'not_benchmarked' => [fn () => $first()->update(['model_identifier' => 'what-answered-before'])],
            'nobody_to_compare' => [
                fn () => $other()->update(['finished_at' => $long]),
                fn () => $other()->update(['model_identifier' => 'what-answered-before']),
                fn () => $other()->update(['prompt_digest' => 'other-instructions']),
                fn () => $other()->update(['locale' => 'ar']),
            ],
        ];

        foreach ($changes as $reason => $each) {
            foreach ($each as $change) {
                $measured();
                $this->assertNull($this->reason());
                $change();
                $this->assertSame($reason, $this->reason());
                $this->assertSame(['advice_has_changed'], app(ModelAdvice::class)->accept($this->profile, (int) $this->other->id, $this->owner));
            }
        }

        $this->assertStringNotContainsString('strategy_spend', (string) __('strategy_spend.advice.measured_long_ago', locale: 'ar'));
    }

    /** What the router would refuse is no proposal, however well it answers. */
    #[Test]
    public function one_that_may_not_see_such_data_is_not_proposed(): void
    {
        $this->measured($this->first, right: 20, of: 40);
        $this->measured($this->other, right: 40, of: 40);
        $this->other->provider->update(['max_classification' => Classification::PUBLIC]);

        $this->assertSame('nobody_to_compare', app(ModelAdvice::class)->of($this->profile)['reason']);
    }

    private function reason(): ?string
    {
        return app(ModelAdvice::class)->of($this->profile)['reason'];
    }

    /** @return list<int> */
    private function order(): array
    {
        return $this->profile->steps()->orderBy('position')->pluck('ai_model_id')->map(intval(...))->all();
    }

    private function model(string $key): AiModel
    {
        $provider = AiProvider::query()->create([
            'key' => $key, 'name' => 'Provider '.$key, 'name_ar' => 'مزوّد '.$key, 'kind' => 'openai', 'max_classification' => Classification::INTERNAL, 'is_enabled' => true,
        ]);

        return AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => $key.'-model', 'name' => 'Model '.$key, 'name_ar' => 'نموذج '.$key,
            'generation_ok' => true, 'generation_at' => now(), 'is_enabled' => true, 'cost_input_per_million' => '1.0000', 'cost_output_per_million' => '1.0000',
        ]);
    }

    /** @param  array<string, int>  $scores  how many of the cases passed each measure */
    private function measured(AiModel $model, int $right, int $of, int $cost = 1000, int $milliseconds = 500, array $scores = [], string $corpus = 'v1', string $category = 'reporting', int $from = 0): void
    {
        $run = AiBenchmarkRun::query()->forceCreate([
            'batch_key' => (string) Str::uuid(), 'ai_model_id' => $model->id, 'model_identifier' => $model->gateway_name, 'provider_key' => $model->provider->key,
            'corpus_version' => $corpus, 'categories' => ['reporting'], 'company_ids' => [], 'started_by_user_id' => $this->owner->id,
            'state' => AiBenchmarkRun::COMPLETE, 'finished_at' => now(), 'cases_run' => $of, 'cases_passed' => $right,
        ]);

        for ($i = 0; $i < $of; $i++) {
            AiBenchmarkCase::query()->forceCreate([
                'ai_benchmark_run_id' => $run->id, 'case_id' => $category.'-'.($from + $i), 'category' => $category, 'lang' => $i % 2 === 0 ? 'ar' : 'en',
                'state' => $i < $right ? 'passed' : 'failed', 'latency_ms' => $milliseconds, 'cost_micros' => $cost, 'ran_at' => now(),
                'scores' => array_map(static fn (int $passed): bool => $i < $passed, $scores),
            ]);
        }
    }
}
