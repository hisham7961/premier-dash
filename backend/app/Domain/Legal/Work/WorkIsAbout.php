<?php

declare(strict_types=1);

namespace App\Domain\Legal\Work;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Legal\Modules\ComplianceModule;
use App\Domain\Legal\Modules\ComplianceModuleRegistry;
use App\Domain\Support\ReadOnce;
use App\Models\BooksAuditFinding;
use App\Models\ComplianceRecord;
use App\Models\ComplianceRequirement;
use App\Models\LegalAuditRemediationRequest;
use App\Models\Scopes\NeedsScope;
use App\Models\Scopes\OfficeNeedsScope;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Whether one person may open what a piece of work is about.
 *
 * Work says in its own words what the record behind it says, so whoever is refused at the record is not
 * told those words by the board. The row itself stays: that there is such work, by when, and who has it. It
 * is asked here for everything that prints work, and for whoever work is given to, so that nobody holds
 * a piece they cannot open.
 *
 * What a letter says is the exception. Work about a letter somebody has lost is not listed for them at all,
 * and `TaskScope` sees to that.
 *
 * Anything it cannot look up counts as closed.
 */
final readonly class WorkIsAbout
{
    /** The record stands in an area that asks for more than the centre itself. */
    public const NOT_THIS_AREA = 'the_person_may_not_read_this_area';

    /** What a check found, for somebody who may not read that check or the other company it names. */
    public const NOT_THIS_FINDING = 'the_assignee_may_not_open_this_finding';

    /**
     * @param  list<string>  $kinds  the kinds of work whose words are kept whatever they are about
     * @param  list<string>  $closedAreas
     * @param  list<string>  $openChecks
     * @param  list<int>  $companies
     */
    private function __construct(private array $kinds, private array $closedAreas, private array $openChecks, private array $companies, private ?User $reader) {}

    public static function to(?User $reader): self
    {
        return new self(
            Task::kindsWithheldFrom($reader),
            array_keys(array_filter(
                ComplianceModuleRegistry::every(),
                static fn (ComplianceModule $area): bool => $area->permission !== Permissions::LEGAL_VIEW && $reader?->hasPermission($area->permission) !== true,
            )),
            $reader === null ? [] : app(OpenChecks::class)->openTo($reader),
            $reader === null ? [] : CompanyContext::openTo($reader),
            $reader,
        );
    }

    /** Whether the words of this piece of work are kept from them. */
    public function isClosed(Task $task): bool
    {
        return isset($this->closedAmong([$task])[(int) $task->id]);
    }

    /**
     * Of a list, the pieces whose words are kept from them.
     *
     * @param  iterable<Task>  $tasks
     * @return array<int, true> by the number of the piece
     */
    public function closedAmong(iterable $tasks): array
    {
        $closed = $asked = [];

        foreach ($tasks as $task) {
            if (in_array((string) $task->kind, $this->kinds, true)) {
                $closed[(int) $task->id] = true;
            } elseif ($task->subject_type !== null) {
                $asked[(string) $task->subject_type][(int) $task->id] = (int) $task->subject_id;
            }
        }

        foreach (array_intersect_key($this->open(), $asked) as $type => $open) {
            $found = $this->openOf($type, $open, $asked[$type]);
            $closed += array_fill_keys(array_keys(array_diff($asked[$type], $found)), true);
        }

        return $closed;
    }

    /**
     * The same as a condition: only work whose words they are told, for what looks through the words.
     *
     * @param  Builder<Task>  $tasks
     * @return Builder<Task>
     */
    public function among(Builder $tasks): Builder
    {
        $tasks->whereNotIn('tasks.kind', $this->kinds);

        foreach ($this->open() as $type => $open) {
            $tasks->where(static fn (Builder $either): Builder => $either
                ->whereNull('tasks.subject_type')
                ->orWhere('tasks.subject_type', '!=', $type)
                ->orWhereIn('tasks.subject_id', $open->select($open->getModel()->getQualifiedKeyName())));
        }

        return $tasks;
    }

    /**
     * What keeps them from being given work about this record.
     *
     * @return list<string>
     */
    public function problems(?Model $record): array
    {
        // What is about to be written is asked of whoever writes it.
        $open = $record === null || ! $record->exists ? null : ($this->open()[$record->getMorphClass()] ?? null);

        return $open === null || $this->openOf($record->getMorphClass(), $open, [(int) $record->getKey()]) !== []
            ? []
            : [$record instanceof LegalAuditRemediationRequest ? self::NOT_THIS_FINDING : self::NOT_THIS_AREA];
    }

    /**
     * Asks of all of this work at once what is asked of each piece of it afterwards.
     *
     * @param  iterable<Task|null>  $tasks
     */
    public function ahead(iterable $tasks): self
    {
        ReadOnce::isGoingOn() && $this->closedAmong(array_filter([...$tasks]));

        return $this;
    }

    /**
     * @param  Builder<covariant Model>  $open
     * @param  array<int, int>  $ids
     * @return list<int> of these records, the ones that are open
     */
    private function openOf(string $type, Builder $open, array $ids): array
    {
        $key = 'opened by '.($this->reader?->id ?? 'nobody').' of '.$type.' ';

        return array_keys(array_filter(ReadOnce::among($key, $ids,
            static fn (array $of): array => array_fill_keys($open->whereKey($of)->pluck($open->getModel()->getQualifiedKeyName())->map(intval(...))->all(), true))));
    }

    /** Whether they may be asked about what a check found, before there is a piece of work about it. */
    public function opensFinding(BooksAuditFinding $finding): bool
    {
        return $this->findings()->whereKey($finding->id)->exists();
    }

    /** @return list<string> the same for work that is about to be asked for in one area */
    public function problemsIn(string $area): array
    {
        return in_array($area, $this->closedAreas, true) ? [self::NOT_THIS_AREA] : [];
    }

    /** Whether this record stands in an area that asks more of its readers than the centre does. */
    public static function asksForMore(?Model $record): bool
    {
        return ($record instanceof ComplianceRequirement || $record instanceof ComplianceRecord)
            && ComplianceModuleRegistry::get((string) $record->module_key)?->permission !== Permissions::LEGAL_VIEW;
    }

    /**
     * The records they may open, of every kind that asks for more than reaching its entity or company.
     *
     * @return array<string, Builder<covariant Model>> by the name the kind has on a piece of work
     */
    private function open(): array
    {
        return [
            ...($this->closedAreas === [] ? [] : [
                (new ComplianceRequirement)->getMorphClass() => ComplianceRequirement::query()->whereNotIn('module_key', $this->closedAreas),
                (new ComplianceRecord)->getMorphClass() => ComplianceRecord::query()->whereNotIn('module_key', $this->closedAreas),
            ]),
            // One of them can be about the audit of a past period instead, which every reader of the entity opens.
            (new LegalAuditRemediationRequest)->getMorphClass() => LegalAuditRemediationRequest::query()->where(fn (Builder $either): Builder => $either
                ->whereNull('books_audit_finding_id')
                ->orWhereIn('books_audit_finding_id', $this->findings()->select('books_audit_findings.id'))),
            // A record that names what its reader has to hold keeps its words on the work about it too.
            ...array_map(
                fn (string $record): Builder => NeedsScope::openTo($record::query(), $this->reader, $this->reader === null ? [] : LegalEntityContext::grantedTo($this->reader)),
                app(TaskSubjects::class)->withNeeds(),
            ),
            ...array_map(fn (string $record): Builder => OfficeNeedsScope::openTo($record::query(), $this->reader), app(TaskSubjects::class)->withNeedsInAnOffice()),
        ];
    }

    /**
     * What was found that they may read. Its own company is asked wherever the work is, and work stays on a
     * list while its reader looks at another company, so the companies in view are not asked about here.
     *
     * @return Builder<BooksAuditFinding>
     */
    private function findings(): Builder
    {
        return BooksAuditFinding::query()->withoutCompanyScope()
            ->whereIn('books_audit_findings.check_key', $this->openChecks)
            ->whereIn('books_audit_findings.company_id', $this->companies)
            ->where(fn (Builder $either): Builder => $either
                ->whereNull('books_audit_findings.other_company_id')
                ->orWhereIn('books_audit_findings.other_company_id', $this->companies));
    }
}
