<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Http\Support\NamedAsProof;
use App\Models\Concerns\CanBeNamedAsProof;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Nobody shows something with a paper or a letter they could not open themselves.
 *
 * A company may keep its books in two companies of Odoo, and a paper belongs with the one it arrived
 * under. Whether the person who names it could open it is asked here, for every form of the centre at
 * once. A number they could not open is read as one nobody has, so the register refuses it in its own
 * words, and the answer is the same whether that paper is there or not.
 *
 * The registers ask as well ({@see CanBeNamedAsProof}), because a number reaches them from a file, from the
 * assistant and from an approval too. A form that corrects a record is theirs alone: only the register
 * knows what the record named before, and that may be sent back with the rest.
 */
final readonly class ProofIsOpenToWhoeverNamesIt
{
    /** Fields called like the number of a paper that hold the number of something else, by the name of the address. */
    public const SOMETHING_ELSE = [
        // Which of the documents drawn up for a return was handed in.
        'api.v1.legal.filings.submissions.store' => ['document_id'],
    ];

    /** Forms that send back what a record names already. The register of each asks, and knows what that was. */
    public const THE_REGISTER_ASKS = [
        'api.v1.legal.entities.compliance-records.update',
        'api.v1.legal.entities.compliance-records.supersede',
        'api.v1.legal.entities.governance-acts.update',
        'api.v1.legal.entities.lifecycle.bank-openings.update',
        'api.v1.legal.entities.lifecycle.settle',
        // One that takes the place of an earlier one.
        'api.v1.legal.entities.related-parties.store',
        'api.v1.legal.entities.transfer-pricing.update',
        'api.v1.legal.product-files.documents.update',
        // A step of a claim, which has its letters.
        'api.v1.legal.tax-refund-claims.steps.store',
    ];

    public function __construct(private NamedAsProof $proof) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethodSafe() && ! $request->routeIs(...self::THE_REGISTER_ASKS)) {
            $besides = self::SOMETHING_ELSE[(string) $request->route()?->getName()] ?? [];

            foreach ([$request->query, $request->isJson() ? $request->json() : $request->request] as $sent) {
                $sent->replace($this->proof->read($sent->all(), $besides));
            }
        }

        return $next($request);
    }
}
