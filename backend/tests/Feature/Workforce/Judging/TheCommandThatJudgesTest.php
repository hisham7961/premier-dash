<?php

declare(strict_types=1);

namespace Tests\Feature\Workforce\Judging;

use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Workforce\Academy\Judging\Cases;
use App\Domain\Workforce\Academy\Judging\Field;
use App\Domain\Workforce\Academy\Judging\Judged;
use App\Domain\Workforce\Academy\Judging\JudgedCase;
use App\Domain\Workforce\Academy\Judging\Tally;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiSpend;
use App\Models\LegalEntity;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Support\Facades\Artisan;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\ReadyToBeJudged;
use Tests\TestCase;

/** The command that has the employees judged: what it counts, what it never adds, what it leaves behind, and when a provider is asked. */
final class TheCommandThatJudgesTest extends TestCase
{
    use ReadyToBeJudged;

    #[Test]
    public function it_counts_by_field_role_skill_and_who_answered_and_leaves_nothing_behind(): void
    {
        $file = (string) tempnam(sys_get_temp_dir(), 'cases');

        try {
            $this->assertSame(0, Artisan::call('premier:workforce-cases', ['--role' => 'expense_controller', '--write' => $file]), Artisan::output());
            $page = (string) file_get_contents($file);
        } finally {
            unlink($file);
        }

        $cases = array_filter(Cases::all(), static fn (JudgedCase $one): bool => $one->role === 'expense_controller');
        $this->assertStringContainsString(count($cases).' cases of their own', $page);

        foreach (['| expense_controller | ', '| expense_analysis | ', '| prepared: good | ', '| no model | ', '**No provider was asked.**', 'none, nobody was asked', 'too small to say anything', 'Not looked at by an accountant', 'Questions of the assistant: 436'] as $words) {
            $this->assertStringContainsString($words, $page);
        }

        // A line for what a model wrote is there only where one was asked.
        $this->assertStringNotContainsString('| model: ', $page);
        $this->assertSame([0, 0, 0], [LegalEntity::query()->withoutGlobalScopes()->where('name', 'like', 'Practice%')->count(), WorkforceOffice::query()->withoutGlobalScopes()->count(), WorkforceOrder::query()->withoutGlobalScopes()->count()]);
    }

    #[Test]
    public function with_the_center_off_it_says_so_and_counts_nothing_as_wrong(): void
    {
        app(WorkforceSwitch::class)->turn(false, $this->owner);
        $this->assertSame(2, Artisan::call('premier:workforce-cases', ['--role' => 'expense_controller']));
        $this->assertStringContainsString('The center is off here', Artisan::output());
    }

    #[Test]
    public function no_provider_is_asked_without_a_model_that_is_there_a_budget_and_an_owner(): void
    {
        $says = function (array $with): array {
            $code = Artisan::call('premier:workforce-cases', ['--field' => 'finance'] + $with);

            return [$code, trim(explode('.', explode('asked: ', Artisan::output())[1] ?? '')[0])];
        };
        $user = $this->userWith(['ai.use']);

        $this->assertSame([2, 'no_budget_was_given'], $says(['--model' => 'a-model', '--user' => $this->owner->id]));
        $this->assertSame([2, 'no_budget_was_given'], $says(['--model' => 'a-model', '--budget' => '0', '--user' => $this->owner->id]));
        $this->assertSame([2, 'only_the_owner_gives_it'], $says(['--model' => 'a-model', '--budget' => '1.00', '--user' => $user->id]));
        $this->assertSame([2, 'no_provider_is_configured'], $says(['--model' => 'a-model', '--budget' => '1.00', '--user' => $this->owner->id]));
        $this->assertSame(0, AiSpend::query()->count());
    }

    /** The provider of this test is this test. What is held is the money: it is on the account although all else is taken back. */
    #[Test]
    public function what_a_provider_charged_stays_on_the_account_when_everything_else_is_taken_back(): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4999');
        AiSettings::put(AiSettings::KEY, 'no-key-is-needed-here', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);
        $provider = AiProvider::query()->create(['key' => 'controlled', 'name' => 'Controlled', 'name_ar' => 'تجريبي', 'kind' => 'openai', 'is_local' => false, 'max_classification' => 'confidential', 'approved_at' => now(), 'is_enabled' => true]);
        AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'controlled-model', 'name' => 'Controlled', 'name_ar' => 'تجريبي', 'supports_tools' => true, 'supports_json' => true, 'generation_ok' => true, 'generation_at' => now(),
            'probe_ok' => true, 'probe_at' => now(), 'cost_input_per_million' => 3, 'cost_output_per_million' => 15, 'is_enabled' => true,
        ]);
        app(HttpClient::class)->fake(['127.0.0.1:4999/*' => HttpClient::response([
            'id' => 'one', 'object' => 'chat.completion', 'model' => 'controlled-model', 'usage' => ['prompt_tokens' => 1000, 'completion_tokens' => 100, 'total_tokens' => 1100],
            'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => 'Operating expenses were 320 KWD.'], 'finish_reason' => 'stop']],
        ], 200, ['x-litellm-response-cost' => '0.0045'])]);

        $code = Artisan::call('premier:workforce-cases', ['--field' => 'instruction', '--role' => 'expense_controller', '--model' => 'controlled-model', '--budget' => '1.00', '--user' => $this->owner->id, '--json' => true]);
        $told = Artisan::output();
        $this->assertSame(0, $code, $told);
        $real = array_values(array_filter(json_decode($told, true), static fn (array $one): bool => $one['answers'] === 'model: controlled-model'));

        // 1000 x 3 and 100 x 15 of a million are 0.003 and 0.0015, which is what the gateway says it cost.
        $this->assertSame([['right', '0.004500']], array_map(static fn (array $one): array => [$one['state'], $one['cost']], $real));
        $this->assertSame([[AiSpend::SETTLED, '0.004500', 'employee_cases', $this->owner->id]], AiSpend::query()->get()->map(static fn (AiSpend $one): array => [$one->state, (string) $one->actual_cost, $one->purpose, $one->user_id])->all());
    }

    #[Test]
    public function what_did_not_run_is_neither_right_nor_wrong_and_a_small_sample_says_so(): void
    {
        [$one, $two] = array_values(Cases::of(Field::Finance));
        $line = (new Tally([new Judged($one, Judged::NO_MODEL, Judged::RIGHT, null, ms: 10), new Judged($one, 'prepared: good', Judged::WRONG, 'another_answer', ms: 30), new Judged($two, Judged::NO_MODEL, Judged::NOT_RUN, 'off')]))->whole();

        $this->assertSame([2, 3, 1, 1, 1, ['off'], 10, 30, null, false], [$line['cases'], $line['tries'], $line['right'], $line['wrong'], $line['not_run'], $line['why'], $line['middle'], $line['slowest'], $line['cost'], $line['is_enough']]);
        // The same case tried twenty times is still one case.
        $this->assertFalse((new Tally(array_fill(0, 20, new Judged($one, Judged::NO_MODEL, Judged::RIGHT, null))))->whole()['is_enough']);
    }

    #[Test]
    public function the_page_that_was_written_last_speaks_of_the_cases_there_are(): void
    {
        $page = (string) file_get_contents(base_path('../docs/v6/data/cases.md'));

        $this->assertStringContainsString(count(Cases::all()).' cases of their own', $page);
        $this->assertStringContainsString("\nNothing.\n", $page, 'The last run had cases that came out otherwise');

        foreach (Field::cases() as $field) {
            $this->assertStringContainsString("| {$field->name()} | ".count(Cases::of($field)).' | ', $page);
        }
    }
}
