<?php

declare(strict_types=1);

namespace App\Domain\Ai\Privacy;

/**
 * Replaces identifying names with stable tokens before a request leaves, and puts them back
 * afterwards — locally, from a map that never goes anywhere.
 *
 * This is what protected mode means in practice. The figures a question is really about are
 * the owner's own business, and they go out; *who* each figure belongs to does not have to.
 * "Which customer owes the most?" becomes "which of C1, C2, C3 owes the most?" to the model,
 * and comes back as a real name to the owner because this application — not the model — holds
 * the mapping.
 *
 * **The token is deliberately opaque rather than readable.** `[[C1]]` instead of "Customer 1"
 * costs a little fluency and buys two things that matter more. It cannot collide with
 * ordinary text, in either language, so restoring is exact rather than a guess. And when a
 * model invents a token that was never issued — `[[C9]]` out of nowhere — the answer visibly
 * contains a token instead of quietly containing the wrong customer's name. An invented
 * reference that *looks* resolved is the failure worth engineering against: the brief is
 * explicit that *"source links must be created and validated by the application"* and that
 * the model must not invent record identifiers.
 *
 * And the limit of it, stated in the brief and worth keeping in view: *"Masking personal
 * identifiers does not make confidential business information public or risk-free."* A
 * pseudonymised request is `internal`, not `public`. "C1 owes 412,000 KWD" still tells a
 * reader what the business is owed.
 */
final class Minimiser
{
    /** The letter each kind of entity is tokenised with. */
    public const KINDS = [
        'customer' => 'C',
        'supplier' => 'S',
        'product' => 'P',
        'person' => 'U',
        'company' => 'O',
        'brand' => 'B',
        'category' => 'G',
        // V4 §27. A legal entity is one of the owner's own legal persons and a counterparty is
        // somebody else's — different letters because they are different kinds of disclosure, and
        // a conversation that tokenised both as 'O' would make a reader unable to tell which of
        // the two a stray token referred to.
        //
        // Being here is what keeps them tokenised on the SECOND turn as well as the first:
        // `Conversations::identitiesIn()` reads this constant to decide what counts as an
        // identity in a replayed transcript, and a kind missing from it goes back out in plain
        // text as history under protected mode. That is the trap, and it is why adding a legal
        // tool means adding its kinds here in the same change.
        'legal_entity' => 'L',
        'counterparty' => 'K',
        'authority' => 'A',
        // A public register opens on the number an authority gave, and on the name of a branch, as it
        // does on the name of the company.
        'registration' => 'R',
        'establishment' => 'E',
        // Whoever or whatever else a sentence of the strategic center names: a competitor, a plan, a market.
        'named' => 'N',
    ];

    /** @var array<string, array{string, string}> lowercased name => the name as it was learned, and its token */
    private array $byName = [];

    /** Token => what it stands for. Never leaves this process. */
    private array $byToken = [];

    /** "kind:id" => token, so the same entity is always the same token. */
    private array $byEntity = [];

    private array $counts = [];

    /**
     * Learn one entity and return the token that stands for it.
     *
     * The same entity asked for twice gets the same token, so a request that mentions a
     * customer in a filter and again in a row does not describe two different customers.
     */
    public function learn(string $kind, int|string $id, ?string $name): string
    {
        $letter = self::KINDS[$kind] ?? 'X';
        $entity = $kind.':'.$id;

        if (isset($this->byEntity[$entity])) {
            $token = $this->byEntity[$entity];
        } else {
            $this->counts[$letter] = ($this->counts[$letter] ?? 0) + 1;
            $token = '[['.$letter.$this->counts[$letter].']]';
            $this->byEntity[$entity] = $token;
        }

        $this->byToken[$token] = ['kind' => $kind, 'id' => $id, 'name' => $name];

        if ($name !== null && trim($name) !== '') {
            $this->byName[mb_strtolower(trim($name))] = [trim($name), $token];
        }

        return $token;
    }

    /**
     * Swap every learned name in a piece of text for its token.
     *
     * Longest name first, always. "Al-Noor" and "Al-Noor Trading Co." are both customers here;
     * replacing the short one first leaves "[[C1]] Trading Co." — the trading name still
     * legible, which is the leak this was meant to close.
     */
    public function apply(string $text): string
    {
        if ($this->byName === []) {
            return $text;
        }

        $written = [];

        foreach ($this->byName as [$name, $token]) {
            foreach (self::spellings($name) as $spelling) {
                $written[$spelling] = $token;
            }
        }

        $spellings = array_map(strval(...), array_keys($written));
        usort($spellings, static fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        foreach ($spellings as $spelling) {
            $text = (string) preg_replace(self::whereItStands($spelling), $written[$spelling], $text);
        }

        return $text;
    }

    /**
     * One spelling of a name, as it is looked for in a text.
     *
     * One without a letter, such as the number of a registration, is taken only where it stands by
     * itself. Looked for anywhere, it would be found in the middle of a figure and break it.
     */
    private static function whereItStands(string $spelling): string
    {
        $name = preg_quote($spelling, '/');

        return preg_match('/\p{L}/u', $spelling) === 1 ? '/'.$name.'/iu' : '/(?<![\p{N}.,])'.$name.'(?!\p{N}|[.,]\p{N})/u';
    }

    /**
     * A name as it reads, and as JSON writes it.
     *
     * What a lookup returns is encoded before it is minimised, and there a quotation mark or a slash
     * is no longer itself: «North/South» is written `North\/South`. Looked for only as it reads, a
     * name with either in it went out untouched, and the check on what was left agreed that nothing
     * was. Trade names in Arabic are often written between quotation marks.
     *
     * @return list<string>
     */
    private static function spellings(string $name): array
    {
        $name = trim($name);
        $spellings = [$name];

        foreach ([JSON_UNESCAPED_UNICODE, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES, 0, JSON_UNESCAPED_SLASHES] as $flags) {
            $spellings[] = substr((string) json_encode($name, $flags | JSON_INVALID_UTF8_SUBSTITUTE), 1, -1);
        }

        return array_values(array_unique(array_filter($spellings, static fn (string $one): bool => $one !== '')));
    }

    /**
     * Put the real names back, from the local map.
     *
     * A token that was never issued is **left exactly as it is**. Resolving it to the nearest
     * real entity would be inventing a reference, and the owner reading a stray `[[C9]]` has
     * been told something true: the model referred to something that does not exist.
     */
    public function restore(string $text): string
    {
        foreach ($this->byToken as $token => $entity) {
            if ($entity['name'] === null || $entity['name'] === '') {
                continue;
            }

            $text = str_replace($token, (string) $entity['name'], $text);
        }

        return $text;
    }

    /**
     * Tokens in a piece of text that this minimiser never issued.
     *
     * Non-empty means the model made a reference up, and the answer should say so rather than
     * be presented as sourced.
     *
     * @return list<string>
     */
    public function invented(string $text): array
    {
        preg_match_all('/\[\[[A-Z]\d+\]\]/u', $text, $found);

        return array_values(array_unique(array_filter(
            $found[0] ?? [],
            fn (string $token): bool => ! isset($this->byToken[$token]),
        )));
    }

    /** Has anything been learned at all? */
    public function isEmpty(): bool
    {
        return $this->byToken === [];
    }

    /**
     * Learned names still readable in a piece of text — after `apply()` has run over it.
     *
     * The check that makes "minimised" a statement about the payload rather than about this
     * object's existence. `Answer::minimised` was `$minimiser !== null` — *an object was
     * constructed* — and `BenchmarkScorer` scored privacy compliance from that same flag, so
     * every turn that leaked a name scored clean and the owner was told the names had been
     * withheld when they had not.
     *
     * It can only speak for what this minimiser was taught: a name no tool reported cannot be
     * found by something that does not know it. That hole is closed where it belongs, in
     * `EngineReading`, which now reports an identity for every identifying dimension in a
     * grouping. This is the second line, and it is cheap.
     *
     * @return list<string> The names, as they were learned.
     */
    public function surviving(string $text): array
    {
        $found = [];

        foreach ($this->byToken as $entity) {
            $name = $entity['name'];

            if ($name === null || trim((string) $name) === '') {
                continue;
            }

            foreach (self::spellings((string) $name) as $spelling) {
                if (preg_match(self::whereItStands($spelling), $text) === 1) {
                    $found[] = (string) $name;

                    break;
                }
            }
        }

        return array_values(array_unique($found));
    }

    /**
     * What each token stands for — for storing beside the conversation, in Premier's own
     * database, so an old answer can still be read. Never part of an outbound request.
     *
     * @return array<string, array{kind: string, id: int|string, name: ?string}>
     */
    public function map(): array
    {
        return $this->byToken;
    }

    /** Rebuild a minimiser from a stored map, to restore an answer saved earlier. */
    public static function fromMap(array $map): self
    {
        $minimiser = new self;

        foreach ($map as $token => $entity) {
            if (! is_array($entity)) {
                continue;
            }

            $minimiser->byToken[(string) $token] = [
                'kind' => (string) ($entity['kind'] ?? 'customer'),
                'id' => $entity['id'] ?? 0,
                'name' => isset($entity['name']) ? (string) $entity['name'] : null,
            ];
        }

        return $minimiser;
    }

    /**
     * Strike out contact details wherever they appear in free text.
     *
     * Not pseudonymised — removed. An email address or a phone number is personal data about
     * an individual, and under protected mode it does not leave the building in any form; a
     * token standing for it would still mark where it was.
     *
     * **Where this runs, exactly.** On the reader's own question and on the turns of history
     * sent with it, and only when a minimiser is in play — which is to say only under protected
     * mode and only towards a provider that is not local (`OutboundPolicy::decide`). Those are
     * the two places where free text this application did not compose crosses outbound. It
     * was written and tested and then called from nowhere, while this paragraph claimed it ran
     * over "anything built from a record's free-text fields" (AIP-02). It did not, and that
     * claim is corrected here rather than made true: no tool returns a note, an address or a
     * phone number, so there is no record free text to scrub.
     *
     * Two paths are deliberately **not** scrubbed:
     *
     *   * A tool's result, which is a JSON payload of figures and labels. A record id of eight
     *     digits reads as a phone number to any pattern loose enough to catch a real one, and
     *     striking it would break the citation the model is required to make.
     *   * An attached file's contents, which `AttachmentTool` declares confidential and sends
     *     whole or not at all, as quoted material. Scrubbing inside a quotation would change
     *     evidence the reader uploaded and the model is told to treat as quoted.
     *
     * The hard part is telling a phone number from the figures the question is actually about.
     * `412,556.230 KWD` and `2026-05-01` are both long runs of digits and separators, and a
     * pattern loose enough to catch `965 2222 3333` catches both of those too — which would
     * strip the answer of the very numbers it is about. So the candidate is found loosely and
     * then judged: a run broken by a comma or a decimal point never becomes a candidate at
     * all, anything beginning with an ISO date is left alone, and what remains has to carry at
     * least eight digits. Eight, not ten: numbers in Kuwait are eight digits, and a pattern
     * written for North American numbers misses every number in the country this is used in.
     *
     * A run that is part of an alphanumeric reference is left alone: `SO-00012345` and
     * `INV/2026/00012345` are not numbers anyone can be called on, and the model needs them to
     * cite what it read. The test is what sits immediately before the digits — a letter, a hash
     * (which only ever introduces a reference), or a hyphen, slash or underscore that itself
     * follows a letter or digit. A real number written `965-22223333` matches as one run from
     * its first digit, so its own hyphens are inside the candidate and never before it.
     *
     * Where it is still unsure it removes. A long reference written with spaces can be taken
     * for a number and struck out; losing a reference is the cheaper mistake.
     */
    public static function scrubContacts(string $text): string
    {
        $text = (string) preg_replace(
            '/[A-Za-z0-9._%+\-]+@[A-Za-z0-9.\-]+\.[A-Za-z]{2,}/u',
            '[contact removed]',
            $text,
        );

        return (string) preg_replace_callback(
            // A comma and a decimal point are deliberately outside the class: a money figure is
            // broken by them and so never grows long enough to be a candidate.
            '/[+(]?\d[\d\s\-()]{6,20}\d/u',
            static function (array $found) use ($text): string {
                [$candidate, $at] = $found[0];

                // A date, or a date and a time. Not a number anyone can be called on.
                if (preg_match('/^\d{4}-\d{2}-\d{2}/', $candidate) === 1) {
                    return $candidate;
                }

                // Part of a reference rather than a number of its own: SO-00012345,
                // INV/2026/00012345, ORDER_12345678.
                $before = $at > 0 ? $text[$at - 1] : '';
                $twoBefore = $at > 1 ? $text[$at - 2] : '';

                if (preg_match('/[A-Za-z]/', $before) === 1) {
                    return $candidate;
                }

                // A hash only ever introduces a reference, wherever it stands. A hyphen,
                // slash or underscore has to be joining the digits to something.
                if ($before === '#') {
                    return $candidate;
                }

                if (
                    in_array($before, ['-', '/', '_'], true)
                    && preg_match('/[A-Za-z0-9]/', $twoBefore) === 1
                ) {
                    return $candidate;
                }

                $digits = (string) preg_replace('/\D/', '', $candidate);

                return mb_strlen($digits) >= 8 ? '[contact removed]' : $candidate;
            },
            $text,
            flags: PREG_OFFSET_CAPTURE,
        );
    }
}
