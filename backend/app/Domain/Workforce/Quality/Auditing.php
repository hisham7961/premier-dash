<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\Stage;
use App\Jobs\Workforce\LookAsAReviewer;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;

/**
 * The look of the Chief Auditor over finished work: so many of a hundred by their risk, drawn by their number and not
 * by anybody's choice. It answers to a person who neither gave the work nor leads whoever did it. Where an office has
 * no auditor at work, a person of the office is asked.
 */
final readonly class Auditing
{
    /** Roles that audit, the first that is at work and may look is asked. */
    public const AUDITORS = ['chief_auditor', 'report_reviewer', 'financial_reviewer', 'risk_reviewer', 'ai_reviewer'];

    /** What was finished longer ago is not drawn any more. */
    private const DAYS = 14;

    /** At most so many are asked for at once, so that nobody is buried. */
    private const AT_ONCE = 25;

    public function __construct(private ReviewDesk $desk, private Inspection $inspection, private QualityRules $rules, private WorkforceSwitch $switch, private WhoMayReview $who) {}

    /** @return array{drawn: int, contradictions: int, taken_back: int, asked_again: int} */
    public function goOver(WorkforceOffice $office): array
    {
        $did = ['drawn' => 0, 'contradictions' => 0, 'taken_back' => $this->desk->tidy($office), 'asked_again' => 0];

        if (! $this->switch->worksFor($office)) {
            return $did;
        }

        $did['asked_again'] = $this->askAgain($office);
        $auditors = WorkforceDeployment::query()->with('employee')->where('office_id', $office->id)->whereNotNull('version_id')->get()
            ->filter(static fn (WorkforceDeployment $one): bool => in_array($one->employee?->template_key, self::AUDITORS, true) && $one->isAtWork())
            ->sortBy(static fn (WorkforceDeployment $one): int => (int) array_search($one->employee?->template_key, self::AUDITORS, true))->values();
        $finished = WorkforceDeliverable::query()->whateverItNeeds()->with(['deployment.department', 'run.steps'])->where('office_id', $office->id)->where('state', WorkforceDeliverable::PASSED)->where('settled_at', '>=', now()->subDays(self::DAYS))
            ->whereNotIn('id', WorkforceReview::query()->whateverItNeeds()->whereIn('kind', [WorkforceReview::SAMPLE, WorkforceReview::THIRD_LOOK])->select('deliverable_id'))->orderBy('id')->limit(500)->get();

        foreach ($finished as $made) {
            $order = WorkforceOrder::query()->whateverItNeeds()->find($made->order_id);

            if ($order === null || $order->stage !== Stage::Completed || $did['drawn'] + $did['contradictions'] >= self::AT_ONCE) {
                continue;
            }

            $kind = $this->inspection->ofResult($made, $order, $office, askAgain: false)->about;

            foreach (array_slice(Contradictions::of($made, $office), 0, 1) as $other) {
                $beside = WorkforceDeliverable::query()->whateverItNeeds()->findOrFail($other['deliverable']);
                // The later one is laid beside the earlier, and the pair once.
                $did['contradictions'] += (int) $beside->id < (int) $made->id && $this->desk->thirdLook($made, $beside, $order, $office, $kind)[0] !== null ? 1 : 0;
            }

            // Whoever had a person look already is not looked at twice.
            if (! self::isDrawn((int) $made->id, $this->rules->for($office, $kind, $made->deployment?->department?->key)->sample[$order->risk] ?? 100) || $made->settled_by_user_id !== null) {
                continue;
            }

            $auditor = $auditors->first(fn (WorkforceDeployment $one): bool => $this->who->keepsEmployee($one, $made, $order, $office) === []);
            $did['drawn'] += $this->desk->draw($made, $order, $office, $kind, $auditor)[0] === null ? 0 : 1;
        }

        return $did;
    }

    /** By its number alone: the same every time it is asked, and known to nobody beforehand. */
    public static function isDrawn(int $deliverable, int $ofAHundred): bool
    {
        return hexdec(substr(hash('sha256', 'sample:'.$deliverable), 0, 8)) % 100 < $ofAHundred;
    }

    /** A look that was asked for and never made, because the office rested or a worker stopped. */
    private function askAgain(WorkforceOffice $office): int
    {
        return WorkforceReview::query()->whateverItNeeds()->where('office_id', $office->id)->where('state', WorkforceReview::WAITING)->whereNotNull('reviewer_deployment_id')->where('created_at', '<', now()->subMinutes(15))->limit(50)->pluck('id')
            ->each(static fn (int $id) => LookAsAReviewer::dispatch($id))->count();
    }
}
