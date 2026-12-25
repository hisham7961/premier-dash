<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use Illuminate\Database\Eloquent\Model;

/** What a module says of its own record when there is work about it. Given to {@see TaskSubjects}. */
interface TaskSubject
{
    /**
     * Whose the record is, and so whose the work on it. One company or one legal entity at least, or an
     * office of several: work on a record that names none would be told to everybody, and none is opened.
     *
     * @return array{company_id?: ?int, legal_entity_id?: ?int, jurisdiction_id?: ?int, workforce_office_id?: ?int}
     */
    public function scope(Model $record): array;

    /**
     * What work about it is called where nobody typed a name for it.
     *
     * @return array{en: string, ar: string}
     */
    public function title(Model $record): array;
}
