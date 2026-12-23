<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives;

use App\Domain\Ai\Tools\EngineReading;
use App\Domain\Analytics\Support\Metric;
use App\Models\LegalExecutiveStep;

/**
 * What an executive found: figures with their engine, findings by their code, and what is still in doubt.
 *
 * Codes and numbers, with the few names a sentence needs in both languages. The sentence itself is made
 * when somebody reads it.
 */
final class StepTold
{
    /** Something is open and somebody has to do something about it. */
    public const OPEN = 'open';

    /** Nobody can say. It is not that nothing was found. */
    public const UNKNOWN = 'unknown';

    /** Said so that a reader knows it, and nothing has to be done. */
    public const PLAIN = 'plain';

    /** More of one kind than this are counted and not listed. */
    private const LISTED = 40;

    /** @var list<array<string, mixed>> */
    public array $figures = [];

    /** @var list<array<string, mixed>> */
    public array $findings = [];

    /** @var list<array<string, mixed>> */
    public array $made = [];

    /** @var array<int, int> */
    public array $ruleVersions = [];

    /** @var array<int, int> the companies whose books were read */
    public array $companies = [];

    /** @var array<string, array<string, mixed>> what keeps the review from being certain, by its code */
    public array $doubts = [];

    /** @var array<string, int> how much of what was found open */
    public array $open = [];

    /** @var list<string> what it was read under beyond what the step itself names */
    public array $permissions = [];

    /** @var array<string, int> */
    private array $listed = [];

    /** @param  string|null  $version  null where the version is whatever rule versions it turns out to rest on */
    public function __construct(public readonly string $engine, private readonly ?string $version = null) {}

    /** Which version of its engine gave this. For a law that is the rule versions it was read under. */
    public function version(): string
    {
        return $this->version ?? self::ofRules($this->ruleVersions);
    }

    /** @param  array<array-key, int|string>  $ruleVersions */
    public static function ofRules(array $ruleVersions): string
    {
        $ids = array_values(array_unique(array_map(intval(...), $ruleVersions)));
        sort($ids);

        return $ids === [] ? 'rules:none' : 'rules:'.substr(hash('sha256', implode('|', $ids)), 0, 12);
    }

    /**
     * One figure, as its engine gave it.
     *
     * What is called measured is only so where the engine says it is: an estimate handed over under
     * the wrong name is caught here and not on the page.
     *
     * @param  array<string, mixed>  $with
     */
    public function figure(string $key, Metric $amount, string $basis, ?int $companyId = null, array $with = [], ?string $engine = null, ?string $version = null): self
    {
        $this->figures[] = [
            'key' => $key,
            'amount' => EngineReading::plain($amount),
            'basis' => match (true) {
                ! $amount->isAvailable() => LegalExecutiveStep::UNKNOWN,
                $amount->state !== Metric::OK => LegalExecutiveStep::ESTIMATED,
                default => $basis,
            },
            'engine' => $engine ?? $this->engine,
            // Null until the step is over, where the version is the rules it turns out to rest on.
            'engine_version' => $version ?? $this->version,
            'company_id' => $companyId,
            'with' => $with,
        ];

        if ($companyId !== null) {
            $this->companies[$companyId] = $companyId;
        }

        return $this;
    }

    /**
     * @param  array<string, mixed>  $with  what its sentence needs: a day, a number, or a name in both languages
     * @param  array{kind: string, id: int}|null  $about  the record it is about, by its number
     */
    public function found(string $code, array $with = [], string $tone = self::PLAIN, ?array $about = null, ?int $companyId = null): self
    {
        $this->listed[$code] = ($this->listed[$code] ?? 0) + 1;

        if ($tone === self::OPEN) {
            $this->open[$code] = ($this->open[$code] ?? 0) + (int) ($with['count'] ?? 1);
        }

        if ($this->listed[$code] <= self::LISTED) {
            $this->findings[] = ['code' => $code, 'with' => $with, 'tone' => $tone, 'about' => $about, 'company_id' => $companyId];
        }

        if ($companyId !== null) {
            $this->companies[$companyId] = $companyId;
        }

        return $this;
    }

    /**
     * There were no books to read, said in the step itself.
     *
     * Books that are there and that whoever this runs for does not hold are another matter than none at
     * all: the second says something of the entity, and the first does not.
     */
    public function withoutBooks(StepAt $at): self
    {
        return $at->booksNotTheirs > 0
            ? $this->found('books_not_theirs', ['count' => $at->booksNotTheirs], self::UNKNOWN)->doubt('books_not_read')
            : $this->found('no_books', [], self::UNKNOWN)->doubt('no_books');
    }

    /** @param  array<string, mixed>  $with */
    public function doubt(string $code, array $with = []): self
    {
        $this->doubts[$code] ??= $with;

        return $this;
    }

    /** The figures, each with the version it was given on. @return list<array<string, mixed>> */
    public function figures(): array
    {
        return array_map(fn (array $figure): array => [...$figure, 'engine_version' => $figure['engine_version'] ?? $this->version()], $this->figures);
    }

    /** @param  iterable<int|string|null>  $ids */
    public function restsOn(iterable $ids): self
    {
        foreach ($ids as $id) {
            if ($id !== null && (int) $id > 0) {
                $this->ruleVersions[(int) $id] = (int) $id;
            }
        }

        return $this;
    }

    /** What the whole step rests on: a record, a working, or both. */
    public function basis(): string
    {
        $known = array_values(array_unique(array_filter(
            array_column($this->figures, 'basis'),
            static fn (string $basis): bool => $basis !== LegalExecutiveStep::UNKNOWN,
        )));

        return match (true) {
            // It gave no figure: what it says is what the records say, unless all it says is that nobody knows.
            $this->figures === [] => array_unique(array_column($this->findings, 'tone')) === [self::UNKNOWN] ? LegalExecutiveStep::UNKNOWN : LegalExecutiveStep::MEASURED,
            $known === [] => LegalExecutiveStep::UNKNOWN,
            count($known) > 1 => LegalExecutiveStep::MIXED,
            default => $known[0],
        };
    }

    /** How many of one kind there were beyond those listed. @return array<string, int> */
    public function notListed(): array
    {
        return array_filter(array_map(static fn (int $count): int => max(0, $count - self::LISTED), $this->listed));
    }
}
