<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Filings\FilingChecks;
use App\Domain\Legal\Filings\FormField;
use App\Domain\Legal\Filings\LayoutLibrary;
use App\Domain\Legal\Filings\LayoutPlace;
use App\Domain\Legal\Filings\LayoutRules;
use App\Domain\Legal\Filings\LayoutSettings;
use App\Domain\Legal\Filings\PublishedLibrary;
use App\Domain\Support\CharacterSet;
use App\Http\Controllers\Concerns\AnswersForFilings;
use App\Http\Controllers\Controller;
use App\Http\Support\ReferencePresenter;
use App\Models\LegalFormLayout;
use App\Models\LegalFormLayoutFile;
use App\Providers\Legal\LaidOutFilings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * How authorities want the file laid out that they take a form in, as somebody described it here: each
 * element, position or column, and what goes into it.
 *
 * No layout is shipped. What one looks like is shown with figures that are plainly invented, and none
 * of a company's.
 */
class FilingLayoutController extends Controller
{
    use AnswersForFilings;

    private const RELATIONS = ['authority', 'jurisdiction', 'approval.decider', 'form'];

    private const SCHEMAS = 'files:id,layout_id,path,sha256';

    public function __construct(
        private readonly PublishedLibrary $library,
        private readonly LayoutLibrary $layouts,
    ) {}

    /** Which versions of which layouts there are, for one form or one authority, or for all. */
    public function index(Request $request): JsonResponse
    {
        $asked = $request->validate(['authority_id' => ['sometimes', 'integer'], 'form_id' => ['sometimes', 'integer']]);

        return response()->json(['data' => LegalFormLayout::query()
            ->with(self::RELATIONS)
            ->when($asked['authority_id'] ?? null, static fn ($query, $authority) => $query->where('authority_id', '=', (int) $authority))
            ->when($asked['form_id'] ?? null, static fn ($query, $form) => $query->where('form_definition_id', '=', (int) $form))
            ->orderBy('authority_id')->orderBy('code')->orderByDesc('effective_from')->orderByDesc('id')
            ->get()
            ->map(self::row(...))
            ->all()]);
    }

    public function show(Request $request, LegalFormLayout $layout): JsonResponse
    {
        return $this->answer($request, $layout);
    }

    /** What a file laid out this way looks like, out of invented figures. Nothing of it is kept. */
    public function preview(LegalFormLayout $layout): JsonResponse
    {
        [$shown, $problems] = LaidOutFilings::preview($layout, (string) __('legal.layout_preview'));

        if ($shown === null) {
            return self::refused($problems);
        }

        $schema = $shown['schema'] === null ? null : FilingChecks::describeSchema($shown['schema']);

        return response()->json(['data' => [...$shown, 'schema_label' => $schema['en'] ?? null, 'schema_label_ar' => $schema['ar'] ?? null]]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'form_definition_id' => ['required', 'integer'],
            'code' => ['required', 'string', 'max:64'],
            'version' => ['required', 'string', 'max:32'],
            'kind' => ['required', Rule::in(LegalFormLayout::KINDS)],
            'test_only' => ['sometimes', 'boolean'],
            ...self::described('required'),
        ]);

        [$layout, $problems] = $this->library->describe(LegalFormLayout::class, ['settings' => [], 'places' => [], ...$data], self::reader($request));

        return $layout instanceof LegalFormLayout
            ? response()->json(['data' => $this->presented($request, $layout)], 201)
            : self::refused($problems);
    }

    public function update(Request $request, LegalFormLayout $layout): JsonResponse
    {
        $problems = $this->library->change($layout, $request->validate(self::described('sometimes')), self::reader($request));

        return $problems === [] ? $this->answer($request, $layout) : self::refused($problems);
    }

    public function destroy(Request $request, LegalFormLayout $layout): JsonResponse|Response
    {
        $problems = $this->library->remove($layout, self::reader($request));

        return $problems === [] ? response()->noContent() : self::refused($problems);
    }

    /** Ask for the whole of it to be approved. It is decided with everything else that waits for a decision. */
    public function requestApproval(Request $request, LegalFormLayout $layout): JsonResponse
    {
        [$approval, $problems] = $this->library->requestApproval($layout, self::reader($request));

        return $approval === null ? self::refused($problems) : response()->json(['data' => $this->presented($request, $layout)], 201);
    }

    public function retire(Request $request, LegalFormLayout $layout): JsonResponse
    {
        $problems = $this->library->retire($layout, self::reader($request));

        return $problems === [] ? $this->answer($request, $layout) : self::refused($problems);
    }

    /** The authority's schema, as published, or one of the files it is made of. */
    public function upload(Request $request, LegalFormLayout $layout): JsonResponse
    {
        $data = $request->validate([
            'path' => ['sometimes', 'nullable', 'string', 'max:200'],
            'contents' => ['required', 'file', 'max:8192'],
        ]);

        [$file, $problems] = $this->layouts->addFile(
            $layout,
            (string) ($data['path'] ?? $data['contents']->getClientOriginalName()),
            (string) $data['contents']->get(),
            self::reader($request),
        );

        return $file === null ? self::refused($problems) : response()->json(['data' => $this->presented($request, $layout)], 201);
    }

    public function removeUpload(Request $request, LegalFormLayout $layout, int $schema): JsonResponse
    {
        $file = LegalFormLayoutFile::query()->where('layout_id', '=', $layout->id)->findOrFail($schema);
        $problems = $this->layouts->removeFile($file, $layout, self::reader($request));

        return $problems === [] ? $this->answer($request, $layout) : self::refused($problems);
    }

    /** @return array<string, list<mixed>> */
    private static function described(string $presence): array
    {
        $words = static fn (int $longest): array => ['sometimes', 'nullable', 'string', 'max:'.$longest];
        $one = static fn (array $of): array => ['sometimes', 'nullable', Rule::in($of)];
        $whole = static fn (int $from, int $to): array => ['sometimes', 'nullable', 'integer', 'min:'.$from, 'max:'.$to];
        $kinds = ['sometimes', 'nullable', 'array', 'max:'.count(FormField::TYPES)];

        return [
            'title' => [$presence, 'string', 'max:255'],
            'title_ar' => [$presence, 'string', 'max:255'],
            'published_at' => [$presence, 'string', 'max:2000'],
            'effective_from' => [$presence, 'date_format:Y-m-d'],
            'effective_to' => ['sometimes', 'nullable', 'date_format:Y-m-d'],

            'settings' => ['sometimes', 'array:namespaces,records,characters,line_end,file,separator,headings,sheet,each'],
            'settings.namespaces' => ['sometimes', 'array', 'max:30'],
            'settings.namespaces.*' => ['array:prefix,address'],
            'settings.namespaces.*.prefix' => $words(64),
            'settings.namespaces.*.address' => $words(2000),
            'settings.records' => ['sometimes', 'array', 'max:60'],
            'settings.records.*' => ['array:key,name,type,length,each'],
            'settings.records.*.key' => ['required', 'string', 'max:64'],
            'settings.records.*.name' => $words(120),
            'settings.records.*.type' => $words(32),
            'settings.records.*.length' => $whole(1, 20000),
            'settings.records.*.each' => $kinds,
            'settings.records.*.each.*' => [Rule::in(FormField::TYPES)],
            'settings.characters' => $one(CharacterSet::ALL),
            'settings.line_end' => $one(array_keys(LayoutSettings::LINE_ENDS)),
            'settings.file' => $one(LayoutSettings::SHEETS),
            'settings.separator' => $one(array_keys(LayoutSettings::SEPARATORS)),
            'settings.headings' => ['sometimes', 'nullable', 'boolean'],
            'settings.sheet' => $words(31),
            'settings.each' => $kinds,
            'settings.each.*' => [Rule::in(FormField::TYPES)],

            'places' => ['sometimes', 'array', 'max:600'],
            'places.*' => ['array:key,name,source,from,text,inside,prefix,attribute,each,record,position,width,align,filling,decimals,mark,rounding,sign,plus,minus,day,longest,cut,without'],
            'places.*.key' => ['required', 'string', 'max:64'],
            'places.*.name' => ['present', 'nullable', 'string', 'max:255'],
            'places.*.source' => $one(LayoutPlace::SOURCES),
            'places.*.from' => $words(128),
            'places.*.text' => $words(1000),
            'places.*.inside' => $words(64),
            'places.*.prefix' => $words(64),
            'places.*.attribute' => ['sometimes', 'nullable', 'boolean'],
            'places.*.each' => $kinds,
            'places.*.each.*' => [Rule::in(FormField::TYPES)],
            'places.*.record' => $words(64),
            'places.*.position' => $whole(1, 20000),
            'places.*.width' => $whole(1, 2000),
            'places.*.align' => $one([LayoutPlace::LEFT, LayoutPlace::RIGHT]),
            'places.*.filling' => $words(1),
            'places.*.decimals' => $whole(0, 6),
            'places.*.mark' => $one(LayoutPlace::MARKS),
            'places.*.rounding' => $one(LayoutPlace::ROUNDINGS),
            'places.*.sign' => $one(LayoutPlace::SIGNS),
            'places.*.plus' => $words(8),
            'places.*.minus' => $words(8),
            'places.*.day' => $one(array_keys(LayoutPlace::DAYS)),
            'places.*.longest' => $whole(1, 20000),
            'places.*.cut' => ['sometimes', 'nullable', 'boolean'],
            'places.*.without' => $one(LayoutPlace::WITHOUT),
        ];
    }

    private function answer(Request $request, LegalFormLayout $layout): JsonResponse
    {
        return response()->json(['data' => $this->presented($request, $layout)]);
    }

    /** @return array<string, mixed> */
    private static function row(LegalFormLayout $layout): array
    {
        return [
            ...ReferencePresenter::row($layout),
            ...self::ofItsForm($layout),
            'kind' => (string) $layout->kind,
            'format' => $layout->format(),
            'place_count' => count($layout->places),
        ];
    }

    /** @return array{form_definition_id: int, form: string, form_ar: string} */
    private static function ofItsForm(LegalFormLayout $layout): array
    {
        return ['form_definition_id' => (int) $layout->form_definition_id, 'form' => $layout->form->named()['en'], 'form_ar' => $layout->form->named()['ar']];
    }

    /** @return array<string, mixed> */
    private function presented(Request $request, LegalFormLayout $layout): array
    {
        $layout = ($layout->fresh() ?? $layout)->load([...self::RELATIONS, self::SCHEMAS]);

        return [
            ...self::row($layout),
            ...ReferencePresenter::whole($layout, self::reader($request)),
            'still_needs' => $this->library->stillNeeds($layout, self::reader($request)),
            'settings' => $layout->settings,
            'places' => $layout->places,
            'files' => $layout->files->map(static fn (LegalFormLayoutFile $file): array => [
                'id' => (int) $file->id, 'path' => (string) $file->path, 'sha256' => (string) $file->sha256,
            ])->all(),
            // What a place can be filled from, and what no place takes.
            'fields' => array_map(static fn (array $field): array => array_intersect_key($field, ['key' => true, 'label' => true, 'label_ar' => true, 'type' => true, 'source' => true]), $layout->form->fields),
            'without_a_place' => array_map(static fn (FormField $field): array => [
                'key' => $field->key, 'label' => $field->label, 'label_ar' => $field->labelAr,
            ], LayoutRules::of($layout)->withoutAPlace()),
        ];
    }
}
