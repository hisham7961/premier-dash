<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Academy\FeedbackDesk;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Academy\GiveFeedbackRequest;
use App\Http\Requests\Workforce\Academy\ReviewFeedbackRequest;
use App\Http\Resources\Workforce\AcademyAnswer;
use App\Http\Support\Refusal;
use App\Http\Support\WorkforceOrderView;
use App\Models\WorkforceFeedback;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What people say of results. Whoever teaches sees all of it, and everybody else what they said themselves. */
final class FeedbackController extends Controller
{
    use Told;

    private const WITH = ['order.task', 'deployment.employee', 'sayer:id,name', 'reviewer:id,name'];

    public function __construct(private readonly FeedbackDesk $desk, private readonly AcademyAnswer $answer) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate(['state' => ['nullable', 'string', Rule::in(WorkforceFeedback::STATES)], 'order' => ['nullable', 'integer', 'min:1'], 'deployment_id' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return self::page(WorkforceFeedback::query()->with(self::WITH)->when(! $this->teaches($request, $office), static fn ($q) => $q->where('said_by', $request->user()->id))
            ->when($asked['state'] ?? null, static fn ($q, $state) => $q->where('state', $state))->when($asked['order'] ?? null, static fn ($q, $id) => $q->where('order_id', $id))->when($asked['deployment_id'] ?? null, static fn ($q, $id) => $q->where('deployment_id', $id))
            ->orderByDesc('id')->paginate((int) ($asked['per_page'] ?? 25)), fn (WorkforceFeedback $one): array => $this->answer->feedback($one, $office, $request->user()), ['may' => self::mayTeach($request, $office)]);
    }

    public function show(Request $request, WorkforceOffice $office, WorkforceFeedback $feedback): JsonResponse
    {
        return $this->teaches($request, $office) || (int) $feedback->said_by === (int) $request->user()->id ? self::told([], $this->whole($request, $office, $feedback)) : Refusal::notFound(self::WORDS);
    }

    public function store(GiveFeedbackRequest $request, WorkforceOffice $office, int $order): JsonResponse
    {
        $work = WorkforceOrder::query()->find($order);

        // Work that rests on what they may not see is not there for them, whatever its number.
        if ($work === null || WorkforceOrderView::closed([$work], $request->user()) !== []) {
            return Refusal::notFound(self::WORDS);
        }

        [$said, $problems] = $this->desk->say($work, $request->validated(), $request->user());

        return self::told($problems, fn (): array => $this->whole($request, $office, $said)(), 201);
    }

    public function review(ReviewFeedbackRequest $request, WorkforceOffice $office, WorkforceFeedback $feedback): JsonResponse
    {
        if ($feedback->order !== null && WorkforceOrderView::closed([$feedback->order], $request->user()) !== []) {
            return Refusal::notFound(self::WORDS);
        }

        return self::told($this->desk->review($feedback, $request->boolean('accepts'), $request->validated(), (int) $request->validated('lock_version'), $request->user()), $this->whole($request, $office, $feedback));
    }

    private function teaches(Request $request, WorkforceOffice $office): bool
    {
        return OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_TRAIN, $office);
    }

    /** @return Closure(): array<string, mixed> */
    private function whole(Request $request, WorkforceOffice $office, WorkforceFeedback $one): Closure
    {
        return fn (): array => $this->answer->feedback($one->load(self::WITH), $office, $request->user());
    }
}
