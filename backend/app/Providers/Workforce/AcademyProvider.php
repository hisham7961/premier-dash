<?php

declare(strict_types=1);

namespace App\Providers\Workforce;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRules;
use App\Domain\Workforce\Academy\FeedbackDesk;
use App\Domain\Workforce\Academy\LessonDecision;
use App\Domain\Workforce\Academy\LessonsAdopted;
use App\Domain\Workforce\Academy\RemarksKept;
use App\Domain\Workforce\Academy\TaughtPapers;
use App\Domain\Workforce\Academy\TrialDesk;
use App\Domain\Workforce\Contracts\Feedback;
use App\Domain\Workforce\Contracts\Trials;
use App\Domain\Workforce\Knowledge\Source;
use Illuminate\Support\ServiceProvider;

/** How an employee is taught, tried and told, and what is learned from what came of its work. */
final class AcademyProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(Trials::class, TrialDesk::class);
        $this->app->bind(Feedback::class, FeedbackDesk::class);
        $this->app->tag([TaughtPapers::class, LessonsAdopted::class, RemarksKept::class], Source::class);
    }

    public function boot(): void
    {
        $this->callAfterResolving(DecisionRules::class, static function (DecisionRules $rules): void {
            $rules->register(ApprovalOperation::WORKFORCE_LESSON_ADOPT, LessonDecision::class);
        });
    }
}
