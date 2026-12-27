<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Enterprise\Assure;

use App\Domain\Enterprise\Value\Lessons;
use App\Domain\Enterprise\Value\Results;
use App\Http\Controllers\Controller;
use App\Models\EnterpriseImprovement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What came of an improvement: by which figure it is judged, what was measured, what somebody else confirmed, and what was learned. */
final class ResultsController extends Controller
{
    use SaysWhatItIsWorth;
    use WorksOnAnImprovement;

    private const array SEEN = ['required', 'integer', 'min:1'];

    private const array DAY = ['required', 'date_format:Y-m-d', 'after:2000-01-01', 'before:2100-01-01'];

    public function __construct(private readonly Results $results, private readonly Lessons $lessons) {}

    public function judgedBy(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'metric' => ['required', 'string', 'max:120'], 'higher_is_better' => ['required', 'boolean'], 'from' => self::DAY, 'to' => [...self::DAY, 'after_or_equal:from']]);

            return $this->results->judgedBy($its, (int) $asked['lock_version'], $asked['metric'], (bool) $asked['higher_is_better'], $asked['from'], $asked['to'], $request->user());
        });
    }

    /** Read by the platform, or said by a person who names what it rests on. */
    public function measure(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $by = $request->validate(['lock_version' => self::SEEN, 'by' => ['required', Rule::in(['platform', 'person'])]]);

            if ($by['by'] === 'platform') {
                return $this->results->measure($its, (int) $by['lock_version'], $request->user());
            }

            $asked = $request->validate(['from_day' => self::DAY, 'until_day' => [...self::DAY, 'after_or_equal:from_day'], ...self::worth(), 'worth.note' => ['required', 'string', 'max:1000'], 'worth.beside' => ['required', 'string', 'max:1000']]);

            return $this->results->said($its, (int) $by['lock_version'], self::amount($asked['worth'], $asked['from_day'], $asked['until_day']), $request->user());
        });
    }

    public function verify(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, ...self::worth(), 'worth.note' => ['required', 'string', 'max:1000']]);

            return $this->results->verify($its, (int) $asked['lock_version'], self::amount($asked['worth'], $its->from_day->toDateString(), $its->until_day->toDateString()), $request->user());
        });
    }

    public function lesson(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'text' => ['required', 'string', 'max:1000'], 'language' => ['required', Rule::in(['ar', 'en'])]]);

            return $this->lessons->write($its, (int) $asked['lock_version'], $asked['text'], $asked['language'], $request->user());
        });
    }

    public function readLesson(Request $request, int $entity, int $improvement): JsonResponse
    {
        return $this->on($improvement, function (EnterpriseImprovement $its) use ($request): EnterpriseImprovement {
            $asked = $request->validate(['lock_version' => self::SEEN, 'is_yes' => ['required', 'boolean']]);

            return $this->lessons->read($its, (int) $asked['lock_version'], (bool) $asked['is_yes'], $request->user());
        });
    }
}
