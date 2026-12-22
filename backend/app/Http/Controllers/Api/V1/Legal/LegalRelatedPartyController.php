<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\CrossBorder\CrossBorderRecords;
use App\Domain\Legal\CrossBorder\CrossBorderVocabulary;
use App\Domain\Legal\CrossBorder\IntercompanyLedgers;
use App\Domain\Legal\CrossBorder\IntercompanyRelationships;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\CrossBorder\RelatedDealings;
use App\Domain\Legal\CrossBorder\RelatedParties;
use App\Domain\Legal\CrossBorder\TwoSides;
use App\Domain\Money\Money;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\Refusal;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\Partner;
use App\Models\RelatedParty;
use App\Models\RelatedPartyFact;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Whom an entity is related to, what it did with them over a period, and the two ledgers side by
 * side where the other one is the owner's too.
 */
final class LegalRelatedPartyController extends Controller
{
    private const CATALOGUE = LegalCrossingController::CATALOGUE;

    /** As many as somebody can look through. The rest are found by typing more of the name. */
    private const FOUND = 20;

    public function __construct(private readonly RelatedParties $parties, private readonly ReadableBooks $books) {}

    public function index(Request $request, LegalEntity $entity, RelatedDealings $dealings): JsonResponse
    {
        [$from, $to] = LegalCrossingController::period($request->validate(self::dates()));
        $reader = $request->user();
        $mayReadAmounts = $reader->hasPermission(Permissions::FINANCE_VIEW);
        $totals = $dealings->totals($entity, $this->books->of($entity), $from, $to);
        $rows = $this->parties->rows($entity, $to, $reader);

        return response()->json([
            'data' => array_values(array_map(static fn (array $row): array => [
                ...$row,
                'dealings' => array_map(static fn (array $one): array => [
                    ...$one, 'amount' => $mayReadAmounts ? $one['amount']->jsonSerialize() : null,
                ], $totals[$row['id']] ?? []),
            ], array_filter($rows, static fn (array $row): bool => $row['provenance'] !== 'ai_proposed'))),
            'meta' => [
                'from' => $from->toDateString(), 'to' => $to->toDateString(),
                'books_are_whole' => $this->books->areWhole($entity),
                'names_withheld' => ! $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
                'amounts_withheld' => ! $mayReadAmounts,
                'proposals' => array_values(array_filter($rows, static fn (array $row): bool => $row['provenance'] === 'ai_proposed' && $row['effective_to'] === null)),
                'bases' => CrossBorderVocabulary::RELATED_PARTY_BASES,
                ...self::note('declared_by_people'),
            ],
        ]);
    }

    /** Declare a related party, or correct one with `replaces_id`. */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:240'],
            'partner_id' => ['sometimes', 'nullable', 'integer'],
            'counterparty_legal_entity_id' => ['sometimes', 'nullable', 'integer'],
            'basis' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::RELATED_PARTY_BASES)],
            'basis_note' => ['sometimes', 'nullable', 'string', 'max:500'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'replaces_id' => ['sometimes', 'nullable', 'integer'],
            ...LegalCrossingController::provenance(),
        ]);

        $replaces = ($data['replaces_id'] ?? null) === null ? null : RelatedParty::query()
            ->where('legal_entity_id', $entity->id)->whereNull('superseded_by_id')->find((int) $data['replaces_id']);

        if (($data['replaces_id'] ?? null) !== null && $replaces === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$row, $problems] = $this->parties->declare($entity, $data, $request->user(), $replaces);

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->shown($request, $entity, $row)], 201);
    }

    public function confirm(Request $request, LegalEntity $entity, RelatedParty $party, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate(['checked_against' => ['required', 'string', 'max:500']]);

        return $this->after($request, $entity, $party, static fn (): array => $records->confirm($party, $data['checked_against'], $request->user()));
    }

    public function end(Request $request, LegalEntity $entity, RelatedParty $party, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate(['last_day' => ['required', 'date_format:Y-m-d']]);

        return $this->after($request, $entity, $party, static fn (): array => $records->end($party, CarbonImmutable::parse($data['last_day']), $request->user()));
    }

    /** Record where a party is resident for tax, or whether what it is paid is really its own. */
    public function learn(Request $request, LegalEntity $entity, RelatedParty $party): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', CrossBorderVocabulary::PARTY_FACTS)],
            'country_code' => ['sometimes', 'nullable', 'string', 'regex:/^[A-Z]{2}$/'],
            'holds' => ['sometimes', 'nullable', 'boolean:strict'],
            'legal_document_id' => ['sometimes', 'nullable', 'integer'],
            'effective_from' => ['required', 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            ...LegalCrossingController::provenance(),
        ]);

        if (! self::isOf($entity, $party)) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$row, $problems] = $this->parties->learn($entity, $party, $data, $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->shown($request, $entity, $party)], 201);
    }

    public function confirmFact(Request $request, LegalEntity $entity, RelatedParty $party, RelatedPartyFact $fact, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate(['checked_against' => ['required', 'string', 'max:500']]);

        return $this->after($request, $entity, $party, static fn (): array => $records->confirm($fact, $data['checked_against'], $request->user()), $fact);
    }

    public function endFact(Request $request, LegalEntity $entity, RelatedParty $party, RelatedPartyFact $fact, CrossBorderRecords $records): JsonResponse
    {
        $data = $request->validate(['last_day' => ['required', 'date_format:Y-m-d']]);

        return $this->after($request, $entity, $party, static fn (): array => $records->end($fact, CarbonImmutable::parse($data['last_day']), $request->user()), $fact);
    }

    /** What the books hold with related parties over a period, each party as the register stood on the day. */
    public function transactions(Request $request, LegalEntity $entity, RelatedDealings $dealings): JsonResponse
    {
        $data = $request->validate([
            ...self::dates(),
            ...array_intersect_key(ListQuery::rules([]), array_flip(['per_page', 'page'])),
            'party' => ['sometimes', 'nullable', 'integer'],
            'flow' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', RelatedDealings::FLOWS)],
        ]);

        [$from, $to] = LegalCrossingController::period($data);
        $reader = $request->user();
        $mayReadAmounts = $reader->hasPermission(Permissions::FINANCE_VIEW);

        $page = $dealings->page(
            $entity, $this->books->of($entity), $from, $to, isset($data['party']) ? (int) $data['party'] : null,
            $data['flow'] ?? null, (int) ($data['per_page'] ?? ListQuery::DEFAULT_PER_PAGE),
        );

        $rows = collect($page->items());
        $companies = Company::query()->whereKey($rows->pluck('company_id')->unique())->get()->keyBy('id');
        $names = RelatedParty::query()->where('legal_entity_id', $entity->id)->whereKey($rows->pluck('party_id')->unique())->get()
            ->mapWithKeys(fn (RelatedParty $party): array => [(int) $party->id => $this->parties->mayName($party, $reader) ? $party->name : null]);

        return response()->json([
            'data' => $rows->map(static fn (object $row): array => [
                'what' => $row->what,
                'id' => (int) $row->id,
                'name' => $row->name,
                'reference' => $row->reference,
                'on' => substr((string) $row->on_day, 0, 10),
                'flow' => $row->flow,
                'reverses' => (bool) $row->reverses,
                'company' => ['id' => (int) $row->company_id, 'name' => $companies->get($row->company_id)?->displayName()],
                'party' => ['id' => (int) $row->party_id, 'name' => $names->get((int) $row->party_id)],
                'amount' => $mayReadAmounts ? Money::fromDatabase($row->total, (string) $row->currency_code)->jsonSerialize() : null,
            ])->all(),
            'meta' => [
                'total' => $page->total(), 'per_page' => $page->perPage(),
                'current_page' => $page->currentPage(), 'last_page' => $page->lastPage(),
                'from' => $from->toDateString(), 'to' => $to->toDateString(),
                'books_are_whole' => $this->books->areWhole($entity),
                'names_withheld' => ! $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES),
                'amounts_withheld' => ! $mayReadAmounts,
                ...self::note('as_declared_on_the_day'),
            ],
        ]);
    }

    /** The two ledgers side by side, or this one alone. */
    public function ledgers(Request $request, LegalEntity $entity, RelatedParty $party, IntercompanyLedgers $ledgers): JsonResponse
    {
        [$from, $to] = LegalCrossingController::period($request->validate(self::dates()));

        if (! self::isOf($entity, $party)) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$data, $problems] = $ledgers->between($entity, $party, $from, $to, $request->user());

        return $data === null ? Refusal::because($problems, self::CATALOGUE) : response()->json([
            'data' => $data,
            'meta' => [
                'from' => $from->toDateString(), 'to' => $to->toDateString(),
                'books_are_whole' => $this->books->areWhole($entity),
                'amounts_withheld' => ! $request->user()->hasPermission(Permissions::FINANCE_VIEW),
                ...self::note($data['other_side']['is_open'] ? 'two_ledgers' : 'one_ledger'),
            ],
        ]);
    }

    /** Say that a row of this entity's books and a row of the other's are one transaction. */
    public function pair(Request $request, LegalEntity $entity, RelatedParty $party, TwoSides $sides, IntercompanyRelationships $relationships): JsonResponse
    {
        $data = $request->validate([
            'what' => ['required', 'string', 'in:document,payment'],
            'ours' => ['required', 'integer'],
            'theirs' => ['required', 'integer'],
            'note' => ['sometimes', 'nullable', 'string', 'max:500'],
        ]);

        $open = self::isOf($entity, $party) ? $sides->open($entity, self::otherOf($party)) : null;

        if ($open === null) {
            return self::closed();
        }

        [$link, $problems] = $relationships->pair(
            $entity, $open, $data['what'], (int) $data['ours'], (int) $data['theirs'], $data['note'] ?? null, $request->user(),
        );

        return $link === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => ['id' => (int) $link->id]], 201);
    }

    public function unpair(Request $request, LegalEntity $entity, RelatedParty $party, int $link, TwoSides $sides, IntercompanyRelationships $relationships): JsonResponse
    {
        $open = self::isOf($entity, $party) ? $sides->open($entity, self::otherOf($party)) : null;

        if ($open === null) {
            return self::closed();
        }

        $row = $open['links']->firstWhere('id', $link);

        if ($row === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        $relationships->unpair($row, $request->user());

        return response()->json(['data' => ['id' => $link, 'undone' => true]]);
    }

    /** The contacts of these books, to choose one from when declaring who a related party is. */
    public function counterparties(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate(['search' => ['required', 'string', 'min:2', 'max:120']]);

        $found = $this->books->counterparties($entity)
            ->search($data['search'])
            ->whereRaw('coalesce(commercial_partner_odoo_id, odoo_id) = odoo_id')
            ->orderBy('name')->orderBy('id')
            ->limit(self::FOUND + 1)->get();

        return response()->json([
            'data' => $found->take(self::FOUND)->map(static fn (Partner $partner): array => [
                'id' => (int) $partner->id, 'name' => $partner->name, 'country_code' => $partner->country_code,
                'odoo_connection_id' => (int) $partner->odoo_connection_id,
            ])->values()->all(),
            'meta' => ['has_more' => $found->count() > self::FOUND],
        ]);
    }

    /** @return array<string, mixed> */
    private static function dates(): array
    {
        return [
            'from' => ['sometimes', 'date_format:Y-m-d'],
            'to' => ['sometimes', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    /**
     * One refusal for every reason the other side is not to be read, so that it tells nobody which.
     */
    private static function closed(): JsonResponse
    {
        return Refusal::because(['the_other_side_is_not_open'], self::CATALOGUE, 403);
    }

    private static function otherOf(RelatedParty $party): ?int
    {
        return $party->counterparty_legal_entity_id === null ? null : (int) $party->counterparty_legal_entity_id;
    }

    private static function isOf(LegalEntity $entity, RelatedParty $party): bool
    {
        return (int) $party->legal_entity_id === (int) $entity->id && $party->superseded_by_id === null;
    }

    /** @return array<string, mixed> */
    private function shown(Request $request, LegalEntity $entity, RelatedParty $row): array
    {
        $row->load([
            'partner' => static fn ($q) => $q->withoutCompanyScope()->withRemoved(),
            'recordedBy:id,name',
            'facts' => static fn ($q) => $q->whereNull('superseded_by_id')->orderBy('id'),
        ]);

        return $this->parties->row($entity, $row, CarbonImmutable::today(), $request->user());
    }

    /** @param  callable(): array{0: Model|null, 1: list<string>}  $write */
    private function after(Request $request, LegalEntity $entity, RelatedParty $party, callable $write, ?RelatedPartyFact $fact = null): JsonResponse
    {
        if (! self::isOf($entity, $party) || ($fact !== null && (int) $fact->related_party_id !== (int) $party->id)) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$row, $problems] = $write();

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->shown($request, $entity, $row instanceof RelatedParty ? $row : $party)]);
    }

    /** @return array{note: string, note_ar: string} */
    private static function note(string $which): array
    {
        return [
            'note' => (string) __(self::CATALOGUE.'.notes.'.$which, locale: 'en'),
            'note_ar' => (string) __(self::CATALOGUE.'.notes.'.$which, locale: 'ar'),
        ];
    }
}
