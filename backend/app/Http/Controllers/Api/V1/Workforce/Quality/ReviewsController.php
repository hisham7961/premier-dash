<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Quality;

use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Quality\ReviewDesk;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Quality\GiveReviewRequest;
use App\Http\Requests\Workforce\Quality\ReviewsRequest;
use App\Http\Requests\Workforce\Quality\SetAsideRequest;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceReviewView;
use App\Models\User;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Who looked at which result, what they said, and the page on which somebody says it. */
final class ReviewsController extends Controller
{
    public const WORDS = 'workforce_quality';

    /** Somebody was quicker, or it is another result by now: read it again. */
    private const CHANGED = ['changed_meanwhile', 'it_was_given_already', 'the_result_is_another_by_now', 'the_aim_is_another_by_now', 'it_is_still_being_handed_over', 'nobody_waits_for_a_review'];

    /** Who somebody is stands in the way, whatever they say. */
    private const NOT_THEIRS = [
        'may_not_review', 'may_not_see_it', 'made_it_themselves', 'made_a_part_of_it', 'stands_over_whoever_made_it', 'works_for_whoever_made_it', 'they_review_each_other', 'asked_for_it_themselves', 'is_not_qualified_for_it', 'only_a_person_may',
        'works_in_another_office', 'not_yours_to_set_aside', 'not_yours_to_change', 'ones_own_work',
    ];

    public function __construct(private readonly ReviewDesk $desk) {}

    public function index(ReviewsRequest $request, WorkforceOffice $office): JsonResponse
    {
        $said = $request->validated();
        $who = $said['reviewer'] ?? null;
        $page = WorkforceReview::query()->seenBy($request->user())->with(WorkforceReviewView::WITH)->where('office_id', $office->id)
            ->when($said['state'] ?? null, static fn ($of, string $state) => $of->where('state', $state))
            ->when($said['kind'] ?? null, static fn ($of, string $kind) => $of->where('kind', $kind))
            ->when($said['verdict'] ?? null, static fn ($of, string $verdict) => $of->where('verdict', $verdict))
            ->when($said['order'] ?? null, static fn ($of, int|string $order) => $of->where('order_id', (int) $order))
            ->when($said['made_by'] ?? null, static fn ($of, string $worker) => $of->where('worker_id', (int) substr($worker, 1)))
            ->when($who === 'me', static fn ($of) => $of->where('reviewer_user_id', $request->user()->id))
            ->when($who !== null && $who !== 'me', static fn ($of) => $of->where($who[0] === 'd' ? 'reviewer_deployment_id' : 'reviewer_user_id', (int) substr((string) $who, 1)))
            ->orderByRaw("state = 'waiting' desc")->orderByDesc('id')->paginate((int) ($said['per_page'] ?? 25));

        return response()->json(['data' => WorkforceReviewView::lines($page->items()), 'meta' => ['total' => $page->total(), 'page' => $page->currentPage(), 'per_page' => $page->perPage(), 'last_page' => $page->lastPage(),
            'choices' => ['states' => WorkforceReviewView::named('states', [WorkforceReview::WAITING, WorkforceReview::GIVEN, WorkforceReview::WITHDRAWN]), 'kinds' => WorkforceReviewView::named('kinds', array_keys(WorkforceReview::VERDICTS)), 'verdicts' => WorkforceReviewView::named('verdicts', array_values(array_unique(array_merge(...array_values(WorkforceReview::VERDICTS)))))]]]);
    }

    public function show(Request $request, WorkforceOffice $office, int $review): JsonResponse
    {
        return response()->json(['data' => WorkforceReviewView::whole(self::found($office, $review, $request->user()), $office, $request->user())]);
    }

    public function give(GiveReviewRequest $request, WorkforceOffice $office, int $review): JsonResponse
    {
        $said = $request->validated();

        return $this->told($request, $office, $review, $this->desk->give(self::found($office, $review, $request->user()), ActingFor::person($request->user(), $office), $said['verdict'], $said, (int) $said['seen']));
    }

    public function setAside(SetAsideRequest $request, WorkforceOffice $office, int $review): JsonResponse
    {
        $said = $request->validated();

        return $this->told($request, $office, $review, $this->desk->setAside(self::found($office, $review, $request->user()), $request->user(), $said['checks'], $said['why'], (int) $said['seen']));
    }

    /** Ask for a second look at a result that counts already. */
    public function ask(Request $request, WorkforceOffice $office, int $deliverable): JsonResponse
    {
        $made = WorkforceDeliverable::query()->where('office_id', $office->id)->findOrFail($deliverable);

        if ($made->state !== WorkforceDeliverable::PASSED) {
            return Refusal::because(['the_result_does_not_count'], self::WORDS);
        }

        [$id, $problems] = $this->desk->lookAgain($made, WorkforceOrder::query()->seenBy($request->user())->findOrFail($made->order_id), ActingFor::person($request->user(), $office));

        return $id === null ? Refusal::because($problems, self::WORDS) : response()->json(['data' => WorkforceReviewView::whole(self::found($office, $id, $request->user()), $office, $request->user())], 201);
    }

    /** @param  list<string>  $problems */
    public static function refused(array $problems): JsonResponse
    {
        return Refusal::because($problems, self::WORDS, match (true) {
            array_intersect($problems, self::NOT_THEIRS) !== [] => 403,
            array_intersect($problems, self::CHANGED) !== [] => 409,
            default => 422,
        });
    }

    /** @param  list<string>  $problems */
    private function told(Request $request, WorkforceOffice $office, int $review, array $problems): JsonResponse
    {
        return $problems === [] ? $this->show($request, $office, $review) : self::refused($problems);
    }

    private static function found(WorkforceOffice $office, int $review, User $reader): WorkforceReview
    {
        return WorkforceReview::query()->seenBy($reader)->with(WorkforceReviewView::WITH)->where('office_id', $office->id)->findOrFail($review);
    }
}
