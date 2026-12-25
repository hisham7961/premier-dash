<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Academy;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Academy\LessonDesk;
use App\Domain\Workforce\Academy\WorkBehind;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Academy\LessonActRequest;
use App\Http\Requests\Workforce\Academy\WriteLessonRequest;
use App\Http\Resources\Workforce\AcademyAnswer;
use App\Http\Support\Refusal;
use App\Models\WorkforceLesson;
use App\Models\WorkforceOffice;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What an office learned from what came of its work, and what it is still finding out. */
final class LessonsController extends Controller
{
    use Told;

    private const WITH = ['order', 'deployment.employee', 'maker:id,name', 'reviewer:id,name', 'settler:id,name'];

    public function __construct(private readonly LessonDesk $desk, private readonly AcademyAnswer $answer) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate(['state' => ['nullable', 'string', Rule::in(WorkforceLesson::STATES)], 'deployment_id' => ['nullable', 'integer', 'min:1'], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return self::page(WorkBehind::among(WorkforceLesson::query(), $request->user())->with(self::WITH)->when($asked['state'] ?? null, static fn ($q, $state) => $q->where('state', $state))->when($asked['deployment_id'] ?? null, static fn ($q, $id) => $q->where('deployment_id', $id))
            ->orderByDesc('id')->paginate((int) ($asked['per_page'] ?? 25)), fn (WorkforceLesson $one): array => $this->answer->lesson($one, $office, $request->user()), ['may' => ['write' => OfficesInReach::holdsFor($request->user(), Permissions::WORKFORCE_KNOWLEDGE, $office)]]);
    }

    public function show(Request $request, WorkforceOffice $office, WorkforceLesson $lesson): JsonResponse
    {
        return self::isClosed($request, $lesson) ? Refusal::notFound(self::WORDS) : self::told([], $this->whole($request, $office, $lesson));
    }

    public function store(WriteLessonRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$made, $problems] = $this->desk->write($office, $request->validated(), $request->user());

        return self::told($problems, fn (): array => $this->whole($request, $office, $made)(), 201);
    }

    public function update(WriteLessonRequest $request, WorkforceOffice $office, WorkforceLesson $lesson): JsonResponse
    {
        if (self::isClosed($request, $lesson)) {
            return Refusal::notFound(self::WORDS);
        }

        $request->validate(['lock_version' => ['required']]);

        return self::told($this->desk->change($lesson, $request->validated(), (int) $request->validated('lock_version'), $request->user()), $this->whole($request, $office, $lesson));
    }

    public function act(LessonActRequest $request, WorkforceOffice $office, WorkforceLesson $lesson): JsonResponse
    {
        if (self::isClosed($request, $lesson)) {
            return Refusal::notFound(self::WORDS);
        }

        [$said, $seen, $by, $offered] = [$request->validated(), (int) $request->validated('lock_version'), $request->user(), null];
        $problems = match ($said['act']) {
            'review' => $this->desk->review($lesson, $said['cause'], $said['cause_note'] ?? null, $said['better'], $seen, $by),
            'propose' => $this->desk->propose($lesson, $said['note'] ?? null, $seen, $by),
            'end' => $this->desk->end($lesson, $said['note'], $seen, $by),
            'offer_to_all' => (function () use ($lesson, $said, $by, &$offered): array {
                [$offered, $wrong] = $this->desk->offerToAll($lesson, ['title_en' => $said['title_en'], 'title_ar' => $said['title_ar'], 'text_en' => $said['text_en'], 'text_ar' => $said['text_ar']], $by);

                return $wrong;
            })(),
        };

        return self::told($problems, fn (): array => $this->whole($request, $office, $lesson)() + ['offered_id' => $offered]);
    }

    /** One that came of work this reader may not open is not there for them. */
    private static function isClosed(Request $request, WorkforceLesson $one): bool
    {
        return ! WorkBehind::among(WorkforceLesson::query()->whereKey($one->id), $request->user())->exists();
    }

    /** @return Closure(): array<string, mixed> */
    private function whole(Request $request, WorkforceOffice $office, WorkforceLesson $one): Closure
    {
        return fn (): array => $this->answer->lesson($one->load(self::WITH), $office, $request->user());
    }
}
