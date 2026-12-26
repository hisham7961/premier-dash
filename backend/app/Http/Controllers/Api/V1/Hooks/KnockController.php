<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Hooks;

use App\Domain\Connect\Hooks\Door;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * The one address that takes something from whoever is not signed in. Its size and its kind are judged first and alike for
 * every door; what follows is one answer for "it came in" and one for everything else, without a word in either.
 */
final class KnockController extends Controller
{
    public function __invoke(Request $request, string $door, Door $doors): Response
    {
        $most = (int) config('premier.hub.most_bytes');

        // What it claims to be is asked before the bytes, and the bytes in any case.
        if ((int) $request->headers->get('Content-Length', '0') > $most) {
            return self::say(413);
        }

        $body = $request->getContent();

        if (strlen($body) > $most) {
            return self::say(413);
        }

        if (preg_match('/^application\/([a-z0-9.+-]+\+)?json(\s*;|$)/iD', trim((string) $request->headers->get('Content-Type'))) !== 1) {
            return self::say(415);
        }

        $headers = array_map(static fn (array $values): string => substr((string) ($values[0] ?? ''), 0, 4_096), $request->headers->all());

        return self::say($doors->knock($door, $headers, $body) ? 200 : 404);
    }

    private static function say(int $status): Response
    {
        return new Response('', $status, ['Cache-Control' => 'no-store', 'X-Robots-Tag' => 'noindex']);
    }
}
