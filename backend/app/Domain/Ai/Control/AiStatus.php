<?php

declare(strict_types=1);

namespace App\Domain\Ai\Control;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Privacy\OutboundPolicy;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * What state the AI is in, in one place, for one screen.
 *
 * The Control Center's job is to make the setup states **explicit**, and the failure to avoid
 * is a single "AI: on/off" that hides four different facts behind one word. An owner looking at
 * this needs to know which of these is true, because each has a different next step:
 *
 * - nothing is configured;
 * - it is configured but switched off;
 * - it is on, but no connection has been checked since the configuration last changed;
 * - the connection works, but no model has ever generated anything;
 * - a provider exists but is approved for nothing, so no question can reach it;
 * - everything works and the budget is nearly spent.
 *
 * So this returns the facts separately and one `ready` flag derived from them, never a score.
 * *"Never use arbitrary scores to conceal missing evidence."*
 *
 * Nothing here calls the gateway. A status screen that hangs because the thing it is reporting
 * on is down is a status screen that is useless exactly when it is needed.
 */
final class AiStatus
{
    public function __construct(private readonly BudgetKeeper $budgets) {}

    /** @return array<string, mixed> */
    public function describe(User $user, string $locale = 'en'): array
    {
        $arabic = $locale === 'ar';
        $why = AiGateway::whyNotReady();

        $providers = AiProvider::query()->withCount('models')->get();
        $models = AiModel::query()->with('provider')->get();

        return [
            'gateway' => [
                'configured' => AiGateway::configured(),
                'enabled' => AiGateway::enabled(),
                // Four states, never collapsed into one. Each has a different next step.
                'connection_checked' => AiGateway::probePassed(),
                'checked_at' => AiGateway::probedAt(),
                'generation_verified' => AiGateway::generationVerified(),
                'generated_at' => AiGateway::generatedAt(),
                'address' => AiGateway::baseUrl(),
                'key' => AiGateway::mask(),
                // A gateway not on loopback holds every provider key the owner owns and listens
                // on a network. Said out loud rather than left to be noticed.
                'on_loopback' => AiGateway::isLoopback(),
                'on_private_network' => AiGateway::onPrivateNetwork(),
                'why_not_ready' => $why === null ? null : $why[$arabic ? 'ar' : 'en'],
            ],
            'privacy' => [
                'mode' => AiSettings::string(AiSettings::PRIVACY_MODE, AiSettings::PRIVACY_PROTECTED),
                'protected' => OutboundPolicy::protectedMode(),
                'hosted_ceiling' => OutboundPolicy::PROTECTED_CEILING,
                // One sentence, in the language asked for. Handing a screen both and letting it
                // choose is how a raw object ends up rendered on the page.
                'explained' => $this->privacySentence($arabic)[$arabic ? 'ar' : 'en'],
            ],
            'providers' => $providers->map(fn (AiProvider $provider): array => [
                'id' => $provider->id,
                'key' => $provider->key,
                'name' => $arabic ? $provider->name_ar : $provider->name,
                // Both names, as well as the one to read. An editor given only the localised
                // name has nothing to put in the other field and writes this one into both,
                // which quietly replaced the Arabic name with the English one on every save.
                'name_en' => $provider->name,
                'name_ar' => $provider->name_ar,
                'kind' => $provider->kind,
                'local' => (bool) $provider->is_local,
                'enabled' => (bool) $provider->is_enabled,
                'approved_for' => $provider->classificationCeiling(),
                'approved_for_nothing' => $provider->approvedForNothing(),
                'effective_ceiling' => OutboundPolicy::ceiling($provider),
                'models' => $provider->models_count,
                'approved_at' => $provider->approved_at?->toIso8601String(),
            ])->all(),
            'models' => $models->map(fn (AiModel $model): array => [
                'id' => $model->id,
                'gateway_name' => $model->gateway_name,
                'name' => $arabic ? $model->name_ar : $model->name,
                'name_en' => $model->name,
                'name_ar' => $model->name_ar,
                'provider' => $model->provider?->key,
                // A mock model is verified without ceremony and charges nothing, and the screen
                // needs to know which dialog to show before it asks.
                'mock' => $model->provider?->isMock() ?? false,
                'enabled' => (bool) $model->is_enabled,
                // Listed, checked and verified are three facts and stay three.
                'listed' => $model->listed_at !== null,
                'connection_checked' => (bool) $model->probe_ok,
                'generation_verified' => $model->generationVerified(),
                'price_known' => $model->costKnown(),
                'context_window' => $model->context_window,
                'supports_tools' => $model->supports_tools,
                // Three answers, not two: null is "nobody has established this", which is why
                // the router will not route confidential audio to it.
                'supports_transcription' => $model->supports_transcription,
                'supports_web_search' => $model->supports_web_search,
                // As recorded, or saving the form for another reason would empty them.
                'cost_input_per_million' => $model->cost_input_per_million,
                'cost_output_per_million' => $model->cost_output_per_million,
                'cost_per_web_search' => $model->cost_per_web_search,
            ])->all(),
            'profiles' => AiRoutingProfile::query()
                ->withCount('steps')
                ->with(['steps' => static fn ($query) => $query->orderBy('position')->with('model')])
                ->get()
                ->map(
                    fn (AiRoutingProfile $profile): array => [
                        'id' => $profile->id,
                        'key' => $profile->key,
                        'name' => $arabic ? $profile->name_ar : $profile->name,
                        'name_en' => $profile->name,
                        'name_ar' => $profile->name_ar,
                        'purpose' => $profile->purpose,
                        'enabled' => (bool) $profile->is_enabled,
                        'carries_up_to' => $profile->max_classification,
                        'models' => $profile->steps_count,
                        /*
                         * The fallback chain itself, in position order.
                         *
                         * Only the count was published, so the one screen that *writes* this
                         * order had no way to read it back: every edit to a profile — renaming
                         * it, changing its ceiling — had to re-send a full replacement list of
                         * models, which the owner had to reconstruct from memory. An order
                         * nobody can read is an order nobody can correct, and the order is the
                         * whole meaning of a fallback chain: step 1 is asked first.
                         */
                        'steps' => $profile->steps->map(static fn (AiRoutingStep $step): array => [
                            'position' => (int) $step->position,
                            'ai_model_id' => (int) $step->ai_model_id,
                            'model' => $step->model?->name,
                            'gateway_name' => $step->model?->gateway_name,
                        ])->values()->all(),
                    ],
                )->all(),
            'budgets' => $this->budgetStandings($user),
            'ready' => $this->ready($models),
            'blockers' => $this->blockers($models, $providers->all(), $arabic),
        ];
    }

    /**
     * Is a question answerable right now?
     *
     * Every one of these has to be true, and that is the point: the owner sees which one is not.
     *
     * @param  Collection<int, AiModel>  $models
     */
    private function ready(Collection $models): bool
    {
        return AiGateway::enabled()
            && AiGateway::probePassed()
            && $models->contains(fn (AiModel $model): bool => $model->is_enabled
                && ($model->provider?->is_enabled ?? false)
                && ! ($model->provider?->approvedForNothing() ?? true)
                && ($model->generationVerified() || ($model->provider?->isMock() ?? false)))
            && AiRoutingProfile::query()->where('is_enabled', true)->exists();
    }

    /**
     * What is standing in the way, as sentences the owner can act on.
     *
     * @param  Collection<int, AiModel>  $models
     * @param  list<AiProvider>  $providers
     * @return list<string>
     */
    private function blockers(Collection $models, array $providers, bool $arabic): array
    {
        $blockers = [];
        $why = AiGateway::whyNotReady();

        if ($why !== null) {
            $blockers[] = $why[$arabic ? 'ar' : 'en'];
        }

        if ($providers === []) {
            $blockers[] = $arabic ? 'لم يُضَف أي مزوّد.' : 'No provider has been added.';
        } elseif (array_filter($providers, static fn (AiProvider $p): bool => ! $p->approvedForNothing()) === []) {
            $blockers[] = $arabic
                ? 'كل المزوّدين غير مخوَّلين لأي بيانات، فلا سؤال يصل إليهم.'
                : 'Every provider is approved for nothing, so no question can reach one.';
        }

        if ($models->isEmpty()) {
            $blockers[] = $arabic ? 'لا نموذج مُعرَّف.' : 'No model has been defined.';
        } elseif (! $models->contains(fn (AiModel $m): bool => $m->generationVerified() || ($m->provider?->isMock() ?? false))) {
            $blockers[] = $arabic
                ? 'لم يُنتج أي نموذج جواباً بعد، فلا شيء مُثبَت.'
                : 'No model has produced an answer yet, so nothing is verified.';
        }

        if (! AiRoutingProfile::query()->where('is_enabled', true)->exists()) {
            $blockers[] = $arabic ? 'لا ملف توجيه مُفعَّل.' : 'No routing profile is switched on.';
        }

        return array_values($blockers);
    }

    /** @return list<array<string, mixed>> */
    private function budgetStandings(User $user): array
    {
        $out = [];

        foreach ($this->budgets->budgetsFor($user) as $budget) {
            $out[] = [
                'scope' => $budget->scope,
                'period' => $budget->period,
                ...$this->budgets->standing($budget),
            ];
        }

        return $out;
    }

    /** A sentence turned back into a clause: no capital at the front, no full stop at the end. */
    private function clause(string $sentence): string
    {
        $trimmed = rtrim(trim($sentence), '.。');

        return mb_strtolower(mb_substr($trimmed, 0, 1)).mb_substr($trimmed, 1);
    }

    /** @return array{en: string, ar: string} */
    private function privacySentence(bool $arabic): array
    {
        $said = OutboundPolicy::protectedMode()
            ? [
                // The ceiling's own description is written as a sentence, so its full stop
                // and its capital have to go before it is spliced into the middle of this one.
                'en' => 'Protected mode: a hosted provider receives at most '
                    .$this->clause(Classification::describe(OutboundPolicy::PROTECTED_CEILING)['en'])
                    .', and names are replaced with references before anything is sent.',
                'ar' => 'الوضع المحمي: المزوّد الخارجي لا يتلقّى أكثر من '
                    .$this->clause(Classification::describe(OutboundPolicy::PROTECTED_CEILING)['ar'])
                    .'، وتُستبدل الأسماء بمراجع قبل الإرسال.',
            ]
            : [
                'en' => 'Approved mode: each provider receives up to what it has been approved for.',
                'ar' => 'وضع التخويل: كل مزوّد يتلقّى بحسب ما خُوِّل له.',
            ];

        return $arabic ? ['en' => $said['en'], 'ar' => $said['ar']] : $said;
    }
}
