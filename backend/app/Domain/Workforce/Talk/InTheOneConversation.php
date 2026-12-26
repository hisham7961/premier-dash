<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Talk;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Ai\Answer\Answer;
use App\Domain\Ai\Chat\AskedAbout;
use App\Domain\Ai\Chat\Colleagues;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Domain\Workforce\Offices\WorkforceSwitch;
use App\Models\User;
use App\Models\WorkforceDeployment;
use App\Models\WorkforceMeeting;
use App\Models\WorkforceOffice;
use Closure;

/**
 * The people and meetings of an office in the one conversation of the platform. Whom a reader may speak with is asked
 * of the office at every question; for whoever may not, all of them are not there.
 */
final readonly class InTheOneConversation implements Colleagues
{
    public function __construct(private OfficeContext $offices, private WorkforceSwitch $switch, private WithAnEmployee $employees, private WithTheirAssistant $assistants, private SaidInAMeeting $meetings) {}

    public function subject(string $kind, string $id, User $reader): ?AskedAbout
    {
        if (preg_match('/^[1-9]\d{0,14}$/D', $id) !== 1) {
            return null;
        }

        return $this->inItsOffice($kind, (int) $id, $reader, function (WorkforceOffice $office, WorkforceDeployment|WorkforceMeeting $one) use ($kind, $id): AskedAbout {
            $entities = $office->companyIds();

            return new AskedAbout(
                kind: $kind, id: $id, label: $one instanceof WorkforceMeeting ? $one->subject : (string) $one->employee?->name_en, reference: null,
                companyIds: array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $entities)))), range: DateRange::preset('last_30_days'), currency: null,
                legalEntityIds: $entities, ceiling: $one instanceof WorkforceDeployment && $one->isPersonal() ? $one->allowed((array) ($one->version?->terms['permissions'] ?? [])) : null,
            );
        });
    }

    public function answer(AskedAbout $about, User $reader, string $question, string $locale): ?Answer
    {
        $isTold = false;
        $reply = $this->inItsOffice($about->kind, (int) $about->id, $reader, function (WorkforceOffice $office, WorkforceDeployment|WorkforceMeeting $one) use ($reader, $question, $locale, &$isTold): ?Reply {
            $isTold = true;
            $reply = new Reply($locale === 'ar');
            $reply->restsOn = $one instanceof WorkforceMeeting ? MeetingRights::behindMeetings([(int) $one->id], $reader) : [];

            return match (true) {
                $one instanceof WorkforceMeeting => $this->meetings->say($one, $office, $reader, $question, $reply),
                $one->isPersonal() => $this->assistants->answer($one, $office, $reader, $question, $reply),
                default => $this->employees->answer($one, $office, $reader, $question, $reply),
            };
        });

        if (! $isTold) {
            // Their right went away between the question and here.
            $reply = (new Reply($locale === 'ar'))->say('not_open');
        }

        return $reply === null ? null : Answer::outOfRecords($reply->blocks, $reply->text(), $about->companyIds, array_values(array_unique([Permissions::WORKFORCE_VIEW, Permissions::WORKFORCE_USE_AI, ...$reply->restsOn])), $reply->sources);
    }

    /**
     * @template T
     *
     * @param  Closure(WorkforceOffice, WorkforceDeployment|WorkforceMeeting): T  $work
     * @return T|null
     */
    private function inItsOffice(string $kind, int $id, User $reader, Closure $work): mixed
    {
        $isAMeeting = $kind === AskedAbout::MEETING;
        $number = $isAMeeting
            ? WorkforceMeeting::query()->withoutGlobalScopes()->whereKey($id)->value('office_id')
            : WorkforceDeployment::query()->withoutGlobalScopes()->whereKey($id)->value('office_id');

        if ($number === null || ! $this->switch->isOn() || OfficesInReach::whyNot($reader, (int) $number) !== null) {
            return null;
        }

        return $this->offices->within((int) $number, $reader, function () use ($kind, $id, $reader, $work, $isAMeeting, $number): mixed {
            $office = WorkforceOffice::query()->findOrFail($number);
            $one = $isAMeeting ? MeetingRights::openTo($reader)->find($id) : WorkforceDeployment::query()->with(['employee', 'version', 'department'])->seenBy($reader)->where('state', '<>', WorkforceDeployment::RETIRED)->find($id);

            return $one === null || ! OfficesInReach::holdsFor($reader, Permissions::WORKFORCE_USE_AI, $office) || ($one instanceof WorkforceDeployment && ($one->isPersonal() !== ($kind === AskedAbout::ASSISTANT) || ($one->isPersonal() && ! $one->isSetToWork()))) ? null : $work($office, $one);
        });
    }
}
