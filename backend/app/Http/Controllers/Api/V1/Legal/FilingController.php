<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyContext;
use App\Domain\Legal\Closing\FilingDraft;
use App\Domain\Legal\CrossBorder\ReadableBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\Filings\FilingAuthorities;
use App\Domain\Legal\Filings\FilingCounts;
use App\Domain\Legal\Filings\FilingReadiness;
use App\Domain\Legal\Filings\FilingRegister;
use App\Domain\Legal\Filings\FilingWords;
use App\Domain\Legal\Filings\SubmissionGate;
use App\Http\Controllers\Concerns\AnswersForFilings;
use App\Http\Controllers\Controller;
use App\Http\Support\FilingPresenter;
use App\Http\Support\ListAcross;
use App\Models\Company;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Models\LegalEntity;
use App\Models\LegalFiling;
use App\Models\LegalFormDefinition;
use App\Models\LegalObligation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The filing register: what is being filed, for whom, with which authority, and where it stands.
 *
 * Both scopes are the model's own. A filing of a company or an entity this reader does not reach was
 * never in the query, so its address answers 404.
 */
class FilingController extends Controller
{
    use AnswersForFilings;

    public function __construct(
        private readonly FilingRegister $register,
        private readonly FilingPresenter $presenter,
        private readonly CompanyContext $companies,
        private readonly ReadableBooks $books,
    ) {}

    /**
     * The register, the next one to hand in first. The original and every amendment of it have a row each.
     *
     * Asked of all the reader's companies in `entities`, how many there are and whose books are left out
     * is told company by company.
     */
    public function index(Request $request, ListAcross $lists): JsonResponse
    {
        if (! $request->filled('entities')) {
            return $this->listing($request);
        }

        return $lists->over($request, fn (array $companies, int $off): JsonResponse => $this->listing($request, $companies, $off));
    }

    /** @param  list<LegalEntity>|null  $several  where several companies were asked about by name */
    private function listing(Request $request, ?array $several = null, int $off = 0): JsonResponse
    {
        $asked = $request->validate([
            'legal_entity_id' => ['sometimes', 'integer'],
            'status' => ['sometimes', Rule::in(LegalFiling::STATUSES)],
            'jurisdiction_id' => ['sometimes', 'integer'],
            'per_page' => ['sometimes', 'integer', 'between:1,100'],
        ]);

        $register = LegalFiling::query()
            ->with(FilingPresenter::RELATIONS)
            ->when($asked['legal_entity_id'] ?? null, static fn ($query, $entity) => $query->where('legal_entity_id', '=', (int) $entity))
            // Where the duty it answers is owed.
            ->when($asked['jurisdiction_id'] ?? null, static fn ($query, $place) => $query->whereHas(
                'obligation', static fn ($duty) => $duty->whereIn('jurisdiction_id', Jurisdiction::idsWithin((int) $place)),
            ))
            ->soonestFirst();

        $rows = (clone $register)
            ->when($asked['status'] ?? null, static fn ($query, $status) => $query->where('status', '=', $status))
            ->paginate((int) ($asked['per_page'] ?? 50));
        $each = $several === null ? [] : $this->countedForEach($several, $asked['jurisdiction_id'] ?? null);
        $next = $register->whereNotIn('status', LegalFiling::FILED)->first();

        return response()->json([
            'data' => array_map(FilingPresenter::summary(...), $rows->items()),
            'meta' => [
                'total' => $rows->total(),
                'per_page' => $rows->perPage(),
                'current_page' => $rows->currentPage(),
                'last_page' => $rows->lastPage(),
                'statuses' => array_map(
                    static fn (string $status): array => ['key' => $status, 'label' => LegalFiling::describe($status)['en'], 'label_ar' => LegalFiling::describe($status)['ar']],
                    LegalFiling::STATUSES,
                ),
                // Whatever stage the list is narrowed to.
                'next' => $next === null ? null : FilingPresenter::summary($next),
                ...($several === null
                    ? $this->booksLeftOut(isset($asked['legal_entity_id']) ? LegalEntity::query()->find((int) $asked['legal_entity_id']) : null)
                    : ListAcross::about(ListAcross::counting($several, $each), $off)),
                'sending_is_open' => SubmissionGate::isOpen(),
                'disclaimer' => FilingReadiness::disclaimer(),
            ],
        ]);
    }

    /**
     * How many filings each company has, how many are still to be handed in, and which of its books are
     * not in the answer.
     *
     * @param  list<LegalEntity>  $companies
     * @return array<int, array<string, mixed>>
     */
    private function countedForEach(array $companies, int|string|null $place): array
    {
        $each = FilingCounts::ofEach(ListAcross::numbers($companies), $place === null ? null : (int) $place);

        foreach ($companies as $company) {
            $each[(int) $company->id] += $this->booksLeftOut($company);
        }

        return $each;
    }

    /** What a filing of this entity may be opened for, with whom, on which form and for which books. */
    public function options(LegalEntity $entity): JsonResponse
    {
        $open = LegalFiling::query()
            ->where('legal_entity_id', '=', $entity->id)
            ->where('version', '=', 1)
            ->get()
            ->groupBy('legal_obligation_id');

        $obligations = LegalObligation::query()
            ->where('legal_entity_id', '=', $entity->id)
            ->where('applicability', '<>', 'no')
            ->with(['rule', 'jurisdiction', 'determinedByVersion'])
            ->untoldLast()
            ->orderByRaw('due_on is null, due_on asc')
            ->orderBy('id')
            ->limit(200)
            ->get();

        $forms = LegalFormDefinition::query()->approved()->orderBy('code')->orderByDesc('effective_from')->get()->groupBy('authority_id');
        $authorities = FilingAuthorities::read();

        return response()->json(['data' => [
            'planned' => $entity->isPlanned(),
            // Its own, where it is not on Odoo, have no number: a return is opened for them by naming none.
            'books' => array_map(
                static fn (Company|LegalEntity $whose): array => ['id' => Book::of($whose)->companyId, 'name' => $whose->displayName(), 'name_ar' => $whose->displayName('ar')],
                array_values(array_filter($this->books->sets($entity), fn (Company|LegalEntity $whose): bool => $whose instanceof LegalEntity || in_array((int) $whose->id, $this->companies->ids(), true))),
            ),
            ...$this->booksLeftOut($entity),
            'obligations' => $obligations->map(static fn (LegalObligation $obligation): array => [
                'id' => (int) $obligation->id,
                'title' => $obligation->called()['en'],
                'title_ar' => $obligation->called()['ar'],
                'jurisdiction' => $obligation->jurisdiction?->name,
                'jurisdiction_ar' => $obligation->jurisdiction?->name_ar ?? $obligation->jurisdiction?->name,
                'applicability' => $obligation->applicability,
                'period_from' => $obligation->period_start?->toDateString(),
                'period_to' => $obligation->period_end?->toDateString(),
                ...FilingPresenter::period($obligation->period_start, $obligation->period_end),
                'due_on' => $obligation->due_on?->toDateString(),
                // What the rule calls the form, whether or not anybody has described it here.
                'form_code' => $obligation->determinedByVersion?->outcome['form'] ?? null,
                'authorities' => array_map(static fn (LegalAuthority $authority): array => [
                    'id' => (int) $authority->id,
                    'name' => $authority->name,
                    'name_ar' => $authority->name_ar ?? $authority->name,
                    'forms' => ($forms->get($authority->id) ?? collect())
                        ->filter(static fn (LegalFormDefinition $form): bool => $obligation->period_end === null || $form->isFor($obligation->period_end->toDateString()))
                        ->map(static fn (LegalFormDefinition $form): array => [
                            'id' => (int) $form->id, 'code' => $form->code, 'version' => $form->version, 'test_only' => $form->isInvented(),
                            'title' => $form->title, 'title_ar' => $form->title_ar,
                            'effective_from' => $form->effective_from->toDateString(),
                            'effective_to' => $form->effective_to?->toDateString(),
                        ])->values()->all(),
                ], $authorities->of((int) $obligation->jurisdiction_id)),
                'filings' => ($open->get($obligation->id) ?? collect())
                    ->map(static fn (LegalFiling $filing): array => ['id' => (int) $filing->id, 'company_id' => $filing->book()->companyId])
                    ->values()->all(),
            ])->all(),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'legal_obligation_id' => ['required', 'integer'],
            'authority_id' => ['required', 'integer'],
            'company_id' => ['sometimes', 'nullable', 'integer'],
            'form_definition_id' => ['sometimes', 'nullable', 'integer'],
            'form_code' => ['sometimes', 'nullable', 'string', 'max:64'],
            'period_from' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'period_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        [$filing, $problems] = $this->register->open($data, self::reader($request));

        return $filing === null
            ? self::refused($problems)
            : response()->json(['data' => $this->presenter->whole($filing->fresh() ?? $filing, self::reader($request))], 201);
    }

    public function show(Request $request, LegalFiling $filing): JsonResponse
    {
        return $this->answer($request, $filing);
    }

    /** Fill it in on another version of the authority's form, or on none. */
    public function update(Request $request, LegalFiling $filing): JsonResponse
    {
        $data = $request->validate(['form_definition_id' => ['present', 'nullable', 'integer']]);
        $form = null;

        if ($data['form_definition_id'] !== null) {
            $form = LegalFormDefinition::query()->find((int) $data['form_definition_id']);

            if ($form === null) {
                return self::refused(['unknown:form']);
            }
        }

        $problems = $this->register->useForm($filing, $form, self::reader($request));

        return $problems === [] ? $this->answer($request, $filing) : self::refused($problems);
    }

    /** What nothing here can work out, typed in by a person. */
    public function answers(Request $request, LegalFiling $filing): JsonResponse
    {
        $data = $request->validate([
            'answers' => ['required', 'array', 'max:300'],
            'answers.*' => ['nullable', 'string', 'max:2000'],
        ]);

        $problems = $this->register->answer($filing, $data['answers'], self::reader($request));
        // A form's fields are quoted by the key the authority gave them. The lines of the statement have names.
        $named = array_map(static fn (array $line): array => ['en' => $line['label'], 'ar' => $line['label_ar']], FilingDraft::lines());

        return $problems === [] ? $this->answer($request, $filing) : self::refused(FilingWords::say($problems, $named));
    }

    /** Another version of a filing that has been handed in. The earlier one stays as it is. */
    public function amend(Request $request, LegalFiling $filing): JsonResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:2000']]);
        [$next, $problems] = $this->register->amend($filing, (string) $data['reason'], self::reader($request));

        return $next === null
            ? self::refused($problems)
            : response()->json(['data' => $this->presenter->whole($next->fresh() ?? $next, self::reader($request))], 201);
    }

    private function answer(Request $request, LegalFiling $filing): JsonResponse
    {
        return response()->json(['data' => $this->presenter->whole($filing->fresh() ?? $filing, self::reader($request))]);
    }

    /**
     * The entity's books whose filings are not in the answer: by name where the reader may choose
     * them, and only counted where they may not, so that an empty register is not read as no filing.
     *
     * @return array{books_not_shown: list<string>, books_closed: int}
     */
    private function booksLeftOut(?LegalEntity $entity): array
    {
        if ($entity === null) {
            return ['books_not_shown' => [], 'books_closed' => 0];
        }

        $theirs = $this->books->companies($entity);

        return [
            'books_not_shown' => $theirs->whereNotIn('id', $this->companies->ids())
                ->map(static fn (Company $company): string => $company->displayName())
                ->values()
                ->all(),
            'books_closed' => count(EntityBooks::verifiedCompanies($entity)) - $theirs->count(),
        ];
    }
}
