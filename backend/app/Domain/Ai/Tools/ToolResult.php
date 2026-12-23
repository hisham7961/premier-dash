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
     * @param  array{en: string, ar: string}|null  $note  The *fact* the answer must carry —
     *                                                    stale data, partial history, an
     *                                                    unavailable figure. Written for the
     *                                                    owner, in both languages, because the
     *                                                    answer renders it verbatim: it states
     *                                                    what is true and instructs nobody.
     * @param  string|null  $direction  What the model should do about that fact, in the
     *                                  imperative — *"say this plainly rather than reporting
     *                                  zeros."* Model-facing only. It is appended to the note
     *                                  in `payload()` and never shown to a reader.
     * @param  list<string>|null  $doubted  The figures in it that are estimates or could not be
     *                                      given, by their id, and none where all were measured.
     *                                      Null where the tool does not say it of its figures.
     * @param  list<array<string, mixed>>  $offers  What the reader may ask for with a button under the
     *                                              answer, where it says more than a model is told: what
     *                                              somebody called a contract, say. An offer a model may
     *                                              read whole stands in `$data`, under `offers`.
     */
    public function __construct(
        public readonly array $data,
        public readonly string $classification = Classification::INTERNAL,
        public readonly array $entities = [],
        public readonly array $sources = [],
        public readonly ?array $note = null,
        public readonly ?string $direction = null,
        public readonly ?array $doubted = null,
        public readonly array $offers = [],
    ) {}

    /**
     * The payload keys that hold figures this application measured.
     *
     * An allowlist, not a denylist, and the direction matters. Everything a tool returns went
     * into `FigureCheck` until now, so the period's own day count, a group count, a
     * "36 hours ago", the caveat's own numbers and every digit inside an uploaded document all
     * counted as measurements — and a figure the model invented that happened to equal one of
     * them passed the grounding check with no caveat. A reader asking about the last 30 days
     * could be told a margin of 30% that nothing measured.
     *
     * Listing what IS a measurement fails the safe way. A tool that adds a measured key and
     * forgets to list it here makes the answer flag figures as unverified, which is visible and
     * conservative; a denylist that misses a descriptive key does the opposite, silently, and
     * §30 forbids exactly that: *"Never fabricate a number to make the conversation appear
     * helpful."*
     *
     * `contents` is deliberately absent. Text read out of a file the reader attached is not
     * something this application measured — §36 calls document content untrusted data — so a
     * figure quoted from it is not verified by having been in the document.
     */
    public const MEASURED = ['rows', 'totals', 'comparison', 'findings'];

    /**
     * Keys in there that number something and measure nothing: a record, its version, a page or a line,
     * and how many decimals a currency is written with.
     *
     * A finding carries them so that it can be opened and drawn. Left in, each vouches for whatever
     * figure happens to match it: with company number 5 read, an answer that says the rate is 5% would
     * pass, and next to any amount in dinars so would one that says 3%.
     */
    private const NUMBERS_SOMETHING = '/(?:^|_)(?:id|ids|version|page|line|section|decimals)$/';

    /** @return array<string, mixed> Only the parts of the payload that are measurements. */
    public function measured(): array
    {
        return self::withoutNumbering(array_intersect_key($this->data, array_flip(self::MEASURED)));
    }

    /**
     * @param  array<array-key, mixed>  $part
     * @return array<array-key, mixed>
     */
    private static function withoutNumbering(array $part): array
    {
        $kept = [];

        foreach ($part as $key => $value) {
            if (! is_string($key) || preg_match(self::NUMBERS_SOMETHING, $key) !== 1) {
                $kept[$key] = is_array($value) ? self::withoutNumbering($value) : $value;
            }
        }

        return $kept;
    }

    /** @return array<string, mixed> What is actually sent to the model, after minimisation. */
    public function payload(): array
    {
        $payload = $this->data;

        if ($this->note !== null) {
            // The caveat goes to the model as part of the data, not as a separate hint it can
            // overlook. An answer that omits "this is three days stale" is a wrong answer.
            //
            // The instruction rides along *here* and only here. The note itself is rendered on
            // the answer the owner reads, and an owner who is told "say this plainly rather
            // than reporting zeros" is reading a message that was never addressed to them.
            $payload['note'] = $this->direction === null
                ? $this->note['en']
                : $this->note['en'].' '.$this->direction;
        }

        return $payload;
    }
}
