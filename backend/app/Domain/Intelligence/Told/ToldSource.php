<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/**
 * One set of facts told by the sources of a company, as the engine counts it. The row is `f`; where it is a part of
 * another, that one is `h`.
 */
final readonly class ToldSource
{
    /** Stands in a condition for the day the source of the row was last read whole on. A day that is half read is not how things stand. */
    public const string READ_ON = '{read_on}';

    /**
     * @param  string  $dataset  the dataset of the fabric it stands in; of a part, the whole it belongs to
     * @param  string  $fact  the kind of fact somebody is believed for
     * @param  string  $day  SQL: the day it counts for
     * @param  ?string  $currency  SQL: the currency its amounts are in, none where it holds none
     * @param  list<string>  $where  SQL: what is left out of it, beside what is gone and what was only a test
     * @param  ?string  $part  the table of the part, where the facts are parts
     * @param  bool  $isStanding  how things stand and no flow: the days asked about do not narrow it
     * @param  bool  $isWorkedOut  its rows stand in no table: `FactSource` has them worked out for the companies and days of the question, with the id of the whole as `parent_id`
     * @param  string  $dateBasis  which date that day is, as the pages call it
     */
    public function __construct(
        public string $id,
        public string $dataset,
        public string $fact,
        public string $en,
        public string $ar,
        public string $day = 'f.on_day',
        public ?string $currency = 'f.currency',
        public array $where = [],
        public ?string $part = null,
        public bool $isStanding = false,
        public string $dateBasis = 'day_told',
        public bool $isWorkedOut = false,
    ) {}

    public function from(): string
    {
        return $this->part === null ? 'fabric_'.$this->dataset.' as f' : $this->part.' as f inner join fabric_'.$this->dataset.' as h on h.id = f.parent_id';
    }

    /** The alias of the row that carries whose it is, when it was seen and whether it is gone. */
    public function whole(): string
    {
        return $this->part === null && ! $this->isWorkedOut ? 'f' : 'h';
    }
}
