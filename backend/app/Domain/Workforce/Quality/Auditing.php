<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Quality;

use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Domain\Workforce\Orders\Stage;
use App\Jobs\Workforce\LookAsAReviewer;
use App\Models\Scopes\OfficeNeedsScope;
use App\Models\WorkforceDeliverable;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceOffice;
use App\Models\WorkforceOrder;
use App\Models\WorkforceReview;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Throwable;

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

    /** An employee that did not come to a look in this time is not waited for. */
    private const HOURS = 24;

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
        $auditors = WorkforceDeployment::query()->with(['employee', 'version', 'responsible', 'office'])->where('office_id', $office->id)->whereNotNull('version_id')->get()
            ->filter(static fn (WorkforceDeployment $one): bool => in_array($one->employee?->template_key, self::AUDITORS, true) && $one->isAtWork())
            ->sortBy(static fn (WorkforceDeployment $one): int => (int) array_search($one->employee?->template_key, self::AUDITORS, true))->values();
        // Each is gone over once. Forgotten, it begins with the days anew, and nothing is asked for twice.
        $place = 'workforce.quality.gone_over.'.$office->id;
        $since = max(CarbonImmutable::parse(Cache::get($place, '2000-01-01')), now()->subDays(self::DAYS)->toImmutable());
        // What a personal assistant makes is drawn for nobody and laid beside nothing.
        $finished = WorkforceDeliverable::query()->whateverItNeeds()->with(['deployment.department', 'deployment.responsible', 'deployment.version', 'deployment.office', 'deployment.employee', 'run.steps'])->where('office_id', $office->id)->where('state', WorkforceDeliverable::PASSED)->where('settled_at', '>=', $since)->whereHas('order', static fn ($its) => $its->withoutGlobalScope(OfficeNeedsScope::class)->whereNull('private_to'))
            ->whereNotIn('id', WorkforceReview::query()->whateverItNeeds()->whereIn('kind', [WorkforceReview::SAMPLE, WorkforceReview::THIRD_LOOK])->select('deliverable_id'))->orderBy('settled_at')->orderBy('id')->limit(500)->get();

        foreach ($finished as $made) {
            if ($did['drawn'] + $did['contradictions'] >= self::AT_ONCE) {
                break;
            }

            try {
                [$drawn, $contradicts] = $this->lookAt($made, $office, $auditors);
                $did['drawn'] += $drawn;
                $did['contradictions'] += $contradicts;
            } catch (Throwable $broken) {
                // One result that cannot be read does not keep the others from being looked at.
                report($broken);
            }

            $since = $made->settled_at;
        }

        Cache::put($place, CarbonImmutable::parse($since)->toIso8601String(), now()->addDays(self::DAYS));

        return $did;
    }

    /**
     * @param  Collection<int, WorkforceDeployment>  $auditors
     * @return array{0: int, 1: int} how many looks were asked for because it was drawn, and because it contradicts
     */
    private function lookAt(WorkforceDeliverable $made, WorkforceOffice $office, Collection $auditors): array
    {
        $order = WorkforceOrder::query()->whateverItNeeds()->find($made->order_id);

        if ($order === null || $order->stage !== Stage::Completed) {
            return [0, 0];
        }

        $kind = $this->inspection->ofResult($made, $order, $office, askAgain: false)->about;
        $contradicts = 0;

        foreach (array_slice(Contradictions::of($made, $office), 0, 1) as $other) {
            $beside = WorkforceDeliverable::query()->whateverItNeeds()->findOrFail($other['deliverable']);
            // The later one is laid beside the earlier, and the pair once.
            $contradicts = (int) $beside->id < (int) $made->id && $this->desk->thirdLook($made, $beside, $order, $office, $kind)[0] !== null ? 1 : 0;
        }

        // Whoever had a person look already is not looked at twice.
        if ($made->settled_by_user_id !== null || ! self::isDrawn((int) $made->id, $this->rules->for($office, $kind, $made->deployment?->department?->key)->sample[$order->risk] ?? 100)) {
            return [0, $contradicts];
        }

        $auditor = $auditors->first(fn (WorkforceDeployment $one): bool => $this->who->keepsEmployee($one, $made, $order, $office) === []);

        return [$this->desk->draw($made, $order, $office, $kind, $auditor)[0] === null ? 0 : 1, $contradicts];
    }

    /** By its number alone: the same every time it is asked, and known to nobody beforehand. */
    public static function isDrawn(int $deliverable, int $ofAHundred): bool
    {
        return hexdec(substr(hash('sha256', 'sample:'.$deliverable), 0, 8)) % 100 < $ofAHundred;
    }

    /** A look that was asked for and never made, because the office rested, a worker stopped or somebody left. */
    private function askAgain(WorkforceOffice $office): int
    {
        $asked = 0;
        $waiting = WorkforceReview::query()->whateverItNeeds()->with(['reviewingEmployee.responsible', 'reviewingEmployee.office'])->where('office_id', $office->id)->where('state', WorkforceReview::WAITING)->where('created_at', '<', now()->subMinutes(15))->orderBy('id')->limit(200)->get();

        foreach ($waiting as $review) {
            $comes = $review->reviewer_deployment_id !== null && $review->reviewingEmployee?->isAtWork() === true && $review->created_at?->gt(now()->subHours(self::HOURS)) === true;

            $order = $comes ? WorkforceOrder::query()->whateverItNeeds()->find($review->order_id) : null;

            if ($order !== null && $this->who->isHeld($review->reviewingEmployee, $order, $office)) {
                continue;
            }

            if ($comes) {
                LookAsAReviewer::dispatch((int) $review->id);
                $asked++;
            } else {
                $asked += $this->desk->handOver($review, $office) ? 1 : 0;
            }
        }

        return $asked;
    }
}
