<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Academy;

use App\Domain\Workforce\Academy\OwnCurricula;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Academy\SettleRequest;
use App\Http\Requests\Workforce\Academy\WriteCurriculumRequest;
use App\Http\Resources\Workforce\AcademyAnswer;
use App\Models\WorkforceCurriculum;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What an office asks to be known beside what a role asks for. */
final class CurriculaController extends Controller
{
    use Told;

    private const WITH = ['maker:id,name', 'approver:id,name', 'deployment.employee'];

    public function __construct(private readonly OwnCurricula $own, private readonly AcademyAnswer $answer) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate(['state' => ['nullable', 'string', Rule::in(WorkforceCurriculum::STATES)], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return self::page(WorkforceCurriculum::query()->with(self::WITH)->when($asked['state'] ?? null, static fn ($q, $state) => $q->where('state', $state))->orderByDesc('id')->paginate((int) ($asked['per_page'] ?? 25))->tap(static fn ($page) => AcademyAnswer::ahead($page->getCollection())),
            fn (WorkforceCurriculum $one): array => $this->answer->ownCurriculum($one, $office, $request->user()), ['may' => self::mayTeach($request, $office)]);
    }

    public function show(Request $request, WorkforceOffice $office, WorkforceCurriculum $curriculum): JsonResponse
    {
        return self::one($this->answer->ownCurriculum($curriculum->load(self::WITH), $office, $request->user()));
    }

    public function store(WriteCurriculumRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$made, $problems] = $this->own->write($office, $request->validated(), $request->user());

        return self::told($problems, fn (): array => $this->answer->ownCurriculum($made->load(self::WITH), $office, $request->user()), 201);
    }

    public function update(WriteCurriculumRequest $request, WorkforceOffice $office, WorkforceCurriculum $curriculum): JsonResponse
    {
        $request->validate(['lock_version' => ['required']]);

        return self::told($this->own->change($curriculum, $request->validated(), (int) $request->validated('lock_version'), $request->user()), fn (): array => $this->answer->ownCurriculum($curriculum->load(self::WITH), $office, $request->user()));
    }

    public function act(SettleRequest $request, WorkforceOffice $office, WorkforceCurriculum $curriculum): JsonResponse
    {
        $seen = (int) $request->validated('lock_version');
        $problems = $request->validated('act') === 'approve' ? $this->own->approve($curriculum, $seen, $request->user()) : $this->own->end($curriculum, (string) $request->validated('why'), $seen, $request->user());

        return self::told($problems, fn (): array => $this->answer->ownCurriculum($curriculum->load(self::WITH), $office, $request->user()));
    }
}
