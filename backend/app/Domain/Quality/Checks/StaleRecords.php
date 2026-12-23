<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\HowLong;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use App\Models\OdooConnection;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Datasets the mirror has not read for far longer than it is meant to.
 *
 * "Stale" is measured against the cadence each step is really meant to run at, which the account and
 * the owner can both change, rather than against a figure chosen here: a step meant to run every few
 * hours and last read this morning is exactly on time, and one meant to run every minute is not.
 *
 * **Three multiples, three readings.** Past twice its interval a step is late: a run that failed
 * and will be retried looks like this, and so does a queue that is simply busy. Past six times, the
 * figures over it are older than the rest of the dashboard. Past twenty-four, the step has
 * effectively stopped. A step meant to run more often than every hour is judged as if it ran every
 * hour: minutes late is what any busy queue looks like, and nobody has to be told of it.
 *
 * **A step that has never succeeded is not stale.** It has no last success to be measured from, and
 * reporting it here would describe a mirror that is still filling as a mirror that has stopped. That
 * case belongs to {@see SyncCompleteness}, which knows whether a full import has completed.
 */
final class StaleRecords extends MirrorCheck
{
    private const LATE = 2;

    private const BEHIND = 6;

    private const STOPPED = 24;

    /** The shortest interval a step is judged by, in seconds, however often it is meant to run. */
    private const JUDGED_BY = 3600;

    public function key(): string
    {
        return 'stale_records';
    }

    public function dataset(): string
    {
        return 'mirrored datasets';
    }

    public function affectedMetrics(): array
    {
        return ['revenue', 'invoiced_revenue', 'collections', 'stock_quantity', 'outstanding_balance'];
    }

    protected function label(): string
    {
        return 'Stale records';
    }

    protected function labelAr(): string
    {
        return 'سجلات قديمة';
    }

    protected function remediation(): array
    {
        return [
            'en' => 'Check that the queue worker is running and that the step\'s last run did not '
                .'fail, then run the step. Where the cadence was set deliberately long, nothing '
                .'needs doing — the finding is measured against the cadence itself, so widening it '
                .'will silence this honestly. An account that was switched off on purpose needs nothing.',
            'ar' => 'تأكّد أن عامل الطابور يعمل وأن آخر تشغيل للخطوة لم يفشل، ثم شغّل الخطوة. وحيث '
                .'ضُبط التواتر طويلاً عن قصد، فلا شيء يلزم — فالملاحظة مقيسة على التواتر نفسه، '
                .'وتوسيعه يُسكتها بصدق. أما الحساب الموقوف عن قصد فلا يلزمه شيء.',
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

        $rows = SyncCheckpoint::query()
            ->with('connection')
            ->whereIn('odoo_connection_id', $connections)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $scope->companyIds))
            ->whereNotNull('last_success_at')
            ->orderBy('id')
            ->get();

        if ($rows->isEmpty()) {
            return [$this->unknown(
                [
                    'en' => 'No sync step has recorded a successful run for the connections in '
                        .'scope, so there is no last read to measure staleness from.',
                    'ar' => 'لم تسجّل أي خطوة مزامنة تشغيلاً ناجحاً للاتصالات ضمن النطاق، فلا قراءة '
                        .'أخيرة يُقاس عليها القِدم.',
                ],
                ['steps_with_a_success' => 0],
            )];
        }

        $findings = $this->switchedOff($rows, $scope);
        $fresh = 0;

        // What nobody reads is not late, and no worker has to be looked at for it.
        $rows = $rows->whereNotIn('odoo_connection_id', array_column($findings, 'connectionId'));

        foreach ($rows as $row) {
            $cadence = $row->intervalSeconds();
            $elapsed = (int) $row->ageSeconds();
            $multiple = $elapsed / max($cadence, self::JUDGED_BY);

            if ($multiple < self::LATE) {
                $fresh++;

                continue;
            }

            $connectionId = (int) $row->odoo_connection_id;
            $company = $row->company_id === null ? null : (int) $row->company_id;
            $readAt = $row->last_success_at->toIso8601String();
            $name = self::called((string) $row->step_key);
            $ago = HowLong::of($elapsed);
            $every = HowLong::every($cadence);

            $evidence = [
                'step' => $row->step_key,
                'model' => $row->model,
                'last_success_at' => $readAt,
                'hours_since' => (int) round($elapsed / 3600),
                'cadence_seconds' => $cadence,
                'intervals_late' => round($elapsed / $cadence, 1),
                'consecutive_failures' => (int) ($row->consecutive_failures ?? 0),
                'last_failure_kind' => $row->last_failure_kind,
            ];

            $findings[] = match (true) {
                $multiple >= self::STOPPED => $this->confirmed(
                    Finding::CRITICAL,
                    [
                        'en' => $name['en'].': not read for '.$ago['en'],
                        'ar' => $name['ar'].': لا قراءة منذ '.$ago['ar'],
                    ],
                    [
                        'en' => 'It is meant to be read '.$every['en'].', so the reading has in effect stopped. '
                            .'Every figure over it describes the books as they stood '.$ago['en'].' ago.',
                        'ar' => 'المفترض أن تكون القراءة '.$every['ar'].'، أي أنها متوقفة فعليًا. '
                            .'وكل رقم يُبنى عليها يصف الدفاتر كما كانت قبل '.$ago['ar'].'.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    $readAt,
                ),
                $multiple >= self::BEHIND => $this->confirmed(
                    Finding::MEDIUM,
                    [
                        'en' => $name['en'].': behind, last read '.$ago['en'].' ago',
                        'ar' => $name['ar'].': القراءة متخلّفة، وآخرها قبل '.$ago['ar'],
                    ],
                    [
                        'en' => 'It is meant to be read '.$every['en'].'. The figures over it are older than '
                            .'the rest of the dashboard.',
                        'ar' => 'المفترض أن تكون القراءة '.$every['ar'].'. والأرقام المبنية عليها أقدم من '
                            .'بقية اللوحة.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    $readAt,
                ),
                default => $this->warning(
                    Finding::LOW,
                    [
                        'en' => $name['en'].': late, last read '.$ago['en'].' ago',
                        'ar' => $name['ar'].': القراءة متأخرة، وآخرها قبل '.$ago['ar'],
                    ],
                    [
                        'en' => 'It is meant to be read '.$every['en'].'. A retry after a failed run, or a busy '
                            .'queue, looks exactly like this, which is why it is a warning.',
                        'ar' => 'المفترض أن تكون القراءة '.$every['ar'].'. وإعادة المحاولة بعد تشغيل فاشل، أو '
                            .'طابورٌ مشغول، تبدو هكذا تمامًا، ولهذا هو تحذير.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    $readAt,
                ),
            };
        }

        if ($fresh > 0) {
            $findings[] = $this->clean(
                [
                    'en' => $fresh.' of '.$rows->count().' steps are not late.',
                    'ar' => 'الخطوات غير المتأخرة '.$fresh.' من أصل '.$rows->count().'.',
                ],
                ['steps_fresh' => $fresh, 'steps_checked' => $rows->count()],
                $rows->min('last_success_at')?->toIso8601String(),
            );
        }

        return $findings;
    }

    /**
     * One finding for each account that somebody switched off: how old its figures are, and that this
     * is no fault.
     *
     * @param  Collection<int, SyncCheckpoint>  $rows
     * @return list<Finding>
     */
    private function switchedOff(Collection $rows, QualityScope $scope): array
    {
        return OdooConnection::query()
            ->whereIn('id', $rows->pluck('odoo_connection_id')->unique())
            ->where('is_active', false)
            ->orderBy('id')
            ->get(['id'])
            ->map(function (OdooConnection $account) use ($rows, $scope): Finding {
                $oldest = $rows->where('odoo_connection_id', $account->id)->min('last_success_at');
                $ago = HowLong::of((int) $oldest->diffInSeconds(CarbonImmutable::now(), true));

                return $this->warning(
                    Finding::LOW,
                    [
                        'en' => 'This account is switched off and is not being read',
                        'ar' => 'هذا الحساب موقوف ولا يُقرأ',
                    ],
                    [
                        'en' => 'Its figures stand as they were last read, '.$ago['en'].' ago. '
                            .'Switching the account on again starts the reading where it stopped.',
                        'ar' => 'أرقامه كما كانت عند آخر قراءة، قبل '.$ago['ar'].'. وتفعيل الحساب من جديد '
                            .'يستأنف القراءة من حيث توقفت.',
                    ],
                    ['last_success_at' => $oldest->toIso8601String()],
                    $account->id,
                    $scope->connectionName($account->id),
                    null,
                    null,
                    $oldest->toIso8601String(),
                );
            })
            ->all();
    }
}
