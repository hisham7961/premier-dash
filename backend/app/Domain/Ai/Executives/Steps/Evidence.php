<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Executives\ExecutiveStep;
use App\Domain\Ai\Executives\StepAt;
use App\Domain\Ai\Executives\StepTold;
use App\Domain\Legal\Workspace\PapersReading;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityCenter;
use App\Domain\Quality\QualityCheck;
use App\Domain\Quality\QualityRegistry;
use App\Domain\Quality\QualityScope;

/**
 * The internal auditor goes first: whether what the others are about to read can be relied on.
 *
 * It runs the checks of the data quality page, on one set of books after another. A check that failed
 * and a check that could not run both leave the review unable to say anything for certain, and it names
 * them.
 */
final readonly class Evidence implements ExecutiveStep
{
    /**
     * Conditions that touch nothing a duty, a tax, a balance or a profit is worked out from.
     *
     * Named so that a review of the law is not held back by a warehouse nobody mapped.
     */
    private const NO_BEARING = [
        'missing optional fields', 'invalid unit conversions', 'missing warehouse mappings',
        'unsupported subscription data', 'down payments counted as units sold',
    ];

    public function __construct(private PapersReading $papers) {}

    public function key(): string
    {
        return 'evidence';
    }

    public function role(): string
    {
        return ExecutiveRoles::INTERNAL_AUDITOR;
    }

    public function task(): string
    {
        return 'completeness';
    }

    public function needs(): array
    {
        return [Permissions::LEGAL_VIEW];
    }

    public function opens(): array
    {
        return [Permissions::ADMIN_VIEW_SYNC_HEALTH, Permissions::LEGAL_VIEW_PRIVILEGED];
    }

    public function take(StepAt $at): StepTold
    {
        $checks = self::bearing();
        $told = new StepTold('quality_center', substr(hash('sha256', implode('|', $checks)), 0, 12));

        $this->books($at, $told, $checks);

        $papers = $this->papers->of($at->entity, $at->by);

        if ($papers['gaps'] !== []) {
            $told->found('papers_missing', ['count' => count($papers['gaps'])], StepTold::OPEN);
        }

        if ($papers['not_known'] !== []) {
            $told->found('papers_not_known', ['count' => count($papers['not_known'])], StepTold::UNKNOWN);
        }

        return $told->restsOn($papers['rule_version_ids']);
    }

    /** @return list<string> the checks that are run, by their keys */
    public static function bearing(): array
    {
        return array_values(array_map(
            static fn (string $class): string => self::keyOf(new $class),
            array_diff_key(QualityRegistry::all(), array_flip(self::NO_BEARING)),
        ));
    }

    /** @param  list<string>  $checks */
    private function books(StepAt $at, StepTold $told, array $checks): void
    {
        if ($at->booksNotTheirs > 0) {
            // Which ones they are is not theirs to know. That the review is not of all of them is.
            $told->found('books_not_theirs', ['count' => $at->booksNotTheirs], StepTold::UNKNOWN)->doubt('books_not_read');
        }

        if ($at->books->isEmpty()) {
            $told->found('no_books', [], StepTold::UNKNOWN)->doubt('no_books');

            return;
        }

        if (! $at->by->hasPermission(Permissions::ADMIN_VIEW_SYNC_HEALTH)) {
            $told->found('books_not_checked', [], StepTold::UNKNOWN)->doubt('books_not_checked');

            return;
        }

        foreach ($at->books as $book) {
            $id = (int) $book->id;
            $told->companies[$id] = $id;
            $report = QualityCenter::make()->report(QualityScope::of($at->by, [$id]), $checks);
            $failed = array_filter([...$report['confirmed'], ...$report['unknowns']], self::fails(...));

            foreach ($failed as $finding) {
                $couldNotRun = $finding->state === Finding::UNKNOWN;
                $with = ['check' => $finding->check, 'what' => $finding->title];
                $told->found($couldNotRun ? 'check_could_not_run' : 'check_failed', $with, StepTold::UNKNOWN, null, $id);
                $told->doubt(($couldNotRun ? 'check_not_made:' : 'check:').$finding->check, $with);
            }

            if ($failed === []) {
                $told->found('books_passed', ['count' => count($checks)], StepTold::PLAIN, null, $id);
            }
        }
    }

    /** Measured and serious enough to move a figure, or not able to run at all. */
    private static function fails(Finding $finding): bool
    {
        return $finding->state === Finding::UNKNOWN
            || ($finding->state === Finding::CONFIRMED && ! in_array($finding->severity, [Finding::LOW, Finding::NONE], true));
    }

    private static function keyOf(QualityCheck $check): string
    {
        return $check->key();
    }
}
