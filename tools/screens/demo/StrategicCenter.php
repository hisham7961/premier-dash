<?php

declare(strict_types=1);

/*
 * What the sections `s_*.php` have in common: the companies of the strategic center, its people, the
 * days it has lived through, and a world outside that is answered on this machine.
 *
 * A section says on which day somebody does what, and the days are lived in their order once all of them
 * have spoken. After what people did, the work nobody has to ask for is done as the clock would have it
 * done, by the same command. So a price has a history, and a decision an outcome that was measured.
 *
 * NOTHING LEAVES THIS MACHINE. Every public page is read over a way out that ends at a program here,
 * which knows the invented sites of `site()` and answers 404 for any other. A search is answered with
 * their addresses, and a model by a script.
 */

use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;

require_once __DIR__.'/InventedDays.php';

final class StrategicCenter
{
    use InventedDays;

    private static ?self $one = null;

    /** The company that has everything, and the one whose center was turned on yesterday. */
    public LegalEntity $ours;

    public LegalEntity $new;

    /** Somebody who writes and may not approve. */
    public User $preparer;

    /** Somebody who only looks, and sees no margins, no law and no people. */
    public User $onlooker;

    /** Somebody who may do everything but ask the assistant. */
    public User $silent;

    /** What a section keeps for another: `rival.tirazel`, `plan.growth`. @var array<string, mixed> */
    public array $kept = [];

    public static function in(LegalDemoWorld $world): self
    {
        return self::$one ??= new self($world);
    }

    private function __construct(public readonly LegalDemoWorld $world)
    {
        $this->theDaysBeginAt(CarbonImmutable::now('Asia/Kuwait')->startOfDay());
        $this->ours = $world->entities['trading'];
        $this->new = $world->entities['emirates'];
        $world->afterwards[] = fn () => $this->live();
    }

    /**
     * Something a person does at the address they do it at, having just typed their password.
     *
     * @param  array<string, mixed>  $body
     * @return array<string, mixed>
     */
    public function say(User $who, string $how, string $where, array $body = [], ?LegalEntity $company = null): array
    {
        return $this->askAt($who, $how, str_starts_with($where, '/') ? $where : '/strategy/companies/'.($company ?? $this->ours)->id.'/'.$where, $body)['data'] ?? [];
    }

    /** Work about one company that a job does, with nobody at the screen. */
    public function unattended(Closure $work, ?LegalEntity $company = null): mixed
    {
        return app(LegalEntityContext::class)->runOnly((int) ($company ?? $this->ours)->id, $work);
    }

    private function live(): void
    {
        $this->liveTheDays(function (): void {
            $this->captureModel();
            $this->people();
        });
    }

    private function workNobodyAsksFor(): void
    {
        app()->forgetScopedInstances();
        Artisan::call('premier:strategy-turns');
    }

    private function people(): void
    {
        $all = array_keys(P::catalogue());
        $but = static fn (string ...$not): array => array_values(array_diff($all, $not));
        $companies = [(int) $this->ours->id, (int) $this->new->id];
        $this->preparer = $this->world->person('Example analyst who prepares', 'strategy.analyst@example.test', $but(P::STRATEGY_APPROVE, P::STRATEGY_ADMINISTER));
        $this->silent = $this->world->person('Example buyer without the assistant', 'strategy.buyer@example.test', $but(P::STRATEGY_USE_AI, P::AI_USE));
        $this->onlooker = $this->world->person('Example onlooker', 'strategy.onlooker@example.test', [
            P::DASHBOARD_VIEW, P::STRATEGY_VIEW, P::STRATEGY_VIEW_SOURCES, P::SALES_VIEW, P::PRODUCTS_VIEW, P::INVENTORY_VIEW,
        ]);

        foreach (['preparer', 'silent', 'onlooker'] as $who) {
            $this->{$who}->legalEntities()->sync($companies);
            $this->world->tokens[$who] = $this->world->token($this->{$who});
        }
    }

    private function captureModel(): void
    {
        AiSettings::put(AiSettings::URL, 'http://127.0.0.1:4000');
        AiSettings::put(AiSettings::KEY, 'sk-example-capture-model', true);
        AiSettings::put(AiSettings::ENABLED, true);
        $provider = AiProvider::query()->create([
            'key' => 'capture', 'name' => 'Capture provider', 'name_ar' => 'مزوّد تجريبي', 'kind' => 'openai', 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true,
        ]);
        $model = AiModel::query()->create([
            'ai_provider_id' => $provider->id, 'gateway_name' => 'capture-model', 'name' => 'Capture model', 'name_ar' => 'نموذج تجريبي', 'generation_ok' => true, 'generation_at' => now(),
            'is_enabled' => true, 'cost_input_per_million' => '3.0000', 'cost_output_per_million' => '15.0000', 'supports_tools' => true, 'supports_web_search' => false,
        ]);

        foreach (AiRoutingProfile::PURPOSES as $purpose) {
            $profile = AiRoutingProfile::query()->create([
                'key' => $purpose, 'name' => ucfirst($purpose), 'name_ar' => 'نموذج واحد', 'purpose' => $purpose, 'max_classification' => Classification::CONFIDENTIAL, 'is_enabled' => true,
            ]);
            AiRoutingStep::query()->create(['ai_routing_profile_id' => $profile->id, 'ai_model_id' => $model->id, 'position' => 1]);
        }

        AiBudget::query()->create(['scope' => AiBudget::GLOBAL, 'period' => AiBudget::MONTHLY, 'limit_usd' => '25', 'is_enabled' => true]);
    }
}
