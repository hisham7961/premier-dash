<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Domain\Strategy\Said;

/** Something finished, as the sentences and names a text may be written from. Nothing else may stand in the text. */
final readonly class ToWord
{
    /**
     * @param  int  $companyId  the legal person it is about
     * @param  string  $kind  one word for what it is, such as `plan`, and what its text is for in `strategy_cso.words`
     * @param  list<Said|array<string, mixed>|string>  $sentences  every one of them already checked, with its figures and dates
     * @param  list<string>  $names  people, companies and products that stand in them
     * @param  string  $runKey  the same for the same record, so that what it cost stands under it
     */
    public function __construct(public int $companyId, public string $kind, public array $sentences, public array $names, public string $runKey) {}
}
