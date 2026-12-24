<?php

declare(strict_types=1);

namespace App\Domain\Ai\Executives\Steps;

use App\Domain\Access\Permissions;
use App\Domain\Ai\Agents\ExecutiveRoles;
use App\Domain\Ai\Executives\ExecutiveStep;
use App\Domain\Ai\Executives\StepAt;
use App\Domain\Ai\Executives\StepTold;
use App\Domain\Legal\Books\ChecksOfOwnBooks;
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
 * them. Of an entity that is not on Odoo it runs the checks of its own entries.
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

    /**
     * Told by a later step of the same review for its own days: {@see Taxes} says what the books recorded of a
     * tax and how far that is from what the rules come to.
     */
    private const TOLD_LATER = ['tax figures that do not agree'];

    public function __construct(private PapersReading $papers, private ChecksOfOwnBooks $own) {}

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
        $isOwn = $at->readsOwnBooks();
        $told = $isOwn
            ? new StepTold('own_books', substr(hash('sha256', implode('|', ChecksOfOwnBooks::ALL)), 0, 12))
            : new StepTold('quality_center', substr(hash('sha256', implode('|', $checks)), 0, 12));

        $isOwn ? $this->ownBooks($at, $told) : $this->books($at, $told, $checks);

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
            array_diff_key(QualityRegistry::all(), array_flip([...self::NO_BEARING, ...self::TOLD_LATER])),
        ));
    }

    /** What was entered of an entity that is not on Odoo, and the months nothing was. */
    private function ownBooks(StepAt $at, StepTold $told): void
    {
        if (! $at->by->hasPermission(Permissions::FINANCE_VIEW)) {
            $told->found('own_books_not_checked', [], StepTold::UNKNOWN)->doubt('books_not_checked');

            return;
        }

        $told->permissions[] = Permissions::FINANCE_VIEW;
        $made = $this->own->over($at->entity, $at->from(), $at->to());
        $failed = array_filter($made['findings'], static fn (array $one): bool => $one['status'] !== 'clean');

        if (($missing = count($made['read']->without ?? [])) > 0) {
            $told->found('own_books_gaps', ['count' => $missing], StepTold::UNKNOWN)->doubt('own_books_gaps');
        } elseif ($made['read']?->isApproved() === false) {
            $told->found('own_books_not_approved', [], StepTold::UNKNOWN)->doubt('own_books_not_approved');
        }

        foreach ($failed as $one) {
            $with = ['check' => $one['check'], 'what' => ['en' => $one['title'], 'ar' => $one['title_ar']]];
            $told->found('check_failed', $with, StepTold::UNKNOWN)->doubt('check:'.$one['check'], $with);
        }

        if ($failed === [] && $made['checks_run'] > 0) {
            $told->found('books_passed', ['count' => $made['checks_run']]);
        }
    }

    /** @param  list<string>  $checks */
    private function books(StepAt $at, StepTold $told, array $checks): void
    {
        if ($at->booksNotTheirs > 0 || $at->books->isEmpty()) {
            // Which ones they are is not theirs to know. That the review is not of all of them is.
            $told->withoutBooks($at);
        }

        if ($at->books->isEmpty()) {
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
