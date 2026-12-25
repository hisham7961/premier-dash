<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Academy;

use App\Domain\Workforce\Academy\OwnExercises;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\Academy\SettleRequest;
use App\Http\Requests\Workforce\Academy\WriteExerciseRequest;
use App\Http\Resources\Workforce\AcademyAnswer;
use App\Models\WorkforceExercise;
use App\Models\WorkforceOffice;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** The exercises an office sets itself. */
final class ExercisesController extends Controller
{
    use Told;

    private const WITH = ['maker:id,name', 'approver:id,name', 'deployment.employee'];

    public function __construct(private readonly OwnExercises $own, private readonly AcademyAnswer $answer) {}

    public function index(Request $request, WorkforceOffice $office): JsonResponse
    {
        $asked = $request->validate(['state' => ['nullable', 'string', Rule::in(WorkforceExercise::STATES)], 'page' => ['nullable', 'integer', 'min:1'], 'per_page' => ['nullable', 'integer', 'min:1', 'max:100']]);

        return self::page(WorkforceExercise::query()->with(self::WITH)->when($asked['state'] ?? null, static fn ($q, $state) => $q->where('state', $state))->orderByDesc('id')->paginate((int) ($asked['per_page'] ?? 25)),
            fn (WorkforceExercise $one): array => $this->answer->ownExercise($one, $office, $request->user()), ['may' => self::mayTeach($request, $office)]);
    }

    public function show(Request $request, WorkforceOffice $office, WorkforceExercise $exercise): JsonResponse
    {
        return self::told([], fn (): array => $this->answer->ownExercise($exercise->load(self::WITH), $office, $request->user()));
    }

    public function store(WriteExerciseRequest $request, WorkforceOffice $office): JsonResponse
    {
        [$made, $problems] = $this->own->write($office, $request->validated(), $request->user());

        return self::told($problems, fn (): array => $this->answer->ownExercise($made->load(self::WITH), $office, $request->user()), 201);
    }

    public function update(WriteExerciseRequest $request, WorkforceOffice $office, WorkforceExercise $exercise): JsonResponse
    {
        $request->validate(['lock_version' => ['required']]);

        return self::told($this->own->change($exercise, $request->validated(), (int) $request->validated('lock_version'), $request->user()), fn (): array => $this->answer->ownExercise($exercise->load(self::WITH), $office, $request->user()));
    }

    public function act(SettleRequest $request, WorkforceOffice $office, WorkforceExercise $exercise): JsonResponse
    {
        $seen = (int) $request->validated('lock_version');
        $problems = $request->validated('act') === 'approve' ? $this->own->approve($exercise, $seen, $request->user()) : $this->own->end($exercise, (string) $request->validated('why'), $seen, $request->user());

        return self::told($problems, fn (): array => $this->answer->ownExercise($exercise->load(self::WITH), $office, $request->user()));
    }
}
