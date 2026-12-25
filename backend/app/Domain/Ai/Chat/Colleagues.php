<?php

declare(strict_types=1);

namespace App\Domain\Ai\Chat;

use App\Domain\Ai\Answer\Answer;
use App\Models\User;

/**
 * Those of an office the one conversation can be had with: an employee, somebody's own assistant, a meeting. The
 * conversation stays this one, with its history, its limits and its privacy. Whoever knows the office says whom the
 * reader may speak with, and gives the answers that need no model. Answered by the module of the office; where there is
 * none, by {@see NoColleagues}.
 */
interface Colleagues
{
    /**
     * @param  string  $kind  one of {@see AskedAbout::OF_AN_OFFICE}
     * @return AskedAbout|null null for whatever this reader cannot speak with, and never why
     */
    public function subject(string $kind, string $id, User $reader): ?AskedAbout;

    /** What the records of the office answer, or null where a model has to be asked as with any other question. */
    public function answer(AskedAbout $about, User $reader, string $question, string $locale): ?Answer;
}
