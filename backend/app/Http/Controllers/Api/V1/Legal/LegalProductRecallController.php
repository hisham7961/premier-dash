<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Approvals\OpenApprovals;
use App\Domain\Legal\Products\ProductFiles;
use App\Domain\Legal\Products\ProductRecalls;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Domain\Legal\Work\TaskTrail;
use App\Domain\Legal\Work\WorkHolder;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductRecall;
use App\Models\ProductRecallBatch;
use App\Models\ProductRecallEvent;
use App\Models\ProductRecallMarket;
use App\Models\ProductRecallText;
use App\Models\Task;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Recalls and field corrective actions, as cases inside this business.
 *
 * No route here reaches anybody outside it. A text drafted for an authority or for customers can be
 * approved, which lets a person use it, and the answer says in words that nothing was sent.
 */
final class LegalProductRecallController extends Controller
{
    private const CATALOGUE = 'legal_products';

    private const SORTABLE = ['opened_at' => 'opened_at', 'state' => 'state'];

    public function __construct(private readonly ProductRecalls $recalls) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'product_id' => ['sometimes', 'integer'],
            'open' => ['sometimes', 'boolean'],
        ]);

        $query = ProductRecall::query()
            ->with(['product:id,name,default_code', 'markets.jurisdiction:id,name,name_ar', 'batches'])
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->integer('product_id')))
            ->when($request->has('open'), fn ($query) => $request->boolean('open')
                ? $query->whereNull('settled_at')
                : $query->whereNotNull('settled_at'));

        $page = ListQuery::apply($query, $request, self::SORTABLE, 'opened_at', 'desc');

        return response()->json([
            'data' => collect($page->items())->map(self::summary(...))->all(),
            'meta' => ListQuery::meta($page, $request, self::SORTABLE, 'opened_at', 'desc'),
        ]);
    }

    public function show(Request $request, ProductRecall $recall): JsonResponse
    {
        return response()->json(['data' => $this->present($recall, $request->user())]);
    }

    public function store(Request $request, ProductFiles $files): JsonResponse
    {
        $data = $request->validate([
            'legal_entity_id' => ['required', 'integer'],
            'company_id' => ['required', 'integer'],
            'product_id' => ['required', 'integer'],
            'kind' => ['required', 'string', 'max:32'],
            'title' => ['required', 'string', 'max:200'],
            'reason' => ['required', 'string', 'max:4000'],
            'product_adverse_event_id' => ['sometimes', 'nullable', 'integer'],
            'jurisdiction_ids' => ['sometimes', 'array', 'max:60'],
            'jurisdiction_ids.*' => ['integer'],
            'batches' => ['sometimes', 'array', 'max:200'],
            'batches.*' => ['string', 'max:96'],
        ]);

        $entity = LegalEntity::query()->find((int) $data['legal_entity_id']);

        if ($entity === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$product, $problems] = $files->productOf($entity, (int) $data['company_id'], (int) $data['product_id']);

        if (! $product instanceof Product) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        [$recall, $problems] = $this->recalls->open($entity, (int) $data['company_id'], $product, $data, $request->user());

        if ($recall === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        return response()->json(['data' => $this->present($recall, $request->user())], 201);
    }

    /** Move the case to its next step, or widen it to more markets and batches. A note is required for both. */
    public function update(Request $request, ProductRecall $recall): JsonResponse
    {
        $data = $request->validate([
            'state' => ['required_without_all:jurisdiction_ids,batches', 'string', 'in:'.implode(',', ProductSafetyVocabulary::RECALL_STATES)],
            'jurisdiction_ids' => ['sometimes', 'array', 'max:60'],
            'jurisdiction_ids.*' => ['integer'],
            'batches' => ['sometimes', 'array', 'max:200'],
            'batches.*' => ['string', 'max:96'],
            'note' => ['required', 'string', 'max:4000'],
        ]);

        [$row, $problems] = isset($data['state'])
            ? $this->recalls->move($recall, (string) $data['state'], (string) $data['note'], $request->user())
            : $this->recalls->extend($recall, $data['jurisdiction_ids'] ?? [], $data['batches'] ?? [], (string) $data['note'], $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->present($row->fresh() ?? $row, $request->user())]);
    }

    /** Give somebody something to do. It appears on the same task board as everything else. */
    public function storeTask(Request $request, ProductRecall $recall, TaskTrail $trail): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'responsible_user_id' => ['required', 'integer', 'exists:users,id'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $to */
        $to = User::query()->findOrFail((int) $data['responsible_user_id']);

        [$task, $problems] = $this->recalls->assign($recall, $data, $to, $request->user());

        if ($task === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        $trail->opened($task, $request->user(), ['product_recall_id' => (int) $recall->id]);

        return response()->json(['data' => $this->present($recall, $request->user())], 201);
    }

    /** Draft words for somebody outside. A draft, and nothing else. */
    public function storeText(Request $request, ProductRecall $recall): JsonResponse
    {
        $data = $request->validate([
            'audience' => ['required', 'string', 'max:24'],
            'language' => ['required', 'string', 'size:2'],
            'body' => ['required', 'string', 'max:20000'],
        ]);

        [$text, $problems] = $this->recalls->draft($recall, $data['audience'], $data['language'], $data['body'], $request->user());

        return $text === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->present($recall, $request->user())], 201);
    }

    public function requestTextApproval(Request $request, ProductRecall $recall, ProductRecallText $text): JsonResponse
    {
        abort_unless((int) $text->product_recall_id === (int) $recall->id, 404);

        [$approval, $problems] = $this->recalls->requestTextApproval($text, $request->user());

        return $approval === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => ['approval_id' => (int) $approval->id]], 202);
    }

    public function approveText(Request $request, ProductRecall $recall, ProductRecallText $text): JsonResponse
    {
        abort_unless((int) $text->product_recall_id === (int) $recall->id, 404);

        $data = $request->validate(['approval_id' => ['required', 'integer']]);

        [$row, $problems] = $this->recalls->approveText($text, $request->user(), (int) $data['approval_id']);

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->present($recall, $request->user())]);
    }

    public function withdrawText(Request $request, ProductRecall $recall, ProductRecallText $text): JsonResponse
    {
        abort_unless((int) $text->product_recall_id === (int) $recall->id, 404);

        [$row, $problems] = $this->recalls->withdrawText($text, $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->present($recall, $request->user())]);
    }

    /** @return array<string, mixed> */
    public static function summary(ProductRecall $recall): array
    {
        $product = $recall->relationLoaded('product') ? $recall->product : null;

        return [
            'id' => (int) $recall->id,
            'reference' => $recall->reference,
            'legal_entity_id' => (int) $recall->legal_entity_id,
            'company_id' => (int) $recall->company_id,
            'product_id' => (int) $recall->product_id,
            'product' => $product?->name,
            'kind' => $recall->kind,
            'title' => $recall->title,
            'state' => $recall->state,
            'is_settled' => $recall->settled_at !== null,
            'opened_at' => $recall->opened_at?->toIso8601String(),
            'settled_at' => $recall->settled_at?->toIso8601String(),
            'markets' => $recall->markets->map(static fn (ProductRecallMarket $row): array => [
                'id' => (int) $row->jurisdiction_id,
                'name' => $row->jurisdiction?->name,
                'name_ar' => $row->jurisdiction?->name_ar,
            ])->values()->all(),
            'batches' => $recall->batches->map(static fn (ProductRecallBatch $row): array => [
                'batch' => $row->batch,
                // False means the books hold no lot of that name for this product, which in a
                // recall is worth a phone call.
                'in_the_books' => $row->inventory_lot_id !== null,
            ])->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function present(ProductRecall $recall, User $reader): array
    {
        $recall->load([
            'product:id,name,default_code', 'markets.jurisdiction:id,name,name_ar', 'batches',
            'history.actor:id,name', 'texts.approver:id,name', 'event:id,reference,severity,state',
        ]);
        $open = OpenApprovals::of(ProductRecallText::class, $recall->texts->pluck('id'));

        return [
            ...self::summary($recall),
            'reason' => $recall->reason,
            'may_move_to' => ProductSafetyVocabulary::RECALL_TRANSITIONS[(string) $recall->state] ?? [],
            'adverse_event' => $recall->event === null ? null : [
                'id' => (int) $recall->event->id,
                'reference' => $recall->event->reference,
                'severity' => $recall->event->severity,
                'state' => $recall->event->state,
            ],
            'history' => $recall->history->map(static fn (ProductRecallEvent $row): array => [
                'action' => $row->action,
                'from_state' => $row->from_state,
                'to_state' => $row->to_state,
                'note' => $row->note,
                'by' => $row->actor?->name,
                'at' => $row->occurred_at?->toIso8601String(),
            ])->all(),
            'tasks' => Task::query()->forSubject($recall)->with('assignee:id,name')
                ->orderByRaw("case when state in ('open', 'in_progress', 'blocked') then 0 else 1 end")
                ->orderBy('id')->get()
                ->map(static fn (Task $task): array => [
                    'id' => (int) $task->id,
                    'title' => $task->title,
                    'detail' => $task->detail,
                    'state' => $task->state,
                    'is_live' => in_array((string) $task->state, Task::LIVE, true),
                    'responsible' => $task->assignee?->name,
                    'target_on' => $task->target_on?->toDateString(),
                    'hand_on' => WorkHolder::handOn($task, $reader),
                ])->all(),
            'texts' => $recall->texts->map(static fn (ProductRecallText $text): array => [
                'approval' => $open[(int) $text->id] ?? null,
                'id' => (int) $text->id,
                'audience' => $text->audience,
                'language' => $text->language,
                'body' => $text->body,
                'state' => $text->state,
                'approved_by' => $text->approver?->name,
                'approved_at' => $text->approved_at?->toIso8601String(),
            ])->all(),
            // In the payload so that no client has to remember to say it.
            'transmission' => 'blocked',
            'transmission_note' => __(self::CATALOGUE.'.nothing_was_sent', [], 'en'),
            'transmission_note_ar' => __(self::CATALOGUE.'.nothing_was_sent', [], 'ar'),
        ];
    }
}
