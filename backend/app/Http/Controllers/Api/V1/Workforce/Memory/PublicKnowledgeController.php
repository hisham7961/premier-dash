<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Memory;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Knowledge\CommonKnowledge;
use App\Domain\Workforce\Knowledge\Words;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Models\WorkforcePublicKnowledge;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What everybody may know. Looking for something here leaves nothing behind. */
final class PublicKnowledgeController extends Controller
{
    public function __construct(private readonly CommonKnowledge $common) {}

    public function index(Request $request): JsonResponse
    {
        $states = CommonKnowledge::statesFor($request->user());
        $asked = $request->validate([
            'state' => ['nullable', 'string', Rule::in($states)],
            'kind' => ['nullable', 'string', Rule::in(WorkforcePublicKnowledge::KINDS)],
            'q' => ['nullable', 'string', 'max:200'],
            'page' => ['nullable', 'integer', 'between:1,1000'],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
        ]);
        [$page, $perPage] = [(int) ($asked['page'] ?? 1), (int) ($asked['per_page'] ?? 25)];
        $query = WorkforcePublicKnowledge::query()->where('state', $asked['state'] ?? WorkforcePublicKnowledge::APPROVED)->when($asked['kind'] ?? null, static fn ($its, string $kind) => $its->where('kind', $kind));
        $words = Words::asked($asked['q'] ?? '');

        if ($words !== []) {
            Words::narrow($query, $words);
        } elseif (trim($asked['q'] ?? '') !== '') {
            $query->whereRaw('1 = 0');
        }

        $total = (clone $query)->count();

        $rows = $query->orderByDesc('as_of')->orderByDesc('id')->forPage($page, $perPage)->get();
        $may = CommonKnowledge::mayOf($rows, $request->user());

        return response()->json(['data' => $rows->map(static fn (WorkforcePublicKnowledge $one): array => self::view($one, $may[(int) $one->id]))->all(), 'meta' => [
            'total' => $total, 'current_page' => $page, 'per_page' => $perPage, 'last_page' => max(1, (int) ceil($total / $perPage)), 'states' => $states,
            'may' => array_keys(array_filter(['propose' => $request->user()->hasPermission(Permissions::WORKFORCE_KNOWLEDGE), 'decide' => $request->user()->hasPermission(Permissions::WORKFORCE_ADMINISTER)])),
        ]]);
    }

    public function store(Request $request): JsonResponse
    {
        $said = $request->validate([
            'kind' => ['required', 'string', Rule::in(WorkforcePublicKnowledge::KINDS)],
            'title_en' => ['required', 'string', 'max:200'], 'title_ar' => ['required', 'string', 'max:200'],
            'text_en' => ['required', 'string', 'max:4000'], 'text_ar' => ['required', 'string', 'max:4000'],
            'source_name' => ['required', 'string', 'max:200'], 'source_url' => ['nullable', 'string', 'max:500', 'url:https'],
            'as_of' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'valid_until' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:as_of'],
            'replaces_id' => ['nullable', 'integer'],
        ]);
        [$id, $problems] = $this->common->propose($said, $request->user());

        return $problems === [] ? $this->one(WorkforcePublicKnowledge::query()->findOrFail($id), $request->user(), 201) : KnowledgeController::refused($problems);
    }

    public function decide(Request $request, WorkforcePublicKnowledge $public): JsonResponse
    {
        $request->validate(['agrees' => ['required', 'boolean']]);

        return $this->answered($this->common->decide($public, $request->boolean('agrees'), $request->user()), $public, $request->user());
    }

    public function withdraw(Request $request, WorkforcePublicKnowledge $public): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();

        return $this->answered($this->common->withdraw($public, $by), $public, $by);
    }

    /** @param  list<string>  $problems */
    private function answered(array $problems, WorkforcePublicKnowledge $one, User $by): JsonResponse
    {
        return $problems === [] ? $this->one($one->refresh(), $by) : KnowledgeController::refused($problems);
    }

    private function one(WorkforcePublicKnowledge $one, User $by, int $status = 200): JsonResponse
    {
        return response()->json(['data' => self::view($one, CommonKnowledge::mayOf([$one], $by)[(int) $one->id])], $status);
    }

    /**
     * @param  list<string>  $may
     * @return array<string, mixed>
     */
    private static function view(WorkforcePublicKnowledge $one, array $may): array
    {
        return [
            'id' => (int) $one->id, 'kind' => $one->kind, 'title' => $one->title_en, 'title_ar' => $one->title_ar, 'text' => $one->text_en, 'text_ar' => $one->text_ar, 'source' => ['name' => $one->source_name, 'url' => $one->source_url],
            // It belongs to no company and so to no clock: it is over once its last day is over everywhere.
            'as_of' => $one->as_of->toDateString(), 'valid_until' => $one->valid_until?->toDateString(), 'is_over' => $one->valid_until !== null && $one->valid_until->toDateString() < now('-12:00')->toDateString(), 'state' => $one->state, 'replaces_id' => $one->replaces_id === null ? null : (int) $one->replaces_id, 'decided_at' => $one->decided_at?->toIso8601String(),
            'may' => $may,
        ];
    }
}
