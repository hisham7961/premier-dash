<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Strategy\Said;
use App\Models\EnterpriseTerm;

/** What was found beside what was agreed, and what could not be held against anything, with the reason. */
final readonly class Comparison
{
    /**
     * @param  list<Aside>  $found  the latest first
     * @param  list<array{term: EnterpriseTerm, why: string, number: ?int}>  $gaps  `why` is a code of `enterprise_terms.why`
     */
    public function __construct(public array $found, public array $gaps) {}

    /** @param  array{term: EnterpriseTerm, why: string, number: ?int}  $one */
    public static function gap(array $one): Said
    {
        return $one['number'] === null ? Said::of('enterprise_terms.why.'.$one['why']) : Said::of('enterprise_terms.gaps.'.$one['why'], ['n' => $one['number']]);
    }
}
