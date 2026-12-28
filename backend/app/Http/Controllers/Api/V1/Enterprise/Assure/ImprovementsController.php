<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Assure;

use App\Domain\Enterprise\Value\Causes;
use App\Domain\Enterprise\Value\ImprovementDraft;
use App\Domain\Enterprise\Value\Improvements;
use App\Domain\Enterprise\Value\ImprovementTold;
use App\Domain\Enterprise\Value\Overlaps;
use App\Http\Controllers\Controller;
use App\Models\EnterpriseImprovement;
use App\Models\EnterpriseImprovementLink;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What could be better, from the day it is seen to the day it is done outside. Nothing is approved here and nothing is carried out. */
final class ImprovementsController extends Controller
{
    use SaysWhatItIsWorth;
    use WorksOnAnImprovement;

    private const array SEEN = ['required', 'integer', 'min:1'];

    private const array DAY = ['date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];

    public function __construct(private readonly Improvements $improvements, private readonly ImprovementTold $tells, private readonly Overlaps $overlaps) {}

    public function choices(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->tells->choices($this->company(), $request->user())]);
    }

    public function show(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->unlessRefused(fn (): array => $this->told($this->improvement($improvement)));
    }

    public function store(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'kind' => ['required', Rule::in(EnterpriseImprovement::KINDS)], 'cause' => ['required', Rule::in(Causes::ALL)], 'about' => ['required', 'string', 'max:200'], 'area' => ['required', Rule::in(Causes::AREAS)], 'title' => ['required', 'string', 'max:200'],
            'from_day' => ['required', ...self::DAY], 'until_day' => ['required', ...self::DAY, 'after_or_equal:from_day'], 'links' => ['sometimes', 'array', 'max:50'], 'links.*.kind' => ['required', Rule::in(self::LINKED_BY_HAND)], 'links.*.id' => ['required', 'integer', 'min:1'], ...self::worthIfAny(),
        ]);

        return $this->unlessRefused(fn (): array => $this->told($this->improvements->open($this->company(), new ImprovementDraft($asked['kind'], $asked['cause'], $asked['about'], $asked['area'], $asked['title'], $asked['from_day'], $asked['until_day'],
            isset($asked['worth']) ? self::amount($asked['worth'], $asked['from_day'], $asked['until_day']) : null, array_map(static fn (array $one): array => ['kind' => $one['kind'], 'id' => (int) $one['id']], array_values($asked['links'] ?? []))), $request->user())), 201);
    }

    public function find(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'found' => ['required', 'string', 'max:2000']]);

            return $this->improvements->found($its, (int) $asked['lock_version'], $asked['found'], $request->user());
        });
    }

    public function lookInto(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'person' => ['required', 'integer', 'min:1'], 'what' => ['required', 'string', 'max:1000'], 'until' => ['sometimes', 'nullable', ...self::DAY]]);

            return $this->improvements->lookInto($its, (int) $asked['lock_version'], self::user((int) $asked['person']), $asked['what'], $asked['until'] ?? null, $request->user());
        });
    }

    public function recommend(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'options' => ['required', 'array', 'min:1', 'max:6'], 'options.*.name' => ['required', 'string', 'max:120'], 'options.*.says' => ['required', 'string', 'max:1000'], 'recommended' => ['required', 'integer', 'min:0', 'max:5'], ...self::worth()]);
            $options = array_map(static fn (array $one): array => ['name' => $one['name'], 'says' => $one['says']], array_values($asked['options']));

            return $this->improvements->recommend($its, (int) $asked['lock_version'], $options, (int) $asked['recommended'], self::amount($asked['worth'], $its->from_day->toDateString(), $its->until_day->toDateString()), $request->user());
        });
    }

    public function ask(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'where' => ['required', Rule::in(['approvals', 'board'])]]);

            return $asked['where'] === 'board' ? $this->improvements->bringToTheBoard($its, (int) $asked['lock_version'], $request->user()) : $this->improvements->ask($its, (int) $asked['lock_version'], $request->user());
        });
    }

    public function askNoMore(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, fn (EnterpriseImprovement $its): EnterpriseImprovement => $this->improvements->askNoMore($its, (int) $request->validate(['lock_version' => self::SEEN])['lock_version'], $request->user()));
    }

    /** Hands it over: who leads it, or who carries it out. */
    public function hand(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'person' => ['required', 'integer', 'min:1'], 'as' => ['required', Rule::in(['leads', 'does'])], 'until' => ['sometimes', 'nullable', ...self::DAY]]);
            $who = self::user((int) $asked['person']);

            return $asked['as'] === 'leads' ? $this->improvements->owner($its, (int) $asked['lock_version'], $who, $request->user()) : $this->improvements->assign($its, (int) $asked['lock_version'], $who, $asked['until'] ?? null, $request->user());
        });
    }

    public function carriedOut(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'on' => ['required', ...self::DAY], 'look_on' => ['required', ...self::DAY], 'says' => ['required', 'string', 'max:1000'], ...self::worth()]);

            return $this->improvements->carriedOut($its, (int) $asked['lock_version'], $asked['on'], $asked['says'], self::amount($asked['worth'], $its->from_day->toDateString(), $its->until_day->toDateString()), $asked['look_on'], $request->user());
        });
    }

    public function link(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'kind' => ['required', Rule::in(self::LINKED_BY_HAND)], 'id' => ['required', 'integer', 'min:1']]);

            return $this->improvements->link($its, (int) $asked['lock_version'], $asked['kind'], (int) $asked['id'], $request->user());
        });
    }

    /** How much of the one is in the other, or that the two are one. */
    public function overlap(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'with' => ['required', 'integer', 'min:1'], 'is' => ['required', Rule::in(['one', 'shared', 'apart'])], 'share' => ['exclude_unless:is,shared', 'required', 'decimal:0,4', 'gt:0', 'max:100'], 'why' => ['exclude_if:is,one', 'required', 'string', 'max:500']]);
            $other = $this->improvement((int) $asked['with']);

            if ($asked['is'] === 'one') {
                return $this->improvements->joinTo($its, (int) $asked['lock_version'], $other, $request->user());
            }

            $this->overlaps->say($its, $other, $asked['is'] === 'shared' ? (string) $asked['share'] : null, $asked['why'], $request->user());

            return $its->refresh();
        });
    }

    public function drop(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'why' => ['required', 'string', 'max:500']]);

            return $this->improvements->drop($its, (int) $asked['lock_version'], $asked['why'], $request->user());
        });
    }

    /** Everything but a task and a decision, which come out of what is done here. */
    private const array LINKED_BY_HAND = [EnterpriseImprovementLink::INCIDENT, EnterpriseImprovementLink::CASE, EnterpriseImprovementLink::LEAK, EnterpriseImprovementLink::OPPORTUNITY, EnterpriseImprovementLink::PROJECT, EnterpriseImprovementLink::HYPOTHESIS, EnterpriseImprovementLink::SCENARIO];
}
