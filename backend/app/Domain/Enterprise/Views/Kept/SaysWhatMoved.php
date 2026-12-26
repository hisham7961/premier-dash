<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Kept;

/**
 * Something an answer rests on moved: another fact, another mapping, another run. Each module says it of its own
 * records, with the tag `enterprise.moved`.
 *
 * What a person decided stands on the trail and needs nobody to say it, and what changed at Odoo is counted there.
 */
interface SaysWhatMoved
{
    public const TAG = 'enterprise.moved';

    /**
     * One or two looks into an index: it is asked before every answer.
     *
     * @param  non-empty-list<int>  $companies
     * @param  list<string>  $datasets  what the view says it rests on
     * @return string another one as soon as anything of it did
     */
    public function mark(array $companies, array $datasets): string;
}
