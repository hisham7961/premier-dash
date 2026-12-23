<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Does the mirror hold what Odoo holds? Read from the verification's own record.
 *
 * `CompletenessVerifier` already asks Odoo to COUNT what each sync step reads and compares that
 * with the mirror, writing one row per step per company. This check does not repeat that work — it
 * reads the latest batch, which is why opening the Data Quality Center costs the owner's Odoo
 * server nothing.
 *
 * The verifier's nine states map onto §30's four:
 *
 * | Verifier state | Here | Why |
 * |---|---|---|
 * | `incomplete` | confirmed | the mirror lacks records Odoo has, after a full import |
 * | `incremental_only` | confirmed | the same, and no full import was ever completed |
 * | `diverged` | — | `UnexpectedLocalRecords` reports it; §30 names it separately |
 * | `failed` | confirmed | the step's last run failed |
 * | `access_restricted` | unknown | Odoo refused the integration user |
 * | `unverifiable` | unknown | the count itself could not be obtained |
 * | `unavailable` | — | `MissingModels` reports it; a model not installed is not incompleteness |
 * | `in_progress` | unknown | a run is reading it right now |
 * | `complete` | healthy | they agree |
 *
 * **A verification that has never run is unknown, not healthy.** That is the single most important
 * line in this class: a new connection has no completeness rows at all, and reporting its
 * completeness as clean would be reporting a question nobody has asked as an answer.
 */
final class SyncCompleteness extends MirrorCheck
{
    public function key(): string
    {
        return 'sync_completeness';
    }

    public function dataset(): string
    {
        return 'every mirrored model';
    }

    public function affectedMetrics(): array
    {
        // Every figure, which is the point: an incomplete mirror understates whatever it is missing.
        return ['revenue', 'invoiced_revenue', 'collections', 'stock_quantity', 'purchase_cost'];
    }

    protected function label(): string
    {
        return 'Synchronisation completeness';
    }

    protected function labelAr(): string
    {
        return 'اكتمال المزامنة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Run a full import for the steps named, then verify again. Where the step has '
                .'never completed a full import, the mirror is still filling and the gap is '
                .'expected to close on its own.',
            'ar' => 'نفّذ استيراداً كاملاً للخطوات المذكورة ثم تحقّق مجدداً. وحيث لم تكتمل للخطوة '
                .'عملية استيراد كامل قط، فالمرآة ما تزال تمتلئ ويُتوقع أن تنغلق الفجوة من تلقاء نفسها.',
        ];
    }

    protected function retryAction(): ?string
    {
        return 'api.v1.admin.sync.verify';
    }

    public function run(QualityScope $scope): array
    {
        $connections = $scope->connectionIds();

        if ($connections === []) {
            return [];
        }

        $findings = [];

        foreach ($connections as $connectionId) {
            $batch = DB::table('sync_completeness_checks')
                ->where('odoo_connection_id', $connectionId)
                ->orderByDesc('id')
                ->value('batch_id');

            if ($batch === null) {
                $findings[] = $this->unknown(
                    [
                        'en' => 'No completeness verification has ever been run for this connection, '
                            .'so whether the mirror holds what Odoo holds is not known. It is not '
                            .'reported as clean, because nothing has been compared.',
                        'ar' => 'لم يُجرَ أي تحقّق من الاكتمال لهذا الاتصال قط، فليس معلوماً أتحوي '
                            .'المرآة ما يحويه أودو. ولا يُعرض ذلك سليماً، إذ لم تُقارَن أي بيانات.',
                    ],
                    ['verifications_run' => 0],
                    $connectionId,
                    $scope->connectionName($connectionId),
                );

                continue;
            }

            $rows = DB::table('sync_completeness_checks')
                ->where('odoo_connection_id', $connectionId)
                ->where('batch_id', $batch)
                // A row with no company is the connection-wide shape of a step; one with a company
                // outside this reader's grant is another company's record and is not read here.
                ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $scope->companyIds))
                ->get();

            if ($rows->isEmpty()) {
                continue;
            }

            $checkedAt = (string) $rows->max('checked_at');

            foreach ($rows as $row) {
                $finding = $this->fromRow($row, $scope, $connectionId, $checkedAt);

                if ($finding !== null) {
                    $findings[] = $finding;
                }
            }

            $clean = $rows->where('status', 'complete')->count();

            if ($clean > 0) {
                $findings[] = $this->clean(
                    [
                        'en' => $clean.' of the '.$rows->count().' step-and-company pairs verified '
                            .'in the latest batch agree with Odoo exactly.',
                        'ar' => $clean.' من أصل '.$rows->count().' زوجاً من الخطوات '
                            .'والشركات المتحقَّق منها في آخر دفعة تطابق أودو تماماً.',
                    ],
                    ['steps_complete' => $clean, 'steps_verified' => $rows->count()],
                    $checkedAt,
                );
            }
        }

        return $findings;
    }

    private function fromRow(object $row, QualityScope $scope, int $connectionId, string $checkedAt): ?Finding
    {
        $step = (string) $row->step_key;
        $name = self::called($step);
        $company = $row->company_id === null ? null : (int) $row->company_id;
        $missing = (int) ($row->missing_count ?? 0);

        $evidence = [
            'step' => $step,
            'model' => $row->model,
            'source_count' => $row->source_count === null ? null : (int) $row->source_count,
            'local_count' => $row->local_count === null ? null : (int) $row->local_count,
            'missing_count' => $missing,
            'ids_compared' => (bool) $row->ids_compared,
            'missing_sample' => $row->missing_sample === null ? null : json_decode((string) $row->missing_sample, true),
            'note' => $row->note,
        ];

        return match ((string) $row->status) {
            'incomplete' => $this->confirmed(
                $missing > 0 ? Finding::HIGH : Finding::MEDIUM,
                [
                    'en' => $name['en'].': '.$missing.' record'.($missing === 1 ? '' : 's').' in Odoo and not here',
                    'ar' => $name['ar'].': سجلات لدى أودو لا توجد هنا، وعددها '.$missing,
                ],
                [
                    'en' => 'Odoo returned '.$row->source_count.' of them and the mirror holds '
                        .$row->local_count.'. A full import has completed, so the gap is not the '
                        .'import still running.',
                    'ar' => 'أعاد أودو منها '.$row->source_count.' وتحوي المرآة '.$row->local_count
                        .'. وقد اكتمل استيراد كامل، فالفجوة ليست استيراداً ما يزال يعمل.',
                ],
                $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company), $checkedAt,
            ),
            'incremental_only' => $this->warning(
                Finding::MEDIUM,
                [
                    'en' => $name['en'].': never imported in full',
                    'ar' => $name['ar'].': لم يكتمل استيراد كامل قط',
                ],
                [
                    'en' => 'The mirror holds '.$row->local_count.' of the '.$row->source_count
                        .' records Odoo returned, and only incremental synchronisation has run. '
                        .'The gap is expected and closes when a full import completes — which is '
                        .'why this is a warning and not a discrepancy.',
                    'ar' => 'تحوي المرآة '.$row->local_count.' من أصل '.$row->source_count
                        .' سجلاً أعادها أودو، ولم تجرِ إلا المزامنة التزايدية. والفجوة متوقَّعة '
                        .'وتنغلق باكتمال استيراد كامل — ولهذا هي تحذير لا تباين.',
                ],
                $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company), $checkedAt,
            ),
            'failed' => $this->confirmed(
                Finding::HIGH,
                [
                    'en' => $name['en'].': the last reading failed',
                    'ar' => $name['ar'].': فشلت آخر قراءة',
                ],
                [
                    'en' => 'What is held here is as old as the last reading that succeeded, and the '
                        .'figures over it are behind by as much.',
                    'ar' => 'ما هو محفوظ هنا قديم بقدر آخر قراءة نجحت، والأرقام المبنية عليه '
                        .'متأخرة بالقدر نفسه.',
                ],
                $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company), $checkedAt,
            ),
            'access_restricted' => $this->unknown(
                [
                    'en' => $name['en'].': Odoo refused the integration user access to '.$row->model
                        .', so nothing could be counted at either end.',
                    'ar' => $name['ar'].': رفض أودو وصول مستخدم التكامل إلى '.$row->model
                        .'، فتعذّر العدّ من أي طرف.',
                ],
                $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
            ),
            'unverifiable', 'in_progress' => $this->unknown(
                [
                    'en' => (string) $row->status === 'in_progress'
                        ? $name['en'].': being read right now, so a count taken from it would be a '
                            .'count of a moving target.'
                        : $name['en'].': the count could not be obtained from Odoo.',
                    'ar' => (string) $row->status === 'in_progress'
                        ? $name['ar'].': القراءة جارية الآن، فالعدّ المأخوذ منها عدّ لهدف متحرك.'
                        : $name['ar'].': تعذّر الحصول على العدد من أودو.',
                ],
                $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
            ),
            // `diverged` and `unavailable` are §30's own separate conditions and are reported by
            // `UnexpectedLocalRecords` and `MissingModels`. Reporting them here as well would show
            // one fact twice under two headings and double its weight on the page.
            default => null,
        };
    }
}
