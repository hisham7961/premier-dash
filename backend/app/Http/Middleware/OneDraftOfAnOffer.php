<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Ai\Answer\DraftsMade;
use App\Http\Support\Refusal;
use Closure;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * A draft is asked for with the answer that offered it (`offered_in`), and of one offer there is one draft.
 *
 * Whoever presses twice, comes back before the first is ready, or finds the offer again after a reload is given
 * the draft that is there. Without `offered_in`, or where no answer of theirs offered this, the request is one
 * like any other.
 */
final readonly class OneDraftOfAnOffer
{
    /** Longer than any draft takes to be written. */
    private const SECONDS = 60;

    public function __construct(private DraftsMade $drafts) {}

    public function handle(Request $request, Closure $next): Response
    {
        $offeredIn = $request->input('offered_in');
        $request->offsetUnset('offered_in');
        // As it was sent: what is trimmed or emptied on the way in is not what was offered.
        $asked = json_decode($request->getContent(), true);
        $asked = array_diff_key(is_array($asked) ? $asked : [], ['offered_in' => true]);
        $path = '/'.Str::after($request->path(), 'api/v1/');
        $answer = is_numeric($offeredIn) ? $this->drafts->answerThatOffered($request->user(), (int) $offeredIn, $path, $asked) : null;

        if ($answer === null) {
            return $next($request);
        }

        try {
            return Cache::lock('offer:'.$answer->id.':'.DraftsMade::keyOf($path, $asked), self::SECONDS)->block(max(1, (int) config('premier.ai.turn_wait_seconds', 20)), function () use ($request, $next, $answer, $path, $asked): Response {
                $there = $this->drafts->of($answer->refresh(), $path, $asked);

                if ($there !== null) {
                    return response()->json(['data' => $there]);
                }

                $response = $next($request);

                if ($response->getStatusCode() === Response::HTTP_CREATED) {
                    $made = json_decode((string) $response->getContent(), true)['data'];
                    $this->drafts->remember($answer->refresh(), $path, $asked, (int) $made['id'], (int) $request->route('entity')->getKey());
                }

                return $response;
            });
        } catch (LockTimeoutException) {
            return Refusal::because(['draft_under_way'], 'ai_conversations', Response::HTTP_CONFLICT);
        }
    }
}
