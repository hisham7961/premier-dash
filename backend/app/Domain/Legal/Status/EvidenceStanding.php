<?php

declare(strict_types=1);

namespace App\Domain\Legal\Status;

use App\Models\LegalDocument;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalRuleVersion;

/**
 * Whether a piece of evidence proves anything today.
 *
 * Accepted is not the same as standing. A certificate accepted last year proves last year; a file
 * replaced since it was accepted is not the file somebody read; and evidence accepted under a rule
 * that has since changed answers the question the old rule asked.
 */
final class EvidenceStanding
{
    public const STANDS = 'stands';

    public const AWAITING = 'awaiting_a_decision';

    public const REJECTED = 'rejected';

    public const REPLACED = 'replaced';

    public const WITHDRAWN = 'withdrawn';

    public const EXPIRED = 'expired';

    public const RULE_CHANGED = 'rule_changed';

    public const FILE_CHANGED = 'file_changed';

    public const FILE_GONE = 'file_gone';

    /** @var list<string> */
    public const ALL = [
        self::STANDS, self::AWAITING, self::REJECTED, self::REPLACED, self::WITHDRAWN,
        self::EXPIRED, self::RULE_CHANGED, self::FILE_CHANGED, self::FILE_GONE,
    ];

    /** Accepted once, and proving nothing now. @var list<string> */
    public const LAPSED = [self::EXPIRED, self::RULE_CHANGED, self::FILE_CHANGED, self::FILE_GONE];

    public static function of(LegalObligationEvidence $evidence, LegalObligation $obligation, string $today): string
    {
        return match ($evidence->review_state) {
            LegalObligationEvidence::AWAITING => self::AWAITING,
            LegalObligationEvidence::REJECTED => self::REJECTED,
            LegalObligationEvidence::REPLACED => self::REPLACED,
            LegalObligationEvidence::WITHDRAWN => self::WITHDRAWN,
            default => self::ofAccepted($evidence, $obligation, $today),
        };
    }

    private static function ofAccepted(LegalObligationEvidence $evidence, LegalObligation $obligation, string $today): string
    {
        if ($evidence->sha256 !== null) {
            $file = self::digestOf($evidence->document);

            if ($file === null) {
                return self::FILE_GONE;
            }

            if (! hash_equals((string) $evidence->sha256, $file)) {
                return self::FILE_CHANGED;
            }
        }

        if ($evidence->valid_until !== null && $evidence->valid_until->toDateString() < $today) {
            return self::EXPIRED;
        }

        return self::sameRule($evidence->acceptedRuleVersion, $obligation->determinedByVersion)
            ? self::STANDS
            : self::RULE_CHANGED;
    }

    /** The digest of a document's file as it is now, or null where there is no file any more. */
    public static function digestOf(?LegalDocument $document): ?string
    {
        if ($document === null || $document->bytesAreGone()) {
            return null;
        }

        $digest = (string) $document->attachment?->sha256;

        return $digest === '' ? null : strtolower($digest);
    }

    /**
     * Two versions of one rule that say the same thing are one rule here. Republishing a pack
     * restates every rule in it word for word, and that is not a change of law.
     */
    private static function sameRule(?LegalRuleVersion $accepted, ?LegalRuleVersion $now): bool
    {
        if ($accepted === null || $now === null) {
            return $accepted === null && $now === null;
        }

        return (int) $accepted->id === (int) $now->id
            || ((int) $accepted->legal_rule_id === (int) $now->legal_rule_id && $accepted->saysTheSameAs($now));
    }

    /** @return array{en: string, ar: string} */
    public static function describe(string $standing): array
    {
        return [
            'en' => (string) __('monitoring.evidence_standing.'.$standing, [], 'en'),
            'ar' => (string) __('monitoring.evidence_standing.'.$standing, [], 'ar'),
        ];
    }
}
