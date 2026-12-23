<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Legal\Documents\Contracts\ContractPlaces;
use App\Domain\Legal\Documents\Contracts\ContractTexts;
use App\Domain\Legal\Documents\Contracts\ContractVocabulary as Vocabulary;
use App\Http\Controllers\Controller;
use App\Http\Support\ContractTextView;
use App\Http\Support\Refusal;
use App\Models\ComplianceRecord;
use App\Models\LegalContractText;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Writing contracts: the templates a company keeps, and the drafts made from them.
 *
 * Every write names the version its writer had open and answers with the text as it now is. Nothing here
 * sends a contract or signs one. Approving is asked for here and given where every approval is given.
 */
final class LegalContractTextController extends Controller
{
    private const WORDS = ContractTextView::WORDS;

    public function __construct(
        private readonly ContractTexts $texts,
        private readonly ContractTextView $view,
    ) {}

    /** Kinds of contract, the headings one usually has, and the places that fill themselves. Nobody's data. */
    public function vocabulary(): JsonResponse
    {
        return response()->json(['data' => ContractTextView::vocabulary() + ContractTextView::notes()]);
    }

    /** The templates or the drafts of one company, what was last worked on first. */
    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['sometimes', 'string', 'in:'.implode(',', Vocabulary::KINDS)],
            'record_id' => ['sometimes', 'integer'],
            'contract_type' => ['sometimes', 'nullable', 'string', 'in:'.implode(',', Vocabulary::TYPES)],
            // What was put aside or signed is over, and is shown where somebody asks for it.
            'include_ended' => ['sometimes', 'boolean'],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ]);
        $reader = $this->reader($request);
        $all = LegalContractText::query()->where('legal_entity_id', $entity->id);
        $open = ['templates' => (clone $all)->open()->templates()->count(), 'drafts' => (clone $all)->open()->drafts()->count()];

        $page = $all->with(ContractTextView::LISTED_WITH)
            ->when($data['kind'] ?? null, static fn (Builder $some, string $kind): Builder => $some->where('kind', $kind))
            ->when($data['contract_type'] ?? null, static fn (Builder $some, string $type): Builder => $some->where('contract_type', $type))
            ->when(isset($data['record_id']), static fn (Builder $some): Builder => $some->where('compliance_record_id', (int) $data['record_id']))
            ->unless($request->boolean('include_ended'), static fn (Builder $some): Builder => $some->whereNull('ended_at'))
            ->withMax('versions', 'written_at')
            ->orderByDesc('versions_max_written_at')->orderByDesc('id')
            ->paginate((int) ($data['per_page'] ?? 25));

        return response()->json([
            'data' => array_map(fn (LegalContractText $text): array => $this->view->row($text, $reader), $page->items()),
            'meta' => [
                'legal_entity_id' => (int) $entity->id,
                'total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                'open' => $open,
                'begin' => $this->view->beginnings($entity, $reader),
            ],
        ]);
    }

    /** A template in the company's own words, or a draft of one contract from a template that is in use. */
    public function store(Request $request, LegalEntity $entity): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', 'string', 'in:'.implode(',', Vocabulary::KINDS)],
            'title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'title_ar' => ['sometimes', 'nullable', 'string', 'max:255'],
            'language' => ['required_if:kind,'.Vocabulary::TEMPLATE, 'string', 'in:'.implode(',', Vocabulary::LANGUAGES)],
            'contract_type' => ['required_if:kind,'.Vocabulary::TEMPLATE, 'string', 'in:'.implode(',', Vocabulary::TYPES)],
            'clauses' => ['required_if:kind,'.Vocabulary::TEMPLATE, 'array', 'max:'.Vocabulary::MOST_CLAUSES],
            ...self::CLAUSES,
            'template_id' => ['required_if:kind,'.Vocabulary::DRAFT, 'integer'],
            'record_id' => ['sometimes', 'nullable', 'integer'],
            ...self::places(),
        ]);
        $by = $this->reader($request);

        if ($data['kind'] === Vocabulary::TEMPLATE) {
            return $this->answer($this->texts->write($entity, $data, $by), $by, 201);
        }

        $template = LegalContractText::query()->templates()->where('legal_entity_id', $entity->id)
            ->with(['approvedVersion.approval', 'legalEntity'])->find((int) $data['template_id']);
        $entry = isset($data['record_id'])
            ? ComplianceRecord::query()->ofKind('contract')->where('legal_entity_id', $entity->id)->find((int) $data['record_id'])
            : null;

        $missing = array_values(array_filter([
            $template === null ? 'template_not_in_use' : null,
            isset($data['record_id']) && $entry === null ? 'unknown_contract' : null,
        ]));

        return $template === null || $missing !== []
            ? Refusal::because($missing, self::WORDS)
            : $this->withItsPaper($this->texts->begin($template, $entry, $data, $by), $by, 201);
    }

    public function show(Request $request, LegalEntity $entity, LegalContractText $text): JsonResponse
    {
        $this->view->admit($entity, $text);

        return response()->json(['data' => $this->view->whole($text, $this->reader($request))]);
    }

    /** The words of one saved version, as they were. */
    public function version(Request $request, LegalEntity $entity, LegalContractText $text, int $version): JsonResponse
    {
        $this->view->admit($entity, $text);

        return response()->json(['data' => $this->view->version($text, $text->versions()->where('version', $version)->firstOrFail(), $this->reader($request))]);
    }

    /** Save the clauses as they now stand, all of them, as the next version. */
    public function save(Request $request, LegalEntity $entity, LegalContractText $text): JsonResponse
    {
        $this->view->admit($entity, $text);
        $data = $request->validate([
            ...self::BASED_ON,
            'clauses' => ['required', 'array', 'min:1', 'max:'.Vocabulary::MOST_CLAUSES],
            ...self::CLAUSES,
        ]);
        $by = $this->reader($request);

        return $this->nowReads($text, $this->texts->save($text, array_values($data['clauses']), (int) $data['based_on_version'], $by), $by);
    }

    /** Fill open places: with what somebody typed, and with everything that is on record by now. */
    public function fill(Request $request, LegalEntity $entity, LegalContractText $text): JsonResponse
    {
        $this->view->admit($entity, $text);
        $data = $request->validate([...self::BASED_ON, ...self::places()]);
        $by = $this->reader($request);

        return $this->nowReads($text, $this->texts->fill($text, (array) ($data['places'] ?? []), (int) $data['based_on_version'], $by), $by);
    }

    /** Put one clause in the words of a model. It is told the kind of contract, the heading and this sentence. */
    public function word(Request $request, LegalEntity $entity, LegalContractText $text): JsonResponse
    {
        $this->view->admit($entity, $text);
        $data = $request->validate([...self::BASED_ON, ...self::ONE_CLAUSE, 'says' => ['required', 'string', 'max:500']]);
        $by = $this->reader($request);

        return $this->nowReads($text, $this->texts->word($text, $data['clause'], $data['says'], (int) $data['based_on_version'], $by), $by);
    }

    /** Somebody read what a model wrote, and it is the company's own from now on. */
    public function takeOver(Request $request, LegalEntity $entity, LegalContractText $text): JsonResponse
    {
        $this->view->admit($entity, $text);
        $data = $request->validate([...self::BASED_ON, ...self::ONE_CLAUSE]);
        $by = $this->reader($request);

        return $this->nowReads($text, $this->texts->takeOver($text, $data['clause'], (int) $data['based_on_version'], $by), $by);
    }

    /** Make the paper of the draft as it stands, where that version has none yet. */
    public function paper(Request $request, LegalEntity $entity, LegalContractText $text): JsonResponse
    {
        $this->view->admit($entity, $text);

        return $this->withItsPaper([$text, []], $this->reader($request), 200);
    }

    public function requestApproval(Request $request, LegalEntity $entity, LegalContractText $text): JsonResponse
    {
        $this->view->admit($entity, $text);
        $data = $request->validate(['note' => ['sometimes', 'nullable', 'string', 'max:500']]);
        $by = $this->reader($request);
        $asked = $this->texts->askForApproval($text, $by, $data['note'] ?? null);

        // Whoever decides can read the paper as well as the page, so there is one of these very words.
        return $text->isDraft() && $asked[0] !== null
            ? $this->withItsPaper([$text, []], $by, 201)
            : $this->nowReads($text, $asked, $by, 201);
    }

    /** End it: with the signed contract that is on file by now, or without one and with a reason. */
    public function end(Request $request, LegalEntity $entity, LegalContractText $text): JsonResponse
    {
        $this->view->admit($entity, $text);
        $data = $request->validate([
            'document_id' => ['required_without:because', 'integer'],
            'because' => ['required_without:document_id', 'string', 'max:500'],
        ]);
        $by = $this->reader($request);

        return $this->nowReads($text, isset($data['document_id'])
            ? $this->texts->signedAs($text, (int) $data['document_id'], $by)
            : $this->texts->putAside($text, (string) $data['because'], $by), $by);
    }

    /** The version the writer had open. */
    private const BASED_ON = ['based_on_version' => ['required', 'integer', 'min:1']];

    private const ONE_CLAUSE = ['clause' => ['required', 'string', 'max:16']];

    /** The words of a clause and the rule it names. Whose words they are is worked out and not asked. */
    private const CLAUSES = [
        'clauses.*' => ['array'],
        'clauses.*.key' => ['sometimes', 'nullable', 'string', 'max:16'],
        'clauses.*.heading' => ['sometimes', 'nullable', 'string', 'max:'.Vocabulary::LONGEST_HEADING],
        'clauses.*.heading_ar' => ['sometimes', 'nullable', 'string', 'max:'.Vocabulary::LONGEST_HEADING],
        'clauses.*.text' => ['sometimes', 'nullable', 'string', 'max:'.Vocabulary::LONGEST_CLAUSE],
        'clauses.*.text_ar' => ['sometimes', 'nullable', 'string', 'max:'.Vocabulary::LONGEST_CLAUSE],
        'clauses.*.rule_version_id' => ['sometimes', 'nullable', 'integer'],
    ];

    /** @return array<string, list<string>> */
    private static function places(): array
    {
        return [
            'places' => ['sometimes', 'array', 'max:'.Vocabulary::MOST_CLAUSES],
            'places.*' => ['array'],
            'places.*.name' => ['required', 'string', 'max:'.ContractPlaces::LONGEST],
            'places.*.value' => ['sometimes', 'nullable', 'string', 'max:500'],
            'places.*.value_ar' => ['sometimes', 'nullable', 'string', 'max:500'],
        ];
    }

    /**
     * The same answer once the words have their paper. Where it could not be made that is said, and
     * nothing is undone: the words are saved.
     *
     * @param  array{0: LegalContractText|null, 1: list<string>}  $done
     */
    private function withItsPaper(array $done, User $by, int $status): JsonResponse
    {
        [$text, $problems] = $done;

        return $this->answer($done, $by, $status, $text === null || $problems !== [] ? [] : $this->texts->paperOf($text, $by)[1]);
    }

    /** @param  array{0: object|null, 1: list<string>}  $done */
    private function nowReads(LegalContractText $text, array $done, User $by, int $status = 200): JsonResponse
    {
        return $this->answer([$done[0] === null ? null : $text, $done[1]], $by, $status);
    }

    /**
     * @param  array{0: LegalContractText|null, 1: list<string>}  $done
     * @param  list<string>  $beside
     */
    private function answer(array $done, User $by, int $status, array $beside = []): JsonResponse
    {
        [$text, $problems] = $done;

        return $text === null || $problems !== []
            ? Refusal::because($problems, self::WORDS)
            : response()->json(['data' => $this->view->whole($text->refresh(), $by), 'meta' => ['beside' => Refusal::notes($beside, self::WORDS)]], $status);
    }

    private function reader(Request $request): User
    {
        $reader = $request->user();
        abort_unless($reader instanceof User, 401);

        return $reader;
    }
}
