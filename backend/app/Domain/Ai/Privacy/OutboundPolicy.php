<?php

declare(strict_types=1);

namespace App\Domain\Ai\Privacy;

use App\Domain\Ai\Gateway\AiSettings;
use App\Models\AiModel;
use App\Models\AiProvider;

/**
 * The server-side gate every outbound AI request passes through.
 *
 * This is the rule the brief calls a *mandatory server-side outbound data policy*, and the
 * reason it is a class rather than a check inside the chat client: *"Authorization and privacy
 * rules must be enforced in application code. System prompts are not security boundaries."* A
 * model told to keep a secret is a model asked nicely. This decides before the request is
 * built, with no model involved.
 *
 * Three ceilings apply at once and the lowest wins:
 *
 * 1. **The provider's approval.** Starts at `none` — approved for nothing — and only the
 *    owner raises it.
 * 2. **The profile's ceiling.** So that widening a provider does not silently widen every
 *    profile that includes it.
 * 3. **Protected mode**, which is the default. A hosted provider may receive at most
 *    `internal` while it is on, whatever it is approved for, and identifying detail must be
 *    pseudonymised first. A provider running on the owner's own hardware is exempt, because
 *    nothing leaves the building — that is the whole difference a local model makes.
 *
 * When nothing is approved for what was asked, this **refuses**. It does not pick the nearest
 * thing, and it does not quietly drop the sensitive part and answer the rest: *"If no approved
 * model can process the requested data under the configured privacy policy, refuse that AI
 * operation safely. Do not silently relax privacy restrictions."*
 */
final class OutboundPolicy
{
    /** Protected mode: a hosted provider sees nothing above this, whatever it is approved for. */
    public const PROTECTED_CEILING = Classification::INTERNAL;

    /** Is protected mode on? It is, unless the owner has explicitly turned it off. */
    public static function protectedMode(): bool
    {
        return AiSettings::string(AiSettings::PRIVACY_MODE, AiSettings::PRIVACY_PROTECTED)
            !== AiSettings::PRIVACY_APPROVED;
    }

    /**
     * May this classification of data go to this model's provider?
     */
    public static function decide(string $classification, AiModel $model, ?string $profileCeiling = null): OutboundDecision
    {
        $provider = $model->provider;

        if (! $provider instanceof AiProvider) {
            return OutboundDecision::refuse(
                $classification,
                Classification::NONE,
                'provider_missing',
                [
                    'en' => 'That model has no provider on record, so nothing may be sent to it.',
                    'ar' => 'لا مزوّد مسجَّل لهذا النموذج، فلا يُرسَل إليه شيء.',
                ],
            );
        }

        $ceiling = self::ceiling($provider, $profileCeiling);
        $minimise = self::protectedMode() && ! $provider->is_local;

        if (! $provider->is_enabled) {
            return OutboundDecision::refuse($classification, $ceiling, 'provider_disabled', [
                'en' => 'The provider '.$provider->name.' is switched off.',
                'ar' => 'المزوّد '.$provider->name_ar.' مُطفأ.',
            ]);
        }

        if ($provider->approvedForNothing()) {
            return OutboundDecision::refuse($classification, $ceiling, 'provider_unapproved', [
                'en' => 'The provider '.$provider->name.' has not been approved for any company data.',
                'ar' => 'لم يُخوَّل المزوّد '.$provider->name_ar.' لأي بيانات.',
            ]);
        }

        if (Classification::exceeds($classification, $ceiling)) {
            return OutboundDecision::refuse($classification, $ceiling, 'above_ceiling', self::whyTooHigh(
                $classification,
                $ceiling,
                $provider,
                $profileCeiling,
            ));
        }

        return OutboundDecision::allow($classification, $ceiling, $minimise);
    }

    /**
     * The effective ceiling: the lowest of the provider's, the profile's, and protected mode's.
     */
    public static function ceiling(AiProvider $provider, ?string $profileCeiling = null): string
    {
        // Read through the model, which resolves anything unrecognised — including the null
        // a just-created row carries — to `none`.
        $ceiling = $provider->classificationCeiling();

        if ($profileCeiling !== null && Classification::exceeds($ceiling, $profileCeiling)) {
            $ceiling = $profileCeiling;
        }

        // A local provider is exempt: protected mode is about what leaves the building, and
        // nothing leaves when the model runs on the owner's own hardware.
        if (self::protectedMode() && ! $provider->is_local && Classification::exceeds($ceiling, self::PROTECTED_CEILING)) {
            $ceiling = self::PROTECTED_CEILING;
        }

        return $ceiling;
    }

    /**
     * Which of the three ceilings is the one that refused, named so the owner can act on it.
     *
     * @return array{en: string, ar: string}
     */
    private static function whyTooHigh(string $classification, string $ceiling, AiProvider $provider, ?string $profileCeiling): array
    {
        $what = Classification::describe($classification);

        if (self::protectedMode() && ! $provider->is_local && $ceiling === self::PROTECTED_CEILING) {
            return [
                'en' => 'Protected privacy mode does not allow this to be sent to a hosted provider: '.$what['en'],
                'ar' => 'وضع الخصوصية المحمي لا يسمح بإرسال هذا إلى مزوّد خارجي: '.$what['ar'],
            ];
        }

        if ($profileCeiling !== null && $ceiling === $profileCeiling) {
            return [
                'en' => 'This routing profile is not allowed to carry it: '.$what['en'],
                'ar' => 'ملف التوجيه هذا غير مخوَّل لحمله: '.$what['ar'],
            ];
        }

        return [
            'en' => 'The provider '.$provider->name.' is not approved for it: '.$what['en'],
            'ar' => 'المزوّد '.$provider->name_ar.' غير مخوَّل له: '.$what['ar'],
        ];
    }
}
