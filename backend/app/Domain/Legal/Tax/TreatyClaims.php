<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Determinations;
use App\Domain\Legal\CrossBorder\Payment;
use App\Domain\Legal\CrossBorder\Withholding;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Models\CrossBorderDetermination;
use App\Models\IntercompanyArrangement;
use App\Models\LegalEntity;
use App\Models\TaxTreatyRate;
use App\Models\TaxTreatyVersion;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * What a treaty takes off the rate on a supplier, or what still stands between the two.
 *
 * Two things can settle it: a qualified person's conclusion on that supplier's claim, and, for a
 * related party paid under one agreement, the checked records behind it. Until one of them has, the
 * whole of the paying country's rate stands and the answer says what is waiting: a relief nobody
 * settled is a tax the payer still owes.
 *
 * @phpstan-type Claim array{state: string, rate: string|null, article: string|null, treaty_version_id: int|null, title: string|null, title_ar: string|null, determination_id: int|null, covers_from: string|null}
 */
final class TreatyClaims
{
    /** The lower rate is taken. */
    public const APPLIED = 'applied';

    /** Asked, and nobody qualified has concluded it yet. */
    public const WAITING = 'waiting';

    /** Concluded, and the supplier may not claim it. */
    public const REFUSED = 'refused';

    /** A treaty between the two countries is in force, and nobody has asked about this supplier. */
    public const NOT_ASKED = 'not_asked';

    /** Concluded, and nobody recorded what the supplier is paid for, which is what the rates go by. */
    public const KIND_NOT_RECORDED = 'kind_not_recorded';

    /** Concluded for later days, for another text of the treaty, or while another country was recorded. */
    public const DOES_NOT_REACH = 'does_not_reach';

    /** Concluded, and the treaty allows this kind of payment to be taxed as much or more. */
    public const NO_LOWER_RATE = 'no_lower_rate';

    /** @var list<string> */
    public const STATES = [
        self::APPLIED, self::WAITING, self::REFUSED, self::NOT_ASKED, self::KIND_NOT_RECORDED, self::DOES_NOT_REACH, self::NO_LOWER_RATE,
    ];

    /** @var array<string, list<TaxTreatyVersion>> by the other country */
    private array $treaties = [];

    /** @var array<string, array<string, mixed>|null> by agreement and day */
    private array $agreed = [];

    /**
     * @param  array<int, list<CrossBorderDetermination>>  $claims  keyed by supplier, the newest first
     * @param  array<int, list<IntercompanyArrangement>>  $agreements  under which each supplier is paid
     */
    private function __construct(
        private readonly LegalEntity $entity,
        private readonly array $claims,
        private readonly array $agreements,
        private readonly Withholding $withholding,
    ) {}

    /** @param  list<int>  $suppliers */
    public static function of(LegalEntity $entity, array $suppliers): self
    {
        $agreements = [];

        foreach (IntercompanyArrangement::query()
            ->where('legal_entity_id', $entity->id)
            ->whereHas('party', static fn ($q) => $q->whereIn('partner_id', $suppliers)->whereNull('superseded_by_id'))
            ->with('party')->orderBy('id')->get() as $agreement) {
            if (Payment::isPaidByUs($agreement) && isset(CrossBorderVocabulary::PAYMENT_OF[$agreement->kind])) {
                $agreements[(int) $agreement->party->partner_id][] = $agreement;
            }
        }

        return new self($entity, TaxStanding::claimsOf($entity, $suppliers), $agreements, app(Withholding::class));
    }

    /** What a supplier is paid for on a day: by the one agreement there is with it, or by what its claim says. */
    public function kindFor(int $supplier, string $date): ?string
    {
        $agreement = $this->agreementWith($supplier, $date);

        return $agreement === null
            ? TaxStanding::kindIn($this->claimOn($supplier, $date)?->case_put)
            : CrossBorderVocabulary::PAYMENT_OF[$agreement->kind];
    }

    /**
     * Where a supplier stands with a treaty for one payment, or null where no treaty is in force
     * between the two countries and nobody has asked.
     *
     * @param  string  $rate  what the paying country would take without one
     * @return Claim|null
     */
    public function on(int $supplier, string $country, string $date, string $amount, string $currency, string $rate): ?array
    {
        $claim = $this->claimOn($supplier, $date);

        if ($claim?->conclusion === CrossBorderVocabulary::ESTABLISHED) {
            return $this->concluded($claim, $supplier, $country, $date, $rate);
        }

        $agreement = $this->agreementWith($supplier, $date);

        if ($agreement !== null && $claim?->conclusion === null) {
            $lower = $this->byItsRecords($agreement, $date, $amount, $currency);

            if ($lower !== null) {
                return $lower;
            }
        }

        if ($claim !== null) {
            return self::said($claim->conclusion === null ? self::WAITING : self::REFUSED, $claim->treatyVersion, $claim);
        }

        $treaty = $this->treatyWith($country, $date);
        $later = $this->claims[$supplier][0] ?? null;

        return match (true) {
            $treaty === null => null,
            $later === null => self::said(self::NOT_ASKED, $treaty),
            default => self::said(self::DOES_NOT_REACH, $treaty, $later),
        };
    }

    /**
     * What a conclusion that the supplier may claim the treaty's rate comes to on one day.
     *
     * The conclusion says who may claim. How much a treaty allows goes by what is paid for, and a
     * rate that is only for whoever holds a share of the payer is not given on a conclusion about
     * the claim alone.
     *
     * @return Claim
     */
    private function concluded(CrossBorderDetermination $claim, int $supplier, string $country, string $date, string $rate): array
    {
        $treaty = $claim->treatyVersion;
        $recorded = $claim->case_put['recorded'][0]['values'][RecordAttribute::RECIPIENT_COUNTRY] ?? null;

        if ($treaty === null || $recorded !== $country || ! self::governs($treaty, $date)) {
            return self::said(self::DOES_NOT_REACH, $treaty, $claim);
        }

        $kind = $this->kindFor($supplier, $date);

        if ($kind === null) {
            return self::said(self::KIND_NOT_RECORDED, $treaty, $claim);
        }

        $allowed = self::allowedBy($treaty, $kind, $rate);

        return $allowed === null
            ? self::said(self::NO_LOWER_RATE, $treaty, $claim)
            : self::said(self::APPLIED, $treaty, $claim, (string) BigDecimal::of($allowed->rate_percent)->strippedOfTrailingZeros(), (string) $allowed->article);
    }

    /**
     * The treaty's rate where every condition its article sets is met by a record somebody checked.
     *
     * Asked of the same decision that answers for a payment under the agreement itself, so that the
     * two pages cannot give two answers about one supplier.
     *
     * @return Claim|null
     */
    private function byItsRecords(IntercompanyArrangement $agreement, string $date, string $amount, string $currency): ?array
    {
        $key = $agreement->id.'|'.$date;

        if (! array_key_exists($key, $this->agreed)) {
            $day = CarbonImmutable::parse($date);
            $inTheseBooks = (clone $agreement)->forceFill(['currency_code' => $currency]);
            $case = $this->withholding->put(Payment::under($inTheseBooks, $this->entity, $amount, $day), $this->entity);
            $decision = Determinations::decide($case);

            $this->agreed[$key] = $decision->outcome === 'treaty_rate_applies' ? $decision->result : null;
        }

        $result = $this->agreed[$key];

        return $result === null ? null : self::said(
            self::APPLIED, TaxTreatyVersion::query()->with('treaty')->find($result['treaty_version_id']), null,
            (string) BigDecimal::of($result['treaty_rate'])->strippedOfTrailingZeros(), (string) $result['article'],
        );
    }

    /**
     * The lowest percentage a treaty allows on one kind of payment to a recipient that holds no share
     * of the payer, or null where its articles state none that is lower.
     */
    public static function allowedBy(TaxTreatyVersion $treaty, string $kind, string $rate): ?TaxTreatyRate
    {
        $lowest = $treaty->rates
            ->filter(static fn (TaxTreatyRate $one): bool => $one->payment_kind === $kind && $one->minimum_shareholding_percent === null)
            ->sort(static fn (TaxTreatyRate $one, TaxTreatyRate $other): int => BigDecimal::of($one->rate_percent)->compareTo($other->rate_percent))
            ->first();

        return $lowest !== null && BigDecimal::of($lowest->rate_percent)->isLessThan($rate) ? $lowest : null;
    }

    /** The newest claim whose first day is no later than this one. */
    private function claimOn(int $supplier, string $date): ?CrossBorderDetermination
    {
        foreach ($this->claims[$supplier] ?? [] as $claim) {
            if ($claim->case_put['covers_from'] <= $date) {
                return $claim;
            }
        }

        return null;
    }

    /** The one agreement a supplier is paid under that day. Two of them do not say which a bill belongs to. */
    private function agreementWith(int $supplier, string $date): ?IntercompanyArrangement
    {
        $standing = array_values(array_filter(
            $this->agreements[$supplier] ?? [],
            static fn (IntercompanyArrangement $one): bool => $one->effective_from->toDateString() <= $date
                && ($one->effective_to === null || $one->effective_to->toDateString() >= $date),
        ));

        return count($standing) === 1 ? $standing[0] : null;
    }

    private function treatyWith(string $country, string $date): ?TaxTreatyVersion
    {
        $home = strtoupper(trim((string) $this->entity->country_code));

        $this->treaties[$country] ??= $home === '' ? [] : TaxTreatyVersion::query()
            ->whereIn('tax_treaty_id', Withholding::treatiesBetween($home, $country)->pluck('id'))
            ->whereIn('state', CrossBorderVocabulary::TREATY_GOVERNS)
            ->with('treaty')->orderBy('id')->get()->all();

        foreach ($this->treaties[$country] as $version) {
            if (self::governs($version, $date)) {
                return $version;
            }
        }

        return null;
    }

    private static function governs(TaxTreatyVersion $version, string $date): bool
    {
        return in_array($version->state, CrossBorderVocabulary::TREATY_GOVERNS, true)
            && $version->effective_from->toDateString() <= $date
            && ($version->effective_to === null || $version->effective_to->toDateString() >= $date);
    }

    /** @return Claim */
    private static function said(string $state, ?TaxTreatyVersion $treaty, ?CrossBorderDetermination $claim = null, ?string $rate = null, ?string $article = null): array
    {
        return [
            'state' => $state,
            'rate' => $rate,
            'article' => $article,
            'treaty_version_id' => $treaty === null ? null : (int) $treaty->id,
            'title' => $treaty?->treaty?->title,
            'title_ar' => $treaty?->treaty?->title_ar,
            'determination_id' => $claim === null ? null : (int) $claim->id,
            'covers_from' => $claim?->case_put['covers_from'] ?? null,
        ];
    }
}
