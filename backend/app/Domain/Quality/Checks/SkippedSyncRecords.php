<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Records a sync step read and deliberately did not write.
 *
 * Not the same condition as {@see MapperFailures}, and the difference matters: a failure is a record
 * the mapper tried to write and could not, while a skip is a record it declined — a line with no
 * product on a step that only stores product lines, a document in a state the mirror does not keep,
 * a company outside the connection's own. Most skips are correct, which is exactly why they need
 * watching: a mapper that silently started skipping everything would look, from the outside, like a
 * mapper with nothing to do.
 *
 * So this reports the **rate**, per step, over the runs the platform recorded, and treats a step
 * that skipped most of what it read as the finding rather than treating any skip as one.
 *
 * `sync_jobs.skipped_sample` carries a few of the ids where the mapper recorded them, and it travels
 * in the evidence: a reader who wants to know whether the skips are the right ones has to be able to
 * go and look at some.
 */
final class SkippedSyncRecords extends MirrorCheck
{
    /** Share of records read that, if skipped, is worth saying out loud. */
    private const LOUD_PERCENT = 20;

    /** Below this many records read, a rate is not a rate. */
    private const MIN_READ = 20;

    /**
     * The job statuses whose skip counts are real: a run that read records and wrote some of
     * them. A `failed` run wrote nothing and a `skipped` one never ran, so neither has a rate.
     *
     * @var list<string>
     */
    private const COUNTED_STATUSES = ['succeeded', 'partial'];

    public function key(): string
    {
        return 'skipped_sync_records';
    }

    public function dataset(): string
    {
        return 'synchronisation runs';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'line_count', 'invoice_count'];
    }

    protected function label(): string
    {
        return 'Skipped synchronisation records';
    }

    protected function labelAr(): string
    {
        return 'سجلات مزامنة متخطّاة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Read the skipped sample against the records in Odoo. A step that skips lines '
                .'with no product, or documents in a state the mirror does not keep, is working as '
                .'intended; a step skipping ordinary records is not, and the step should be '
                .'re-run after the cause is found.',
            'ar' => 'اقرأ عيّنة المتخطَّى مقابل السجلات في أودو. فالخطوة التي تتخطّى بنوداً بلا منتج، '
                .'أو مستندات في حالة لا تحفظها المرآة، تعمل كما يُراد؛ أما الخطوة التي تتخطّى سجلات '
                .'عادية فلا، وينبغي إعادة تشغيلها بعد معرفة السبب.',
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

        $steps = DB::table('sync_jobs')
            ->whereIn('odoo_connection_id', $connections)
            // The statuses the engine actually writes.
            //
            // This read `where('status', 'completed')` and `SyncRunner::finish()` writes
            // `succeeded`, `partial`, `failed` or `skipped` — never `completed`. So the check
            // matched no row ever written, reported "No completed synchronisation run reports a
            // skipped record" on every scope, and a step skipping most of its input was
            // invisible on the quality page while reading as a compensating control from the
            // outside. A `partial` run's skips count for the same reason a `succeeded` run's
            // do: the records were read and not written either way.
            ->whereIn('status', self::COUNTED_STATUSES)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $scope->companyIds))
            ->selectRaw('odoo_connection_id, step_key, sum(records_read) as read_total, sum(records_skipped) as skipped_total, max(finished_at) as last_run')
            ->groupBy('odoo_connection_id', 'step_key')
            ->having(DB::raw('sum(records_skipped)'), '>', 0)
            ->orderByDesc(DB::raw('sum(records_skipped)'))
            ->get();

        if ($steps->isEmpty()) {
            return [$this->clean(
                [
                    'en' => 'No finished synchronisation run reports a skipped record.',
                    'ar' => 'لا تشغيل مزامنة منتهٍ يُبلّغ عن سجل متخطّى.',
                ],
                ['skipped_records' => 0],
                $this->mirrorWrittenAt($connections),
            )];
        }

        $findings = [];

        foreach ($steps as $step) {
            $connectionId = (int) $step->odoo_connection_id;
            $read = (int) $step->read_total;
            $skipped = (int) $step->skipped_total;
            $percent = $read > 0 ? (int) round($skipped / $read * 100) : null;
            $sample = DB::table('sync_jobs')
                ->where('odoo_connection_id', $connectionId)
                ->where('step_key', $step->step_key)
                ->whereNotNull('skipped_sample')
                ->orderByDesc('finished_at')
                ->value('skipped_sample');

            $name = self::called((string) $step->step_key);
            $evidence = [
                'step' => $step->step_key,
                'records_read' => $read,
                'records_skipped' => $skipped,
                'skipped_percent' => $percent,
                'skipped_sample' => $sample === null ? null : json_decode((string) $sample, true),
                'last_run' => self::moment($step->last_run),
            ];

            // A rate over a handful of records is noise; the count is still published.
            $loud = $read >= self::MIN_READ && $percent !== null && $percent >= self::LOUD_PERCENT;

            $findings[] = $loud
                ? $this->confirmed(
                    Finding::MEDIUM,
                    [
                        'en' => $name['en'].': '.$percent.'% of what was read was not kept',
                        'ar' => $name['ar'].': لم يُحفظ '.$percent.'% مما قُرئ',
                    ],
                    [
                        'en' => $skipped.' of '.$read.' records were read from Odoo and not '
                            .'written. Some skips are correct by design, but a step skipping this '
                            .'much of its own input is worth reading the sample for.',
                        'ar' => 'قُرئ '.$skipped.' من أصل '.$read.' سجلاً من أودو ولم تُكتب. وبعض '
                            .'التخطّي صحيح بالتصميم، لكن خطوة تتخطّى هذا القدر من مدخلاتها تستحق '
                            .'قراءة العيّنة.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), null, null, (string) $step->last_run,
                )
                : $this->warning(
                    Finding::LOW,
                    [
                        'en' => $name['en'].': '.$skipped.' record'.($skipped === 1 ? '' : 's').' read and not kept',
                        'ar' => $name['ar'].': سجلات قُرئت ولم تُحفظ، وعددها '.$skipped,
                    ],
                    [
                        'en' => 'Out of '.$read.' read. Most skips are correct by design — a line '
                            .'with no product on a step that stores product lines, a document in a '
                            .'state the mirror does not keep — and this is reported so the figure '
                            .'is visible rather than because it is wrong.',
                        'ar' => 'من أصل '.$read.' سجلاً مقروءاً. وأكثر التخطّي صحيح بالتصميم — بندٌ '
                            .'بلا منتج في خطوة تخزّن بنود المنتجات، أو مستندٌ في حالة لا تحفظها '
                            .'المرآة — ويُعرض هذا ليكون الرقم مرئياً لا لأنه خطأ.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), null, null, (string) $step->last_run,
                );
        }

        return $findings;
    }
}
