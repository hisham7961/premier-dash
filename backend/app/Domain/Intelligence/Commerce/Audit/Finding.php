<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Commerce\Audit;

use App\Domain\Analytics\Support\Metric;

/** One thing the audit of selling found, with what it rests on. */
final readonly class Finding
{
    /** It cannot be meant: a price under what the goods cost, or one number in two currencies. */
    public const string WRONG = 'wrong';

    /** Nobody said why, and somebody should. */
    public const string ASKED = 'asked';

    /** A person said why, and another approved it. */
    public const string MEANT = 'meant';

    /** Nothing but the tax. */
    public const string TAX = 'tax';

    /** One side does not tell what is needed to say which it is. */
    public const string UNKNOWN = 'unknown';

    public const array VERDICTS = [self::WRONG, self::ASKED, self::UNKNOWN, self::TAX, self::MEANT];

    /** Whoever answers for the money: the auditor and the financial director. */
    public const string TO_FINANCE = 'finance';

    public const string TO_COMMERCE = 'commerce';

    /**
     * @param  string  $kind  one of {@see CommercialAudit::KINDS}
     * @param  array{kind: string, id: ?int, key: ?string, name: ?string}  $about
     * @param  array<int, string>  $stores  their names by their numbers
     * @param  Metric  $is  what was found, and against what it is held
     * @param  ?Metric  $worth  how much of the days looked at it is about
     * @param  int  $sample  how many orders, payments or sides it rests on
     * @param  string  $why  a word: what exactly is odd
     * @param  ?int  $rule  the rule of the company that says it is meant, or that it is under its least price
     */
    public function __construct(
        public string $kind,
        public string $verdict,
        public string $to,
        public int $company,
        public array $about,
        public array $stores,
        public Metric $is,
        public Metric $against,
        public ?Metric $worth,
        public int $sample,
        public string $why,
        public ?string $from = null,
        public ?string $until = null,
        public ?int $rule = null,
    ) {}

    /** The same finding has the same name on another day. */
    public function key(): string
    {
        return implode('-', [$this->kind, $this->company, $this->about['id'] ?? $this->about['key'] ?? 'all', ...array_keys($this->stores)]);
    }

    public function isOpen(): bool
    {
        return in_array($this->verdict, [self::WRONG, self::ASKED, self::UNKNOWN], true);
    }
}
