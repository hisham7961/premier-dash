<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\CrossBorderRecords;
use App\Domain\Legal\CrossBorder\CrossBorderReview;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\Crossings;
use App\Domain\Legal\CrossBorder\CrossingView;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\CrossBorder\Supply;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Rules\RecordAttribute;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\Refusal;
use App\Models\CrossBorderFact;
use App\Models\Invoice;
use App\Models\LegalEntity;
use App\Models\SupplyClassification;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * An entity's supplies across a border, what is recorded about each, and what the rules make of it.
 *
 * The documents are the mirror's and are only read. A country nobody recorded is reported missing
 * and never filled in with the company's own.
 */
final class LegalCrossingController extends Controller
{
    public const CATALOGUE = 'legal_cross_border';

    /** The period a list covers when nobody chose one. */
    private const MONTHS_SHOWN = 12;

    public function __construct(
        private readonly Crossings $crossings,
        private readonly ReadableBooks $books,
        private readonly CrossingView $view,
        private readonly EntityClock $clock,
    ) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            ...array_intersect_key(ListQuery::rules([]), array_flip(['per_page', 'page'])),
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
            'direction' => ['sometimes', 'string', 'in:'.implode(',', CrossBorderVocabulary::DIRECTIONS)],
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
        ]);

        [$from, $to] = self::period($entity, $data);
        $companies = $this->books->of($entity);
        $names = $request->user()->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);

        $page = $this->crossings->documents(
            $entity, $companies, $from, $to, $data['direction'] ?? null, $data['search'] ?? null,
            (int) ($data['per_page'] ?? ListQuery::DEFAULT_PER_PAGE), searchNames: $names,
        );

        return response()->json([
            'data' => $this->view->rows($entity, collect($page->items()), $request->user()),
            'classes' => $this->view->classes($entity, $this->crossings->classes($entity, $to), $to),
            'meta' => [
                'total' => $page->total(), 'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'from' => $from->toDateString(), 'to' => $to->toDateString(),
                ...$this->crossings->counts($entity, $companies, $from, $to),
                'companies' => count($companies),
                ...$this->books->besideAList($entity, $from->toDateString()),
                'names_withheld' => ! $names,
                'amounts_withheld' => ! $request->user()->hasPermission(Permissions::FINANCE_VIEW),
                'note' => __(self::CATALOGUE.'.notes.same_country', locale: 'en'),
                'note_ar' => __(self::CATALOGUE.'.notes.same_country', locale: 'ar'),
            ],
        ]);
    }

    public function showDocument(Request $request, LegalEntity $entity, int $invoice): JsonResponse
    {
        $supply = $this->crossings->document($entity, $this->books->of($entity), $invoice);

        return $supply === null
            ? Refusal::notFound(self::CATALOGUE)
            : $this->whole($entity, $this->view->whole($entity, $supply, $request->user()));
    }

    public function showClass(Request $request, LegalEntity $entity, CrossBorderFact $class): JsonResponse
    {
        return $this->whole($entity, $this->view->whole($entity, $this->classIn($entity, $class), $request->user()));
    }

    /** Say what is known about one document in the books. */
    public function describeDocument(Request $request, LegalEntity $entity, int $invoice, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate(self::described());
        $document = $this->books->document($entity, $invoice);

        if (! $document instanceof Invoice) {
            return Refusal::because(['the_document_is_not_in_these_books'], self::CATALOGUE, 404);
        }

        [$row, $problems] = $records->describe($entity, $document, $data, $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : $this->showDocument($request, $entity, $invoice)->setStatusCode(201);
    }

    /** Describe a class of supplies or a transfer of data, or correct one already described. */
    public function describeClass(Request $request, LegalEntity $entity, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate([
            ...self::described(),
            'record_kind' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::RECORD_KINDS)],
            'transaction_class' => ['required', 'string', 'max:160'],
            'data_category' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', CrossBorderVocabulary::DATA_CATEGORIES)],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'replaces_id' => ['sometimes', 'nullable', 'integer'],
        ]);

        $replaces = ($data['replaces_id'] ?? null) === null ? null : $this->standing($entity, (int) $data['replaces_id']);

        if (($data['replaces_id'] ?? null) !== null && $replaces === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$row, $problems] = $records->describe($entity, null, $data, $request->user(), $replaces);

        if ($row === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        return $this->whole($entity, $this->view->whole($entity, $this->classOf($entity, $row), $request->user()))->setStatusCode(201);
    }

    public function confirm(Request $request, LegalEntity $entity, CrossBorderFact $record, CrossBorderRecords $records): JsonResponse
    {
        $this->mustBeOpen($entity, $record);
        $data = $request->validate(['checked_against' => ['required', 'string', 'max:500']]);

        return $this->after($entity, fn (): array => $records->confirm($record, $data['checked_against'], $request->user()), $request->user());
    }

    public function end(Request $request, LegalEntity $entity, CrossBorderFact $record, CrossBorderRecords $records): JsonResponse
    {
        $this->mustBeOpen($entity, $record);
        $data = $request->validate(['last_day' => ['required', 'date_format:Y-m-d']]);

        return $this->after($entity, fn (): array => $records->end($record, CarbonImmutable::parse($data['last_day']), $request->user()), $request->user());
    }

    /** Put the questions there are about one document to the approved rules, and keep the answers. */
    public function determineDocument(Request $request, LegalEntity $entity, int $invoice, CrossBorderReview $review): JsonResponse
    {
        $supply = $this->crossings->document($entity, $this->books->of($entity), $invoice);

        if ($supply === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        $review->ofSupply($entity, $supply, $request->user());

        return $this->whole($entity, $this->view->whole($entity, $supply, $request->user()));
    }

    public function determineClass(Request $request, LegalEntity $entity, CrossBorderFact $class, CrossBorderReview $review): JsonResponse
    {
        $supply = $this->classIn($entity, $class);
        $review->ofSupply($entity, $supply, $request->user());

        return $this->whole($entity, $this->view->whole($entity, $supply, $request->user()));
    }

    /** The products these books trade in, and what each is in law. */
    public function classifications(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            ...array_intersect_key(ListQuery::rules([]), array_flip(['per_page', 'page'])),
            'search' => ['sometimes', 'nullable', 'string', 'max:120'],
            'only' => ['sometimes', 'string', 'in:classified,unclassified'],
            'as_of' => ['sometimes', 'date_format:Y-m-d'],
        ]);

        return response()->json($this->view->classifications(
            $entity, $this->books, $this->clock->asked($entity, $data['as_of'] ?? null),
            $data['search'] ?? null, $data['only'] ?? null, (int) ($data['per_page'] ?? ListQuery::DEFAULT_PER_PAGE),
        ));
    }

    public function classify(Request $request, LegalEntity $entity, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate([
            'product_id' => ['required', 'integer'],
            'kind' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::SUPPLY_KINDS)],
            'basis' => ['required', 'string', 'max:2000'],
            'legal_source_version_id' => ['sometimes', 'nullable', 'integer'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            ...self::provenance(),
        ]);

        $product = $this->books->product($entity, (int) $data['product_id']);

        if ($product === null) {
            return Refusal::because(['the_product_is_not_in_these_books'], self::CATALOGUE);
        }

        [$row, $problems] = $records->classify($entity, $product, $data, $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => CrossingView::classification($row->load('document:id'))], 201);
    }

    public function confirmClassification(Request $request, LegalEntity $entity, SupplyClassification $classification, CrossBorderRecords $records): JsonResponse
    {
        // A product is in one company's books, and whoever holds another of the entity's says nothing about it.
        // They are answered as for a number nobody has, before the form is read: any other answer would say that it is there.
        abort_if((int) $classification->legal_entity_id !== (int) $entity->id || $this->books->product($entity, (int) $classification->product_id) === null, 404);

        $data = $request->validate(['checked_against' => ['required', 'string', 'max:500']]);

        [$row, $problems] = $records->confirm($classification, $data['checked_against'], $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => CrossingView::classification($row->load('document:id'))]);
    }

    /** @return array<string, mixed> the fields a description may fill in */
    private static function described(): array
    {
        $country = ['sometimes', 'nullable', 'string', 'regex:/^[A-Z]{2}$/'];

        return [
            RecordAttribute::SUPPLY_KIND => ['sometimes', 'nullable', 'string', 'in:'.implode(',', CrossBorderVocabulary::SUPPLY_KINDS)],
            RecordAttribute::SUPPLIER_COUNTRY => $country,
            RecordAttribute::CUSTOMER_COUNTRY => $country,
            RecordAttribute::STORAGE_COUNTRY => $country,
            RecordAttribute::DISPATCH_COUNTRY => $country,
            RecordAttribute::DESTINATION_COUNTRY => $country,
            'place_of_supply_country' => $country,
            RecordAttribute::CUSTOMER_IS_A_BUSINESS => ['sometimes', 'nullable', 'boolean'],
            ...self::provenance(),
        ];
    }

    /** @return array<string, mixed> who says so */
    public static function provenance(): array
    {
        return [
            'provenance' => ['sometimes', 'string', 'in:'.LegalFactKey::AI_PROPOSED],
            'confidence' => ['sometimes', 'nullable', 'decimal:0,4', 'between:0,1'],
            'checked_against' => ['sometimes', 'nullable', 'string', 'max:500'],
            'source_note' => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * The days asked about, or the year that ends today where the entity is.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public static function period(LegalEntity $entity, array $data): array
    {
        $to = (new EntityClock)->asked($entity, $data['to'] ?? null);

        return [
            isset($data['from']) ? CarbonImmutable::parse($data['from']) : $to->addDay()->subMonthsNoOverflow(self::MONTHS_SHOWN),
            $to,
        ];
    }

    private function standing(LegalEntity $entity, int $id): ?CrossBorderFact
    {
        return CrossBorderFact::query()
            ->where('legal_entity_id', $entity->id)->whereNotNull('transaction_class')->whereNull('superseded_by_id')
            ->find($id);
    }

    /** The class an address names. Answered as a number nobody has where it names a description of a document instead. */
    private function classIn(LegalEntity $entity, CrossBorderFact $class): Supply
    {
        $supply = $this->classOf($entity, $class);
        abort_if($supply === null, 404);

        return $supply;
    }

    private function classOf(LegalEntity $entity, CrossBorderFact $class): ?Supply
    {
        return (int) $class->legal_entity_id === (int) $entity->id && $class->transaction_class !== null
            ? $this->crossings->ofClass($entity, $class, $this->clock->date($entity))
            : null;
    }

    /**
     * A document is in one company's books, and the entity may have two. Asked before the form is read and before
     * anything is written, and answered as a number nobody has is: any other answer would say that the record is there.
     */
    private function mustBeOpen(LegalEntity $entity, CrossBorderFact $record): void
    {
        abort_unless((int) $record->legal_entity_id === (int) $entity->id
            && ($record->invoice_id === null || $this->books->document($entity, (int) $record->invoice_id) !== null), 404);
    }

    /** @param  callable(): array{0: CrossBorderFact|null, 1: list<string>}  $write */
    private function after(LegalEntity $entity, callable $write, User $reader): JsonResponse
    {
        [$row, $problems] = $write();

        if ($row === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        $supply = $row->invoice_id === null
            ? $this->classOf($entity, $row)
            : $this->crossings->document($entity, $this->books->of($entity), (int) $row->invoice_id);

        return $supply === null
            ? Refusal::notFound(self::CATALOGUE)
            : $this->whole($entity, $this->view->whole($entity, $supply, $reader));
    }

    /** @param  array<string, mixed>  $data */
    private function whole(LegalEntity $entity, array $data): JsonResponse
    {
        return response()->json([
            'data' => $data,
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'note' => __(self::CATALOGUE.'.notes.asked_of_a_document', locale: 'en'),
                'note_ar' => __(self::CATALOGUE.'.notes.asked_of_a_document', locale: 'ar'),
            ],
        ]);
    }
}
