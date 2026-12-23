<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\Permissions;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Products\ProductFiles;
use App\Domain\Legal\Products\ProductSafety;
use App\Domain\Legal\Products\ProductSafetyVocabulary;
use App\Domain\Legal\Work\TaskTrail;
use App\Http\Controllers\Controller;
use App\Http\Support\ListQuery;
use App\Http\Support\ProductCaseView;
use App\Http\Support\Refusal;
use App\Models\LegalEntity;
use App\Models\Product;
use App\Models\ProductAdverseEvent;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Reports that a product harmed somebody.
 *
 * Everybody who may open the centre sees that a report exists, how serious it was and where it
 * stands. Who reported it, who was hurt and what is written about them is read only with
 * `legal.view_adverse_events`, and each time somebody opens those words the audit trail says so.
 */
final class LegalProductSafetyController extends Controller
{
    private const CATALOGUE = 'legal_products';

    private const SORTABLE = ['reported_on' => 'reported_on', 'severity' => 'severity'];

    private const WITH = ['product:id,name,default_code', 'jurisdiction:id,name,name_ar', 'recalls:id,reference,state,product_adverse_event_id'];

    public function __construct(private readonly ProductSafety $safety, private readonly ProductCaseView $view) {}

    public function index(Request $request): JsonResponse
    {
        $request->validate([
            ...ListQuery::rules(self::SORTABLE),
            'product_id' => ['sometimes', 'integer'],
            'state' => ['sometimes', 'string', 'in:'.implode(',', ProductSafetyVocabulary::EVENT_STATES)],
            'severity' => ['sometimes', 'string', 'in:'.implode(',', ProductSafetyVocabulary::SEVERITIES)],
            'open' => ['sometimes', 'boolean'],
        ]);

        $query = ProductAdverseEvent::query()
            ->with(['product:id,name,default_code', 'jurisdiction:id,name,name_ar'])
            ->when($request->filled('product_id'), fn ($query) => $query->where('product_id', $request->integer('product_id')))
            ->when($request->filled('state'), fn ($query) => $query->where('state', $request->string('state')->value()))
            ->when($request->filled('severity'), fn ($query) => $query->where('severity', $request->string('severity')->value()))
            ->when($request->has('open'), fn ($query) => $query->where('state', $request->boolean('open') ? '<>' : '=', ProductSafetyVocabulary::EVENT_CLOSED));

        $page = ListQuery::apply($query, $request, self::SORTABLE, 'reported_on', 'desc');

        return response()->json([
            'data' => collect($page->items())->map(self::summary(...))->all(),
            'meta' => ListQuery::meta($page, $request, self::SORTABLE, 'reported_on', 'desc'),
        ]);
    }

    public function show(Request $request, ProductAdverseEvent $event, AuditLogger $audit): JsonResponse
    {
        if (self::showsThePerson($request->user())) {
            $audit->log('legal.product_adverse_event_opened', $event, actor: $request->user(), companyId: (int) $event->company_id);
        }

        return response()->json(['data' => $this->present($event, $request->user())]);
    }

    public function store(Request $request, ProductFiles $files): JsonResponse
    {
        $data = $request->validate([
            'legal_entity_id' => ['required', 'integer'],
            'company_id' => ['required', 'integer'],
            'product_id' => ['required', 'integer'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'reported_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'occurred_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'source' => ['required', 'string', 'max:32'],
            'severity' => ['required', 'string', 'max:32'],
            'batch' => ['sometimes', 'nullable', 'string', 'max:96'],
            'reporter_name' => ['sometimes', 'nullable', 'string', 'max:200'],
            'reporter_contact' => ['sometimes', 'nullable', 'string', 'max:300'],
            'patient_description' => ['sometimes', 'nullable', 'string', 'max:1000'],
            'narrative' => ['sometimes', 'nullable', 'string', 'max:8000'],
        ]);

        $entity = LegalEntity::query()->find((int) $data['legal_entity_id']);

        if ($entity === null) {
            return Refusal::notFound(self::CATALOGUE);
        }

        [$product, $problems] = $files->productOf($entity, (int) $data['company_id'], (int) $data['product_id']);

        if (! $product instanceof Product) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        [$event, $problems] = $this->safety->reportHarm($entity, (int) $data['company_id'], $product, $data, $request->user());

        if ($event === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        // Whoever typed it in reads it back only if they may read it at all.
        return response()->json(['data' => $this->present($event, $request->user())], 201);
    }

    /** Move a report along its assessment. */
    public function update(Request $request, ProductAdverseEvent $event): JsonResponse
    {
        $data = $request->validate([
            'state' => ['required', 'string', 'in:'.implode(',', ProductSafetyVocabulary::EVENT_STATES)],
            'assessment' => ['sometimes', 'nullable', 'string', 'max:8000', 'not_in:'.LegalFactKey::MASK],
        ]);

        [$row, $problems] = $this->safety->moveReport($event, (string) $data['state'], $data['assessment'] ?? null, $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->present($row, $request->user())]);
    }

    /** Put right how serious it was, where or when. What follows from it is worked out again. */
    public function correct(Request $request, ProductAdverseEvent $event): JsonResponse
    {
        $data = $request->validate([
            'severity' => ['sometimes', 'string', 'max:32'],
            'jurisdiction_id' => ['sometimes', 'nullable', 'integer'],
            'reported_on' => ['sometimes', 'date_format:Y-m-d', 'before_or_equal:today'],
            'occurred_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'source' => ['sometimes', 'string', 'max:32'],
            'batch' => ['sometimes', 'nullable', 'string', 'max:96'],
            'reason' => ['required', 'string', 'max:2000'],
        ]);

        [$row, $problems] = $this->safety->correct($event, $data, (string) $data['reason'], $request->user());

        return $row === null
            ? Refusal::because($problems, self::CATALOGUE)
            : response()->json(['data' => $this->present($row, $request->user())]);
    }

    /** Give somebody something to do about it. It appears on the same task board as everything else. */
    public function storeTask(Request $request, ProductAdverseEvent $event, TaskTrail $trail): JsonResponse
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'detail' => ['sometimes', 'nullable', 'string', 'max:4000'],
            'responsible_user_id' => ['required', 'integer', 'exists:users,id'],
            'target_on' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
        ]);

        /** @var User $to */
        $to = User::query()->findOrFail((int) $data['responsible_user_id']);

        [$task, $problems] = $this->safety->assign($event, $data, $to, $request->user());

        if ($task === null) {
            return Refusal::because($problems, self::CATALOGUE);
        }

        $trail->opened($task, $request->user(), ['product_adverse_event_id' => (int) $event->id]);

        return response()->json(['data' => $this->present($event, $request->user())], 201);
    }

    public static function showsThePerson(User $reader): bool
    {
        return $reader->hasPermission(Permissions::LEGAL_VIEW_ADVERSE_EVENTS);
    }

    /**
     * What any reader of the centre sees. Nothing about the person, and nothing that says whether
     * anything about the person was written down.
     *
     * @return array<string, mixed>
     */
    public static function summary(ProductAdverseEvent $event): array
    {
        $product = $event->relationLoaded('product') ? $event->product : null;
        $market = $event->relationLoaded('jurisdiction') ? $event->jurisdiction : null;

        return [
            'id' => (int) $event->id,
            'reference' => $event->reference,
            'legal_entity_id' => (int) $event->legal_entity_id,
            'company_id' => (int) $event->company_id,
            'product_id' => (int) $event->product_id,
            'product' => $product?->name,
            'jurisdiction_id' => $event->jurisdiction_id === null ? null : (int) $event->jurisdiction_id,
            'market' => $market?->name,
            'market_ar' => $market?->name_ar,
            'reported_on' => $event->reported_on?->toDateString(),
            'occurred_on' => $event->occurred_on?->toDateString(),
            'source' => $event->source,
            'severity' => $event->severity,
            'state' => $event->state,
            'batch' => $event->batch,
        ];
    }

    /** @return array<string, mixed> */
    private function present(ProductAdverseEvent $event, User $reader): array
    {
        $event->load(self::WITH);
        $shown = self::showsThePerson($reader);
        $personal = [];

        foreach (ProductAdverseEvent::PERSONAL as $field) {
            $personal[$field] = $shown ? $event->getAttribute($field) : LegalFactKey::MASK;
        }

        return [
            ...self::summary($event),
            'personal' => $personal,
            'personal_withheld' => ! $shown,
            'may_move_to' => ProductSafetyVocabulary::EVENT_TRANSITIONS[(string) $event->state] ?? [],
            'is_closed' => $event->isClosed(),
            'assessed_at' => $event->assessed_at?->toIso8601String(),
            'corrections' => $this->view->corrections($event, $shown),
            ...$this->view->follows($event, $reader, $shown),
            'recalls' => $event->recalls->map(static fn ($recall): array => [
                'id' => (int) $recall->id, 'reference' => $recall->reference, 'state' => $recall->state,
            ])->all(),
        ];
    }
}
