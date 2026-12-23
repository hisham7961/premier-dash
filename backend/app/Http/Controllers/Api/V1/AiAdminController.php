<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\AuditLogger;
use App\Domain\Ai\Control\AiStatus;
use App\Domain\Ai\Control\GatewayProbe;
use App\Domain\Ai\Gateway\AiGateway;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Gateway\AiSettings;
use App\Domain\Ai\Privacy\Classification;
use App\Domain\Ai\Verification\ModelVerifier;
use App\Domain\Support\Redactor;
use App\Http\Controllers\Controller;
use App\Models\AiBudget;
use App\Models\AiModel;
use App\Models\AiProvider;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Configuring the AI Core. Everything here is behind `ai.manage` and stays on the web.
 *
 * The brief grants exactly one exception to full mobile parity — *"administrative secrets may
 * remain web-only"* — and a gateway key is the clearest case of one. So the mobile app reads
 * `/ai/status` and nothing in this file.
 *
 * Two rules run through all of it.
 *
 * **Nothing is on until the owner turns it on.** A provider arrives approved for nothing, a
 * model arrives disabled and unverified, a profile arrives switched off. Discovery adds names,
 * never permissions.
 *
 * **A paid call needs saying so out loud.** Verifying that a model can actually generate costs
 * the owner money at a provider, so the request carries an explicit authorisation and the
 * audit trail records who gave it. *"Require explicit owner authorization before actual paid
 * generation tests."*
 */
class AiAdminController extends Controller
{
    public function __construct(
        private readonly AiStatus $status,
        private readonly GatewayProbe $probe,
        private readonly ModelVerifier $verifier,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * Save the gateway's address, key and switch.
     *
     * The key is write-only: it goes in here and comes back only as a mask. Changing either the
     * address or the key invalidates both ticks, because the fingerprint they were earned
     * against no longer matches — a gateway that answered yesterday is not evidence about the
     * one configured today.
     */
    public function saveGateway(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'max:255', 'url'],
            // Absent leaves the stored key alone, so an owner can change the address without
            // retyping a secret. An empty string clears it.
            'key' => ['sometimes', 'nullable', 'string', 'max:512'],
            'enabled' => ['required', 'boolean'],
            'timeout_connect' => ['nullable', 'integer', 'min:1', 'max:30'],
            'timeout_read' => ['nullable', 'integer', 'min:1', 'max:300'],
        ]);

        $url = rtrim(trim($validated['url']), '/');

        // Refused here rather than at the first call, so the owner finds out while they are
        // looking at the field and not an hour later from a failed answer.
        $destination = AiGateway::mayCallFrom($url, $url.'/health/liveliness');

        if (! $destination['ok']) {
            $arabic = (string) __($destination['why'], locale: 'ar');

            return response()->json([
                'message' => 'That address cannot be used: '.$destination['why'].'.',
                'message_ar' => 'لا يمكن استخدام هذا العنوان: '.$arabic.'.',
                'errors' => ['url' => [app()->getLocale() === 'ar' ? $arabic : $destination['why']]],
            ], 422);
        }

        $before = ['url' => AiGateway::baseUrl(), 'enabled' => AiGateway::enabled()];

        AiSettings::put(AiSettings::URL, $url, userId: $request->user()?->id);

        if (array_key_exists('key', $validated)) {
            AiSettings::put(AiSettings::KEY, (string) $validated['key'], true, $request->user()?->id);
        }

        AiSettings::put(AiSettings::ENABLED, $validated['enabled'], userId: $request->user()?->id);

        foreach (['timeout_connect' => AiSettings::CONNECT_TIMEOUT, 'timeout_read' => AiSettings::READ_TIMEOUT] as $field => $key) {
            if (($validated[$field] ?? null) !== null) {
                AiSettings::put($key, (int) $validated[$field], userId: $request->user()?->id);
            }
        }

        // The audit entry records that the key changed, never what it changed to.
        $this->audit->log('ai.gateway_configured', null, [
            'before' => $before,
            'after' => ['url' => $url, 'enabled' => $validated['enabled']],
            'key_changed' => array_key_exists('key', $validated),
        ]);

        return $this->describe($request);
    }

    /** Which data a hosted provider may receive at all. Protected is the default and the floor. */
    public function savePrivacy(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'mode' => ['required', Rule::in([AiSettings::PRIVACY_PROTECTED, AiSettings::PRIVACY_APPROVED])],
        ]);

        $before = AiSettings::string(AiSettings::PRIVACY_MODE, AiSettings::PRIVACY_PROTECTED);
        AiSettings::put(AiSettings::PRIVACY_MODE, $validated['mode'], userId: $request->user()?->id);

        $this->audit->log('ai.privacy_mode_changed', null, [
            'before' => $before,
            'after' => $validated['mode'],
        ]);

        return $this->describe($request);
    }

    /**
     * Check that the gateway answers.
     *
     * Free: it asks LiteLLM about itself and reaches no provider. A failure is reported as what
     * it is — refused destination, unreachable, wrong key, an error from the gateway — because
     * each has a different fix.
     */
    public function probeGateway(Request $request): JsonResponse
    {
        $answer = $this->probe->health();

        $this->audit->log('ai.gateway_probed', null, [
            'ok' => $answer['ok'],
            'status' => $answer['status'],
            'version' => $answer['version'],
        ]);

        return response()->json([
            'data' => [
                'ok' => $answer['ok'],
                'status' => $answer['status'],
                'gateway_version' => $answer['version'],
                'why' => $answer['why'],
                'checked_at' => AiGateway::probedAt(),
            ],
            'meta' => ['note' => $answer['ok']
                ? 'The gateway answers. No model has been verified by this check.'
                : null],
        ], $answer['ok'] ? 200 : 502);
    }

    /**
     * Record the models the gateway lists, under a provider the owner names.
     *
     * Every model recorded this way is **listed** and nothing else: disabled, unverified,
     * unpriced. A catalogue entry is a claim by a provider, not evidence.
     */
    public function discoverModels(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'provider' => ['required', 'string', 'exists:ai_providers,key'],
        ]);

        $provider = AiProvider::query()->where('key', $validated['provider'])->firstOrFail();

        try {
            $names = $this->probe->catalogue();
        } catch (AiGatewayException $e) {
            return response()->json([
                'message' => $e->describe()['en'],
                'message_ar' => $e->describe()['ar'],
                'data' => ['failure' => $e->failure, 'detail' => Redactor::string($e->getMessage())],
            ], 502);
        }

        $added = [];

        foreach ($names as $name) {
            $model = AiModel::query()->firstOrNew([
                'ai_provider_id' => $provider->id,
                'gateway_name' => $name,
            ]);

            $wasNew = ! $model->exists;

            $model->fill([
                'name' => $model->name ?? $name,
                'name_ar' => $model->name_ar ?? $name,
                'listed_at' => now(),
            ])->save();

            if ($wasNew) {
                $added[] = $name;
            }
        }

        $this->audit->log('ai.models_discovered', $provider, [
            'listed' => $names,
            'added' => $added,
        ]);

        return response()->json([
            'data' => ['listed' => $names, 'added' => $added],
            'meta' => ['note' => 'Listed only. A model appearing in a catalogue has not been '
                .'verified, is not enabled, and has no price recorded.'],
        ]);
    }

    /** Add a provider, or change what it is approved to receive. */
    public function saveProvider(Request $request, ?AiProvider $provider = null): JsonResponse
    {
        $validated = $request->validate([
            'key' => [
                $provider === null ? 'required' : 'prohibited',
                'string', 'max:64', 'regex:/^[a-z0-9_-]+$/',
                Rule::unique('ai_providers', 'key'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'name_ar' => ['required', 'string', 'max:120'],
            'kind' => ['required', Rule::in(['openai', 'anthropic', 'gemini', 'deepseek', 'openai_compatible', 'ollama', 'mock'])],
            'is_local' => ['required', 'boolean'],
            'max_classification' => ['required', Rule::in(Classification::ceilings())],
            'is_enabled' => ['required', 'boolean'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $provider ??= new AiProvider;
        $before = $provider->getAttributes();
        $raising = Classification::exceeds(
            $validated['max_classification'],
            $provider->exists ? $provider->classificationCeiling() : Classification::NONE,
        );

        $provider->fill($validated);

        // Approving a provider for something is a decision with a name and a date against it.
        if ($raising) {
            $provider->approved_at = now();
            $provider->approved_by = $request->user()?->id;
        }

        $provider->save();

        $this->audit->log('ai.provider_saved', $provider, [
            'before' => $before,
            'after' => $provider->getAttributes(),
            'ceiling_raised' => $raising,
        ]);

        return $this->describe($request);
    }

    /**
     * Change what is recorded about one model.
     *
     * Prices and capabilities are **nullable on purpose**: null means nobody has established
     * the figure, which is different from zero and different from no. An unpriced model is
     * refused under a budget rather than treated as free.
     */
    public function saveModel(Request $request, AiModel $model): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'name_ar' => ['required', 'string', 'max:120'],
            'context_window' => ['nullable', 'integer', 'min:1', 'max:10000000'],
            'max_output_tokens' => ['nullable', 'integer', 'min:1', 'max:1000000'],
            'supports_tools' => ['nullable', 'boolean'],
            'supports_vision' => ['nullable', 'boolean'],
            // Without this the column could never be set through the API, so every row stayed
            // null, `Router::choose('chat', …, ['supports_transcription'])` matched nothing, and
            // the voice feature of §33 could not be turned on without editing the database by
            // hand (LAR-01).
            'supports_transcription' => ['nullable', 'boolean'],
            'supports_json' => ['nullable', 'boolean'],
            // Asked before a model may look for where a law is published.
            'supports_web_search' => ['nullable', 'boolean'],
            'cost_input_per_million' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'cost_output_per_million' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'cost_per_web_search' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'is_enabled' => ['required', 'boolean'],
        ]);

        $before = $model->getAttributes();
        $model->fill($validated)->save();

        $this->audit->log('ai.model_saved', $model, [
            'before' => $before,
            'after' => $model->getAttributes(),
        ]);

        return $this->describe($request);
    }

    /**
     * Verify that a model can actually answer, by asking it something.
     *
     * This is the one call in the application that deliberately spends the owner's money at a
     * provider, so it asks for that in writing: `authorised` must be true and the request must
     * repeat the model's own gateway name, which makes verifying the wrong model an act rather
     * than a slip. A mock provider costs nothing and is verified without the ceremony.
     *
     * The question asked is trivial and the answer is not stored. What is stored is that a
     * model generated something, when, and on whose authority.
     */
    public function verifyModel(Request $request, AiModel $model): JsonResponse
    {
        $provider = $model->provider;
        $mock = $provider?->isMock() ?? false;

        $validated = $request->validate([
            'authorised' => [$mock ? 'nullable' : 'accepted'],
            'confirm_model' => [$mock ? 'nullable' : 'required', 'string'],
        ]);

        if (! $mock && ($validated['confirm_model'] ?? null) !== $model->gateway_name) {
            return response()->json([
                'message' => 'Type the model\'s gateway name to authorise a paid generation test.',
                'message_ar' => 'اكتب اسم النموذج في البوابة للإذن باختبار توليد مدفوع.',
                'errors' => ['confirm_model' => [app()->getLocale() === 'ar' ? 'هذا ليس اسم هذا النموذج في البوابة.' : 'That is not this model\'s gateway name.']],
            ], 422);
        }

        /** @var User $user */
        $user = $request->user();
        $outcome = $this->verifier->verify($model, $user, authorised: true);

        $this->audit->log('ai.model_generation_verified', $model, [
            'ok' => $outcome['ok'],
            'failure' => $outcome['failure'],
            'cost' => $outcome['cost'],
            'paid' => ! $mock,
        ]);

        return response()->json([
            'data' => $outcome,
            'meta' => ['note' => $mock
                ? 'A mock provider. Nothing was sent and nothing was charged.'
                : 'A real generation was requested and may have been charged.'],
        ], $outcome['ok'] ? 200 : 502);
    }

    /** A routing profile and the order its models are tried in. */
    public function saveProfile(Request $request, ?AiRoutingProfile $profile = null): JsonResponse
    {
        $validated = $request->validate([
            'key' => [
                $profile === null ? 'required' : 'prohibited',
                'string', 'max:64', 'regex:/^[a-z0-9_-]+$/',
                Rule::unique('ai_routing_profiles', 'key'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'name_ar' => ['required', 'string', 'max:120'],
            'purpose' => ['required', Rule::in(AiRoutingProfile::PURPOSES)],
            'description' => ['nullable', 'string', 'max:2000'],
            'max_classification' => ['required', Rule::in(Classification::ceilings())],
            'per_request_ceiling' => ['nullable', 'numeric', 'min:0', 'max:999999'],
            'is_enabled' => ['required', 'boolean'],
            /*
             * The order is the fallback order. A model earlier in the list is tried first, and
             * a model the policy refuses for the data at hand is passed over rather than used.
             *
             * Required when the profile is being created, because a profile with no models
             * routes nothing. Optional on an edit: the chain is now published by `AiStatus`,
             * so a screen renaming a profile can leave the chain alone rather than re-sending
             * a replacement list it had no way to read in the first place. Omitted means
             * unchanged; sent means replaced, in the order sent.
             */
            'models' => [$profile === null ? 'required' : 'sometimes', 'array', 'min:1', 'max:8'],
            'models.*' => ['integer', 'exists:ai_models,id'],
        ]);

        $profile ??= new AiRoutingProfile;
        $before = $profile->getAttributes();

        DB::transaction(function () use ($profile, $validated): void {
            $profile->fill(collect($validated)->except('models')->all())->save();

            if (! array_key_exists('models', $validated)) {
                return;
            }

            $profile->steps()->delete();

            foreach (array_values(array_unique($validated['models'])) as $position => $modelId) {
                AiRoutingStep::query()->create([
                    'ai_routing_profile_id' => $profile->id,
                    'ai_model_id' => $modelId,
                    'position' => $position + 1,
                ]);
            }
        });

        $this->audit->log('ai.profile_saved', $profile, [
            'before' => $before,
            'after' => $profile->getAttributes(),
            'models' => $validated['models'] ?? 'unchanged',
        ]);

        return $this->describe($request);
    }

    /** A spending limit, globally or for one person. */
    public function saveBudget(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'scope' => ['required', Rule::in([AiBudget::GLOBAL, AiBudget::PER_USER])],
            'user_id' => [
                Rule::requiredIf(static fn (): bool => $request->input('scope') === AiBudget::PER_USER),
                'nullable', 'integer', 'exists:users,id',
            ],
            'period' => ['required', Rule::in([AiBudget::DAILY, AiBudget::MONTHLY])],
            'limit_usd' => ['required', 'numeric', 'min:0', 'max:999999'],
            'warn_at_fraction' => ['nullable', 'numeric', 'min:0.01', 'max:1'],
            'is_enabled' => ['required', 'boolean'],
        ]);

        $budget = AiBudget::query()->updateOrCreate(
            [
                'scope' => $validated['scope'],
                'user_id' => $validated['scope'] === AiBudget::GLOBAL ? null : $validated['user_id'],
                'period' => $validated['period'],
            ],
            [
                'limit_usd' => $validated['limit_usd'],
                'warn_at_fraction' => $validated['warn_at_fraction'] ?? null,
                'is_enabled' => $validated['is_enabled'],
            ],
        );

        $this->audit->log('ai.budget_saved', $budget, $budget->getAttributes());

        return $this->describe($request);
    }

    /** The whole picture back, so a screen never has to guess what a write did. */
    private function describe(Request $request): JsonResponse
    {
        $locale = $request->header('X-Locale') === 'ar' ? 'ar' : 'en';

        return response()->json([
            'data' => $this->status->describe($request->user(), $locale),
            'meta' => ['scope' => 'manage', 'locale' => $locale],
        ]);
    }
}
