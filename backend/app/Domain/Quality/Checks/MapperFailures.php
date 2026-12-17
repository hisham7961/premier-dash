<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Records a mapper could not write, grouped by what went wrong.
 *
 * A mapper failure is the one condition in §30 where the platform already knows something is wrong
 * and has written it down: `sync_errors` holds the model, the Odoo id and the error code. What was
 * missing was anywhere to read it from besides the sync health page, which an owner looking at a
 * figure that seems wrong has no reason to visit.
 *
 * **Unresolved only.** An error somebody has marked resolved stays in the table as history and is
 * not a finding; counting it would make the page impossible to clear and therefore impossible to
 * read.
 *
 * **Grouped by model and code, never listed row by row.** Two thousand rows of the same failure are
 * one fact about one mapper, and a page that lists them individually buries the other twenty-three
 * conditions underneath.
 *
 * Severity follows the stored severity rather than the count, because that is the mapper's own
 * judgement about whether the record was skipped or the whole step abandoned.
 */
final class MapperFailures extends MirrorCheck
{
    /** Distinct model-and-code groups reported; beyond this the tail is counted. */
    private const GROUPS = 12;

    public function key(): string
    {
        return 'mapper_failures';
    }

    public function dataset(): string
    {
        return 'synchronisation errors';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'stock_quantity', 'purchase_cost'];
    }

    protected function label(): string
    {
        return 'Mapper failures';
    }

    protected function labelAr(): string
    {
        return 'إخفاقات التحويل';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Read the error on the sync health page, correct the record in Odoo where the '
                .'cause is the data, then re-run the step. Mark the error resolved once the record '
                .'has been written, so the page reflects what is still outstanding.',
            'ar' => 'اقرأ الخطأ في صفحة صحة المزامنة، وصحّح السجل في أودو حيث يكون السبب هو '
                .'البيانات، ثم أعد تشغيل الخطوة. وعلّم الخطأ محلولاً متى كُتب السجل، لتعكس الصفحة ما '
                .'يزال عالقاً.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.run';
    }

    public function run(QualityScope $scope): array
    {
        $connections = $scope->connectionIds();

        if ($connections === []) {
            return [];
        }

        $groups = DB::table('sync_errors')
            ->whereIn('odoo_connection_id', $connections)
            ->whereNull('resolved_at')
            ->selectRaw('odoo_connection_id, model, error_code, severity, count(*) as failures, max(occurred_at) as last_seen, min(odoo_id) as first_id')
            ->groupBy('odoo_connection_id', 'model', 'error_code', 'severity')
            ->orderByDesc('failures')
            ->get();

        if ($groups->isEmpty()) {
            return [$this->clean(
                [
                    'en' => 'No unresolved mapper failure is recorded for the connections in scope.',
                    'ar' => 'لا إخفاق تحويل غير محلول مسجَّل للاتصالات ضمن النطاق.',
                ],
                ['unresolved_failures' => 0],
                $this->mirrorWrittenAt($connections),
            )];
        }

        $findings = [];

        foreach ($groups->take(self::GROUPS) as $group) {
            $connectionId = (int) $group->odoo_connection_id;
            $failures = (int) $group->failures;

            $findings[] = $this->confirmed(
                match ((string) $group->severity) {
                    'critical', 'error' => Finding::HIGH,
                    'warning' => Finding::MEDIUM,
                    default => Finding::LOW,
                },
                [
                    'en' => $failures.' '.$group->model.' record'.($failures === 1 ? '' : 's')
                        .' could not be written ('.$group->error_code.')',
                    'ar' => 'تعذّرت كتابة '.$failures.' سجلاً من '.$group->model
                        .' ('.$group->error_code.')',
                ],
                [
                    'en' => 'Each of these was read from Odoo and not stored, so every figure over '
                        .$group->model.' is short by what they held. The sync health page carries '
                        .'the message for each.',
                    'ar' => 'كلٌّ من هذه قُرئ من أودو ولم يُخزَّن، فكل رقم على '.$group->model
                        .' ناقص بما كانت تحمله. وصفحة صحة المزامنة تحمل رسالة كلٍّ منها.',
                ],
                [
                    'model' => $group->model,
                    'error_code' => $group->error_code,
                    'severity_recorded' => $group->severity,
                    'failures' => $failures,
                    'last_seen' => (string) $group->last_seen,
                    'example_odoo_id' => $group->first_id === null ? null : (int) $group->first_id,
                ],
                $connectionId,
                $scope->connectionName($connectionId),
                null,
                null,
                (string) $group->last_seen,
            );
        }

        if ($groups->count() > self::GROUPS) {
            $tail = $groups->skip(self::GROUPS);
            $findings[] = $this->warning(
                Finding::LOW,
                [
                    'en' => $tail->count().' further kinds of mapper failure are recorded',
                    'ar' => 'ومسجَّل '.$tail->count().' نوعاً آخر من إخفاقات التحويل',
                ],
                [
                    'en' => 'The '.self::GROUPS.' largest are listed above; these account for '
                        .$tail->sum('failures').' further records. The sync health page lists all '
                        .'of them.',
                    'ar' => 'أكبر '.self::GROUPS.' مذكورة أعلاه؛ وهذه تمثّل '
                        .$tail->sum('failures').' سجلاً إضافياً. وصفحة صحة المزامنة تسردها كلها.',
                ],
                ['further_groups' => $tail->count(), 'further_failures' => (int) $tail->sum('failures')],
            );
        }

        return $findings;
    }
}
