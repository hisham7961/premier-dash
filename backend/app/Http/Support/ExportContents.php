<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Enterprise\Views\Files\ViewFile;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Legal\Tax\RegistrationDisclosure;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\ReportRunner;
use App\Domain\Strategy\Board\ResearchReport;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Group\PortfolioFile;
use App\Domain\Strategy\Office\BriefFile;
use App\Domain\Workforce\Costs\CostFile;
use App\Domain\Workforce\Work\ResultFile;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Support\Consolidation\GroupAccess;
use App\Models\ClosingPackage;
use App\Models\ReportExport;
use App\Models\User;
use App\Providers\Legal\ClosingPackages;

/**
 * Whether somebody may read what is in a file that was made earlier.
 *
 * Whose companies and whose legal entity the file covers is asked first, by whoever hands it over:
 * {@see ExportController} for the person who made it. This is the other half, the subject matter,
 * and it is one answer for everybody a file is handed to, its maker and an adviser alike.
 */
final class ExportContents
{
    /**
     * The ad-hoc views that are not engine questions, and what their own route demands.
     *
     * Keyed by the `view` each surface records on the export row. The values are the figure
     * permissions on that surface's export route — `reports.export` is on all four and is
     * checked separately in {@see self::figuresOf()}.
     *
     * @var array<string, list<string>>
     */
    private const AD_HOC_VIEW_PERMISSIONS = [
        'transfer_pricing_workpaper' => [Permissions::LEGAL_VIEW, Permissions::FINANCE_VIEW],
        ResearchReport::VIEW => [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_EXPORT],
        'what_if_scenarios' => [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_SIMULATIONS],
        'budget_variance' => [Permissions::TARGETS_VIEW],
        'reorder' => [Permissions::INVENTORY_VIEW],
        'audit_findings' => [Permissions::LEGAL_VIEW],
        'compliance_report' => [Permissions::LEGAL_VIEW],
        'own_books' => [Permissions::LEGAL_VIEW],
        ResultFile::VIEW => [Permissions::WORKFORCE_VIEW],
        CostFile::VIEW => [Permissions::WORKFORCE_VIEW_COSTS],
        BriefFile::VIEW => [Permissions::STRATEGY_VIEW, Permissions::STRATEGY_EXPORT],
        // What else its view and its parts took is on the row, under `relies_on`.
        ViewFile::VIEW => [Permissions::ENTERPRISE_VIEW],
        PortfolioFile::VIEW => [Permissions::STRATEGY_VIEW_PORTFOLIO, Permissions::REPORTS_VIEW_COMBINED, Permissions::STRATEGY_VIEW_FINANCE, Permissions::STRATEGY_EXPORT],
    ];

    /** The two reports of a group. Beside their own key they take every figure a balance sheet takes. */
    private const OF_A_GROUP = ['combined_view', 'formal_consolidation'];

    public static function readableBy(ReportExport $export, User $user): bool
    {
        $authority = app(AuthorityInView::class);

        // A permission given for named companies has to cover the ones in the file, whichever their
        // reader is looking at by now. And everything in it is asked for as something that leaves.
        return self::itsCenterIsOpen($export, $user) && $authority->about(
            self::companiesOf($export),
            static fn (): bool => $authority->forAFile(static fn (): bool => self::opens($export, $user)),
        );
    }

    /**
     * What a center wrote is handed out while its pages are open: it is on for each company of the file, and the
     * reader holds every set of books of it. Of any other file nothing is asked here.
     */
    private static function itsCenterIsOpen(ReportExport $export, User $user): bool
    {
        $about = $export->legalEntityIds();

        return (! self::isOfTheCenter($export, Permissions::STRATEGY_VIEW)
                || ($about !== [] && count(app(StrategySwitch::class)->among($about)) === count($about) && array_all($about, static fn (int $id): bool => CompanyAuthority::holdsTheWhole($user, $id))))
            && (! self::isOfTheCenter($export, Permissions::ENTERPRISE_VIEW)
                || ($about !== [] && array_diff($about, OpenCompanies::of($user)) === []));
    }

    /** @param  string  $view  the permission that opens the center */
    private static function isOfTheCenter(ReportExport $export, string $view): bool
    {
        return $export->report_key === ReportRunner::AD_HOC
            ? array_any(self::askedOnItsPage($export) ?? [], static fn (string $one): bool => str_starts_with($one, strstr($view, '.', true).'.'))
            : ReportPackages::has((string) $export->report_key) && ReportPackages::takes((string) $export->report_key, $view);
    }

    /** The first permission its reader lacks for it, asked the same way, so that a refusal can name it. */
    public static function whatIsMissing(ReportExport $export, User $user): ?string
    {
        $authority = app(AuthorityInView::class);
        $key = (string) $export->report_key;
        $query = $export->filters['query'] ?? null;

        return $authority->about(self::companiesOf($export), static fn (): ?string => $authority->forAFile(static fn (): ?string => match (true) {
            $key === ReportRunner::AD_HOC => is_array($query)
                ? $user->firstMissing(Permissions::filesNeed(MetricRegistry::permissionsBehind((array) ($query['metrics'] ?? []))))
                : $user->firstMissing(Permissions::filesNeed([...self::askedOnItsPage($export) ?? [], ...self::reliedOn($export)])),
            ReportPackages::has($key) => ReportPackages::whatIsMissing($key, $user, array_values(array_filter((array) ($export->filters['carries'] ?? []), is_string(...))))
                ?? self::whatTheBooksOfAPackageLack($export, $user),
            ReportCatalogue::has($key) => ReportCatalogue::get($key)->whatIsMissing($user)
                ?? ReportCatalogue::get($key)->whatAFileLacks($user)
                ?? $user->firstMissing(Permissions::filesNeed(self::reliedOn($export)))
                ?? (self::readsItsTaxNumbers($export, $user) ? null : $user->firstMissing(Permissions::filesNeed([Permissions::TAX_VIEW_REGISTRATIONS])) ?? Permissions::TAX_VIEW_REGISTRATIONS),
            default => null,
        }));
    }

    /** @return list<int> every company the file covers, and every one behind a legal entity it is about */
    private static function companiesOf(ReportExport $export): array
    {
        return array_values(array_unique([
            ...array_map(intval(...), array_values((array) ($export->filters['companies'] ?? []))),
            ...array_merge(...array_map(CompanyAuthority::companiesBehind(...), $export->legalEntityIds())),
        ]));
    }

    private static function opens(ReportExport $export, User $user): bool
    {
        if ($export->report_key === ReportRunner::AD_HOC) {
            return self::figuresOf($export, $user);
        }

        if (ReportPackages::has($export->report_key)) {
            $carries = array_values(array_filter((array) ($export->filters['carries'] ?? []), is_string(...)));

            return ReportPackages::permits($export->report_key, $user, $carries) && self::whatTheBooksOfAPackageLack($export, $user) === null;
        }

        // A key the catalogue has since dropped is withdrawn rather than permitted, because nothing
        // left can say who may read it.
        return ReportCatalogue::has($export->report_key)
            && ReportCatalogue::get($export->report_key)->permits($user)
            && self::holdsWhatItReliesOn($export, $user);
    }

    /**
     * A report of a group is over several companies by a key of its own, which {@see self::viewOf()} asks
     * for. The one for adding companies up elsewhere neither opens it nor is asked for.
     */
    public static function isOfAGroup(ReportExport $export): bool
    {
        return $export->report_key === ReportRunner::AD_HOC && in_array($export->filters['view'] ?? null, self::OF_A_GROUP, true);
    }

    /** What some of a file's cells needed beyond its own report or route, as it was recorded when the file was written. */
    private static function holdsWhatItReliesOn(ReportExport $export, User $user): bool
    {
        foreach (self::reliedOn($export) as $permission) {
            if (! $user->mayReadFiguresOf($permission)) {
                return false;
            }
        }

        return self::readsItsTaxNumbers($export, $user);
    }

    /**
     * A register prints the tax numbers of the companies its reader was given that permission for, so it
     * is asked again company by company.
     */
    private static function readsItsTaxNumbers(ReportExport $export, User $user): bool
    {
        return collect(array_map(intval(...), (array) ($export->filters['tax_numbers_of'] ?? [])))->every(RegistrationDisclosure::visibleTo($user)->opensAt(...));
    }

    /** @return list<string> */
    private static function reliedOn(ReportExport $export): array
    {
        return array_values(array_filter((array) ($export->filters['relies_on'] ?? []), is_string(...)));
    }

    /**
     * Whether a self-assembled view's reader may still see every figure in it.
     *
     * The question the screen asked is on the row — *"which figures left the building"* — so
     * this asks the registry the same question again, including the components of any ratio,
     * which is what `readableBy()` is for. A catalogue report leaves out a column the reader
     * may no longer see, because the catalogue chose that column and not them; a view they
     * built themselves is theirs entirely, so a figure they have lost withdraws the file.
     *
     * A row whose query has gone, or that names no metric at all, is treated as withdrawn: a
     * file whose contents cannot be described cannot be authorised either. The sort needs no
     * separate check — `AnalyticsQuery` refuses a sort that is not among the metrics asked
     * for, and the recorded sort may be `change:revenue` or `label`, neither of which is a
     * registry id.
     */
    private static function figuresOf(ReportExport $export, User $user): bool
    {
        if (! $user->hasPermission(Permissions::REPORTS_EXPORT)) {
            return false;
        }

        $query = $export->filters['query'] ?? null;

        if (! is_array($query)) {
            /*
             * Not every self-assembled view is an engine question.
             *
             * `/analytics/query/export` records the query on the row, so its figures can be
             * re-checked one metric at a time. The other callers of `ReportRunner::runView()`
             * record what they are (`view`) and what they covered, and no `query`, because the
             * figures they publish are not registry metrics. Falling through to `false` refused
             * those files permanently, to the reader who had just made them.
             *
             * So a view with no query is judged on the permissions its own route checked at
             * the door — which is the same question, asked the way that surface asks it. An
             * unknown view still fails closed: a file whose contents cannot be described
             * cannot be authorised.
             */
            return self::viewOf($export, $user);
        }

        $asked = array_values(array_filter(
            (array) ($query['metrics'] ?? []),
            static fn (mixed $id): bool => is_string($id) && $id !== '',
        ));

        return $asked !== [] && MetricRegistry::readableBy($user, $asked) === $asked;
    }

    /**
     * Whether this reader still holds what the originating surface asked for at the door.
     */
    private static function viewOf(ReportExport $export, User $user): bool
    {
        $asks = self::askedOnItsPage($export);

        return $asks !== null && $user->firstMissing($asks) === null && self::holdsWhatItReliesOn($export, $user) && self::readsTheseBooks($export, $user)
            && ($export->filters['view'] !== PortfolioFile::VIEW || PortfolioFile::stillOpensFor($user, (array) ($export->filters['opened_by'] ?? [])));
    }

    /** A package of a period says what the books of that company say, so it opens to whoever may read those. */
    private static function whatTheBooksOfAPackageLack(ReportExport $export, User $user): ?string
    {
        $period = ClosingPackage::query()->where('report_export_id', $export->id)->first()?->period;

        return $period === null ? null : ClosingPackages::whatTheBooksLack($period, $user);
    }

    /** A file out of the books a legal entity keeps here is held to what its reader may do with those books. */
    private static function readsTheseBooks(ReportExport $export, User $user): bool
    {
        if (($export->filters['view'] ?? null) !== 'own_books') {
            return true;
        }

        $entities = $export->legalEntityIds();
        $needs = [Permissions::BOOKS_EXPORT, Permissions::BOOKS_VIEW_STATEMENTS, ...($export->filters['closed_accounts'] ?? true) === true ? [Permissions::BOOKS_VIEW_SENSITIVE] : []];

        return $entities !== [] && collect($entities)->every(
            static fn (int $entity): bool => collect($needs)->every(static fn (string $one): bool => OwnBooksDoor::may($user, $one, $entity)),
        );
    }

    /**
     * The permissions on each surface's own export route in `routes/api.php`, written here because the
     * row records the surface and not the gate.
     *
     * @return non-empty-list<string>|null null for a view nobody knows, which nobody is handed
     */
    private static function askedOnItsPage(ReportExport $export): ?array
    {
        $view = $export->filters['view'] ?? null;

        return match (true) {
            self::isOfAGroup($export) => [Permissions::FINANCE_VIEW_CONSOLIDATION, ...GroupAccess::figures(), Permissions::FINANCE_EXPORT_SENSITIVE_JOURNALS],
            is_string($view) => self::AD_HOC_VIEW_PERMISSIONS[$view] ?? null,
            default => null,
        };
    }
}
