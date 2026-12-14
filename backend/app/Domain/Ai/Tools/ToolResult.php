<?php

declare(strict_types=1);

namespace App\Domain\Ai\Tools;

use App\Domain\Ai\Privacy\Classification;

/**
 * What a tool hands back: the figures, how sensitive they are, and where they came from.
 *
 * Three things travel with the data and none of them is optional.
 *
 * **The classification**, because the request that carries this result on to a model has to be
 * gated on it, and only the tool knows what it just read. A tool returning customer names
 * classifies itself `confidential` and the policy does the rest.
 *
 * **The entities**, so the minimiser can tokenise them by identity rather than by matching
 * strings in the output. The tool knows which id each name belongs to; a regex over the
 * finished text does not.
 *
 * **The sources**, built here from real record identifiers. The brief is explicit: *"Source
 * links must be created and validated by the application. Do not let the model invent
 * arbitrary source URLs or record IDs."* A citation in an answer resolves because this
 * application put it there.
 */
final class ToolResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{kind: string, id: int|string, name: ?string}>  $entities
     * @param  list<array{kind: string, id: int|string, label: string}>  $sources
     * @param  array{en: string, ar: string}|null  $note  Something the answer must say — stale
     *                                                    data, partial history, an unavailable
     *                                                    figure.
     */
    public function __construct(
        public readonly array $data,
        public readonly string $classification = Classification::INTERNAL,
        public readonly array $entities = [],
        public readonly array $sources = [],
        public readonly ?array $note = null,
    ) {}

    /** @return array<string, mixed> What is actually sent to the model, after minimisation. */
    public function payload(): array
    {
        $payload = $this->data;

        if ($this->note !== null) {
            // The caveat goes to the model as part of the data, not as a separate hint it can
            // overlook. An answer that omits "this is three days stale" is a wrong answer.
            $payload['note'] = $this->note['en'];
        }

        return $payload;
    }
}
