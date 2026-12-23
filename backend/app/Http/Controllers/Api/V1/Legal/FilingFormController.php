<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Filings\FilingFacts;
use App\Domain\Legal\Filings\FilingFigures;
use App\Domain\Legal\Filings\FormField;
use App\Domain\Legal\Filings\PublishedLibrary;
use App\Http\Controllers\Concerns\AnswersForFilings;
use App\Http\Controllers\Controller;
use App\Http\Support\ReferencePresenter;
use App\Http\Support\Words;
use App\Models\LegalEntityRegistration;
use App\Models\LegalFormDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The forms authorities publish, as somebody described them here: which there are, which version is
 * for which periods, and where each field is filled from.
 *
 * No form is shipped. One that nobody has described is not in the list, and nothing here stands in
 * for it.
 */
class FilingFormController extends Controller
{
    use AnswersForFilings;

    private const RELATIONS = ['authority', 'jurisdiction', 'approval.decider'];

    public function __construct(
        private readonly PublishedLibrary $library,
        private readonly FilingFigures $figures,
    ) {}

    /** Which versions of which forms there are, for one authority or for all. */
    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['authority_id' => ['sometimes', 'integer']]);

        return response()->json([
            'data' => LegalFormDefinition::query()
                ->with(self::RELATIONS)
                ->when($asked['authority_id'] ?? null, static fn ($query, $authority) => $query->where('authority_id', '=', (int) $authority))
                ->orderBy('authority_id')->orderBy('code')->orderByDesc('effective_from')->orderByDesc('id')
                ->get()
                ->map(static fn (LegalFormDefinition $form): array => [...ReferencePresenter::row($form), 'field_count' => count($form->fields)])
                ->all(),
            'meta' => ['sources' => FormField::SOURCES, 'types' => FormField::TYPES],
        ]);
    }

    /**
     * What a field may be filled from, and so what a taxonomy can have a name for. Names of things
     * and no figures. What a person answers is known only of the forms of one authority.
     */
    public function vocabulary(Request $request): JsonResponse
    {
        $asked = $request->validate(['authority_id' => ['sometimes', 'integer']]);
        $listed = static fn (array $catalogue): array => array_map(
            static fn (string $key, array $said): array => ['key' => $key, ...$said],
            array_keys($catalogue),
            array_values($catalogue),
        );

        return response()->json(['data' => [
            'figures' => $listed($this->figures->catalogue()),
            'facts' => $listed(FilingFacts::catalogue()),
            // `registration.` and one of these, or of any other kind a registration is recorded under.
            'registrations' => array_map(static fn (string $kind): array => [
                'key' => $kind, ...Words::name('legal_entities.registration_kinds.'.$kind),
            ], LegalEntityRegistration::COMMON_KINDS),
            'answers' => isset($asked['authority_id']) ? self::answersAskedBy((int) $asked['authority_id']) : [],
            'sources' => FormField::SOURCES,
            'types' => FormField::TYPES,
        ]]);
    }

    /**
     * The fields a person answers on one authority's forms, each as its latest version names it.
     *
     * @return list<array{key: string, label: string, label_ar: string}>
     */
    private static function answersAskedBy(int $authority): array
    {
        return LegalFormDefinition::query()
            ->where('authority_id', '=', $authority)
            ->where('status', '<>', LegalFormDefinition::RETIRED)
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->get()
            ->flatMap(static fn (LegalFormDefinition $form): array => array_map(FormField::read(...), $form->fields))
            ->filter(static fn (FormField $field): bool => $field->source === FormField::ANSWER)
            ->unique(static fn (FormField $field): string => $field->key)
            ->map(static fn (FormField $field): array => ['key' => 'answer.'.$field->key, 'label' => $field->label, 'label_ar' => $field->labelAr])
            ->values()
            ->all();
    }

    public function show(Request $request, LegalFormDefinition $form): JsonResponse
    {
        return $this->answer($request, $form);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'authority_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:64'],
            'version' => ['required', 'string', 'max:32'],
            'test_only' => ['sometimes', 'boolean'],
            ...self::described('required'),
        ]);

        [$form, $problems] = $this->library->describe(LegalFormDefinition::class, ['fields' => [], ...$data], self::reader($request));

        return $form instanceof LegalFormDefinition
            ? response()->json(['data' => $this->presented($request, $form)], 201)
            : self::refused($problems);
    }

    public function update(Request $request, LegalFormDefinition $form): JsonResponse
    {
        $problems = $this->library->change($form, $request->validate(self::described('sometimes')), self::reader($request));

        return $problems === [] ? $this->answer($request, $form) : self::refused($problems);
    }

    public function destroy(Request $request, LegalFormDefinition $form): JsonResponse|Response
    {
        $problems = $this->library->remove($form, self::reader($request));

        return $problems === [] ? response()->noContent() : self::refused($problems);
    }

    /** Ask for the whole of it to be approved. It is decided with everything else that waits for a decision. */
    public function requestApproval(Request $request, LegalFormDefinition $form): JsonResponse
    {
        [$approval, $problems] = $this->library->requestApproval($form, self::reader($request));

        return $approval === null ? self::refused($problems) : response()->json(['data' => $this->presented($request, $form)], 201);
    }

    public function retire(Request $request, LegalFormDefinition $form): JsonResponse
    {
        $problems = $this->library->retire($form, self::reader($request));

        return $problems === [] ? $this->answer($request, $form) : self::refused($problems);
    }

    /** @return array<string, list<mixed>> */
    private static function described(string $presence): array
    {
        return [
            'title' => [$presence, 'string', 'max:255'],
            'title_ar' => [$presence, 'string', 'max:255'],
            'published_at' => [$presence, 'string', 'max:2000'],
            'effective_from' => [$presence, 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'fields' => ['sometimes', 'array', 'max:300'],
            'fields.*' => ['array:key,label,label_ar,section,section_ar,type,source,from,required'],
            'fields.*.key' => ['required', 'string', 'max:64'],
            'fields.*.label' => ['present', 'nullable', 'string', 'max:255'],
            'fields.*.label_ar' => ['present', 'nullable', 'string', 'max:255'],
            'fields.*.required' => ['sometimes', 'boolean'],
        ];
    }

    private function answer(Request $request, LegalFormDefinition $form): JsonResponse
    {
        return response()->json(['data' => $this->presented($request, $form)]);
    }

    /** @return array<string, mixed> */
    private function presented(Request $request, LegalFormDefinition $form): array
    {
        $form = ($form->fresh() ?? $form)->load(self::RELATIONS);

        return [
            ...ReferencePresenter::whole($form, self::reader($request)),
            'still_needs' => $this->library->stillNeeds($form, self::reader($request)),
            'field_count' => count($form->fields),
            'fields' => $form->fields,
        ];
    }
}
