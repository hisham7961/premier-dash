<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Office;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NoticeEscalation;
use App\Domain\Notifications\NotificationDispatcher;
use App\Domain\Notifications\NotificationTypes;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Contracts\Severity;
use App\Domain\Strategy\Said;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\Notification;
use App\Models\StrategyBrief;
use App\Models\StrategyBriefMark;
use App\Models\StrategyBriefSetting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Tells people that a brief is there, through the one dispatcher, which knows their channels, their quiet hours
 * and what they were told already. Telling the same thing again reaches nobody twice.
 *
 * A notice of a brief says that it is there and nothing of what it holds: how much or how grave would be told
 * to whoever may not read that part. A notice of something critical goes only to who may read of it.
 */
final readonly class BriefTelling
{
    /** Somebody who was told of the same thing by the part that found it is not told again within these days. */
    private const TOLD_ELSEWHERE_DAYS = 3;

    /** After this long without an answer from anybody it goes to whoever administers the center. */
    private const NOBODY_ANSWERED_HOURS = 24;

    public function __construct(private NotificationDispatcher $dispatcher) {}

    /** @return Collection<int, User> everybody who may open this company in the center */
    public static function readersOf(int $company): Collection
    {
        return CompanyAuthority::peopleHoldingAt(Permissions::STRATEGY_VIEW, Book::ofEntity(LegalEntity::query()->withoutGlobalScopes()->findOrFail($company)))
            ->filter(static fn (User $one): bool => (bool) $one->is_active && CompaniesInReach::whyNot($one, $company) === null)->values();
    }

    public static function mayRead(User $person, int $company): bool
    {
        return $person->is_active && CompaniesInReach::whyNot($person, $company) === null && CompanyAuthority::holdsForEntity($person, Permissions::STRATEGY_VIEW, $company);
    }

    public static function matterOf(StrategyBrief $brief): string
    {
        return 'strategy_brief:'.$brief->id;
    }

    /** The brief somebody asked to be told of, for one slot of their own. */
    public function brief(StrategyBrief $brief, StrategyBriefSetting $setting, string $slot): void
    {
        $with = ['kind' => BriefKinds::named($brief->kind), 'company' => self::nameOf($brief)];

        $this->tell($brief, NotificationTypes::STRATEGY_BRIEF, "strategy_brief:{$brief->legal_entity_id}:{$brief->kind}:{$slot}", 'info', [
            Said::of('strategy_office.notice.title', $with), Said::of('strategy_office.notice.body', ['days' => self::daysOf($brief)]),
        ], onlyFor: (int) $setting->user_id);
    }

    /** Something grave, for everybody who may read of it and was not told yet. */
    public function event(StrategyBrief $brief): void
    {
        $fact = $brief->sections[0]['facts'][0];
        $settings = StrategyBriefSetting::query()->where('legal_entity_id', $brief->legal_entity_id)->get()->keyBy('user_id');

        $wantsNone = self::readersOf((int) $brief->legal_entity_id)->filter(static function (User $one) use ($settings, $brief): bool {
            $from = $settings->get($one->id)->tells_from ?? Severity::CRITICAL;

            return $from === 'none' || BriefMaker::rank($brief->severity) > BriefMaker::rank($from);
        })->modelKeys();

        $knows = self::toldElsewhere($brief)->pluck('user_id')->all();

        $this->tell($brief, NotificationTypes::STRATEGY_BRIEF_CRITICAL, self::keyOf($brief), $brief->severity === Severity::CRITICAL ? 'danger' : 'warning', [
            Said::of('strategy_office.notice.event_title', ['company' => self::nameOf($brief)]), Said::fromKept($fact['said']),
        ], notFor: array_values(array_unique(array_map(intval(...), [...$wantsNone, ...$knows]))));
    }

    /** What nobody answered goes on: to who somebody named for it, and at last to who administers the center. */
    public function unanswered(StrategyBrief $brief, CarbonImmutable $now): void
    {
        $elsewhere = self::toldElsewhere($brief);
        // Whoever heard of it from the part that found it was told, and an answer given there is an answer.
        $told = $elsewhere->concat(Notification::query()->where('legal_entity_id', $brief->legal_entity_id)->where('dedupe_key', self::keyOf($brief))->orderBy('id')->get())->keyBy('user_id');

        if ($told->isEmpty() || $told->contains(static fn (Notification $one): bool => $one->acknowledged_at !== null)
            || StrategyBriefMark::query()->where('brief_id', $brief->id)->whereNotNull('acknowledged_at')->exists()) {
            return;
        }

        $said = [Said::of('strategy_office.notice.unanswered_title', ['company' => self::nameOf($brief)]), Said::fromKept($brief->sections[0]['facts'][0]['said'])];

        $goesOn = $told->min('created_at')->copy()->addHours(self::NOBODY_ANSWERED_HOURS)->lessThanOrEqualTo($now);

        foreach (StrategyBriefSetting::query()->where('legal_entity_id', $brief->legal_entity_id)->whereNotNull('stand_in_id')->whereNotNull('answer_within_hours')->whereIn('user_id', $told->keys())->get() as $asks) {
            if ($told[$asks->user_id]->created_at->copy()->addHours($asks->answer_within_hours)->greaterThan($now) || $told->has($asks->stand_in_id)) {
                continue;
            }

            $standIn = User::query()->find($asks->stand_in_id);

            if ($standIn !== null && self::mayRead($standIn, (int) $brief->legal_entity_id) && $brief->mayBeReadBy($standIn)) {
                $this->tell($brief, NotificationTypes::STRATEGY_BRIEF_CRITICAL, self::keyOf($brief), 'danger', $said, onlyFor: (int) $standIn->id);

                continue;
            }

            // Nobody is asked who may not read it. It goes on at once, and whoever named them hears that.
            $goesOn = true;
            $this->tell($brief, NotificationTypes::STRATEGY_BRIEF, self::keyOf($brief).':stand_in:'.$asks->user_id, 'warning', [
                Said::of('strategy_office.notice.stand_in_title', ['company' => self::nameOf($brief)]), Said::of('strategy_office.notice.stand_in_body'),
            ], onlyFor: (int) $asks->user_id);
        }

        if ($goesOn) {
            $this->tell($brief, NotificationTypes::STRATEGY_BRIEF_CRITICAL, self::keyOf($brief).NoticeEscalation::SUFFIX, 'danger', $said,
                notFor: $elsewhere->where('level', '>', 1)->pluck('user_id')->map(intval(...))->values()->all(), level: 2);
        }
    }

    /**
     * The last notice each person had of the same thing from the part that found it, in the days before it became an event and since.
     *
     * @return Collection<int, Notification>
     */
    private static function toldElsewhere(StrategyBrief $brief): Collection
    {
        $link = $brief->sections[0]['facts'][0]['link'];

        return $link === null ? new Collection : Notification::query()->where('legal_entity_id', $brief->legal_entity_id)
            ->where('type', '!=', NotificationTypes::STRATEGY_BRIEF_CRITICAL)->where('created_at', '>=', $brief->made_at->subDays(self::TOLD_ELSEWHERE_DAYS))
            ->whereRaw("split_part(deep_link, '?', 1) = ?", [(string) strtok($link, '?')])->orderBy('id')->get()->toBase()
            ->filter(static fn (Notification $one): bool => self::withoutTheCompany((string) $one->deep_link) === self::withoutTheCompany($link))->keyBy('user_id')->values();
    }

    /** One page can hold several things, told apart by what stands behind its address. Whose it is may be named there or not. */
    private static function withoutTheCompany(string $link): string
    {
        return rtrim((string) preg_replace('/([?&])entity=\d+(&|$)/', '$1', $link), '?&');
    }

    private static function keyOf(StrategyBrief $brief): string
    {
        return "strategy_event:{$brief->legal_entity_id}:{$brief->slot}";
    }

    /**
     * @param  array{0: Said, 1: Said}  $said
     * @param  list<int>  $notFor
     */
    private function tell(StrategyBrief $brief, string $type, string $key, string $severity, array $said, ?int $onlyFor = null, array $notFor = [], int $level = 1): void
    {
        [$title, $body] = $said;

        $this->dispatcher->dispatch(new Candidate(
            type: $type, companyId: null, dedupeKey: $key, severity: $severity, title: $title->in('en'), titleAr: $title->in('ar'), body: $body->in('en'), bodyAr: $body->in('ar'),
            data: ['brief_id' => (int) $brief->id, 'brief_kind' => $brief->kind], deepLink: OfficePages::brief($brief), onlyForUserId: $onlyFor, ageExempt: true, announceOnFirstRun: true,
            legalEntityId: (int) $brief->legal_entity_id, level: $level, alsoRequires: $brief->needs, notForUserIds: $notFor, matter: self::matterOf($brief),
        ), new DetectionWindow(null, now()->toImmutable()));
    }

    /** @return array{en: string, ar: string} */
    public static function nameOf(StrategyBrief $brief): array
    {
        $company = $brief->legalEntity;

        return ['en' => (string) $company->name, 'ar' => (string) ($company->name_ar ?? $company->name)];
    }

    public static function daysOf(StrategyBrief $brief): Said
    {
        [$from, $to] = [$brief->days_from->toDateString(), $brief->days_to->toDateString()];
        $day = static fn (string $on): array => ['en' => PeriodName::day($on, 'en'), 'ar' => PeriodName::day($on, 'ar')];

        return $from === $to ? Said::of('strategy_office.one_day', ['day' => $day($from)]) : Said::of('strategy_office.some_days', ['from' => $day($from), 'to' => $day($to)]);
    }
}
