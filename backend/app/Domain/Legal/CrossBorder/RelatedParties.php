<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\Permissions;
use App\Models\IntercompanyAllocationShare;
use App\Models\IntercompanyArrangement;
use App\Models\LegalEntity;
use App\Models\RelatedParty;
use App\Models\RelatedPartyFact;
use App\Models\TransferPricingWorkpaper;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Whom a legal entity is related to, as its own people declared it.
 *
 * Nothing here is worked out. The books hold no link between a company and the contact that stands
 * for it, two names that look alike are not a relationship, and nothing suggests that they are.
 */
final readonly class RelatedParties
{
    public function __construct(
        private CrossBorderRecords $records,
        private ReadableBooks $books,
        private TwoSides $sides,
    ) {}

    /**
     * Declare a related party, correct one, or carry it on from a day on another footing.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: RelatedParty|null, 1: list<string>}
     */
    public function declare(LegalEntity $entity, array $values, User $by, ?RelatedParty $replaces = null): array
    {
        $contact = $values['partner_id'] ?? null;
        $otherId = $values['counterparty_legal_entity_id'] ?? null;
        $partner = $contact === null ? null : $this->books->counterparty($entity, (int) $contact);
        $other = $otherId === null ? null : $this->sides->held((int) $otherId);
        $name = trim((string) ($values['name'] ?? ''));

        $problems = array_keys(array_filter([
            'the_basis_is_not_one_of_ours' => ! in_array($values['basis'] ?? null, CrossBorderVocabulary::RELATED_PARTY_BASES, true),
            'give_its_name_in_law' => $name === '',
            'the_counterparty_is_not_in_these_books' => $contact !== null && $partner === null,
            'the_other_entity_was_not_found' => $otherId !== null && ($other === null || $other->is($entity)),
        ]));

        $problems = [...$problems, ...CrossBorderRecords::problemsWithDocument($entity, $values, $replaces?->legal_document_id), ...CrossBorderRecords::problemsWithDates($values)];

        $row = new RelatedParty([
            'legal_entity_id' => (int) $entity->id,
            'name' => $name,
            'partner_id' => $partner?->id,
            'counterparty_legal_entity_id' => $other?->id,
            'basis' => $values['basis'] ?? null,
            'basis_note' => $values['basis_note'] ?? null,
            'legal_document_id' => $values['legal_document_id'] ?? null,
        ]);

        if ($problems === [] && self::isOnTheRegister($row, (string) $values['effective_from'], $values['effective_to'] ?? null, $replaces)) {
            $problems[] = 'it_is_already_on_the_register';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        return [DB::transaction(function () use ($row, $values, $by, $replaces): RelatedParty {
            /** @var RelatedParty $kept */
            $kept = $this->records->keep($row, $values, $by, $replaces, 'legal.related_party.declared');

            // It is still the same party, so what is recorded about it and agreed with it follows.
            if ($replaces !== null && ! $kept->isProposal()) {
                foreach ([RelatedPartyFact::class, IntercompanyArrangement::class, IntercompanyAllocationShare::class, TransferPricingWorkpaper::class] as $model) {
                    $model::query()->where('related_party_id', $replaces->id)->update(['related_party_id' => (int) $kept->id]);
                }
            }

            return $kept;
        }), []];
    }

    /**
     * Record where a party is resident for tax, or whether what it is paid is really its own.
     *
     * @param  array<string, mixed>  $values
     * @return array{0: RelatedPartyFact|null, 1: list<string>}
     */
    public function learn(LegalEntity $entity, RelatedParty $party, array $values, User $by): array
    {
        $kind = $values['kind'] ?? null;
        $country = $values['country_code'] ?? null;
        $holds = $values['holds'] ?? null;

        $problems = array_keys(array_filter([
            'the_fact_is_not_one_of_ours' => ! in_array($kind, CrossBorderVocabulary::PARTY_FACTS, true),
            'give_the_country_it_is_resident_in' => $kind === CrossBorderVocabulary::TAX_RESIDENCY
                && preg_match('/^[A-Z]{2}$/', (string) $country) !== 1,
            'say_whether_the_income_is_its_own' => $kind === CrossBorderVocabulary::BENEFICIAL_OWNER && ! is_bool($holds),
            'it_has_been_replaced' => $party->superseded_by_id !== null,
        ]));

        $problems = [...$problems, ...CrossBorderRecords::problemsWithDocument($entity, $values), ...CrossBorderRecords::problemsWithDates($values)];

        if ($problems !== []) {
            return [null, $problems];
        }

        /** @var RelatedPartyFact $row */
        $row = $this->records->keep(new RelatedPartyFact([
            'legal_entity_id' => (int) $entity->id,
            'related_party_id' => (int) $party->id,
            'kind' => $kind,
            'country_code' => $kind === CrossBorderVocabulary::TAX_RESIDENCY ? $country : null,
            'holds' => $kind === CrossBorderVocabulary::BENEFICIAL_OWNER ? $holds : null,
            'legal_document_id' => $values['legal_document_id'] ?? null,
        ]), $values, $by, null, 'legal.related_party.learned', ['related_party_id' => (int) $party->id, 'kind' => $kind]);

        return [$row, []];
    }

    /**
     * The register, with what each party's name and links need to be shown.
     *
     * @return list<array<string, mixed>>
     */
    public function rows(LegalEntity $entity, CarbonImmutable $on, User $reader): array
    {
        return RelatedParty::query()
            ->where('legal_entity_id', $entity->id)
            ->whereNull('superseded_by_id')
            ->with(self::shownWith())
            ->orderBy('name')->orderBy('id')
            ->get()
            ->map(fn (RelatedParty $row): array => $this->row($entity, $row, $on, $reader))
            ->all();
    }

    /**
     * One party as it stands now, after something about it was written.
     *
     * @return array<string, mixed>
     */
    public function asItStands(LegalEntity $entity, RelatedParty $row, CarbonImmutable $on, User $reader): array
    {
        return $this->row($entity, $row->load(self::shownWith()), $on, $reader);
    }

    /**
     * The contact is read past the selection: the party belongs to the legal person, whichever of
     * its companies somebody is looking at. Whether its name may be shown is asked row by row.
     *
     * @return array<int|string, mixed>
     */
    private static function shownWith(): array
    {
        return [
            'partner' => static fn ($q) => $q->withoutCompanyScope()->withRemoved()->select(['id', 'name', 'country_code', 'odoo_connection_id']),
            'recordedBy:id,name',
            'document:id',
            'facts' => static fn ($q) => $q->whereNull('superseded_by_id')->with('document:id')->orderBy('id'),
        ];
    }

    /** @return array<string, mixed> */
    private function row(LegalEntity $entity, RelatedParty $row, CarbonImmutable $on, User $reader): array
    {
        $isNamed = $this->mayName($row, $reader);
        $other = $this->sides->held($row->counterparty_legal_entity_id === null ? null : (int) $row->counterparty_legal_entity_id);
        $link = $other === null ? null : $this->sides->between((int) $entity->id, (int) $other->id);
        $mayReadProtected = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        return [
            'id' => (int) $row->id,
            'name' => $isNamed ? $row->name : null,
            'name_withheld' => ! $isNamed,
            'basis' => $row->basis,
            'basis_note' => $isNamed ? $row->basis_note : null,
            'counterparty' => $row->partner === null ? null : [
                'id' => (int) $row->partner->id,
                'name' => $isNamed ? $row->partner->name : null,
                'country_code' => $row->partner->country_code,
                'odoo_connection_id' => (int) $row->partner->odoo_connection_id,
            ],
            // Said only to somebody who holds that entity too. To anybody else this is one more
            // related party, and nothing tells them that its books are on this platform.
            'entity' => $other === null ? null : ['id' => (int) $other->id, 'name' => $other->name, 'name_ar' => $other->name_ar],
            'link' => $link === null ? null : ['id' => (int) $link->id, 'state' => $link->state],
            'legal_document_id' => $row->document === null ? null : (int) $row->document->id,
            'stands' => ! $row->isProposal() && $row->effective_from->toDateString() <= $on->toDateString()
                && ($row->effective_to === null || $row->effective_to->toDateString() >= $on->toDateString()),
            ...$row->provenanceBlock(),
            'recorded_by' => $row->recordedBy?->name,
            'facts' => $row->facts->map(static fn (RelatedPartyFact $fact): array => self::fact($fact, $mayReadProtected))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    public static function fact(RelatedPartyFact $fact, bool $mayReadProtected): array
    {
        $isMasked = $fact->kind === CrossBorderVocabulary::BENEFICIAL_OWNER && ! $mayReadProtected;

        return [
            'id' => (int) $fact->id,
            'kind' => $fact->kind,
            'country_code' => $fact->country_code,
            'holds' => $isMasked ? null : $fact->holds,
            'withheld' => $isMasked,
            'legal_document_id' => $fact->document === null ? null : (int) $fact->document->id,
            ...$fact->provenanceBlock(),
        ];
    }

    /**
     * Whether this reader may be told who a party is.
     *
     * Names cost their own permission. One of the owner's own entities is not named at all to
     * somebody who does not hold it: they are reading one side of a transaction, and the other is
     * not theirs to know.
     */
    public function mayName(RelatedParty $row, User $reader): bool
    {
        return $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)
            && ($row->counterparty_legal_entity_id === null || $this->sides->held((int) $row->counterparty_legal_entity_id) !== null);
    }

    /**
     * Whether this reader may be told what an agreement is called. Somebody typed it, and often named
     * the other side in it, so it goes by the rule for that name. Needs `party` loaded.
     */
    public function mayTitle(IntercompanyArrangement $row, User $reader): bool
    {
        return $row->party === null
            ? $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES)
            : $this->mayName($row->party, $reader);
    }

    /**
     * Whether the same party is there already at any time these dates cover.
     *
     * One party is one row at a time, whatever the footings, so that nothing it did is listed twice.
     */
    private static function isOnTheRegister(RelatedParty $row, string $from, ?string $to, ?RelatedParty $replaces): bool
    {
        return RelatedParty::query()
            ->where('legal_entity_id', $row->legal_entity_id)
            ->authoritative()->whereNull('superseded_by_id')
            ->when($to !== null, static fn (Builder $q) => $q->whereDate('effective_from', '<=', $to))
            ->where(static fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
            ->when($replaces !== null, static fn (Builder $q) => $q->whereKeyNot($replaces->id))
            ->where(static fn (Builder $same) => match (true) {
                $row->partner_id !== null => $same->where('partner_id', $row->partner_id),
                $row->counterparty_legal_entity_id !== null => $same->whereNull('partner_id')
                    ->where('counterparty_legal_entity_id', $row->counterparty_legal_entity_id),
                default => $same->whereNull('partner_id')->whereRaw('lower(name) = ?', [mb_strtolower((string) $row->name)]),
            })
            ->exists();
    }
}
