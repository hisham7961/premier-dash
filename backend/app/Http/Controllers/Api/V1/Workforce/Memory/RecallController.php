<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Memory;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Contracts\Capabilities;
use App\Domain\Workforce\Knowledge\KnowledgeDesk;
use App\Domain\Workforce\Knowledge\OfficeDay;
use App\Domain\Workforce\Knowledge\Preview;
use App\Domain\Workforce\Knowledge\Recalling;
use App\Domain\Workforce\Knowledge\RecallLimits;
use App\Domain\Workforce\Knowledge\Sight;
use App\Domain\Workforce\Knowledge\Sources;
use App\Domain\Workforce\Knowledge\WhatItRestsOn;
use App\Http\Controllers\Controller;
use App\Http\Resources\Workforce\KnowledgeView;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceKnowledge;
use App\Models\WorkforceKnowledgeRead;
use App\Models\WorkforceKnowledgeTerm;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What is known about something, what an employee would be told of it, who was told what, and what the office agreed. */
final class RecallController extends Controller
{
    public function __construct(private readonly OfficeDay $day) {}

    public function known(Request $request, WorkforceOffice $office, Recalling $recall): JsonResponse
    {
        $asked = $request->validate([
            'about' => ['required', 'string', 'max:300'],
            'layers' => ['nullable', 'array'],
            'layers.*' => ['string', Rule::in(Recalling::LAYERS)],
            'not_before' => ['nullable', 'date_format:Y-m-d'],
        ]);
        $known = $recall->told(ActingFor::person($request->user(), $office), $asked['about'], new RecallLimits(30, 40000, $asked['layers'] ?? null, $asked['not_before'] ?? null), WorkforceKnowledgeRead::SEARCH);

        return response()->json(['data' => array_map(KnowledgeView::known(...), $known), 'meta' => ['today' => $this->day->of($office)]]);
    }

    public function preview(Request $request, WorkforceOffice $office, Preview $preview, Capabilities $capabilities): JsonResponse
    {
        // An employee of another office is not there, before anything else is said.
        $deployment = $request->filled('deployment_id') ? WorkforceDeployment::query()->with(['employee', 'version'])->findOrFail($request->integer('deployment_id')) : null;
        $asked = $request->validate(['about' => ['required', 'string', 'max:300'], 'deployment_id' => ['nullable', 'integer'], 'language' => ['nullable', 'string', 'in:ar,en']]);
        $acting = $deployment === null ? ActingFor::person($request->user(), $office) : ActingFor::employee($deployment, $request->user(), $office, array_values($deployment->version?->terms['permissions'] ?? []));
        [$known, $told] = $preview->of($acting, $asked['about'], $asked['language'] ?? 'ar');
        $as = array_column($told->items, null, 'key');
        $verdict = $deployment === null ? null : $capabilities->of($acting, 'find_knowledge');

        return response()->json(['data' => [
            'employee' => KnowledgeView::employee($deployment),
            // Why an employee is told nothing at all, where that is so.
            'why_nothing' => $verdict === null || $verdict->allowed ? null : 'employee_may_not_look',
            'items' => array_map(static fn (object $one): array => KnowledgeView::known($one) + ['as_told' => $as[$one->key]['text'], 'flags' => $as[$one->key]['flags'], 'names_taken_out' => $as[$one->key]['names_taken_out']], $known),
            'text' => $told->text,
            'characters' => mb_strlen($told->text),
            'classification' => $told->classification,
            'names_are_taken_out' => $told->isMinimised,
            'was_sent' => false,
        ]]);
    }

    public function reads(Request $request, WorkforceOffice $office, WhatItRestsOn $restsOn, Sources $sources): JsonResponse
    {
        $asked = $request->validate([
            'purpose' => ['nullable', 'string', Rule::in(WorkforceKnowledgeRead::PURPOSES)],
            'user_id' => ['nullable', 'integer'],
            'deployment_id' => ['nullable', 'integer'],
            'knowledge_id' => ['nullable', 'integer'],
            'page' => ['nullable', 'integer', 'between:1,1000'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);
        [$page, $perPage] = [(int) ($asked['page'] ?? 1), (int) ($asked['per_page'] ?? 25)];
        $query = WorkforceKnowledgeRead::query()->with(['reader', 'deployment.employee']);

        foreach (['purpose', 'user_id', 'deployment_id'] as $by) {
            isset($asked[$by]) && $query->where($by, $asked[$by]);
        }

        isset($asked['knowledge_id']) && $query->whereJsonContains('items', WhatItRestsOn::KNOWLEDGE.':'.$asked['knowledge_id']);
        $total = (clone $query)->count();
        $rows = $query->orderByDesc('read_at')->orderByDesc('id')->forPage($page, $perPage)->get();
        // What an item is about is told to whoever may read the item and what it rests on, and of the others that there was one.
        $ids = $rows->flatMap(static fn (WorkforceKnowledgeRead $one): array => $one->items)->filter(static fn (string $key): bool => str_starts_with($key, WhatItRestsOn::KNOWLEDGE.':'))->map(static fn (string $key): int => (int) substr($key, strlen(WhatItRestsOn::KNOWLEDGE) + 1))->unique()->values()->all();
        $sight = Sight::of($me = ActingFor::person($request->user(), $office), $today = $this->day->of($office));
        $items = $sight->narrow(WorkforceKnowledge::query())->whereKey($ids)->get();
        $stand = $restsOn->of($items->all(), $sources->ask($me, [], $today), $sight);
        $names = $items->mapWithKeys(static fn (WorkforceKnowledge $one): array => [(int) $one->id => $stand[(int) $one->id]->isGone ? null : $one->about]);

        return response()->json([
            'data' => $rows->map(static fn (WorkforceKnowledgeRead $one): array => [
                'id' => (int) $one->id, 'at' => $one->read_at->toIso8601String(), 'purpose' => $one->purpose, 'about' => $one->about, 'by' => KnowledgeView::person($one->reader), 'through' => KnowledgeView::employee($one->deployment),
                'order_id' => $one->order_id === null ? null : (int) $one->order_id, 'told' => $one->told,
                'items' => array_map(static function (string $key) use ($names): array {
                    [$kind, $id] = explode(':', $key, 2);

                    return ['kind' => $kind, 'id' => $kind === WhatItRestsOn::KNOWLEDGE && $names->has((int) $id) ? (int) $id : null, 'about' => $kind === WhatItRestsOn::KNOWLEDGE ? $names->get((int) $id) : null];
                }, $one->items),
            ])->all(),
            'meta' => ['total' => $total, 'current_page' => $page, 'per_page' => $perPage, 'last_page' => max(1, (int) ceil($total / $perPage))],
        ]);
    }

    public function terms(WorkforceOffice $office): JsonResponse
    {
        $said = WorkforceKnowledgeTerm::query()->get()->keyBy('kind');

        return response()->json(['data' => array_map(static fn (string $kind): array => [
            'kind' => $kind, 'by_rule' => $said->get($kind)?->by_rule ?? false, 'may_be_by_rule' => in_array($kind, WorkforceKnowledge::BY_RULE, true),
            'stays_days' => $said->get($kind)?->stays_days, 'forget_after_days' => $said->get($kind)?->forget_after_days,
        ], WorkforceKnowledge::KINDS)]);
    }

    public function agree(Request $request, WorkforceOffice $office, KnowledgeDesk $desk): JsonResponse
    {
        $said = $request->validate([
            'kind' => ['required', 'string', Rule::in(WorkforceKnowledge::KINDS)],
            'by_rule' => ['required', 'boolean'],
            'stays_days' => ['present', 'nullable', 'integer', 'between:1,3650'],
            'forget_after_days' => ['present', 'nullable', 'integer', 'between:1,3650'],
        ]);
        $days = static fn (string $key): ?int => $said[$key] === null ? null : (int) $said[$key];
        $problems = $desk->agree($office, $said['kind'], $request->boolean('by_rule'), $days('stays_days'), $days('forget_after_days'), $request->user());

        return $problems === [] ? $this->terms($office) : KnowledgeController::refused($problems);
    }
}
