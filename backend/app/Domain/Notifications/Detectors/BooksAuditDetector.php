<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditSweep;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the last checks on a company's books found that the ones before them had not.
 *
 * Made for each reader, because the number is the message and it depends on who asks: a finding of
 * a check somebody may not read is not theirs to be told of, and neither is one about a second
 * company they cannot open. A reader with nothing new to see hears nothing.
 *
 * The notice says how many and opens the page of the entity that answers for the company. It names no
 * record, party or amount. Where no entity answers for it any more there is no page to read it on, and
 * nothing is said.
 */
final class BooksAuditDetector implements Detector
{
    use BidiText;

    public function __construct(private readonly BooksAudit $audit) {}

    public function type(): string
    {
        return NotificationTypes::AUDIT_FINDINGS;
    }

    public function detect(DetectionWindow $window): iterable
    {
        // Every run that finished lately and not the last one alone: a morning on which nothing
        // was evaluated must not lose what that day's run found. The key is the run's, so none is
        // announced twice.
        $sweeps = BooksAuditSweep::query()->withoutCompanyScope()
            ->with('company')
            ->complete(BooksAuditSweep::RECENT)
            ->where('finished_at', '>=', $window->now->subHours((int) config('premier.notifications.max_event_age_hours', 48)))
            ->orderBy('finished_at')
            ->get();

        if ($sweeps->isEmpty()) {
            return;
        }

        // One at most is verified for a company, which the table itself holds to.
        $entities = DB::table('legal_entity_companies')
            ->where('link_state', 'verified')
            ->whereIn('company_id', $sweeps->pluck('company_id'))
            ->pluck('legal_entity_id', 'company_id');

        $readers = User::query()
            ->where('is_active', true)
            ->with(['role.permissions', 'permissionOverrides', 'companyAccess'])
            ->get()
            ->filter(static fn (User $user): bool => $user->hasPermission(Permissions::LEGAL_VIEW));

        foreach ($sweeps->whereIn('company_id', $entities->keys()) as $sweep) {
            $new = $this->countedBySeverity($sweep);

            foreach ($new->isEmpty() ? [] : $readers as $reader) {
                $candidate = $this->for($reader, $sweep, (int) $entities[$sweep->company_id], $new);

                if ($candidate instanceof Candidate) {
                    yield $candidate;
                }
            }
        }
    }

    /**
     * How many there are of each check, severity and second company.
     *
     * Not of what lies between two companies that may no longer be set side by side.
     *
     * @return Collection<int, BooksAuditFinding>
     */
    private function countedBySeverity(BooksAuditSweep $sweep): Collection
    {
        $beside = $this->audit->joinedTo((int) $sweep->company_id, $sweep->besideCompanyIds());

        return BooksAuditFinding::query()->withoutCompanyScope()
            ->newIn($sweep)
            ->where(static fn (Builder $between): Builder => $between
                ->whereNull('books_audit_findings.other_company_id')
                ->orWhereIn('books_audit_findings.other_company_id', $beside))
            ->join('books_audit_methods as m', 'm.id', '=', 'books_audit_findings.books_audit_method_id')
            ->groupBy('books_audit_findings.check_key', 'm.severity', 'books_audit_findings.other_company_id')
            ->selectRaw('books_audit_findings.check_key, m.severity, books_audit_findings.other_company_id, count(*) as found')
            ->get();
    }

    /** @param  Collection<int, BooksAuditFinding>  $new */
    private function for(User $reader, BooksAuditSweep $sweep, int $entityId, Collection $new): ?Candidate
    {
        if (! $reader->canAccessCompany((int) $sweep->company_id)) {
            return null;
        }

        $readable = $this->audit->readableBy($reader);
        $theirs = $new->filter(static fn (BooksAuditFinding $row): bool => in_array((string) $row->check_key, $readable, true)
            && ($row->other_company_id === null || $reader->canAccessCompany((int) $row->other_company_id)));
        $found = (int) $theirs->sum('found');

        if ($found === 0) {
            return null;
        }

        $company = self::isolated($sweep->company?->displayName());
        $count = self::isolated($found);
        $first = $sweep->new_since === null;

        return new Candidate(
            type: $this->type(),
            companyId: (int) $sweep->company_id,
            dedupeKey: 'books_audit:'.$sweep->id,
            severity: match (true) {
                $theirs->contains('severity', Insight::URGENT) => 'danger',
                $theirs->contains('severity', Insight::NOTABLE) => 'warning',
                default => 'info',
            },
            title: $first ? 'The first checks on the books are done' : 'New findings in the books',
            titleAr: $first ? 'انتهت أول فحوص على الدفاتر' : 'نتائج جديدة في الدفاتر',
            body: $first
                ? "{$company}: findings to look at, {$count}."
                : "{$company}: findings the run before had not seen, {$count}.",
            bodyAr: $first
                ? "{$company}: عدد النتائج التي تستحق النظر {$count}."
                : "{$company}: عدد النتائج التي لم يرها التشغيل السابق {$count}.",
            data: [
                'books_audit_sweep_id' => (int) $sweep->id,
                'found' => $found,
                'urgent' => (int) $theirs->where('severity', Insight::URGENT)->sum('found'),
                'covers_from' => $sweep->covers_from->toDateString(),
                'covers_to' => $sweep->covers_to->toDateString(),
            ],
            deepLink: '/legal/audit?'.http_build_query(['entity' => $entityId, 'company' => (int) $sweep->company_id]),
            onlyForUserId: (int) $reader->id,
            occurredAt: $sweep->finished_at,
            // One notice a company, whatever it counts, so there is no backlog to bury anybody in.
            announceOnFirstRun: true,
        );
    }
}
