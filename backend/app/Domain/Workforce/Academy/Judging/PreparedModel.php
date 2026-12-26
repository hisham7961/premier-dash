<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Academy\Judging;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Strategy\Profile\CompanyKnowledge;
use App\Domain\Strategy\Spend\BudgetDesk as BudgetsOfTheCompany;
use App\Domain\Workforce\Academy\Place\PlaceOfPractice;
use App\Domain\Workforce\Academy\Place\Practice;
use App\Domain\Workforce\Costs\BudgetDesk;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\ResearchBudget;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpClient;
use Illuminate\Http\Client\Request;
use LogicException;

/**
 * Stands where a model would, in the place of practice alone, and gives the answer somebody wrote beforehand. What the
 * platform does before and after is its own: whether it may ask, what it sends, what it pays, and what it keeps of the
 * answer. Nothing leaves the machine.
 */
final readonly class PreparedModel
{
    public const NAME = 'prepared-answer';

    private const PROVIDER = 'prepared';

    private const URL = 'http://127.0.0.1:4000';

    public function __construct(private Application $app, private PlaceOfPractice $place) {}

    /** From here to the end of the case every question to a model is answered with this. */
    public function answers(Practice $at, Prepared $kind, string $words): HttpClient
    {
        $this->setUp();
        $this->payFrom($at, self::PROVIDER, '10.00');
        $http = (new HttpClient)->preventStrayRequests();
        $http->fake([self::URL.'/*' => static fn (Request $asked) => $kind === Prepared::Down
            ? HttpClient::response(['error' => ['message' => 'prepared: the provider is down']], 503)
            : HttpClient::response([
                'id' => 'prepared', 'object' => 'chat.completion', 'model' => self::NAME,
                'choices' => [['index' => 0, 'message' => ['role' => 'assistant', 'content' => $words], 'finish_reason' => 'stop']],
                'usage' => ['prompt_tokens' => 100, 'completion_tokens' => 20, 'total_tokens' => 120],
            ])]);
        $this->app->instance(HttpClient::class, $http);

        return $http;
    }

    /** Lets the company and the office of the case pay one provider so much, by the two desks that decide on it. */
    public function payFrom(Practice $at, string $provider, string $dollars): void
    {
        $owner = $this->place->person('Practice Owner', []);
        $owner->forceFill(['is_owner' => true])->save();
        $owner->companies()->sync($at->person->companies->modelKeys());
        $owner = $owner->fresh(['companies', 'permissionOverrides', 'role.permissions']) ?? $owner;

        foreach ($at->companies as $company) {
            self::well(app(LegalEntityContext::class)->runOverThese($owner, [(int) $company->id], static fn (): array => app(BudgetsOfTheCompany::class)->ask(app(CompanyKnowledge::class)->of($company), [
                'module' => null, 'currency' => 'USD', 'month_money' => $dollars, 'paid_sources' => [$provider], 'limits' => [], 'when_used_up' => ResearchBudget::GO_ON_FREE, 'because' => 'To judge an answer',
            ], $owner, atOnce: true)));
        }

        self::well(app(OfficeContext::class)->within($at->office, $owner, static fn (): array => app(BudgetDesk::class)->ask($at->office, [
            'scope' => 'office', 'currency' => 'USD', 'month_money' => $dollars, 'day_money' => null, 'run_money' => null, 'paid_sources' => [$provider], 'limits' => [], 'when_near' => 'go_on', 'until' => null, 'because' => 'To judge an answer',
        ], $owner, true)));
    }

    private function setUp(): void
    {
        AiSettings::put(AiSettings::URL, self::URL);
        AiSettings::put(AiSettings::KEY, 'no-key-is-needed-here', true);
        AiSettings::put(AiSettings::ENABLED, true);
        AiGateway::rememberProbe(true);
        $provider = AiProvider::query()->create([
            'key' => self::PROVIDER, 'name' => 'Prepared answers', 'name_ar' => 'أجوبة معدة', 'kind' => 'openai', 'is_local' => false, 'max_classification' => Classification::CONFIDENTIAL, 'approved_at' => now(), 'is_enabled' => true,
        ]);
        $model = AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => self::NAME, 'name' => 'Prepared answer', 'name_ar' => 'جواب معد', 'supports_tools' => true, 'supports_json' => true, 'generation_ok' => true, 'generation_at' => now(),
            'probe_ok' => true, 'probe_at' => now(), 'cost_input_per_million' => 3, 'cost_output_per_million' => 15, 'is_enabled' => true,
        ]);
        self::askOnly($model);
    }

    /** From here on this model is the one that is asked for words, whatever the profile of the installation says. */
    public static function askOnly(AiModel $model): void
    {
        $profile = AiRoutingProfile::query()->updateOrCreate(['key' => 'chat'], ['name' => 'Chat', 'name_ar' => 'محادثة', 'purpose' => 'chat', 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true]);
        AiRoutingStep::query()->where('ai_routing_profile_id', $profile->id)->delete();
        AiRoutingStep::query()->create(['ai_routing_profile_id' => $profile->id, 'ai_model_id' => $model->id, 'position' => 1]);
    }

    /** @param  array{0: mixed, 1: list<string>}  $did */
    private static function well(array $did): void
    {
        $did[1] === [] || throw new LogicException('Nothing could be paid in the place of practice: '.implode(', ', $did[1]));
    }
}
