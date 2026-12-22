<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Models\ProductComplianceProfile;
use App\Models\ProductMarketParty;
use App\Models\ProductSiteCertificate;
use Carbon\CarbonImmutable;

/**
 * Whether the places a product is made are covered by a certificate in one market.
 *
 * Three answers and no silence. `not_covered` always says which link is missing, because "no
 * certificate" and "a certificate nobody has read against this market" send a reader to two
 * different people.
 */
final class SiteCertification
{
    public const COVERED = 'covered';

    /** One covered it, and has run out or been withdrawn. */
    public const LAPSED = 'lapsed';

    public const NOT_COVERED = 'not_covered';

    /** @var list<string> */
    public const STATES = [self::COVERED, self::LAPSED, self::NOT_COVERED];

    /**
     * @param  string|null  $standard  the standard a rule asks for, or null for any
     * @return array{state: string, reason: string, certificate_id: int|null, expires_on: string|null}
     */
    public static function of(ProductComplianceProfile $file, CarbonImmutable $asOf, ?string $standard = null): array
    {
        $sites = $file->parties
            ->filter(fn (ProductMarketParty $party): bool => $party->role === ProductComplianceVocabulary::MANUFACTURER
                && $party->product_site_id !== null && $party->isInForceOn($asOf))
            ->pluck('product_site_id')
            ->unique();

        if ($sites->isEmpty()) {
            return self::answer(self::NOT_COVERED, 'no_site_is_recorded_as_making_it');
        }

        $held = ProductSiteCertificate::query()
            ->whereIn('product_site_id', $sites->all())
            ->orderByDesc('expires_on')
            ->get()
            ->filter(fn (ProductSiteCertificate $certificate): bool => $standard === null
                || self::sameName($standard, (string) $certificate->standard_reference));

        if ($held->isEmpty()) {
            return self::answer(self::NOT_COVERED, $standard === null
                ? 'the_site_has_no_certificate_on_record'
                : 'the_site_has_no_certificate_for_that_standard');
        }

        $covers = $held->whereIn('id', $file->siteCertificateCoverages->pluck('product_site_certificate_id')->all());

        if ($covers->isEmpty()) {
            return self::answer(self::NOT_COVERED, 'no_certificate_is_recorded_as_reaching_this_market');
        }

        $inForce = $covers->first(fn (ProductSiteCertificate $certificate): bool => $certificate->isInForceOn($asOf));

        if ($inForce instanceof ProductSiteCertificate) {
            return self::answer(self::COVERED, 'a_certificate_in_force_reaches_this_market', $inForce);
        }

        return self::answer(self::LAPSED, 'the_certificate_that_reached_this_market_has_lapsed', $covers->first());
    }

    /** Two spellings of one standard are one standard; two editions of it are not. */
    public static function sameName(string $asked, string $held): bool
    {
        $plain = static fn (string $value): string => mb_strtolower((string) preg_replace('/\s+/u', ' ', trim($value)));

        return $plain($asked) === $plain($held);
    }

    /** @return array{state: string, reason: string, certificate_id: int|null, expires_on: string|null} */
    private static function answer(string $state, string $reason, ?ProductSiteCertificate $certificate = null): array
    {
        return [
            'state' => $state,
            'reason' => $reason,
            'certificate_id' => $certificate === null ? null : (int) $certificate->id,
            'expires_on' => $certificate?->expires_on?->toDateString(),
        ];
    }
}
