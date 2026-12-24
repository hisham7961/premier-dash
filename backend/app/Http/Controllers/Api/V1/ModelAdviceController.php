<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ai\Routing\ModelAdvice;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use App\Models\AiRoutingProfile;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Whether the benchmark knows a better model for a kind of work, and the yes of a person to it. */
final class ModelAdviceController extends Controller
{
    public function __construct(private readonly ModelAdvice $advice) {}

    public function index(): JsonResponse
    {
        return response()->json(['data' => array_map(self::told(...), $this->advice->all())]);
    }

    public function accept(Request $request, AiRoutingProfile $profile): JsonResponse
    {
        $model = (int) $request->validate(['model_id' => ['required', 'integer', 'min:1']])['model_id'];
        $problems = $this->advice->accept($profile, $model, $request->user());

        return $problems === [] ? response()->json(['data' => self::told($this->advice->of($profile))]) : Refusal::because($problems, 'strategy_spend');
    }

    /**
     * @param  array<string, mixed>  $advice
     * @return array<string, mixed>
     */
    private static function told(array $advice): array
    {
        $said = static fn (string $locale): string => (string) __('strategy_spend.advice.'.($advice['reason'] ?? $advice['state']), ['least' => $advice['least_answers'], 'days' => ModelAdvice::MOST_DAYS, 'answers' => $advice['answers']], $locale);

        foreach (['now', 'proposed'] as $side) {
            if ($advice[$side] !== null) {
                unset($advice[$side]['model'], $advice[$side]['better_in']);
            }
        }

        return [...$advice, 'said' => $said('en'), 'said_ar' => $said('ar')];
    }
}
