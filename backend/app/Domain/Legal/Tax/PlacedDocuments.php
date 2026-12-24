<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Crossings;
use App\Domain\Legal\CrossBorder\Determinations;
use App\Domain\Legal\CrossBorder\Supply;
use App\Domain\Legal\CrossBorder\SupplyQuestion;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\Invoice;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Which documents of some books fall under a place abroad where the entity is registered.
 *
 * What says so is asked in this order: the answer the approved rules on the place of supply gave about
 * the document, the place somebody recorded for it, and a fiscal position of the books that carries a tax
 * number of that country, which is how the business itself files it. A document none of them speaks of is
 * put to the approved rules where its other party is in that country, or in no country on record. What
 * they leave open is counted as open and is in no figure of the place. The figures of the entity's own country
 * go on taking in every document of its books, the ones placed here among them.
 *
 * A tax on sales is charged where the customer is, so for that one the address in the books is a record of
 * the place, as it is at home.
 *
 * A credit note that nobody placed by itself falls where the document it takes back falls, whenever that was
 * issued, and is put to the rules as that document.
 *
 * A document that nothing connects with the country is not asked about, and nothing here is stored.
 */
final readonly class PlacedDocuments
{
    /** How many documents are put to the rules for one answer. More would keep a reader waiting. */
    public const MOST_ASKED = 5000;

    private const AT_A_TIME = 500;

    public function __construct(
        private Crossings $crossings,
        private SupplyQuestion $question,
        private RulesInForce $rules,
    ) {}

    /**
     * @param  list<int>  $companies
     * @param  bool  $ofSales  whether only what was sold is meant, and what was bought is not looked for
     */
    public function under(RegisteredPlace $place, LegalEntity $entity, array $companies, bool $ofSales = false): DocumentsThere
    {
        [$sales, $open, $saidBy, $withoutACountry, $tooMany] = $this->among($place, $entity, $companies, Invoice::CUSTOMER_TYPES);
        [$purchases, $openPurchases] = $ofSales ? [[], []] : $this->among($place, $entity, $companies, Invoice::SUPPLIER_TYPES);

        // A record that names the country of two registrations names neither of them.
        return $place->isOneOfSeveral()
            ? new DocumentsThere($place, [], [], [...$open, ...$sales], [...$openPurchases, ...$purchases], [], $withoutACountry, $tooMany)
            : new DocumentsThere($place, $sales, $purchases, $open, $openPurchases, $saidBy, $withoutACountry, $tooMany);
    }

    /**
     * @param  list<int>  $companies
     * @param  list<string>  $types
     * @return array{0: list<int>, 1: list<int>, 2: array<string, int>, 3: int, 4: bool} those there, those open, how
     *                                                                                   many each source placed, how many of the
     *                                                                                   open ones name no country, and whether
     *                                                                                   they were too many to ask about
     */
    private function among(RegisteredPlace $place, LegalEntity $entity, array $companies, array $types): array
    {
        $country = $place->country();
        $there = $open = $ask = $nowhere = [];
        $saidBy = [];

        foreach ($this->connectedWith($country, $place, $entity, $companies, $types) as $document) {
            $id = (int) $document->id;
            $by = self::whatPlaces($document, $country, $place->tax === TaxType::SALES);

            match (true) {
                is_string($by) => $there[] = $id,
                $by === false => null,
                $document->status === null => $ask[$id] = (int) ($document->takes_back ?? $id),
                default => $open[] = $id,
            };

            if (is_string($by)) {
                $saidBy[$by] = ($saidBy[$by] ?? 0) + 1;
            } elseif ($by === null && $document->party === '') {
                $nowhere[$id] = true;
            }
        }

        $tooMany = $place->tax !== TaxType::SALES && count($ask) > self::MOST_ASKED;
        // For a sales tax only a customer in no country is left, and a rule on another tax does not say where that is.
        [$placed, $left] = $tooMany || $place->tax === TaxType::SALES ? [[], array_keys($ask)] : $this->put($ask, $country, $entity, $place);

        if ($placed !== []) {
            $saidBy[DocumentsThere::BY_A_RULE] = ($saidBy[DocumentsThere::BY_A_RULE] ?? 0) + count($placed);
        }

        $open = [...$open, ...$left];

        return [[...$there, ...$placed], $open, $saidBy, count(array_intersect_key($nowhere, array_flip($open))), $tooMany];
    }

    /**
     * What puts a document there: one of the words of {@see DocumentsThere}, false where something puts it
     * elsewhere, or null where nothing on record says.
     */
    private static function whatPlaces(\stdClass $document, string $country, bool $byTheAddress): string|false|null
    {
        return match (true) {
            $document->status === CrossBorderVocabulary::DETERMINED => $document->answered === $country ? DocumentsThere::BY_A_RULE : false,
            // The rules or the record contradict each other, and a person has it before them.
            $document->status === CrossBorderVocabulary::REVIEW_REQUIRED => null,
            $document->stated !== null => $document->stated === $country ? DocumentsThere::BY_A_PERSON : false,
            $document->fiscal !== null => $document->fiscal === $country ? DocumentsThere::BY_THE_BOOKS : false,
            $byTheAddress && $document->party !== '' => $document->party === $country ? DocumentsThere::BY_THE_ADDRESS : false,
            default => null,
        };
    }

    /**
     * The posted documents of these days that something on record connects with the country, and those
     * whose other party is in no country on record.
     *
     * @param  list<int>  $companies
     * @param  list<string>  $types
     * @return Collection<int, \stdClass> each with its `id`, the country of the other `party` or nothing, what
     *                                    was `stated`, the country of its `fiscal` position where that carries a
     *                                    tax number, the `status` and the `answered` country of the rules' answer, and the
     *                                    document it `takes_back` where it is a credit note
     */
    private function connectedWith(string $country, RegisteredPlace $place, LegalEntity $entity, array $companies, array $types): Collection
    {
        $party = "upper(trim(coalesce(said.customer_country, said_first.customer_country, party.country_code, '')))";
        $party = $types === Invoice::CUSTOMER_TYPES ? $party : str_replace('customer_country', 'supplier_country', $party);
        // What somebody or the rules said of the credit note itself stands before what was said of the document it takes back.
        $own = "(said.place_of_supply_country is not null or answer.status in ('".CrossBorderVocabulary::DETERMINED."', '".CrossBorderVocabulary::REVIEW_REQUIRED."'))";
        $fiscal = "case when coalesce(trim(fiscal.foreign_vat), '') <> '' then upper(fiscal.country_code) end";

        return DB::table('invoices as document')
            ->leftJoin('partners as party', static fn (JoinClause $join) => $join
                ->on('party.odoo_id', '=', 'document.partner_odoo_id')->on('party.odoo_connection_id', '=', 'document.odoo_connection_id'))
            ->leftJoin('fiscal_positions as fiscal', static fn (JoinClause $join) => $join
                ->on('fiscal.odoo_id', '=', 'document.fiscal_position_odoo_id')->on('fiscal.odoo_connection_id', '=', 'document.odoo_connection_id'))
            ->leftJoin('cross_border_facts as said', static fn (JoinClause $join) => $join
                ->on('said.invoice_id', '=', 'document.id')->where('said.legal_entity_id', $entity->id)
                ->whereNull('said.superseded_by_id')->where('said.provenance', '<>', LegalFactKey::AI_PROPOSED))
            ->leftJoin('cross_border_determinations as answer', static fn (JoinClause $join) => $join
                ->on('answer.subject_id', '=', 'document.id')->where('answer.legal_entity_id', $entity->id)
                ->where('answer.subject_type', CrossBorderVocabulary::ABOUT_AN_INVOICE)
                ->where('answer.question', CrossBorderVocabulary::PLACE_OF_SUPPLY)
                ->whereNull('answer.superseded_by_id'))
            ->leftJoin('jurisdictions as named', 'named.id', '=', 'answer.jurisdiction_id')
            ->leftJoin('invoices as first', static fn (JoinClause $join) => $join
                ->on('first.odoo_id', '=', 'document.reversed_entry_odoo_id')->on('first.odoo_connection_id', '=', 'document.odoo_connection_id')
                ->on('first.company_id', '=', 'document.company_id')->whereNull('first.removed_at'))
            ->leftJoin('cross_border_facts as said_first', static fn (JoinClause $join) => $join
                ->on('said_first.invoice_id', '=', 'first.id')->where('said_first.legal_entity_id', $entity->id)
                ->whereNull('said_first.superseded_by_id')->where('said_first.provenance', '<>', LegalFactKey::AI_PROPOSED))
            ->leftJoin('cross_border_determinations as answer_first', static fn (JoinClause $join) => $join
                ->on('answer_first.subject_id', '=', 'first.id')->where('answer_first.legal_entity_id', $entity->id)
                ->where('answer_first.subject_type', CrossBorderVocabulary::ABOUT_AN_INVOICE)
                ->where('answer_first.question', CrossBorderVocabulary::PLACE_OF_SUPPLY)
                ->whereNull('answer_first.superseded_by_id'))
            ->leftJoin('jurisdictions as named_first', 'named_first.id', '=', 'answer_first.jurisdiction_id')
            ->whereIn('document.company_id', $companies)
            ->whereNull('document.removed_at')
            ->where('document.state', 'posted')
            ->whereIn('document.move_type', $types)
            ->whereBetween('document.invoice_date', [$place->from, $place->to])
            ->where(static fn (Builder $connected) => $connected
                ->whereRaw("{$party} in (?, '')", [$country])
                ->orWhereRaw("{$fiscal} = ?", [$country])
                ->orWhereRaw('? in (said.place_of_supply_country, said.dispatch_country, said.destination_country, said.storage_country, said_first.place_of_supply_country, said_first.dispatch_country, said_first.destination_country, said_first.storage_country)', [$country])
                ->orWhereRaw('? in (upper(named.country_code), upper(named_first.country_code))', [$country])
                ->orWhereRaw("(jsonb_exists(answer.case_put -> 'countries', ?) or jsonb_exists(answer_first.case_put -> 'countries', ?))", [$country, $country]))
            ->orderBy('document.id')
            ->selectRaw("document.id, {$party} as party, {$fiscal} as fiscal, first.id as takes_back,
                upper(case when {$own} then said.place_of_supply_country else said_first.place_of_supply_country end) as stated,
                case when {$own} then answer.status else coalesce(answer_first.status, answer.status) end as status,
                upper(case when {$own} then named.country_code else named_first.country_code end) as answered")
            ->get();
    }

    /**
     * Put the approved rules on the place of supply to documents nobody has asked them about.
     *
     * Documents the rules cannot tell apart are asked about once: the same parties, the same kind of supply
     * and the same state of the law.
     *
     * @param  array<int, int>  $ask  each document, and the one it is asked about: itself, or the one it takes back
     * @return array{0: list<int>, 1: list<int>} those the rules put there, and those they leave open
     */
    private function put(array $ask, string $country, LegalEntity $entity, RegisteredPlace $place): array
    {
        $cuts = $ask === [] ? null : $this->whereTheLawMoved($country, $entity, $place);

        if ($cuts === null) {
            return [[], array_keys($ask)];
        }

        /** @var array<string, array{supply: Supply, ids: list<int>}> $alike */
        $alike = [];
        $known = [$country => true, RegisteredPlaces::homeOf($entity) => true];

        $about = [];

        foreach ($ask as $document => $subject) {
            $about[$subject][] = $document;
        }

        foreach (array_chunk(array_keys($about), self::AT_A_TIME) as $some) {
            foreach ($this->crossings->named($entity, $some) as $supply) {
                $day = $supply->on->toDateString();
                $under = max(array_filter($cuts, static fn (string $from): bool => $from <= $day) ?: [$cuts[0]]);
                // The law of a third country, or that of earlier days, may have moved on a day that is not among these.
                $key = json_encode([$under, $supply->values, array_diff_key(self::countriesOf($supply), $known) === [] && $day >= $place->from ? null : $day], JSON_THROW_ON_ERROR);

                $alike[$key] ??= ['supply' => $supply, 'ids' => []];
                array_push($alike[$key]['ids'], ...$about[$supply->id]);
                unset($about[$supply->id]);
            }
        }

        $there = [];
        $open = array_merge(...array_values($about));

        foreach ($alike as ['supply' => $supply, 'ids' => $same]) {
            $answer = Determinations::decide($this->question->put(CrossBorderVocabulary::PLACE_OF_SUPPLY, $supply, $entity));

            if (! $answer->isSettled()) {
                $open = [...$open, ...$same];
            } elseif ($answer->outcome === $country) {
                $there = [...$there, ...$same];
            }
        }

        return [$there, $open];
    }

    /**
     * The days on which an approved rule on the place of supply began, ended or changed in either country,
     * the first of them the day asked from. Null where neither has one, so that there is nobody to ask.
     *
     * @return non-empty-list<string>|null
     */
    private function whereTheLawMoved(string $country, LegalEntity $entity, RegisteredPlace $place): ?array
    {
        $countries = Jurisdiction::query()->where('level', 'country')
            ->whereIn('country_code', array_filter([$country, RegisteredPlaces::homeOf($entity)]))->pluck('id')->map(intval(...))->all();
        $stretches = $countries === [] ? [] : $this->rules->stretchesOf(
            $countries, $place->from, $place->to, [RuleOutcome::CROSS_BORDER_TREATMENT],
            static fn (LegalRule $rule, LegalRuleVersion $version): bool => (((array) $version->outcome)['question'] ?? null) === CrossBorderVocabulary::PLACE_OF_SUPPLY,
        );
        $spoken = array_filter($stretches, static fn (array $stretch): bool => $stretch['governing'] !== [] || $stretch['ambiguous'] !== []);

        return $spoken === [] ? null : array_column($stretches, 'from');
    }

    /** @return array<string, true> every country the supply names */
    private static function countriesOf(Supply $supply): array
    {
        return array_fill_keys(array_filter(array_map(
            static fn (string $field): ?string => $supply->values[$field] ?? null,
            [RecordAttribute::SUPPLIER_COUNTRY, RecordAttribute::CUSTOMER_COUNTRY, RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY],
        )), true);
    }
}
