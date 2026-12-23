<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Illuminate\Support\Facades\DB;

/**
 * Records the mirror holds that Odoo did not return.
 *
 * The opposite direction from {@see SyncCompleteness}, and a different problem rather than a smaller
 * one. A missing record understates a figure; an unexpected one **overstates** it, and overstating
 * revenue is the error an owner is least likely to question.
 *
 * Two causes, and the check cannot tell them apart from the counts alone, so it says both:
 *
 * - **Demo data.** A connection that ran against the bundled sample provider and was later pointed
 *   at a live database carries rows nothing in Odoo corresponds to. The verifier counts these
 *   separately as `demo_count` where it can, and that figure travels in the evidence.
 * - **Deleted in Odoo.** A record removed in Odoo after the mirror read it. Incremental
 *   synchronisation reads changes, and a deletion is not a change to anything — the record simply
 *   stops being returned, which is precisely why this condition needs its own check and cannot be
 *   inferred from a sync that reported success.
 *
 * The mirror is never corrected from here. A row this platform cannot account for is a row for an
 * owner to decide about: purging data is §52's own authorised workflow and not a side effect of
 * opening a quality page.
 */
final class UnexpectedLocalRecords extends MirrorCheck
{
    public function key(): string
    {
        return 'unexpected_local_records';
    }

    public function dataset(): string
    {
        return 'every mirrored model';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'order_count', 'invoice_count', 'stock_quantity'];
    }

    protected function label(): string
    {
        return 'Unexpected local records';
    }

    protected function labelAr(): string
    {
        return 'سجلات محلية غير متوقَّعة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Check whether this connection was ever run against demo data. Where the '
                .'records are real and have since been deleted in Odoo, decide explicitly whether '
                .'to keep them as history or purge the connection\'s data — nothing here removes a '
                .'record on its own.',
            'ar' => 'تحقّق هل شُغّل هذا الاتصال يوماً على بيانات تجريبية. وحيث تكون السجلات حقيقية '
                .'وقد حُذفت لاحقاً في أودو، قرّر صراحةً أتُبقيها تاريخاً أم تُطهّر بيانات الاتصال — '
                .'فليس هنا ما يحذف سجلاً من تلقاء نفسه.',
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
        $anyVerified = false;

        foreach ($connections as $connectionId) {
            $batch = DB::table('sync_completeness_checks')
                ->where('odoo_connection_id', $connectionId)
                ->orderByDesc('id')
                ->value('batch_id');

            if ($batch === null) {
                // Said once by `SyncCompleteness`; repeating it here would double one fact.
                continue;
            }

            $anyVerified = true;

            $rows = DB::table('sync_completeness_checks')
                ->where('odoo_connection_id', $connectionId)
                ->where('batch_id', $batch)
                ->where('status', 'diverged')
                ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $scope->companyIds))
                ->get();

            foreach ($rows as $row) {
                $company = $row->company_id === null ? null : (int) $row->company_id;
                $unexpected = (int) ($row->unexpected_count ?? 0);
                $demo = (int) ($row->demo_count ?? 0);
                $name = self::called((string) $row->step_key);

                $findings[] = $this->confirmed(
                    // Overstating is worse than understating, and a demo row is a known cause
                    // rather than an open question, so it ranks one step lower.
                    $demo >= $unexpected && $demo > 0 ? Finding::MEDIUM : Finding::HIGH,
                    [
                        'en' => $name['en'].': '.$unexpected.' record'.($unexpected === 1 ? '' : 's')
                            .' here that Odoo did not return',
                        'ar' => $name['ar'].': سجلات هنا لم يُعدها أودو، وعددها '.$unexpected,
                    ],
                    [
                        'en' => $demo > 0
                            ? $demo.' of them were written by the sample provider and are demo '
                                .'data, not business records. The rest were read from Odoo and '
                                .'are no longer returned by it, which usually means they were '
                                .'deleted there after the mirror read them.'
                            : 'They were read from Odoo and are no longer returned by it, which '
                                .'usually means they were deleted there after the mirror read '
                                .'them. Every figure built on them counts them, so it is '
                                .'overstated rather than short.',
                        'ar' => $demo > 0
                            ? 'كتب مزوّد العيّنة '.$demo.' منها وهي بيانات تجريبية لا سجلات أعمال. '
                                .'أما البقية فقُرئت من أودو ولم يعد يعيدها، وهذا يعني غالباً أنها '
                                .'حُذفت هناك بعد أن قرأتها المرآة.'
                            : 'قُرئت من أودو ولم يعد يعيدها، وهذا يعني غالباً أنها حُذفت هناك بعد '
                                .'أن قرأتها المرآة. وكل رقم يُبنى عليها يحتسبها، فهو مبالَغ فيه لا ناقص.',
                    ],
                    [
                        'step' => $row->step_key,
                        'model' => $row->model,
                        'source_count' => $row->source_count === null ? null : (int) $row->source_count,
                        'local_count' => $row->local_count === null ? null : (int) $row->local_count,
                        'unexpected_count' => $unexpected,
                        'demo_count' => $demo,
                        'unexpected_sample' => $row->unexpected_sample === null
                            ? null
                            : json_decode((string) $row->unexpected_sample, true),
                    ],
                    $connectionId,
                    $scope->connectionName($connectionId),
                    $company,
                    $scope->companyName($company),
                    (string) $row->checked_at,
                );
            }
        }

        if ($findings === [] && $anyVerified) {
            $findings[] = $this->clean(
                [
                    'en' => 'Every verified step returned records Odoo also holds. No row in the '
                        .'mirror is unaccounted for.',
                    'ar' => 'أعادت كل خطوة متحقَّق منها سجلات يحويها أودو أيضاً. ولا صفّ في المرآة '
                        .'بلا حساب.',
                ],
                [],
                $this->mirrorWrittenAt($connections),
            );
        }

        return $findings;
    }
}
