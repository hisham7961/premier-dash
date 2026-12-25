<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Ai\Chat\ConversationsKept;
use App\Http\Controllers\Controller;
use App\Http\Support\Refusal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * How long conversations with the assistant are kept, for whoever administers it.
 *
 * What a period would take is told before it is set, as a number of conversations. Whose they are, and what they
 * are about, is told to nobody.
 */
class ConversationsKeptController extends Controller
{
    public function __construct(private readonly ConversationsKept $kept) {}

    public function show(): JsonResponse
    {
        return $this->told($this->kept->days());
    }

    /** What a period would do. Nothing is saved. */
    public function outlook(Request $request): JsonResponse
    {
        $days = $request->validate(['days' => ['sometimes', 'nullable', 'integer']])['days'] ?? null;

        return match (true) {
            $days !== null && $days < ConversationsKept::LEAST_DAYS => Refusal::because(['too_short'], 'ai_conversations'),
            $days !== null && $days > ConversationsKept::MOST_DAYS => Refusal::because(['too_long'], 'ai_conversations'),
            default => $this->told($days === null ? null : (int) $days),
        };
    }

    public function save(Request $request): JsonResponse
    {
        $asked = $request->validate([
            'days' => ['present', 'nullable', 'integer'],
            'because' => ['required', 'string', 'min:3', 'max:500'],
        ]);
        $problems = $this->kept->set($asked['days'] === null ? null : (int) $asked['days'], $asked['because'], $request->user());

        return $problems === [] ? $this->show() : Refusal::because($problems, 'ai_conversations');
    }

    private function told(?int $days): JsonResponse
    {
        return response()->json(['data' => [
            'days' => $this->kept->days(),
            'least' => ConversationsKept::LEAST_DAYS,
            'most' => ConversationsKept::MOST_DAYS,
            'outlook' => $this->kept->outlook($days),
        ]]);
    }
}
