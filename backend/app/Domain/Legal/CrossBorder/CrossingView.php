<?php

declare(strict_types=1);

namespace App\Domain\Legal\CrossBorder;

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Domain\Money\Money;
use App\Models\CrossBorderDetermination;
use App\Models\CrossBorderFact;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\LegalObligation;
use App\Models\Product;
use App\Models\SupplyClassification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A supply across a border as a reader sees it: the document, what is known, and what follows.
 *
 * The customer's name and the amount are the reader's only with their own permissions. Where one is
 * left out the field is still there and empty, and the list says once why.
 */
final readonly class CrossingView
{
    private const PLACES = [
        RecordAttribute::SUPPLIER_COUNTRY, RecordAttribute::CUSTOMER_COUNTRY, RecordAttribute::STORAGE_COUNTRY,
        RecordAttribute::DISPATCH_COUNTRY, RecordAttribute::DESTINATION_COUNTRY,
    ];

    /**
     * @param  Collection<int, Supply>  $supplies  all of them documents
     * @return list<array<string, mixed>>
     */
    public function rows(LegalEntity $entity, Collection $supplies, User $reader): array
    {
        $ids = $supplies->pluck('id')->all();
        $documents = Invoice::query()->withoutCompanyScope()->whereKey($ids)->with('company')->get()->keyBy('id');
        $answers = self::standing($entity, CrossBorderVocabulary::ABOUT_AN_INVOICE, $ids);
        $raised = self::countRaised($entity, 'invoices', $ids);
        $confirmed = CrossBorderFact::query()->where('legal_entity_id', $entity->id)
            ->whereIn('invoice_id', $ids)->whereNull('superseded_by_id')->authoritative()
            ->pluck('provenance', 'invoice_id');

        return $supplies->map(static fn (Supply $supply): array => [
            ...self::outline($supply),
            'document' => self::document($documents->get($supply->id), $reader),
            'is_described' => isset($confirmed[$supply->id]),
            'is_confirmed' => ($confirmed[$supply->id] ?? null) === 'verified',
            'answers' => ($answers[$supply->id] ?? collect())->map(self::brief(...))->values()->all(),
            'obligations' => $raised[$supply->id] ?? 0,
        ])->values()->all();
    }

    /**
     * @param  Collection<int, CrossBorderFact>  $classes
     * @return list<array<string, mixed>>
     */
    public function classes(LegalEntity $entity, Collection $classes, CarbonImmutable $on): array
    {
        $ids = $classes->pluck('id')->all();
        $answers = self::standing($entity, CrossBorderVocabulary::ABOUT_A_CROSSING, $ids);
        $raised = self::countRaised($entity, 'cross_border_facts', $ids);

        return $classes->map(static fn (CrossBorderFact $class): array => [
            ...self::outline(Supply::recorded($class, $entity->country_code, $on)),
            'title' => $class->transaction_class,
            'record_kind' => $class->record_kind,
            // As it was read when the class was recorded, so a filter and a row never disagree.
            'direction' => $class->direction,
            'is_digital_service' => $class->is_digital_service,
            ...$class->provenanceBlock(),
            'answers' => ($answers[$class->id] ?? collect())->map(self::brief(...))->values()->all(),
            'obligations' => $raised[$class->id] ?? 0,
        ])->values()->all();
    }

    /** @return array<string, mixed> */
    public function whole(LegalEntity $entity, Supply $supply, User $reader): array
    {
        $isADocument = $supply->about === CrossBorderVocabulary::ABOUT_AN_INVOICE;
        $document = $isADocument
            ? Invoice::query()->withoutCompanyScope()->with('company')->find($supply->id)
            : null;

        $descriptions = CrossBorderFact::query()
            ->where('legal_entity_id', $entity->id)
            ->where($isADocument ? 'invoice_id' : 'id', $supply->id)
            ->with('recordedBy:id,name')->orderByDesc('id')->get();

        $answers = CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->where('subject_type', $supply->about)->where('subject_id', $supply->id)
            ->standing()->orderBy('id')->get();

        $standing = $descriptions->first(static fn (CrossBorderFact $one): bool => $one->superseded_by_id === null && ! $one->isProposal());

        return [
            ...self::outline($supply),
            'document' => self::document($document, $reader),
            'title' => $standing?->transaction_class,
            'record_kind' => $standing?->record_kind ?? CrossBorderVocabulary::SUPPLY,
            'on' => $supply->on->toDateString(),
            'stated_place' => $supply->statedPlace,
            'values' => array_map(static fn (string $field): array => [
                'field' => $field,
                'value' => $supply->values[$field] ?? null,
                'source' => $supply->sources[$field] ?? null,
            ], CrossBorderFact::RECORDED),
            'description' => $standing === null ? null : self::description($standing),
            // What a model suggested and nobody has accepted or turned down.
            'proposals' => $descriptions->filter(static fn (CrossBorderFact $one): bool => $one->superseded_by_id === null && $one->isProposal() && $one->effective_to === null)
                ->map(self::description(...))->values()->all(),
            'earlier' => $descriptions->whereNotNull('superseded_by_id')->map(self::description(...))->values()->all(),
            'products' => $isADocument ? $this->productsOn($entity, $supply) : [],
            'questions' => SupplyQuestion::about($supply),
            'answers' => DeterminationView::many($answers),
            'obligations' => array_map(self::obligation(...), RecordedDealings::raisedBy(
                $entity, $isADocument ? 'invoices' : 'cross_border_facts', $supply->id,
            )),
        ];
    }

    /**
     * One page of products beside what each is in law. The books' own type is shown as theirs.
     *
     * @return array{data: list<array<string, mixed>>, meta: array<string, mixed>}
     */
    public function classifications(LegalEntity $entity, ReadableBooks $books, CarbonImmutable $on, ?string $search, ?string $only, int $perPage): array
    {
        $standing = SupplyClassification::query()
            ->where('legal_entity_id', $entity->id)->authoritative()->standingOn($on);
        $companies = $books->of($entity);

        $page = Product::query()->withoutCompanyScope()
            ->whereIn('odoo_connection_id', $books->connections($entity))
            ->where(static fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $companies))
            ->where('active', true)
            ->when(trim((string) $search) !== '', static function ($q) use ($search): void {
                $like = '%'.addcslashes(trim((string) $search), '%_\\').'%';
                $q->where(static fn ($any) => $any->whereLike('name', $like)->orWhereLike('default_code', $like));
            })
            ->when($only === 'classified', static fn ($q) => $q->whereIn('id', (clone $standing)->select('product_id')))
            ->when($only === 'unclassified', static fn ($q) => $q->whereNotIn('id', (clone $standing)->select('product_id')))
            ->orderBy('name')->orderBy('id')
            ->paginate($perPage);

        $held = (clone $standing)->with('document:id')->whereIn('product_id', collect($page->items())->pluck('id'))->orderBy('id')->get()->keyBy('product_id');

        return [
            'data' => collect($page->items())->map(static fn (Product $product): array => [
                'product_id' => (int) $product->id,
                'name' => $product->name,
                'reference' => $product->default_code,
                'books_type' => $product->product_type,
                'classification' => $held->has($product->id) ? self::classification($held->get($product->id)) : null,
            ])->all(),
            'meta' => [
                'total' => $page->total(), 'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'as_of' => $on->toDateString(),
                'classified' => (clone $standing)->distinct()->count('product_id'),
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function classification(SupplyClassification $row): array
    {
        return [
            'id' => (int) $row->id,
            'product_id' => (int) $row->product_id,
            'kind' => $row->kind,
            'basis' => $row->basis,
            'legal_source_version_id' => $row->legal_source_version_id === null ? null : (int) $row->legal_source_version_id,
            'legal_document_id' => $row->document === null ? null : (int) $row->document->id,
            ...$row->provenanceBlock(),
        ];
    }

    /** @return array<string, mixed> */
    private static function outline(Supply $supply): array
    {
        return [
            'about' => $supply->about,
            'id' => $supply->id,
            'moves' => $supply->moves,
            'direction' => $supply->direction,
            'missing' => $supply->missing(),
            'countries' => array_map(
                static fn (string $field): mixed => $supply->values[$field] ?? null,
                array_combine(self::PLACES, self::PLACES),
            ),
        ];
    }

    /** @return array<string, mixed>|null */
    private static function document(?Invoice $invoice, User $reader): ?array
    {
        return $invoice === null ? null : [
            'name' => $invoice->name,
            'type' => $invoice->move_type,
            'date' => $invoice->invoice_date?->toDateString(),
            'company' => ['id' => (int) $invoice->company_id, 'name' => $invoice->company?->displayName()],
            'counterparty' => $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES) ? $invoice->partner_name : null,
            'amount' => $reader->hasPermission(Permissions::FINANCE_VIEW)
                ? Money::fromDatabase($invoice->amount_total, (string) $invoice->currency_code)->jsonSerialize()
                : null,
        ];
    }

    /** @return array<string, mixed> */
    private static function description(CrossBorderFact $row): array
    {
        return [
            'id' => (int) $row->id,
            ...array_map(static fn (string $field): mixed => $row->{$field}, array_combine(CrossBorderFact::RECORDED, CrossBorderFact::RECORDED)),
            'place_of_supply_country' => $row->place_of_supply_country,
            ...$row->provenanceBlock(),
            'confidence' => $row->confidence,
            'recorded_at' => $row->recorded_at->toIso8601String(),
            'recorded_by' => $row->recordedBy?->name,
        ];
    }

    /** @return array<string, mixed> */
    private static function brief(CrossBorderDetermination $row): array
    {
        return ['question' => $row->question, 'status' => $row->status, 'outcome' => $row->outcome];
    }

    /** @return array<string, mixed> */
    public static function obligation(LegalObligation $row): array
    {
        return [
            'id' => (int) $row->id,
            'title' => $row->rule?->title,
            'title_ar' => $row->rule?->title_ar,
            'jurisdiction' => DeterminationView::place($row->jurisdiction),
            'applicability' => $row->applicability,
            'compliance_status' => $row->compliance_status,
            'period_start' => $row->period_start?->toDateString(),
            'period_end' => $row->period_end?->toDateString(),
            'due_on' => $row->due_on?->toDateString(),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function productsOn(LegalEntity $entity, Supply $supply): array
    {
        $ids = DB::table('invoice_items')->where('invoice_id', $supply->id)->whereNull('removed_at')
            ->whereNotNull('product_id')->distinct()->pluck('product_id');

        $held = SupplyClassification::query()
            ->where('legal_entity_id', $entity->id)->whereIn('product_id', $ids)
            ->authoritative()->standingOn($supply->on)->with('document:id')->orderBy('id')->get()->keyBy('product_id');

        return Product::query()->withoutCompanyScope()->withRemoved()->whereKey($ids)->orderBy('name')->get()
            ->map(static fn (Product $product): array => [
                'product_id' => (int) $product->id,
                'name' => $product->name,
                'reference' => $product->default_code,
                'books_type' => $product->product_type,
                'classification' => $held->has($product->id) ? self::classification($held->get($product->id)) : null,
            ])->values()->all();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<int, Collection<int, CrossBorderDetermination>>
     */
    private static function standing(LegalEntity $entity, string $about, array $ids): Collection
    {
        return CrossBorderDetermination::query()
            ->where('legal_entity_id', $entity->id)
            ->where('subject_type', $about)->whereIn('subject_id', $ids)
            ->standing()->orderBy('id')->get()->groupBy('subject_id');
    }

    /**
     * How many obligations each record is behind.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private static function countRaised(LegalEntity $entity, string $table, array $ids): array
    {
        return DB::table('legal_obligation_contributions as line')
            ->crossJoin(DB::raw("jsonb_array_elements(line.applicability_reason->'records') as record"))
            ->where('line.legal_entity_id', $entity->id)
            ->whereRaw("record->>'table' = ?", [$table])
            ->whereIn(DB::raw("(record->>'id')::bigint"), $ids)
            ->groupByRaw("record->>'id'")
            ->selectRaw("record->>'id' as id, count(DISTINCT line.legal_obligation_id) as total")
            ->pluck('total', 'id')->map(intval(...))->all();
    }
}
