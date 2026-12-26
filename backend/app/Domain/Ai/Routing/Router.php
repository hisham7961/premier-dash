<?php

declare(strict_types=1);

namespace App\Domain\Ai\Routing;

use App\Domain\Ai\Budget\BudgetKeeper;
use App\Domain\Ai\Budget\NamesTheAccount;
use App\Domain\Ai\Gateway\AiFailure;
use App\Domain\Ai\Gateway\AiGatewayException;
use App\Domain\Ai\Privacy\OutboundPolicy;
use App\Models\AiModel;
use App\Models\AiRoutingProfile;
use App\Models\AiRoutingStep;
use Brick\Math\BigDecimal;

/**
 * Picks the model a request goes to — or refuses, and says why.
 *
 * A profile is an ordered preference, and this walks it from the top. Every step has to clear
 * the same four gates, the primary and the fallbacks alike:
 *
 * 1. **It is switched on**, model and provider both.
 * 2. **Something has actually come back from it.** A model nobody has ever generated through
 *    is not a model this will route to, because the alternative is discovering at the worst
 *    moment that a catalogue entry was all it ever was. The mock provider is exempt: it
 *    answers from fixtures and is labelled as doing so.
 * 3. **It can do what was asked** — and what the profile is for, which is the stricter of the
 *    two. A request that needs tool calling does not go to a model whose tool support is
 *    unknown; unknown is not yes.
 * 4. **The privacy policy allows it**, which is the gate a fallback would otherwise slip
 *    past. *"Never send protected data to a fallback provider that is not approved for that
 *    classification."* Modelling fallbacks as ordinary steps is what makes that structurally
 *    true rather than a thing to remember.
 *
 * When nothing clears all four, it throws. It does not take the nearest model, and it does not
 * answer the unsensitive part of the question: *"Do not silently relax privacy restrictions."*
 * The exception carries the reason each candidate was passed over, so the Control Center can
 * tell the owner which switch to look at rather than reporting a generic failure.
 */
final class Router
{
    /**
     * What the work itself requires, for callers that name nothing.
     *
     * Every request through a `chat` profile carries the tool definitions, because reading
     * figures out of the mirror is the whole of what the assistant does — and `Answerer` asked
     * for no capability at all. So a model whose tool support nobody had established could be
     * routed to, handed the tools, ignore them, and answer a question about revenue out of its
     * own training. Nothing refused and nothing logged, with §30's rule against a figure the
     * application did not measure resting on whether a model happened to behave. The doc has
     * said otherwise all along: *"`supports_tools === null` fails a question that needs tools,
     * exactly as `false` would."*
     *
     * It belongs on the purpose because that is the one place a caller cannot forget it. The
     * other four purposes are absent rather than overlooked: classifying or summarising a
     * sentence sends no tools, and demanding tool support there would retire a cheap model
     * over a capability that work never exercises.
     *
     * @var array<string, list<string>>
     */
    private const PURPOSE_NEEDS = ['chat' => ['supports_tools']];

    /**
     * @param  list<string>  $needs  Capabilities the request requires, from
     *                               AiModel::CAPABILITIES. Omitted, the profile's purpose
     *                               supplies them; named, they stand in place of the purpose's
     *                               — a transcription goes through the conversation profile
     *                               too and asks for ears, and holding it to tool calling as
     *                               well would refuse the owner's voice questions over a
     *                               capability a transcription never uses.
     * @param  int  $tokensIn  about how much one call will read, and `$tokensOut` the most it may
     *                         write: a model that could charge more for that than the profile
     *                         allows for one request is passed over for one that could not.
     * @param  list<int>  $down  models that were asked for this very request just now and did not answer
     *
     * @throws AiGatewayException
     */
    public function choose(
        string $profileKey,
        string $classification,
        array $needs = [],
        ?AiModel $pin = null,
        int $tokensIn = 0,
        int $tokensOut = 0,
        array $down = [],
    ): Choice {
        $profile = AiRoutingProfile::query()
            ->where('key', $profileKey)
            ->where('is_enabled', true)
            ->first();

        if (! $profile instanceof AiRoutingProfile) {
            throw new AiGatewayException(
                AiFailure::NO_PROFILE,
                'No enabled routing profile named '.$profileKey.'.',
            );
        }

        if ($needs === []) {
            $needs = self::PURPOSE_NEEDS[(string) $profile->purpose] ?? [];
        }

        $steps = $profile->steps()->with('model.provider')->get();

        /*
         * A benchmark asks one named model and not the profile's first eligible one — V3 §40.
         *
         * The four gates below still apply, every one of them, which is the reason this is a
         * filter here rather than a second code path somewhere else: a model that cannot take
         * confidential data is refused the question in a benchmark exactly as it would be in a
         * conversation, and *that refusal is a result*. A benchmark run through a relaxed router
         * would measure a model nobody is allowed to use.
         *
         * A model that is not in the profile is given a step of its own rather than refused.
         * Deciding whether to route to a model is what an owner benchmarks it for, so insisting
         * it already be routed would make the centre useless for the only decision it informs.
         */
        if ($pin !== null) {
            $pinned = $steps->first(static fn (AiRoutingStep $step): bool => $step->ai_model_id === $pin->id);

            $steps = collect([$pinned ?? new AiRoutingStep([
                'ai_routing_profile_id' => $profile->id,
                'ai_model_id' => $pin->id,
                'position' => 0,
            ])]);

            if ($pinned === null) {
                $steps->first()->setRelation('model', $pin);
            }
        }

        $passedOver = [];
        [$tooDear, $notInItsTerms] = [false, false];
        // An employee of the workforce is answered by the models its terms name, a fallback included.
        $may = $steps->isNotEmpty() && app()->bound(NamesTheAccount::class) ? app(NamesTheAccount::class)->models() : null;

        foreach ($steps as $step) {
            $model = $step->model;

            if (! $model instanceof AiModel) {
                $passedOver[] = ['position' => $step->position, 'why' => 'the model is no longer on record'];

                continue;
            }

            if (in_array((int) $model->id, $down, true)) {
                $passedOver[] = ['position' => $step->position, 'model' => $model->name, 'why' => 'it did not answer a moment ago'];

                continue;
            }

            if ($may !== null && ! in_array($model->gateway_name, $may, true)) {
                $notInItsTerms = true;
                $passedOver[] = ['position' => $step->position, 'model' => $model->name, 'why' => 'the terms of the employee at work do not name it'];

                continue;
            }

            $why = $this->whyNot($model, $needs, $profile);

            if ($why !== null) {
                $passedOver[] = ['position' => $step->position, 'model' => $model->name, 'why' => $why];

                continue;
            }

            if (self::costsTooMuch($model, $profile, $tokensIn, $tokensOut)) {
                $tooDear = true;
                $passedOver[] = ['position' => $step->position, 'model' => $model->name, 'why' => 'one call could cost more than the profile allows for one request'];

                continue;
            }

            $decision = OutboundPolicy::decide($classification, $model, (string) $profile->max_classification);

            if (! $decision->allowed) {
                $passedOver[] = [
                    'position' => $step->position,
                    'model' => $model->name,
                    'why' => $decision->said['en'] ?? 'the privacy policy refused it',
                    'reason' => $decision->reason,
                ];

                continue;
            }

            return new Choice($model, $profile, $decision, (int) $step->position, $passedOver);
        }

        throw new AiGatewayException(
            // Somebody told that no model is approved goes to the privacy settings, and it is the price.
            $tooDear ? AiFailure::BUDGET_EXCEEDED : AiFailure::NO_APPROVED_MODEL,
            $steps->isEmpty()
                ? 'The routing profile '.$profileKey.' has no models in it.'
                : 'No model in '.$profileKey.' could take this request: '
                    .implode('; ', array_map(
                        static fn (array $skip): string => ($skip['model'] ?? 'step '.$skip['position']).' — '.$skip['why'],
                        $passedOver,
                    )),
            said: match (true) {
                $tooDear => BudgetKeeper::MORE_THAN_ONE_MAY_COST,
                $notInItsTerms => BudgetKeeper::ANOTHER_THAN_ITS_TERMS_NAME,
                default => null,
            },
        );
    }

    private static function costsTooMuch(AiModel $model, AiRoutingProfile $profile, int $tokensIn, int $tokensOut): bool
    {
        return $profile->per_request_ceiling !== null
            && ! ($model->provider?->isMock() ?? false)
            && BigDecimal::of((new BudgetKeeper)->estimate($model, $tokensIn, $tokensOut, false))->isGreaterThan((string) $profile->per_request_ceiling);
    }

    /**
     * Why this model cannot take the request — or null when it can.
     *
     * Everything except the privacy decision, which is made separately because its refusal
     * carries a sentence of its own.
     *
     * @param  list<string>  $needs
     */
    private function whyNot(AiModel $model, array $needs, AiRoutingProfile $profile): ?string
    {
        if (! $model->is_enabled) {
            return 'it is switched off';
        }

        $provider = $model->provider;

        if ($provider === null) {
            return 'its provider is no longer on record';
        }

        if (! $provider->is_enabled) {
            return 'its provider '.$provider->name.' is switched off';
        }

        // A catalogue entry is not evidence. The mock provider is the one exception: it answers
        // from fixtures, so there is nothing to verify and nothing to pass off as real.
        if (! $provider->isMock() && ! $model->generationVerified()) {
            return 'nothing has ever been generated through it';
        }

        foreach ($needs as $need) {
            if (! $model->capabilityKnown($need)) {
                // Unknown is not yes. Routing a tool-calling request to a model whose tool
                // support nobody established is how a conversation ends in a shrug.
                return 'whether it supports '.str_replace('supports_', '', $need).' is not established';
            }

            if ($model->{$need} !== true) {
                return 'it does not support '.str_replace('supports_', '', $need);
            }
        }

        // A per-request ceiling cannot be honoured against a price nobody has recorded. Absent
        // is not zero, so the model is passed over rather than charged at nothing.
        if ($profile->per_request_ceiling !== null && ! $provider->isMock() && ! $model->costKnown()) {
            return 'its price is not recorded, so a per-request ceiling cannot be applied';
        }

        return null;
    }
}
