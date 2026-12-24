<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Work;

use Illuminate\Database\Eloquent\Model;

/** One kind of task the center gives somebody, about one class of its records. */
final readonly class KindOfWork
{
    /**
     * @param  class-string<Model>  $record  a record of one company, with `legal_entity_id`
     * @param  string  $kind  `strategy.<piece>.<what>`
     * @param  string  $permission  what whoever does it has to hold, beside the company
     * @param  string  $givenWith  what it takes to give it to somebody
     * @param  bool  $namesSomebody  it has to be given to a person, and does not wait for whoever comes
     * @param  bool  $closesOnEvidence  it is done outside, and is finished only with a paper or an address that shows it
     */
    public function __construct(
        public string $record,
        public string $kind,
        public string $name,
        public string $nameAr,
        public string $permission,
        public string $givenWith,
        public bool $severalAtOnce = false,
        public bool $namesSomebody = false,
        public bool $closesOnEvidence = false,
    ) {}
}
