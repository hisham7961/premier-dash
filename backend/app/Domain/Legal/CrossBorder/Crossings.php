<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Models\CrossBorderFact;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\Partner;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * An entity's supplies that cross a border, or may.
 *
 * Two sources and one shape: the documents of its verified companies, and the classes of supply
 * somebody described. A document whose two parties are in one country, and about which nobody has
 * recorded anything, is not listed. It is counted, because the goods on it may still have been
 * shipped abroad and only a person can say so.
 */
final class Crossings
{
    /**
     * The entity's documents over a period, found and paged by the database.
     *
     * @param  list<int>  $companies  the entity's verified companies that this reader may open
     * @return LengthAwarePaginator<int, Supply>
     */
    public function documents(
        LegalEntity $entity,
        array $companies,
        CarbonImmutable $from,
        CarbonImmutable $to,
        ?string $direction = null,
        ?string $search = null,
        int $perPage = 25,
        bool $searchNames = false,
    ): LengthAwarePaginator {
        $page = $this->candidates($entity, $companies, $from, $to)
            ->when($direction !== null, static fn (Builder $q) => $q->where('crossings.direction', $direction))
            ->when(trim((string) $search) !== '', static function (Builder $q) use ($search, $searchNames): void {
                $like = '%'.addcslashes(trim((string) $search), '%_\\').'%';

                // A name that is masked on the page cannot be confirmed by searching for it.
                $q->where(static fn (Builder $any) => $any
                    ->whereLike('invoices.name', $like)
                    ->when($searchNames, static fn (Builder $name) => $name->orWhereLike('invoices.partner_name', $like)));
            })
            ->with(self::parties())
            ->select('invoices.*')
            ->orderByDesc('invoices.invoice_date')
            ->orderByDesc('invoices.id')
            ->paginate($perPage);

        $supplies = $this->supplies($entity, $page->getCollection());

        return $page->setCollection($supplies);
    }

    /**
     * How many documents there are in each direction, and how many were left off the list.
     *
     * @param  list<int>  $companies
     * @return array{directions: array<string, int>, same_country: int}
     */
    public function counts(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $counted = $this->candidates($entity, $companies, $from, $to)
            ->groupBy('crossings.direction')
            ->selectRaw('crossings.direction, count(*) as total')
            ->toBase()->pluck('total', 'direction');

        $directions = [];

        foreach (CrossBorderVocabulary::DIRECTIONS as $direction) {
            $directions[$direction] = (int) ($counted[$direction] ?? 0);
        }

        $all = $this->invoices($companies, $from, $to)->count();

        return ['directions' => $directions, 'same_country' => $all - array_sum($directions)];
    }

    /** @param  list<int>  $companies */
    public function document(LegalEntity $entity, array $companies, int $invoiceId): ?Supply
    {
        $invoice = Invoice::query()->withoutCompanyScope()
            ->whereIn('company_id', $companies)
            ->with(self::parties())
            ->find($invoiceId);

        return $invoice instanceof Invoice ? $this->supplies($entity, collect([$invoice]))->first() : null;
    }

    /**
     * Documents named by number, for a caller that has already settled whose they are.
     *
     * @param  list<int>  $ids
     * @return Collection<int, Supply>
     */
    public function named(LegalEntity $entity, array $ids): Collection
    {
        return $this->supplies($entity, Invoice::query()->withoutCompanyScope()->whereKey($ids)->with(self::parties())->orderBy('id')->get());
    }

    /**
     * The classes of supply and the transfers of data somebody described, as they stand on a day.
     *
     * @return Collection<int, CrossBorderFact>
     */
    public function classes(LegalEntity $entity, CarbonImmutable $on): Collection
    {
        return CrossBorderFact::query()
            ->where('legal_entity_id', $entity->id)
            ->whereNotNull('transaction_class')
            ->standingOn($on)
            ->orderBy('transaction_class')
            ->orderBy('id')
            ->get();
    }

    /**
     * Everything recorded that a rule may be answered from over a period: classes that held in it,
     * and documents dated in it that somebody described.
     *
     * @return Collection<int, Supply>
     */
    public function recordedWithin(LegalEntity $entity, CarbonImmutable $from, CarbonImmutable $to): Collection
    {
        $facts = self::standingFacts($entity)
            ->whereDate('effective_from', '<=', $to->toDateString())
            ->where(static fn (Builder $q) => $q->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from->toDateString()))
            ->get();

        return $this->fromFacts($entity, $facts, $to, static fn (Builder $q) => $q
            ->whereBetween('invoice_date', [$from->toDateString(), $to->toDateString()]));
    }

    /**
     * Every document somebody described, whenever it was, and every class that holds on a day.
     *
     * @return Collection<int, Supply>
     */
    public function described(LegalEntity $entity, CarbonImmutable $on): Collection
    {
        $facts = self::standingFacts($entity)
            ->where(static fn (Builder $q) => $q->whereNotNull('invoice_id')->orWhere(static fn (Builder $class) => $class
                ->whereDate('effective_from', '<=', $on->toDateString())
                ->where(static fn (Builder $open) => $open->whereNull('effective_to')->orWhereDate('effective_to', '>=', $on->toDateString()))))
            ->get();

        return $this->fromFacts($entity, $facts, $on, static fn (Builder $q) => $q);
    }

    /** One class of supplies, read on a day it holds. */
    public function ofClass(LegalEntity $entity, CrossBorderFact $class, CarbonImmutable $on): Supply
    {
        $day = $class->effective_to !== null ? $on->min($class->effective_to) : $on;

        return Supply::recorded($class, $entity->country_code, CarbonImmutable::parse($day->max($class->effective_from)));
    }

    /**
     * The two parties to a document, with nothing about them but what a question turns on.
     *
     * The document has already been found among the books this reader or this run may open. A contact
     * the account shares, or has since deleted, still says which country the document went to.
     *
     * @return array<int|string, mixed>
     */
    private static function parties(): array
    {
        return [
            'company:id,country_code,name',
            'partner' => static fn ($q) => $q->withoutCompanyScope()->withRemoved()->select(['id', 'country_code']),
        ];
    }

    /** @return Builder<CrossBorderFact> */
    private static function standingFacts(LegalEntity $entity): Builder
    {
        return CrossBorderFact::query()
            ->where('legal_entity_id', $entity->id)
            ->authoritative()
            ->whereNull('superseded_by_id')
            ->orderBy('id');
    }

    /**
     * The documents and the classes some recorded rows are about, each once.
     *
     * A described document is read whoever is asking, because a nightly run asks as nobody. The
     * entity settles it: a description can only have been written about a document of its own.
     *
     * @param  Collection<int, CrossBorderFact>  $facts
     * @param  callable(Builder<Invoice>): Builder<Invoice>  $narrowed
     * @return Collection<int, Supply>
     */
    private function fromFacts(LegalEntity $entity, Collection $facts, CarbonImmutable $on, callable $narrowed): Collection
    {
        $invoices = $narrowed(Invoice::query()->withoutCompanyScope()
            ->whereIn('company_id', EntityBooks::verifiedCompanies($entity))
            ->whereKey($facts->pluck('invoice_id')->filter()->all()))
            ->with(self::parties())
            ->orderBy('id')
            ->get();

        return $this->supplies($entity, $invoices)
            ->merge($facts->whereNull('invoice_id')
                ->map(static fn (CrossBorderFact $fact): Supply => Supply::recorded($fact, $entity->country_code, $on)))
            ->values();
    }

    /**
     * What each document is known to be, with the facts and the classifications read once for all.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @return Collection<int, Supply>
     */
    private function supplies(LegalEntity $entity, Collection $invoices): Collection
    {
        $ids = $invoices->pluck('id')->all();

        $facts = CrossBorderFact::query()
            ->where('legal_entity_id', $entity->id)
            ->whereIn('invoice_id', $ids)
            ->authoritative()
            ->whereNull('superseded_by_id')
            ->get()
            ->keyBy('invoice_id');

        $kinds = $this->kindsOn($entity, $ids);
        $businesses = self::businessesOn($invoices);

        // Not a list of models any more, not even where it is empty: what it is joined to has no number.
        return $invoices->toBase()->map(static fn (Invoice $invoice): Supply => Supply::onAnInvoice(
            $invoice,
            $facts->get($invoice->id),
            $kinds[(int) $invoice->id] ?? ['kind' => null, 'id' => null, 'provenance' => null],
            $entity->country_code,
            $businesses[$invoice->odoo_connection_id.':'.($invoice->commercial_partner_odoo_id ?? $invoice->partner_odoo_id)] ?? null,
        ))->values();
    }

    /**
     * Whether the other party to each document is a business. It is asked of whoever the contact stands
     * for, because an invoice may be made out to one of the people of a business.
     *
     * @param  Collection<int, Invoice>  $invoices
     * @return array<string, bool|null> by the account and the number there
     */
    private static function businessesOn(Collection $invoices): array
    {
        return Partner::query()->withoutCompanyScope()->withRemoved()
            ->whereIn('odoo_connection_id', $invoices->pluck('odoo_connection_id')->unique()->all())
            ->whereIn('odoo_id', $invoices->map(static fn (Invoice $one): mixed => $one->commercial_partner_odoo_id ?? $one->partner_odoo_id)->filter()->unique()->all())
            ->get(['odoo_connection_id', 'odoo_id', 'is_company', 'vat', 'country_code'])
            ->mapWithKeys(static fn (Partner $one): array => [$one->odoo_connection_id.':'.$one->odoo_id => $one->isABusiness()])
            ->all();
    }

    /**
     * What the products on each document were classified as, where every one of them was and they
     * all agree. A document that mixes goods and a service is not one kind of supply.
     *
     * @param  list<int>  $invoiceIds
     * @return array<int, array{kind: string|null, id: int|null, provenance: string|null}>
     */
    private function kindsOn(LegalEntity $entity, array $invoiceIds): array
    {
        return DB::table('invoice_items as line')
            ->join('invoices as document', 'document.id', '=', 'line.invoice_id')
            ->leftJoin('supply_classifications as class', fn ($join) => $this->classified($join, $entity, 'line.product_id', 'document.invoice_date'))
            ->whereIn('line.invoice_id', $invoiceIds)
            ->whereNull('line.removed_at')
            ->whereNotNull('line.product_id')
            ->groupBy('line.invoice_id')
            ->selectRaw(self::ONE_KIND.' as kind, min(class.id) as class_id, min(class.provenance) as provenance, line.invoice_id')
            ->get()
            ->mapWithKeys(static fn (object $row): array => [(int) $row->invoice_id => $row->kind === null
                ? ['kind' => null, 'id' => null, 'provenance' => null]
                : ['kind' => (string) $row->kind, 'id' => (int) $row->class_id, 'provenance' => (string) $row->provenance],
            ])
            ->all();
    }

    private const ONE_KIND = 'CASE WHEN count(*) = count(class.kind) AND count(DISTINCT class.kind) = 1 THEN min(class.kind) END';

    /**
     * The documents that cross a border or may, with the direction worked out beside each.
     *
     * @param  list<int>  $companies
     * @return Builder<Invoice>
     */
    private function candidates(LegalEntity $entity, array $companies, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        $sales = "'".implode("', '", Invoice::CUSTOMER_TYPES)."'";
        $kind = 'coalesce(fact.supply_kind, (
            SELECT '.self::ONE_KIND." FROM invoice_items line
            LEFT JOIN supply_classifications class ON class.product_id = line.product_id
                AND class.legal_entity_id = ? AND class.superseded_by_id IS NULL AND class.provenance <> 'ai_proposed'
                AND class.effective_from <= document.invoice_date
                AND (class.effective_to IS NULL OR class.effective_to >= document.invoice_date)
            WHERE line.invoice_id = document.id AND line.removed_at IS NULL AND line.product_id IS NOT NULL))";

        $columns = [
            RecordAttribute::SUPPLIER_COUNTRY => "coalesce(fact.supplier_country, upper(CASE WHEN document.move_type IN ({$sales}) THEN company.country_code ELSE partner.country_code END))",
            RecordAttribute::CUSTOMER_COUNTRY => "coalesce(fact.customer_country, upper(CASE WHEN document.move_type IN ({$sales}) THEN partner.country_code ELSE company.country_code END))",
        ];

        $read = DB::table('invoices as document')
            ->join('companies as company', 'company.id', '=', 'document.company_id')
            ->leftJoin('partners as partner', 'partner.id', '=', 'document.partner_id')
            ->leftJoin('cross_border_facts as fact', static fn ($join) => $join
                ->on('fact.invoice_id', '=', 'document.id')
                ->where('fact.legal_entity_id', $entity->id)
                ->whereNull('fact.superseded_by_id')
                ->where('fact.provenance', '<>', LegalFactKey::AI_PROPOSED))
            ->whereIn('document.company_id', $companies)
            ->whereBetween('document.invoice_date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw("document.id, fact.id as fact_id, {$kind} as moves", [$entity->id])
            ->selectRaw("{$columns[RecordAttribute::SUPPLIER_COUNTRY]} as supplier_country")
            ->selectRaw("{$columns[RecordAttribute::CUSTOMER_COUNTRY]} as customer_country")
            ->selectRaw('fact.dispatch_country, fact.destination_country');

        $home = (string) $entity->country_code;
        $direction = CrossingDirection::sql('moves', array_combine(
            [RecordAttribute::SUPPLIER_COUNTRY, RecordAttribute::CUSTOMER_COUNTRY, RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY],
            ['supplier_country', 'customer_country', 'dispatch_country', 'destination_country'],
        ), '?');

        $crossings = DB::query()->fromSub($read, 'read')
            ->selectRaw("id, {$direction} as direction", [$home, $home])
            ->where(static fn ($q) => $q
                ->whereNotNull('fact_id')
                ->orWhereRaw('(supplier_country IS NULL OR customer_country IS NULL OR supplier_country <> customer_country)'));

        return $this->invoices($companies, $from, $to)
            ->joinSub($crossings, 'crossings', 'crossings.id', '=', 'invoices.id');
    }

    /**
     * @param  list<int>  $companies
     * @return Builder<Invoice>
     */
    private function invoices(array $companies, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Invoice::query()->withoutCompanyScope()
            ->whereIn('invoices.company_id', $companies)
            ->where('invoices.state', 'posted')
            ->whereBetween('invoices.invoice_date', [$from->toDateString(), $to->toDateString()]);
    }

    /** The classification that stood on the day, for one product. */
    private function classified(mixed $join, LegalEntity $entity, string $product, string $day): mixed
    {
        return $join->on('class.product_id', '=', $product)
            ->where('class.legal_entity_id', $entity->id)
            ->whereNull('class.superseded_by_id')
            ->where('class.provenance', '<>', LegalFactKey::AI_PROPOSED)
            ->on('class.effective_from', '<=', $day)
            ->where(static fn ($q) => $q->whereNull('class.effective_to')->orWhereColumn('class.effective_to', '>=', $day));
    }
}
