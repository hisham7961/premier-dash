<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\LegalEntityContext;
use App\Domain\Access\Permissions;
use App\Domain\Intelligence\Audit\BooksAudit;
use App\Domain\Intelligence\Audit\BooksReading;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Workspace\Search\PartsInSearch;
use App\Domain\Legal\Workspace\Search\SearchHit;
use App\Models\BooksAuditFinding;
use App\Models\BooksAuditMethod;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What the runs over the books found, for the one search: by what the check calls it and by the number
 * of the paper it is about.
 *
 * Which findings somebody may read is asked of the register's own reader, a company at a time, so a
 * check they may not open answers nothing here either. A finding is read on the pages of the legal
 * entity its company belongs to, and one whose company belongs to none has no page to go to.
 */
final readonly class FindingsInSearch
{
    public function __construct(
        private BooksAudit $audit,
        private CompanyContext $companies,
        private LegalEntityContext $entities,
        private PartsInSearch $parts,
    ) {}

    /** @return array<string, array<string, mixed>> */
    public function definitions(User $reader): array
    {
        return array_filter(['legal_finding' => $this->parts->searched([
            'part' => CapabilityRegister::AUDIT,
            'of' => PartsInSearch::COMPANY,
            'permission' => Permissions::LEGAL_VIEW,
            'route' => '/legal/audit/findings',
            'named' => array_map(
                static fn (string $title): string => "(select m.{$title} from books_audit_methods m where m.id = books_audit_findings.books_audit_method_id)",
                ['title', 'title_ar'],
            ),
            // One that is gone comes after those that still stand.
            'recency' => '(gone_at is null) desc, last_seen_at',
            'order' => 'desc',
            'query' => fn (string $like): ?Builder => $this->called($like, $reader),
            'present' => function ($rows): array {
                $homes = $this->homes();

                return $rows->map(static fn (BooksAuditFinding $finding): array => SearchHit::of(
                    $finding,
                    SearchHit::inLanguage($finding->how?->title, $finding->how?->title_ar),
                    [$finding->reference, $finding->company?->name],
                    $finding->on_date?->toDateString(),
                    match (true) {
                        $finding->gone_at !== null => BooksReading::GONE,
                        $finding->explained_at !== null => BooksReading::EXPLAINED,
                        default => BooksReading::OPEN,
                    },
                    $homes[(int) $finding->company_id] ?? null,
                    (int) $finding->company_id,
                ))->all();
            },
        ])]);
    }

    private function called(string $like, User $reader): ?Builder
    {
        $companies = array_keys($this->homes());
        $reading = new BooksReading($this->audit, $reader, $this->companies->grantedIds());

        return $companies === [] ? null : BooksAuditFinding::query()
            ->with(['how:id,title,title_ar', 'company:id,name'])
            ->where(static fn (Builder $q): Builder => $q
                ->where('reference', 'ilike', $like)
                ->orWhereIn('books_audit_method_id', BooksAuditMethod::query()
                    ->where('title', 'ilike', $like)
                    ->orWhere('title_ar', 'ilike', $like)
                    ->select('id')))
            ->where(static function (Builder $q) use ($companies, $reading): void {
                foreach ($companies as $company) {
                    $q->orWhereIn('id', $reading->findings($company)->select('id'));
                }
            });
    }

    /** @return array<int, int> the legal entity in view that each company in view belongs to */
    private function homes(): array
    {
        return DB::table('legal_entity_companies')
            ->where('link_state', 'verified')
            ->whereIn('company_id', $this->companies->ids())
            ->whereIn('legal_entity_id', $this->entities->ids())
            ->pluck('legal_entity_id', 'company_id')
            ->map(intval(...))
            ->all();
    }
}
