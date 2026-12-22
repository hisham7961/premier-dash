<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A record is opened at its own address and at no other.
 *
 * Route binding looks up each number of an address by itself. `/legal/entities/7/presences/31` finds
 * entity 7 and presence 31 whether or not one is the other's, so whoever holds two entities would
 * open a record of the first under the second. Every record in an address is asked here whose it is,
 * before anything that was sent is read, and one that names another parent is answered like a
 * number nobody has.
 */
final class RecordsStandUnderTheirAddress
{
    public function handle(Request $request, Closure $next): Response
    {
        $above = [];

        foreach ($request->route()?->parameters() ?? [] as $record) {
            if (! $record instanceof Model) {
                continue;
            }

            foreach ($above as $parent) {
                $names = $parent->getForeignKey();

                if (array_key_exists($names, $record->getAttributes()) && (string) $record->getAttribute($names) !== (string) $parent->getKey()) {
                    throw (new ModelNotFoundException)->setModel($record::class, [$record->getKey()]);
                }
            }

            $above[] = $record;
        }

        return $next($request);
    }
}
