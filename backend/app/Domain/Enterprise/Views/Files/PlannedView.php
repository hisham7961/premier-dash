<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Views\Files;

use App\Domain\Access\MissingPermission;
use App\Domain\Enterprise\Center\OpenCompanies;
use App\Domain\Enterprise\Views\Asked\CannotBeAsked;
use App\Domain\Enterprise\Views\Asked\NoSuchChoice;
use App\Domain\Enterprise\Views\Asked\Question;
use App\Domain\Enterprise\Views\Views;
use App\Domain\Strategy\Said;
use App\Models\ReportExport;
use App\Models\ReportSchedule;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * A view made as a file again and again, by the schedules every report has.
 *
 * What is planned is the question and whose it is about, by name. Rights, companies and choices are judged each time it
 * is made, for the person it belongs to: a plan opens nothing its owner could not open that day.
 */
final readonly class PlannedView
{
    /** The report a schedule names where it is about a view. */
    public const REPORT = ViewFile::VIEW;

    public const VERSION = 1;

    public function __construct(private Views $views, private ViewFile $file) {}

    /** @param  mixed  $definition  as a schedule holds it */
    public static function isOne(mixed $definition): bool
    {
        return is_array($definition) && ($definition['report'] ?? null) === self::REPORT;
    }

    /**
     * Read and judged as if it were asked now, so that nothing is planned that could not be made.
     *
     * @param  list<int>  $companies
     * @param  array<string, mixed>  $question
     * @return array{report: string, view: string, companies: list<int>, question: array<string, string|int>, title: array{en: string, ar: string}}
     */
    public function plan(User $reader, string $key, array $companies, array $question): array
    {
        $companies !== [] || throw CannotBeAsked::because(['companies' => Said::of('enterprise_base.closed.name_the_companies')]);
        $view = $this->views->get($key);
        $is = $view->definition();
        $is->isExported || throw CannotBeAsked::because(['format' => Said::of('enterprise_ground.wrong.no_file')]);
        $this->views->ask($key, $reader, $companies, $question);
        $missing = ViewFile::whatIsMissing($is, $reader);
        $missing === null || throw MissingPermission::of($missing, $reader);

        return ['report' => self::REPORT, 'view' => $key, 'companies' => $companies, 'question' => Question::toKept($view, $question), 'title' => ['en' => $is->title->in('en'), 'ar' => $is->title->in('ar')]];
    }

    /** Why it is not made for its owner now, or null where it is. */
    public function whyNot(ReportSchedule $schedule): ?Said
    {
        $plan = $schedule->definition;

        if ($plan['companies'] === [] || array_diff($plan['companies'], OpenCompanies::of($schedule->user)) !== []) {
            return Said::of('enterprise_ground.planned.closed');
        }

        try {
            $this->views->ask($plan['view'], $schedule->user, $plan['companies'], $plan['question']);
            $missing = ViewFile::whatIsMissing($this->views->get($plan['view'])->definition(), $schedule->user);
        } catch (MissingPermission $lacks) {
            $missing = $lacks->permission;
        } catch (CannotBeAsked|NoSuchChoice) {
            return Said::of('enterprise_ground.planned.cannot_be_asked');
        }

        return $missing === null ? null : Said::of('enterprise_ground.planned.lacks', ['what' => array_combine(['en', 'ar'], MissingPermission::said($missing))]);
    }

    public function make(ReportSchedule $schedule, CarbonImmutable $day): ReportExport
    {
        $plan = $schedule->definition;

        return $this->file->make(
            $schedule->user, $plan['view'], $plan['companies'], $plan['question'], $schedule->format, $schedule->user->locale === 'ar' ? 'ar' : 'en',
            about: ['scheduled' => $schedule->name], on: $day,
        );
    }
}
