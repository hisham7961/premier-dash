<?php

declare(strict_types=1);

namespace App\Domain\Quality\Checks;

use App\Domain\Quality\Finding;
use App\Domain\Quality\MirrorCheck;
use App\Domain\Quality\QualityScope;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Datasets the mirror has not read for far longer than it is meant to.
 *
 * Every sync step carries its own `interval_seconds`, which the owner can change, so "stale" is
 * measured against the step's own cadence rather than against a figure chosen here: a step meant to
 * run hourly and last read yesterday is stale, while one meant to run weekly and last read
 * yesterday is exactly on time. A fixed threshold would report the second and miss the first.
 *
 * **Three multiples, three readings.** Past twice its interval a step is late — a run that failed
 * and will be retried looks like this, and so does a queue that is simply busy. Past six times, the
 * figures over it are describing a different day from the rest of the dashboard. Past twenty-four,
 * the step has effectively stopped.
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
                .'will silence this honestly.',
            'ar' => 'تأكّد أن عامل الطابور يعمل وأن آخر تشغيل للخطوة لم يفشل، ثم شغّل الخطوة. وحيث '
                .'ضُبط التواتر طويلاً عن قصد، فلا شيء يلزم — فالملاحظة مقيسة على التواتر نفسه، '
                .'وتوسيعه يُسكتها بصدق.',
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

        $rows = DB::table('sync_checkpoints')
            ->whereIn('odoo_connection_id', $connections)
            ->where(fn ($q) => $q->whereNull('company_id')->orWhereIn('company_id', $scope->companyIds))
            ->whereNotNull('last_success_at')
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

        $now = CarbonImmutable::now();
        $findings = [];
        $fresh = 0;

        foreach ($rows as $row) {
            $interval = max(60, (int) ($row->interval_seconds ?: 3600));
            $lastSuccess = CarbonImmutable::parse((string) $row->last_success_at);
            $elapsed = $lastSuccess->diffInSeconds($now);
            $multiple = $elapsed / $interval;

            if ($multiple < self::LATE) {
                $fresh++;

                continue;
            }

            $connectionId = (int) $row->odoo_connection_id;
            $company = $row->company_id === null ? null : (int) $row->company_id;
            $hours = (int) round($elapsed / 3600);

            $evidence = [
                'step' => $row->step_key,
                'model' => $row->model,
                'last_success_at' => (string) $row->last_success_at,
                'hours_since' => $hours,
                'cadence_seconds' => $interval,
                'intervals_late' => round($multiple, 1),
                'consecutive_failures' => (int) ($row->consecutive_failures ?? 0),
                'last_failure_kind' => $row->last_failure_kind,
            ];

            $findings[] = match (true) {
                $multiple >= self::STOPPED => $this->confirmed(
                    Finding::CRITICAL,
                    [
                        'en' => $row->step_key.' has not been read for '.$hours.' hours',
                        'ar' => 'لم تُقرأ '.$row->step_key.' منذ '.$hours.' ساعة',
                    ],
                    [
                        'en' => 'Its cadence is every '.$this->say($interval).', so it is '
                            .(int) $multiple.' intervals behind — effectively stopped. Every figure '
                            .'over it describes the mirror as it stood '.$hours.' hours ago.',
                        'ar' => 'وتواترها كل '.$this->sayAr($interval).'، فهي متأخرة '
                            .(int) $multiple.' فترة — أي متوقفة فعلياً. وكل رقم عليها يصف المرآة كما '
                            .'كانت قبل '.$hours.' ساعة.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    (string) $row->last_success_at,
                ),
                $multiple >= self::BEHIND => $this->confirmed(
                    Finding::MEDIUM,
                    [
                        'en' => $row->step_key.' is '.(int) $multiple.' intervals behind',
                        'ar' => $row->step_key.' متأخرة '.(int) $multiple.' فترة',
                    ],
                    [
                        'en' => 'Last read '.$hours.' hours ago against a cadence of every '
                            .$this->say($interval).'. The figures over it are describing a '
                            .'different day from the rest of the dashboard.',
                        'ar' => 'قُرئت آخر مرة قبل '.$hours.' ساعة مقابل تواتر كل '
                            .$this->sayAr($interval).'. والأرقام عليها تصف يوماً غير يوم بقية اللوحة.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    (string) $row->last_success_at,
                ),
                default => $this->warning(
                    Finding::LOW,
                    [
                        'en' => $row->step_key.' is late',
                        'ar' => $row->step_key.' متأخرة',
                    ],
                    [
                        'en' => 'Last read '.$hours.' hours ago against a cadence of every '
                            .$this->say($interval).'. A retry after a failed run, or a busy queue, '
                            .'looks exactly like this, which is why it is a warning.',
                        'ar' => 'قُرئت آخر مرة قبل '.$hours.' ساعة مقابل تواتر كل '
                            .$this->sayAr($interval).'. وإعادة المحاولة بعد تشغيل فاشل، أو طابورٌ '
                            .'مشغول، تبدو هكذا تماماً، ولهذا هو تحذير.',
                    ],
                    $evidence, $connectionId, $scope->connectionName($connectionId), $company, $scope->companyName($company),
                    (string) $row->last_success_at,
                ),
            };
        }

        if ($fresh > 0) {
            $findings[] = $this->clean(
                [
                    'en' => $fresh.' of '.$rows->count().' steps were read within their own cadence.',
                    'ar' => 'قُرئت '.$fresh.' من أصل '.$rows->count().' خطوة ضمن تواترها الخاص.',
                ],
                ['steps_fresh' => $fresh, 'steps_checked' => $rows->count()],
                (string) $rows->max('last_success_at'),
            );
        }

        return $findings;
    }

    private function say(int $seconds): string
    {
        return match (true) {
            $seconds < 3600 => (int) round($seconds / 60).' minutes',
            $seconds < 86400 => (int) round($seconds / 3600).' hours',
            default => (int) round($seconds / 86400).' days',
        };
    }

    private function sayAr(int $seconds): string
    {
        return match (true) {
            $seconds < 3600 => (int) round($seconds / 60).' دقيقة',
            $seconds < 86400 => (int) round($seconds / 3600).' ساعة',
            default => (int) round($seconds / 86400).' يوم',
        };
    }
}
