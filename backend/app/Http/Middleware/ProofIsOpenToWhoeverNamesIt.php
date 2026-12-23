<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Support\NamedAsProof;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nobody shows something with a paper or a letter they could not open themselves.
 *
 * A company may keep its books in two companies of Odoo, and a paper belongs with the one it arrived
 * under. Every register asks whether the paper it is given is this company's, which is all that can be
 * asked where an approval is carried out later by somebody else. Whether the person who names it could
 * open it is asked here, for every form of the centre at once. A number they could not open is read as
 * one nobody has, so the register refuses it in its own words, and the answer is the same whether that
 * paper is there or not.
 */
final readonly class ProofIsOpenToWhoeverNamesIt
{
    /** Fields called like the number of a paper that hold the number of something else, by the name of the address. */
    public const SOMETHING_ELSE = [
        // Which of the documents drawn up for a return was handed in.
        'api.v1.legal.filings.submissions.store' => ['document_id'],
    ];

    public function __construct(private NamedAsProof $proof) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe()) {
            $besides = self::SOMETHING_ELSE[(string) $request->route()?->getName()] ?? [];

            foreach ([$request->query, $request->isJson() ? $request->json() : $request->request] as $sent) {
                $sent->replace($this->proof->read($sent->all(), $besides));
            }
        }

        return $next($request);
    }
}
