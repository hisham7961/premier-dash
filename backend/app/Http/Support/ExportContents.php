<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Reporting\Definition\ReportCatalogue;
use App\Domain\Reporting\Definition\ReportPackages;
use App\Domain\Reporting\ReportRunner;
use App\Http\Controllers\Api\V1\ExportController;
use App\Http\Support\Consolidation\GroupAccess;
use App\Models\ReportExport;
use App\Models\User;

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
        'what_if_scenarios' => [Permissions::FINANCE_VIEW, Permissions::FINANCE_VIEW_SIMULATIONS],
        'budget_variance' => [Permissions::TARGETS_VIEW],
        'reorder' => [Permissions::INVENTORY_VIEW],
        'audit_findings' => [Permissions::LEGAL_VIEW],
        'compliance_report' => [Permissions::LEGAL_VIEW],
    ];

    /** The two reports of a group. Beside their own key they take every figure a balance sheet takes. */
    private const OF_A_GROUP = ['combined_view', 'formal_consolidation'];

    public static function readableBy(ReportExport $export, User $user): bool
    {
        if ($export->report_key === ReportRunner::AD_HOC) {
            return self::figuresOf($export, $user);
        }

        if (ReportPackages::has($export->report_key)) {
            $carries = array_values(array_filter((array) ($export->filters['carries'] ?? []), is_string(...)));

            return ReportPackages::permits($export->report_key, $user, $carries);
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
        foreach (array_filter((array) ($export->filters['relies_on'] ?? []), is_string(...)) as $permission) {
            if (! $user->hasPermission($permission)) {
                return false;
            }
        }

        return true;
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
     *
     * The table is the permissions on each surface's own export route in `routes/api.php`,
     * written here because the row records the surface and not the gate.
     */
    private static function viewOf(ReportExport $export, User $user): bool
    {
        $view = $export->filters['view'] ?? null;
        $asks = self::isOfAGroup($export) ? [Permissions::FINANCE_VIEW_CONSOLIDATION, ...GroupAccess::figures()] : null;

        if ($asks === null && (! is_string($view) || ! array_key_exists($view, self::AD_HOC_VIEW_PERMISSIONS))) {
            return false;
        }

        foreach ($asks ?? self::AD_HOC_VIEW_PERMISSIONS[$view] as $permission) {
            if (! $user->hasPermission($permission)) {
                return false;
            }
        }

        return self::holdsWhatItReliesOn($export, $user);
    }
}
