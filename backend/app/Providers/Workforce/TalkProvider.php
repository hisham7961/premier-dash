<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Ai\Chat\Colleagues;
use App\Domain\Strategy\Contracts\AddsToABrief;
use App\Domain\Workforce\Contracts\Searched;
use App\Domain\Workforce\Skills\AnswersASkill;
use App\Domain\Workforce\Talk\AsksForAMeeting;
use App\Domain\Workforce\Talk\FindsTalk;
use App\Domain\Workforce\Talk\InTheOneConversation;
use App\Domain\Workforce\Talk\ListensToARecording;
use App\Domain\Workforce\Talk\MessagesAColleague;
use App\Domain\Workforce\Talk\NotifiesItsPerson;
use App\Domain\Workforce\Talk\SpeaksAloud;
use App\Domain\Workforce\Talk\WorkforceInABrief;
use Illuminate\Support\ServiceProvider;

/** What is said in an office: with an employee, between them, in a meeting, and by the office in the brief of a company. */
final class TalkProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Colleagues::class, InTheOneConversation::class);
        $this->app->tag([MessagesAColleague::class, NotifiesItsPerson::class, AsksForAMeeting::class, ListensToARecording::class, SpeaksAloud::class], AnswersASkill::class);
        $this->app->tag(FindsTalk::class, Searched::class);
        $this->app->tag(WorkforceInABrief::class, AddsToABrief::class);
    }
}
