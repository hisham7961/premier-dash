<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Executives\ExecutiveReview;
use App\Domain\Ai\Executives\ReviewRead;
use App\Http\Controllers\Controller;
use App\Models\LegalEntity;
use App\Models\LegalExecutiveRun;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The reviews the executives go through together about one legal entity.
 *
 * Asking for one starts work that reads and proposes. Nothing here approves, sends or pays, and what a
 * review wants done waits on the task list and on the page where approvals are decided.
 */
class LegalExecutiveReviewController extends Controller
{
    /** The longest period one review looks back over: two years and a leap day. */
    private const MOST_DAYS_BACK = 731;

    public function __construct(private readonly ReviewRead $reviews) {}

    public function index(Request $request, LegalEntity $entity): JsonResponse
    {
        $asked = $request->validate(['page' => ['sometimes', 'integer', 'min:1'], 'per_page' => ['sometimes', 'integer', 'between:1,50']]);
        /** @var User $reader */
        $reader = $request->user();
        $page = LegalExecutiveRun::query()->with(['steps', 'onBehalfOf'])
            ->where('legal_entity_id', $entity->id)->latest('id')
            ->paginate((int) ($asked['per_page'] ?? 20), page: (int) ($asked['page'] ?? 1));

        return response()->json([
            'data' => $page->getCollection()->map(fn (LegalExecutiveRun $run): array => $this->reviews->line($run, $reader))->values(),
            'meta' => [
                'total' => $page->total(), 'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
                'days_ahead' => ['usual' => ExecutiveReview::DAYS_AHEAD, 'least' => 7, 'most' => 365],
                'may_have_words' => $reader->hasPermission(Permissions::AI_USE),
            ],
        ]);
    }

    public function store(Request $request, LegalEntity $entity, ExecutiveReview $executives): JsonResponse
    {
        /** @var User $by */
        $by = $request->user();
        $asked = $request->validate([
            'from' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'required_with:to'],
            'to' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'required_with:from', 'after_or_equal:from', static function (string $attribute, mixed $value, callable $fail) use ($request): void {
                $from = $request->input('from');

                if (is_string($from) && CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse((string) $value)) >= self::MOST_DAYS_BACK) {
                    $fail(__('legal.executive_review_period'));
                }
            }],
            'days_ahead' => ['sometimes', 'nullable', 'integer', 'between:7,365'],
            'with_words' => ['sometimes', 'boolean'],
        ]);
        // Putting it into words is a use of the assistant, and is refused here rather than step by step.
        abort_if(($asked['with_words'] ?? false) && ! $by->hasPermission(Permissions::AI_USE), 403);

        $run = $executives->ask($entity, $by, [
            'from' => $asked['from'] ?? null,
            'to' => $asked['to'] ?? null,
            'days_ahead' => $asked['days_ahead'] ?? null,
            'with_words' => (bool) ($asked['with_words'] ?? false),
            'locale' => app()->getLocale(),
        ]);

        return response()->json(['data' => $this->reviews->line($run->load(['steps', 'onBehalfOf']), $by)], 202);
    }

    public function show(Request $request, LegalEntity $entity, LegalExecutiveRun $review): JsonResponse
    {
        abort_unless((int) $review->legal_entity_id === (int) $entity->id, 404);
        /** @var User $reader */
        $reader = $request->user();

        return response()->json(['data' => $this->reviews->of($review->load('onBehalfOf'), $reader)]);
    }
}
