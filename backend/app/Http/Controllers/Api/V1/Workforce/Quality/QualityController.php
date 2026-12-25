<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Quality;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\ActingFor;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Quality\CheckList;
use App\Domain\Workforce\Quality\Found;
use App\Domain\Workforce\Quality\Issues;
use App\Domain\Workforce\Quality\KindOfWork;
use App\Domain\Workforce\Quality\QualityRules;
use App\Domain\Workforce\Quality\ReviewDesk;
use App\Domain\Workforce\Quality\Severity;
use App\Domain\Workforce\Quality\WhoLooks;
use App\Domain\Workforce\Who;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Quality\ChangeRulesRequest;
use App\Http\Requests\Workforce\Quality\OutcomeRequest;
use App\Http\Support\WorkforceReviewView as View;
use App\Models\User;
use App\Models\WorkforceCheck;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDepartment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceQualityRule;
use App\Models\WorkforceReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The quality of an office on one page, the rules it holds its results to, and the way of one piece of work through them. */
final class QualityController extends Controller
{
    /** Counted over so many days. */
    private const DAYS = 30;

    /** The counts and what needs somebody now. Everything in it is narrowed to what the reader may see. */
    public function show(Request $request, WorkforceOffice $office): JsonResponse
    {
        $since = now()->subDays(self::DAYS);
        $reviews = static fn () => WorkforceReview::query()->seenBy($request->user())->where('office_id', $office->id);
        $count = static fn ($of, string $by) => $of->toBase()->selectRaw($by.' as k, count(*) as n')->groupBy($by)->pluck('n', 'k')->map(static fn (mixed $one): int => (int) $one);
        $waiting = $count($reviews()->where('state', WorkforceReview::WAITING), 'kind');
        $given = $reviews()->where('state', WorkforceReview::GIVEN)->where('given_at', '>=', $since);
        $verdicts = $count((clone $given)->whereIn('kind', [WorkforceReview::DUE, WorkforceReview::SAMPLE]), 'verdict');
        $issues = (clone $given)->pluck('findings')->flatten(1)->filter(static fn (array $one): bool => $one['severity'] !== Severity::Note->value)->countBy('issue')->sortDesc();
        // A check says nothing of what its result rests on: it is read through the results that are open to the reader.
        $looked = static fn () => WorkforceCheck::query()->where('office_id', $office->id)->where('moment', 'after')->where('created_at', '>=', $since)->whereIn('deliverable_id', WorkforceDeliverable::query()->where('office_id', $office->id)->select('id'));
        $checks = $looked()->where('state', '<>', Found::NOT_APPLICABLE)->toBase()
            ->selectRaw("key, count(*) as made, count(*) filter (where state = 'failed') as failed")->groupBy('key')->get()->sortByDesc('failed');

        return response()->json(['data' => [
            'days' => self::DAYS,
            'waiting' => ['all' => $waiting->sum(), 'due' => $waiting->get('due', 0), 'sample' => $waiting->get('sample', 0), 'third_look' => $waiting->get('third_look', 0), 'mine' => $reviews()->where('state', WorkforceReview::WAITING)->where('reviewer_user_id', $request->user()->id)->count(),
                'oldest_at' => $reviews()->where('state', WorkforceReview::WAITING)->oldest('created_at')->first()?->created_at?->toIso8601String()],
            'given' => ['all' => $verdicts->sum(), 'accepted' => $verdicts->get('accepted', 0), 'returned' => $verdicts->get('returned', 0), 'refused' => $verdicts->get('refused', 0), 'cannot_say' => $verdicts->get('cannot_say', 0),
                'by_people' => (clone $given)->whereNotNull('reviewer_user_id')->count(), 'by_ai' => (clone $given)->whereNotNull('reviewer_deployment_id')->count()],
            'results' => $looked()->distinct()->count('deliverable_id'),
            'checks' => $checks->map(static fn (object $one): array => ['key' => $one->key, ...View::check($one->key), 'made' => (int) $one->made, 'failed' => (int) $one->failed])->values()->all(),
            'issues' => $issues->map(static fn (int $n, string $issue): array => View::word('issues', $issue) + ['count' => $n])->values()->all(),
            'needs_a_look' => View::lines($reviews()->with(View::WITH)->where('state', WorkforceReview::WAITING)
                // What waits for the reader comes first, and then whatever has waited longest.
                ->orderByRaw('(reviewer_user_id is not distinct from ?) desc', [$request->user()->id])->orderBy('created_at')->orderBy('id')->limit(10)->get()),
            'may' => array_keys(array_filter(['review' => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_REVIEW, $office), 'change_rules' => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_GOVERN, $office)])),
        ]]);
    }

    public function rules(Request $request, WorkforceOffice $office, QualityRules $rules): JsonResponse
    {
        [$number, $body] = $rules->held($office);
        $versions = WorkforceQualityRule::query()->where('office_id', $office->id)->orderByDesc('number')->limit(20)->get();
        $people = User::query()->whereKey($versions->pluck('made_by')->unique())->get(['id', 'name'])->keyBy('id');

        return response()->json(['data' => [
            'number' => $number, 'rules' => ['kinds' => (object) $body['kinds'], 'departments' => (object) $body['departments']] + $body,
            // What holds in the end, the floor of the platform and what the office asks for besides, for each kind of work.
            'holds' => array_map(static function (string $kind) use ($rules, $office): array {
                $rule = $rules->for($office, $kind);

                return View::word('work_kinds', $kind) + ['look' => array_map(static fn (string $level): array => View::word('levels', $level), $rule->look), 'sample' => $rule->sample];
            }, KindOfWork::ALL),
            'bounds' => QualityRules::BOUNDS, 'least_drawn' => QualityRules::LEAST_DRAWN,
            'departments' => WorkforceDepartment::query()->where('office_id', $office->id)->orderBy('id')->get()->map(static fn (WorkforceDepartment $one): array => ['key' => $one->key, 'name' => $one->name_en, 'name_ar' => $one->name_ar])->all(),
            'checks' => array_map(static fn (array $one): array => $one + View::check($one['key']), CheckList::all()),
            'choices' => ['levels' => View::named('levels', WhoLooks::LEVELS), 'issues' => View::named('issues', Issues::ALL), 'severities' => View::named('severities', array_column(Severity::cases(), 'value'))],
            'versions' => $versions->map(static fn (WorkforceQualityRule $one): array => ['number' => $one->number, 'why' => $one->why, 'by' => Who::person($people->get($one->made_by)), 'at' => $one->created_at?->toIso8601String()])->all(),
            'may' => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_GOVERN, $office) ? ['change'] : [],
        ]]);
    }

    public function change(ChangeRulesRequest $request, WorkforceOffice $office, QualityRules $rules): JsonResponse
    {
        $problems = $rules->change($office, $request->validated('rules'), $request->validated('why'), $request->user(), (int) $request->validated('seen'));

        return $problems === [] ? $this->rules($request, $office, $rules) : ReviewsController::refused($problems);
    }

    public function order(Request $request, WorkforceOffice $office, int $order): JsonResponse
    {
        return response()->json(['data' => View::ofOrder(self::found($office, $order, $request->user()), $office, $request->user())]);
    }

    /** What came of the work, by the person who followed it. Said again, both stay. */
    public function outcome(OutcomeRequest $request, WorkforceOffice $office, int $order, ReviewDesk $desk): JsonResponse
    {
        [$review, $problems] = $desk->outcome(self::found($office, $order, $request->user()), ActingFor::person($request->user(), $office), $request->validated('verdict'), $request->validated('note'));

        return $review === null ? ReviewsController::refused($problems) : response()->json($this->order($request, $office, $order)->getData(), 201);
    }

    private static function found(WorkforceOffice $office, int $order, User $reader): WorkforceOrder
    {
        return WorkforceOrder::query()->seenBy($reader)->where('office_id', $office->id)->findOrFail($order);
    }
}
