<?php

declare(strict_types=1);

namespace App\Domain\Legal\Filings;

use App\Models\LegalFilingEndpoint;

/**
 * A way to hand a filing to one authority's own system.
 *
 * None is shipped. Whoever writes one is handed a document that has been approved and an address
 * that has been verified, and answers with what the authority's system said.
 */
interface FilingConnector
{
    /**
     * Hand the document over once.
     *
     * Throws where the authority's system did not answer, because then nobody knows whether it
     * arrived. Answering that it did not would be a guess.
     *
     * @return array{reference: ?string, acknowledgement: array<string, mixed>}
     */
    public function send(LegalFilingEndpoint $endpoint, FilingEnvelope $envelope): array;

    /**
     * What the authority has decided about a filing it was handed, or null while it has not.
     *
     * Throws where its system did not answer, which is not the same as not having decided. What it
     * answers is given as it came: a word or a day this platform does not know is for a person to read.
     *
     * @return array{outcome: string, on: string, reason: ?string, answer: array<string, mixed>}|null
     */
    public function outcomeOf(LegalFilingEndpoint $endpoint, string $reference): ?array;
}
