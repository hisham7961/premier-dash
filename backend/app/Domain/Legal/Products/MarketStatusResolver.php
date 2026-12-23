<?php

declare(strict_types=1);

namespace App\Domain\Legal\Products;

use App\Models\ProductComplianceProfile;
use App\Models\ProductComplianceRecord;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What this product's position is in this market, derived from recorded facts only — §16 R16.18.
 *
 * ## It derives, and stores nothing
 *
 * A validity window lapses by the clock, not by an update. A stored status would read as current on
 * the morning after a registration expired, and nothing anywhere would say the figure was a day
 * old — the same reason §19's `expansion_facts` keeps a jurisdiction's coverage in a view rather
 * than copying it into a column.
 *
 * ## The three kinds of nothing, kept apart
 *
 * In order, because the order is the requirement:
 *
 * 1. **Nobody has looked.** `research_state` is a person's claim and the absence of a registration
 *    row is not one. §35: *"an unresearched product-market must read as unresearched, never as
 *    compliant."* This is checked **first**, before any record is read, so that a profile somebody
 *    half-filled cannot reach a determinate status.
 * 2. **Somebody looked and this market needs nothing.** A positive finding with an author and a
 *    date — the CHECK on `product_compliance_profiles` requires both — and the one case where no
 *    record is the complete answer.
 * 3. **Somebody looked and nothing is recorded.** Not a refusal, not an approval, and not
 *    marketable.
 *
 * ## What it refuses to decide
 *
 * Whether the market *requires* a health licence, or a conformity certificate, or anything else.
 * No approved rule in this installation states what any real market requires — §16's own external
 * prerequisite says qualified legal sign-off on every real pack is outside this repository — so a
 * resolver that reported `registration_incomplete` because a licence it expected was absent would
 * be stating a legal obligation nobody enacted. The owner's standing rule is *"never fabricate
 * legal obligations"*, and this is the place the temptation lands.
 *
 * So the only `registration_incomplete` this class produces comes from facts the record itself
 * carries: a lapsed window, or an approval granted against a formulation or label version the
 * product no longer states. When an approved rule pack eventually names the documents a market
 * requires, the missing-document case joins it from **the rule**, citing the version that says so.
 *
 * ## One registration decides, and the licences qualify it
 *
 * §16 wants the licence listed distinctly from the registration, and a market can require both. The
 * status is the registration's, because the registration is what the market admits the product
 * under; a suspended or lapsed licence beside a good registration is published as a caveat rather
 * than silently demoting the status, for the reason {@see MarketStatus} gives — a screen must be
 * able to tell *we cannot say* from *we can say, with a note*.
 */
final class MarketStatusResolver
{
    /**
     * The status of one profile on one day.
     *
     * `$records` may be passed in by a caller that has already loaded them, which is how the
     * coverage matrix avoids a query per cell; when it is omitted the profile's own relation is
     * read, and that read is scoped like every other.
     *
     * @param  Collection<int, ProductComplianceRecord>|null  $records
     */
    public function resolve(
        ProductComplianceProfile $profile,
        CarbonImmutable $asOf,
        ?Collection $records = null,
    ): MarketStatus {
        if (! $profile->hasBeenResearched()) {
            // First, and before a single record is read. A profile row exists as soon as somebody
            // opens the screen; a registration attached to an unresearched market says what is held,
            // not that what is held is enough.
            return new MarketStatus(
                ProductComplianceVocabulary::STATUS_NOT_RESEARCHED,
                'nobody_has_researched_this_market',
            );
        }

        /** @var Collection<int, ProductComplianceRecord> $records */
        $records = $records ?? $profile->records()->get();

        $registrations = $records
            ->filter(fn (ProductComplianceRecord $record): bool => $record->kind === ProductComplianceVocabulary::MARKET_REGISTRATION)
            ->values();

        $caveats = $this->caveatsFrom($profile, $records, $asOf);

        if ($profile->research_state === ProductComplianceVocabulary::NO_REGISTRATION_REQUIRED) {
            // The one status with no document anywhere behind it, so the researcher's own words are
            // the whole of the evidence and travel with it.
            return $this->withContext($profile, $asOf, new MarketStatus(
                ProductComplianceVocabulary::STATUS_NO_REGISTRATION_REQUIRED,
                'this_market_requires_no_registration_for_this_role',
                $caveats,
            ));
        }

        if ($registrations->isEmpty()) {
            return $this->withContext($profile, $asOf, new MarketStatus(
                ProductComplianceVocabulary::STATUS_NO_RECORD_HELD,
                'researched_and_no_registration_is_recorded',
                $caveats,
            ));
        }

        return $this->withContext($profile, $asOf, $this->fromRegistrations($profile, $registrations, $asOf, $caveats));
    }

    /**
     * The best answer the registrations support, worst case never silently discarded.
     *
     * A product-market can hold several registration rows — a lapsed one and its renewal, or a
     * withdrawn one and a fresh submission. The in-force one decides, because a current approval is
     * not undone by the existence of the expired row it replaced. Where none is in force the answer
     * is the *strongest claim any row makes*, in the order below, so that a withdrawn registration
     * beside a pending one reads as in progress rather than as withdrawn.
     *
     * @param  Collection<int, ProductComplianceRecord>  $registrations
     * @param  list<string>  $caveats
     */
    private function fromRegistrations(
        ProductComplianceProfile $profile,
        Collection $registrations,
        CarbonImmutable $asOf,
        array $caveats,
    ): MarketStatus {
        $inForce = $registrations->first(
            fn (ProductComplianceRecord $record): bool => $record->isInForceOn($asOf)
        );

        if ($inForce instanceof ProductComplianceRecord) {
            return $this->fromAnApprovalInForce($profile, $inForce, $caveats);
        }

        // Approved, inside nothing: the window has run out. The clearest `registration_incomplete`
        // there is, and the one R16.11's acceptance asks be told apart from never having held one.
        $lapsed = $registrations->first(fn (ProductComplianceRecord $record): bool => ProductComplianceVocabulary::isDecidedInFavour((string) $record->status)
            && $record->expires_on !== null);

        if ($lapsed instanceof ProductComplianceRecord) {
            return new MarketStatus(
                ProductComplianceVocabulary::STATUS_INCOMPLETE,
                'the_registration_has_lapsed',
                $caveats,
                (int) $lapsed->id,
                $lapsed->authority_id === null ? null : (int) $lapsed->authority_id,
                (string) $lapsed->expires_on?->toDateString(),
                $lapsed->holder_name,
            );
        }

        foreach ([
            ProductComplianceVocabulary::SUBMITTED => [
                ProductComplianceVocabulary::STATUS_IN_PROGRESS,
                'a_registration_is_with_the_authority_and_undecided',
            ],
            ProductComplianceVocabulary::SUSPENDED => [
                ProductComplianceVocabulary::STATUS_SUSPENDED,
                'the_authority_has_suspended_the_registration',
            ],
            ProductComplianceVocabulary::EXPIRED => [
                ProductComplianceVocabulary::STATUS_INCOMPLETE,
                'the_registration_is_recorded_as_expired',
            ],
            ProductComplianceVocabulary::WITHDRAWN => [
                ProductComplianceVocabulary::STATUS_WITHDRAWN,
                'the_registration_has_been_withdrawn',
            ],
            ProductComplianceVocabulary::NOT_SUBMITTED => [
                ProductComplianceVocabulary::STATUS_NO_RECORD_HELD,
                'a_registration_is_recorded_as_not_submitted',
            ],
        ] as $recordStatus => [$status, $reason]) {
            $match = $registrations->first(fn (ProductComplianceRecord $record): bool => $record->status === $recordStatus);

            if ($match instanceof ProductComplianceRecord) {
                return new MarketStatus(
                    $status,
                    $reason,
                    $caveats,
                    (int) $match->id,
                    $match->authority_id === null ? null : (int) $match->authority_id,
                    $match->expires_on?->toDateString(),
                    $match->holder_name,
                );
            }
        }

        // Unreachable while the CHECK holds `status` to the six: every one of them is answered
        // above. Reported rather than guessed at if the vocabulary and this method ever drift —
        // `ProductMarketStatusTest::every_recorded_status_reaches_a_market_status` is what keeps
        // them from drifting silently, and this is what happens if it is ever removed.
        return new MarketStatus(
            ProductComplianceVocabulary::STATUS_NO_RECORD_HELD,
            'the_recorded_registration_states_nothing_this_engine_knows',
            $caveats,
        );
    }

    /**
     * An approved, in-force registration — the only road to a marketable status, and its two gates.
     *
     * R16.18's acceptance: *"no input combination yields a marketable status without a linked
     * approved registration row."* Being in force is necessary and not sufficient; the version
     * binding is what the requirement adds, and
     * {@see ProductComplianceRecord::versionBindingAgainst()} states its four answers and why a
     * boolean would lose the one that matters.
     *
     * @param  list<string>  $caveats
     */
    private function fromAnApprovalInForce(
        ProductComplianceProfile $profile,
        ProductComplianceRecord $record,
        array $caveats,
    ): MarketStatus {
        $authority = $record->authority_id === null ? null : (int) $record->authority_id;
        $expires = $record->expires_on?->toDateString();
        $binding = $record->versionBindingAgainst($profile);

        $withheld = match ($binding) {
            ProductComplianceRecord::VERSIONS_DIFFER => 'the_approval_was_granted_against_another_formulation_or_label',
            ProductComplianceRecord::VERSION_BINDING_UNKNOWN => 'the_approval_does_not_say_which_formulation_or_label_it_covers',
            default => null,
        };

        if ($withheld !== null) {
            return new MarketStatus(
                ProductComplianceVocabulary::STATUS_INCOMPLETE,
                $withheld,
                $caveats,
                (int) $record->id,
                $authority,
                $expires,
                $record->holder_name,
            );
        }

        if ($binding === ProductComplianceRecord::VERSIONS_NOT_IN_USE) {
            // Published, not withheld: nothing numbers a formulation in this installation yet, so
            // there is no reformulation to have been carried over. A reader is owed the knowledge
            // that the binding R16.18 asks for is not being kept.
            $caveats[] = 'no_formulation_or_label_version_is_recorded_on_either_side';
        }

        return new MarketStatus(
            ProductComplianceVocabulary::STATUS_REGISTERED,
            'an_approved_registration_is_in_force',
            $caveats,
            (int) $record->id,
            $authority,
            $expires,
            $record->holder_name,
        );
    }

    /**
     * The profile's own context, added to whatever status the records produced.
     *
     * Not folded into the construction of each status, because it is the same for all of them and
     * repeating it in seven places is how one of the seven comes to be missing it.
     *
     * `cites_a_source` is published rather than the source id, because what a reader needs to know
     * about a regulatory classification is whether it was read off an accepted text at all — R16.7.
     * An uncited classification is somebody's recollection, and the Odoo product category it would
     * otherwise be mistaken for is a commercial grouping that says nothing about which rules apply.
     */
    private function withContext(ProductComplianceProfile $profile, CarbonImmutable $asOf, MarketStatus $status): MarketStatus
    {
        $class = ProductClasses::on($profile, $asOf)->first();

        return new MarketStatus(
            $status->status,
            $status->reason,
            $status->caveats,
            $status->decidingRecordId,
            $status->authorityId,
            $status->expiresOn,
            $status->holderName,
            [
                'scheme' => $class?->scheme,
                'code' => $class?->code,
                'cites_a_source' => $class !== null,
            ],
            [
                'note' => $profile->notes,
                'note_ar' => $profile->notes_ar,
            ],
        );
    }

    /**
     * What is missing or stale but does not decide the status.
     *
     * Each of these is a sentence a reader is owed and none of them is this platform claiming a
     * market requires the thing that is missing. A licence recorded and lapsed is a recorded fact
     * about a licence somebody chose to record; a licence nobody recorded raises nothing at all,
     * because *"never represent unavailable information as zero"* cuts both ways — silence about a
     * document is not evidence that one is needed.
     *
     * @param  Collection<int, ProductComplianceRecord>  $records
     * @return list<string>
     */
    private function caveatsFrom(
        ProductComplianceProfile $profile,
        Collection $records,
        CarbonImmutable $asOf,
    ): array {
        $caveats = [];

        foreach ([
            ProductComplianceVocabulary::HEALTH_LICENCE => 'a_recorded_health_licence_is_not_in_force',
            ProductComplianceVocabulary::CONFORMITY_CERTIFICATE => 'a_recorded_conformity_certificate_is_not_in_force',
        ] as $kind => $caveat) {
            $held = $records->filter(fn (ProductComplianceRecord $record): bool => $record->kind === $kind);

            if ($held->isNotEmpty()
                && $held->every(fn (ProductComplianceRecord $record): bool => ! $record->isInForceOn($asOf))) {
                $caveats[] = $caveat;
            }
        }

        // R16.13 and R16.7, as caveats rather than as statuses: a registration whose certificate is
        // not filed is still a registration, and a product whose regulatory class nobody has
        // researched is still registered if a regulator registered it.
        if ($records->contains(fn (ProductComplianceRecord $record): bool => ProductComplianceVocabulary::isDecidedInFavour((string) $record->status)
            && $record->document_reference === null && $record->legal_document_id === null)) {
            $caveats[] = 'the_document_behind_an_approval_is_not_held';
        }

        if (ProductClasses::on($profile, $asOf)->isEmpty()) {
            $caveats[] = 'the_regulatory_classification_is_not_researched';
        }

        if ($records->contains(fn (ProductComplianceRecord $record): bool => $record->authority_id === null)) {
            $caveats[] = 'the_regulator_behind_a_recorded_document_is_unknown';
        }

        return array_values(array_unique($caveats));
    }
}
