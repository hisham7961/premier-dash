<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Models\IntercompanyArrangement;
use App\Models\LegalEntity;
use App\Models\LegalEntityFact;
use App\Models\RelatedPartyFact;
use Carbon\CarbonImmutable;

/**
 * One payment across a border to or from a related party, and what is known about who receives it.
 *
 * A reduced rate turns on three things about the recipient: where it is resident, whether the
 * income is its own and how much of the payer it holds. Each is read from a dated record, and only
 * a verified one is put to a rule. One that is recorded and not verified is named as such, which is
 * a different answer from one nobody recorded.
 */
final readonly class Payment
{
    /**
     * @param  array<string, mixed>  $values  verified values only, keyed by `RecordAttribute`
     * @param  array<string, array{table: string, id: int}>  $sources  where each was read
     * @param  list<string>  $unverified  recorded, and nobody has checked it
     * @param  bool  $isOurs  whether this business receives it
     * @param  string|null  $costs  what it cost to earn, where somebody gave it
     */
    private function __construct(
        public int $arrangementId,
        public string $kind,
        public CarbonImmutable $on,
        public string $gross,
        public string $currency,
        public array $values,
        public array $sources,
        public array $unverified,
        public bool $isOurs,
        public ?string $costs,
    ) {}

    public static function under(IntercompanyArrangement $arrangement, LegalEntity $entity, string $gross, CarbonImmutable $on, ?string $costs = null): self
    {
        $wePay = self::isPaidByUs($arrangement);
        $kind = CrossBorderVocabulary::PAYMENT_OF[$arrangement->kind];

        $recipient = $wePay
            ? self::ofTheParty($arrangement, CrossBorderVocabulary::TAX_RESIDENCY, $on)
            : self::ourResidence($entity, $on);
        $payer = $wePay ? null : self::ofTheParty($arrangement, CrossBorderVocabulary::TAX_RESIDENCY, $on);
        $owner = $wePay ? self::ofTheParty($arrangement, CrossBorderVocabulary::BENEFICIAL_OWNER, $on) : null;
        $holding = $wePay ? self::shareholding($arrangement, $on) : null;

        $values = [
            RecordAttribute::PAYMENT_KIND => $kind,
            RecordAttribute::PAYER_COUNTRY => $wePay ? $entity->country_code : null,
            RecordAttribute::RECIPIENT_COUNTRY => null,
            RecordAttribute::RECIPIENT_SHAREHOLDING => null,
            RecordAttribute::RECIPIENT_IS_BENEFICIAL_OWNER => null,
        ];
        $sources = [];
        $unverified = [];

        $read = [
            RecordAttribute::PAYER_COUNTRY => [$payer, $payer instanceof RelatedPartyFact ? $payer->country_code : null],
            RecordAttribute::RECIPIENT_COUNTRY => [$recipient, match (true) {
                $recipient instanceof RelatedPartyFact => $recipient->country_code,
                $recipient instanceof LegalEntityFact => $entity->country_code,
                default => null,
            }],
            RecordAttribute::RECIPIENT_IS_BENEFICIAL_OWNER => [$owner, $owner?->holds],
            RecordAttribute::RECIPIENT_SHAREHOLDING => [$holding, is_array($holding?->value) ? ($holding->value['percentage'] ?? null) : null],
        ];

        foreach ($read as $field => [$row, $value]) {
            if ($row === null) {
                continue;
            }

            $sources[$field] = ['table' => $row->getTable(), 'id' => (int) $row->id];

            if ($row->provenance === LegalFactKey::VERIFIED) {
                $values[$field] = is_float($value) || is_int($value) ? (string) $value : $value;
            } else {
                $unverified[] = $field;
            }
        }

        return new self(
            (int) $arrangement->id, $kind, $on, $gross, (string) $arrangement->currency_code,
            $values, $sources, $unverified, ! $wePay, $wePay ? null : $costs,
        );
    }

    /** Whoever distributes a dividend pays it. Under everything else the side that receives pays. */
    public static function isPaidByUs(IntercompanyArrangement $arrangement): bool
    {
        return ($arrangement->our_side === CrossBorderVocabulary::PROVIDER) === ($arrangement->kind === CrossBorderVocabulary::DIVIDEND);
    }

    /**
     * The protected values a stored case names and does not hold, read again from their own rows.
     *
     * @param  array<string, array{table: string, id: int}>  $sources
     * @return array<string, mixed>
     */
    public static function protectedAgain(array $sources): array
    {
        $values = [];

        foreach ([RecordAttribute::RECIPIENT_SHAREHOLDING, RecordAttribute::RECIPIENT_IS_BENEFICIAL_OWNER] as $field) {
            $source = $sources[$field] ?? null;

            $values[$field] = match ($source['table'] ?? null) {
                'legal_entity_facts' => ['value' => (string) (LegalEntityFact::query()->find($source['id'])?->value['percentage'] ?? ''), 'unit' => 'percent'],
                'related_party_facts' => RelatedPartyFact::query()->find($source['id'])?->holds,
                default => null,
            };
        }

        return $values;
    }

    private static function ofTheParty(IntercompanyArrangement $arrangement, string $kind, CarbonImmutable $on): ?RelatedPartyFact
    {
        return RelatedPartyFact::query()
            ->where('related_party_id', $arrangement->related_party_id)
            ->where('kind', $kind)
            ->authoritative()->standingOn($on)
            // The checked one where both are on record: a later note does not undo a certificate.
            ->orderByRaw("provenance = 'verified' DESC")->orderByDesc('id')
            ->first();
    }

    /** Our own residence is a classification an authority gave us, read in our own country only. */
    private static function ourResidence(LegalEntity $entity, CarbonImmutable $on): ?LegalEntityFact
    {
        return LegalEntityFact::query()
            ->where('legal_entity_id', $entity->id)
            ->where('fact_key', LegalFactKey::TAX_CLASSIFICATION)
            ->authoritative()->standingOn($on)
            ->orderByRaw("provenance = 'verified' DESC")->orderByDesc('id')->get()
            ->first(static fn (LegalEntityFact $fact): bool => str_starts_with(
                (string) ($fact->value['jurisdiction_code'] ?? ''), (string) $entity->country_code,
            ));
    }

    private static function shareholding(IntercompanyArrangement $arrangement, CarbonImmutable $on): ?LegalEntityFact
    {
        return $arrangement->shareholding_fact_id === null ? null : LegalEntityFact::query()
            ->whereKey($arrangement->shareholding_fact_id)
            ->where('fact_key', LegalFactKey::SHAREHOLDER)
            ->authoritative()->effectiveOn($on)
            ->first();
    }
}
