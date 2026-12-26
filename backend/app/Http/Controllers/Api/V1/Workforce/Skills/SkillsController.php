<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Workforce\Skills;

use App\Domain\Access\Permissions;
use App\Domain\Workforce\Contracts\Skill;
use App\Domain\Workforce\Skills\ContractCheck;
use App\Domain\Workforce\Skills\SkillLibrary;
use App\Domain\Workforce\Skills\SkillRegister;
use App\Domain\Workforce\Skills\SkillShown;
use App\Domain\Workforce\Skills\Told;
use App\Http\Controllers\Controller;
use App\Http\Requests\Workforce\ReviewSkillsRequest;
use App\Http\Requests\Workforce\TurnSkillOffRequest;
use App\Http\Support\Refusal;
use App\Models\User;
use App\Models\WorkforceSkill;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The library of skills and its register, the same for every office. It names no office and no use of a skill. */
final class SkillsController extends Controller
{
    public function __construct(private readonly SkillLibrary $library, private readonly SkillRegister $register, private readonly SkillShown $shown) {}

    public function index(Request $request): JsonResponse
    {
        $rows = $this->rows();

        return response()->json(['data' => [
            'skills' => $rows,
            'counts' => ['on' => count(array_filter($rows, static fn (array $one): bool => $one['on'])), 'waiting' => count(array_filter($rows, static fn (array $one): bool => ! $one['on'] && $one['why'] !== SkillRegister::IS_OFF)), 'off' => count(array_filter($rows, static fn (array $one): bool => $one['why'] === SkillRegister::IS_OFF))],
            'departments' => SkillShown::departments(array_merge(...array_column($rows, 'departments'))),
            'may' => self::may($request->user()),
        ]]);
    }

    /** What is not on, for whoever may put it on. */
    public function waiting(): JsonResponse
    {
        return response()->json(['data' => ['skills' => array_values(array_filter($this->rows(), static fn (array $one): bool => ! $one['on']))]]);
    }

    public function show(Request $request, string $skill, ContractCheck $check): JsonResponse
    {
        return $this->told($this->known($skill), $request->user(), $check);
    }

    public function review(ReviewSkillsRequest $request): JsonResponse
    {
        $problems = $this->register->review($request->versions(), (string) $request->validated('note'), $request->user(), $request->seen());

        return $problems === [] ? $this->index($request) : self::refused($problems);
    }

    public function turnOff(TurnSkillOffRequest $request, string $skill, ContractCheck $check): JsonResponse
    {
        $known = $this->known($skill);
        $problems = $this->register->turnOff($known, (string) $request->validated('reason'), $request->user());

        return $problems === [] ? $this->told($known, $request->user(), $check) : self::refused($problems);
    }

    /** @param  list<string>  $problems */
    private static function refused(array $problems): JsonResponse
    {
        return $problems === [SkillRegister::OF_EVERY_OFFICE] ? Refusal::because($problems, 'workforce_skills', 403) : Refusal::because($problems, 'workforce_skills');
    }

    /** @return list<array<string, mixed>> */
    private function rows(): array
    {
        $off = $this->register->whyEachIsOff();

        $seen = $this->register->stampsOf(array_keys($off));

        return array_map(fn (Skill $one): array => $this->shown->line($one) + self::standing($off[$one->definition()->key]) + ['seen' => $seen[$one->definition()->key]], array_values($this->library->all()));
    }

    private function told(Skill $skill, User $reader, ContractCheck $check): JsonResponse
    {
        $found = $check->of($skill);
        $governs = $reader->hasPermission(Permissions::WORKFORCE_GOVERN);

        return response()->json(['data' => $this->shown->whole($skill) + self::standing($this->register->whyOff($skill)) + [
            'seen' => $this->register->stampsOf([$skill->definition()->key])[$skill->definition()->key],
            'check' => ['passed' => $found === [], 'found' => Refusal::notes(array_map(static fn (string $one): string => 'found:'.$one, $found), 'workforce_skills')],
            'versions' => $this->register->versionsOf($skill->definition()->key)->map(static fn (WorkforceSkill $one): array => [
                'version' => $one->version, 'on' => $one->is_on, 'checked_at' => $one->checked_at?->toIso8601String(), 'reviewed_at' => $one->reviewed_at?->toIso8601String(),
                // Who reviewed it and in which words is for those who review.
                'reviewed_by' => $governs ? $one->reviewer?->name : null, 'note' => $governs ? $one->review_note : null, 'off_because' => $governs ? $one->off_because : null,
            ])->values(),
            'may' => self::may($reader),
        ]]);
    }

    private function known(string $key): Skill
    {
        return $this->library->get($key) ?? throw (new ModelNotFoundException)->setModel(WorkforceSkill::class, [$key]);
    }

    /** @return array{on: bool, why: string|null, said: array{en: string, ar: string}|null} */
    private static function standing(?string $why): array
    {
        return ['on' => $why === null, 'why' => $why, 'said' => $why === null ? null : Told::why($why)];
    }

    /** @return list<string> */
    private static function may(User $reader): array
    {
        return SkillRegister::isDecidedBy($reader) ? ['review', 'turn_off'] : [];
    }
}
