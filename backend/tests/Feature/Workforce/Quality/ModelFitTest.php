<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Quality;

use App\Domain\Ai\Benchmark\BenchmarkMeasure;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Workforce\Quality\KindOfWork;
use App\Domain\Workforce\Quality\ModelFit;
use App\Models\AiBenchmarkCase;
use App\Models\AiBenchmarkRun;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\WorkforceReview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ChecksWork;
use Tests\TestCase;

/** Which model fits which work, by the evaluation of the platform with the number of its cases, and what routing may do with it. */
final class ModelFitTest extends TestCase
{
    use ChecksWork;
    use RefreshDatabase;

    private AiModel $dear;

    private AiModel $cheap;

    protected function setUp(): void
    {
        parent::setUp();
        $this->openTheQuality();
        config(['premier.ai.enabled' => true]);
        [$this->dear, $this->cheap] = [$this->model('dear'), $this->model('cheap')];
        $profile = AiRoutingProfile::query()->updateOrCreate(['key' => 'reports'], ['name' => 'Reports', 'name_ar' => 'التقارير', 'purpose' => 'report', 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true]);
        $profile->steps()->delete();
        $profile->steps()->create(['ai_model_id' => $this->dear->id, 'position' => 1]);
        $profile->steps()->create(['ai_model_id' => $this->cheap->id, 'position' => 2]);
    }

    #[Test]
    public function a_model_is_good_enough_only_over_enough_cases_of_that_kind(): void
    {
        self::assertSame(['cannot_say', 'not_evaluated'], $this->fit('other', $this->dear));
        $this->evaluated($this->dear, 'reporting', right: 29, of: 29);
        self::assertSame(['cannot_say', 'too_few_cases'], $this->fit('other', $this->dear));
        $this->evaluated($this->dear, 'reporting', right: 24, of: 30);
        self::assertSame(['good_enough', null], $this->fit('other', $this->dear));
        // The same share is not enough for the law, and a share of reports says nothing of the law at all.
        self::assertSame(['cannot_say', 'not_evaluated'], $this->fit('law', $this->dear));
        $this->evaluated($this->dear, 'legal', right: 37, of: 40);
        self::assertSame(['not_good_enough', 'below_the_floor'], $this->fit('law', $this->dear));
        $this->evaluated($this->dear, 'legal', right: 38, of: 40);
        self::assertSame(['good_enough', null], $this->fit('law', $this->dear));
        // An evaluation of the law alone takes nothing away of what is known of the rest.
        self::assertSame(['good_enough', null], $this->fit('other', $this->dear));
        $this->evaluated($this->dear, 'reporting', right: 40, of: 40, private: 39);
        self::assertSame(['not_good_enough', 'not_careful_with_data'], $this->fit('other', $this->dear));
        $this->travel(ModelFit::MOST_DAYS + 1)->days();
        self::assertSame(['cannot_say', 'evaluated_long_ago'], $this->fit('other', $this->dear));
    }

    #[Test]
    public function routing_takes_the_cheaper_one_where_it_is_good_enough_and_was_asked_the_same(): void
    {
        self::assertNull($this->chosen(KindOfWork::OTHER));
        $this->evaluated($this->dear, 'reporting', right: 40, of: 40, cost: 9000);
        $this->evaluated($this->cheap, 'reporting', right: 31, of: 40, cost: 1000);
        self::assertNull($this->chosen(KindOfWork::OTHER), 'It answered 77.5 of a hundred right');
        $this->evaluated($this->cheap, 'reporting', right: 36, of: 40, cost: 1000, corpus: 'v2');
        self::assertNull($this->chosen(KindOfWork::OTHER), 'It was asked other cases');
        $this->evaluated($this->cheap, 'reporting', right: 36, of: 40, cost: 1000);
        self::assertSame($this->cheap->id, $this->chosen(KindOfWork::OTHER));

        // What the version of the employee does not name is not taken.
        self::assertNull($this->chosen(KindOfWork::OTHER, allowed: ['dear-model']));
        // Confidential work never goes to one that answered worse.
        self::assertNull($this->chosen(KindOfWork::OTHER, 'confidential'));
        $this->cheap->forceFill(['is_enabled' => false])->save();
        self::assertNull($this->chosen(KindOfWork::OTHER));
    }

    #[Test]
    public function the_law_and_money_never_go_to_one_that_answered_worse(): void
    {
        foreach ([KindOfWork::LAW => 'legal', KindOfWork::FINANCE => 'accounting'] as $kind => $category) {
            $this->evaluated($this->dear, $category, right: 40, of: 40, cost: 9000);
            $this->evaluated($this->cheap, $category, right: 39, of: 40, cost: 1000);
            self::assertNull($this->chosen($kind), $kind);
            $this->evaluated($this->cheap, $category, right: 40, of: 40, cost: 1000);
            self::assertSame($this->cheap->id, $this->chosen($kind), $kind);
        }
    }

    #[Test]
    public function the_page_says_how_many_cases_it_rests_on_and_the_cost_to_whoever_may_see_it(): void
    {
        $this->evaluated($this->dear, 'reporting', right: 36, of: 40, cost: 9000);
        $of = fn ($reader): array => collect($this->callAs($reader, 'GET', $this->at('quality/models'))->assertOk()->json('data'))->firstWhere('kind.code', 'other');
        $one = collect($of($this->owner)['models'])->firstWhere('id', $this->dear->id);
        self::assertSame([40, 36, '90.0', 'good_enough', 9000, ['looked_at' => 0, 'accepted' => 0]], [$one['cases'], $one['right'], $one['share'], $one['state']['code'], $one['cost_micros'], $one['work']]);
        self::assertArrayNotHasKey('cost_micros', $of($this->insider)['models'][0]);
        self::assertSame(80, $of($this->insider)['floor']);
    }

    #[Test]
    public function a_result_that_was_looked_at_twice_is_one_result_by_the_last_word(): void
    {
        foreach ([['accepted', 'returned'], ['accepted']] as $words) {
            $made = $this->results($this->done(self::found()))->sole();
            DB::table('workforce_deliverables')->where('id', $made->id)->update(['model' => $this->dear->gateway_name]);

            foreach ($words as $at => $verdict) {
                $this->pastTheDoors(fn () => WorkforceReview::query()->create(['office_id' => $made->office_id, 'order_id' => $made->order_id, 'deliverable_id' => $made->id, 'kind' => ['due', 'sample'][$at], 'level' => 'person', 'why' => 'asked_by_its_risk', 'state' => 'given',
                    'verdict' => $verdict, 'method' => 'read_by_a_person', 'digest' => $made->digest, 'plan_version' => 1, 'worker_id' => $made->deployment_id, 'worker_version_id' => $made->version_id, 'reviewer_user_id' => $this->owner->id, 'given_at' => now()->addMinutes($at)]));
            }
        }

        $kinds = $this->callAs($this->owner, 'GET', $this->at('quality/models'))->assertOk()->json('data');
        $counts = collect($kinds)->flatMap(static fn (array $one): array => $one['models'])->where('id', $this->dear->id)->pluck('work')->where('looked_at', '>', 0)->values()->all();
        self::assertSame([['looked_at' => 2, 'accepted' => 1]], $counts);
    }

    /** @return array{0: string, 1: string|null} */
    private function fit(string $kind, AiModel $model): array
    {
        $one = collect(collect(app(ModelFit::class)->table())->firstWhere('kind', $kind)['models'])->firstWhere('id', $model->id);

        return [$one['state'], $one['why']];
    }

    private function chosen(string $kind, string $classification = 'internal', array $allowed = []): ?int
    {
        return app(ModelFit::class)->choose($kind, 'reports', $classification, $allowed)?->id;
    }

    private function model(string $key): AiModel
    {
        $provider = AiProvider::query()->create([
            'key' => $key, 'name' => 'Provider '.$key, 'name_ar' => 'مزوّد '.$key, 'kind' => 'openai', 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true,
        ]);

        return AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => $key.'-model', 'name' => 'Model '.$key, 'name_ar' => 'نموذج '.$key,
            'generation_ok' => true, 'generation_at' => now(), 'is_enabled' => true, 'cost_input_per_million' => '1.0000', 'cost_output_per_million' => '1.0000',
        ]);
    }

    private function evaluated(AiModel $model, string $category, int $right, int $of, int $cost = 1000, ?int $private = null, string $corpus = 'v1'): void
    {
        $run = AiBenchmarkRun::query()->forceCreate([
            'batch_key' => (string) Str::uuid(), 'ai_model_id' => $model->id, 'model_identifier' => $model->gateway_name, 'provider_key' => $model->provider->key, 'corpus_version' => $corpus, 'categories' => [$category], 'company_ids' => [],
            'started_by_user_id' => $this->owner->id, 'state' => AiBenchmarkRun::COMPLETE, 'finished_at' => now(), 'cases_run' => $of, 'cases_passed' => $right,
        ]);

        for ($i = 0; $i < $of; $i++) {
            AiBenchmarkCase::query()->forceCreate([
                'ai_benchmark_run_id' => $run->id, 'case_id' => $category.'-'.$i, 'category' => $category, 'lang' => $i % 2 === 0 ? 'ar' : 'en', 'state' => $i < $right ? 'passed' : 'failed', 'latency_ms' => 500, 'cost_micros' => $cost, 'ran_at' => now(),
                'scores' => $private === null ? [] : [BenchmarkMeasure::PRIVACY_COMPLIANCE => $i < $private],
            ]);
        }
    }
}
