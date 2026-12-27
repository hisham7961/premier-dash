<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Contracts;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Watch\SourceStanding;
use App\Domain\Strategy\Guard\Question;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;

/**
 * A module above brings questions for a guardian, the detectors that answer them, and how what they rest on was
 * read. When a guardian looks, what becomes of an answer and whom it tells is decided in one place and not here.
 */
interface AsksForAGuardian
{
    public const TAG = 'strategy.guard.questions';

    /** @return list<Question> */
    public function questions(): array;

    public function detector(string $key): (AnswersNobody&Detector)|null;

    /** Whether these are asked of a company at all. Where they are not, their guardians are not there either. */
    public function isOpenFor(LegalEntity $company): bool;

    /**
     * How each of these was read for the days asked about. One that nothing tells of is left out.
     *
     * @param  list<string>  $sources  as the questions name them
     * @param  int  $atLeast  so many days up to the last one, where that is more than those asked about and as many before
     * @return array<string, SourceStanding>
     */
    public function standing(LegalEntity $company, array $sources, DateRange $days, int $atLeast = 0): array;

    /**
     * What else could explain that a figure of these days is not as in the days before: a season, an offer, an empty
     * shelf, a change at the source. Each is a sentence and none is a cause.
     *
     * @return list<array{key: string, said: Said, needs: list<string>}>
     */
    public function besides(Question $question, LegalEntity $company, DateRange $days): array;
}
