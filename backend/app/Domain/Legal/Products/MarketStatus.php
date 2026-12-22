<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

/**
 * What a product's position in one market is, and why — V4 §16 R16.18.
 *
 * A status with no reason is the thing this whole module exists to avoid. The analytics engine's
 * `Metric` carries a state, a reason and both languages for exactly that reason, and this imitates
 * it rather than importing it: a `Metric` is a *figure* that may be unavailable, and a market status
 * is not a figure. The matrix says to imitate rather than reinvent, and imitating is what keeps
 * `Legal` from depending on the analytics module for a shape.
 *
 * ## `permitsMarketing` is a method on the vocabulary, not a column here
 *
 * §16: *"do not classify products automatically as legally marketable without evidence."* The one
 * question a caller most wants to ask of this object is the one that must never be answerable by
 * reading a flag somebody set — so it is derived from the status, by
 * {@see ProductComplianceVocabulary::permitsMarketing()}, which is a positive test of the two
 * statuses that say so.
 *
 * ## The caveats travel with the status and are not folded into it
 *
 * A registration whose certificate is not filed is still a registration; a registration bound to no
 * formulation version in an installation that versions nothing is still a registration. Both are
 * things a reader is owed and neither changes the answer, so they are published beside it. Folding
 * them in would leave a screen unable to tell *we cannot say* from *we can say, with a note*.
 */
final readonly class MarketStatus
{
    /**
     * @param  string  $status  one of {@see ProductComplianceVocabulary::STATUSES}
     * @param  string  $reason  a machine key, rendered from `lang/*\/legal.php`
     * @param  list<string>  $caveats  machine keys for what is missing but does not change the answer
     * @param  string|null  $holderName  who the deciding document is held by, as recorded — R16.2
     * @param  array{scheme: string|null, code: string|null, cites_a_source: bool}|null  $classification
     * @param  array{note: string|null, note_ar: string|null}|null  $research  the researcher's own words
     */
    public function __construct(
        public string $status,
        public string $reason,
        public array $caveats = [],
        public ?int $decidingRecordId = null,
        public ?int $authorityId = null,
        public ?string $expiresOn = null,
        public ?string $holderName = null,
        public ?array $classification = null,
        public ?array $research = null,
    ) {}

    /**
     * Whether the document behind this status is held by the legal person reading it.
     *
     * R16.2 asks a registration record to identify its holder, and §16's own surface requirement
     * asks the screen not to let a reader assume a registration is theirs. A registration held by
     * a third-party agent or a former distributor is a real registration that confers nothing on
     * this legal person, and a screen that shows the number and not the holder invites exactly
     * that mistake.
     *
     * Deliberately **not** a comparison against the legal entity's name. Two spellings of one
     * company are not two companies, and one spelling is not proof of identity either; a resolver
     * that judged this from a string match would be publishing a legal conclusion drawn from
     * punctuation. The recorded holder is published and the reader decides.
     */
    public function holderIsRecorded(): bool
    {
        return $this->holderName !== null && $this->holderName !== '';
    }

    /** §16's one guarded question. Never a stored flag. */
    public function permitsMarketing(): bool
    {
        return ProductComplianceVocabulary::permitsMarketing($this->status);
    }

    /**
     * Whether the regulator for this market is recorded at all.
     *
     * R16.3's acceptance asks that *"a profile for a market whose regulator is not yet recorded
     * renders the regulator as unknown rather than blank"*, and a blank is what a client renders
     * when it is handed a null with nothing saying the null is meaningful.
     */
    public function regulatorIsKnown(): bool
    {
        return $this->authorityId !== null;
    }

    /**
     * The status as the wire carries it, with both languages for the reason.
     *
     * `permits_marketing` is on the wire as well as derivable, because §16's prohibition is about
     * what a *screen* says and a client that recomputed it from the status would be a second copy
     * of the one rule that must not have two.
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'status' => $this->status,
            'permits_marketing' => $this->permitsMarketing(),
            'reason' => __('legal.product_market_'.$this->reason, [], 'en'),
            'reason_ar' => __('legal.product_market_'.$this->reason, [], 'ar'),
            'reason_key' => $this->reason,
            'caveats' => array_map(static fn (string $key): array => [
                'key' => $key,
                'text' => __('legal.product_market_'.$key, [], 'en'),
                'text_ar' => __('legal.product_market_'.$key, [], 'ar'),
            ], $this->caveats),
            'regulator_is_known' => $this->regulatorIsKnown(),
            'authority_id' => $this->authorityId,
            'deciding_record_id' => $this->decidingRecordId,
            'expires_on' => $this->expiresOn,
            'holder_name' => $this->holderName,
            'holder_is_recorded' => $this->holderIsRecorded(),
            'classification' => $this->classification,
            'research' => $this->research,
        ];
    }
}
