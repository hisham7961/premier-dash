<?php

declare(strict_types=1);

namespace App\Domain\Legal\Closing;

use App\Domain\Access\Book;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\EntityBooks;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Work\WorkAbout;
use App\Domain\Support\PeriodName;
use App\Models\ClosingPeriod;
use App\Models\LegalAdviceRequest;
use App\Models\LegalEntity;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What an adviser from outside asked for that a closing waits for.
 *
 * It is asked and answered under their engagement, which stays the one place it is kept. It only says
 * which closing it is for, and while nobody has answered it that period is not approved.
 */
final class AdviceAwaited
{
    public const TIED = 'legal.closing_adviser_request_tied';

    public const UNTIED = 'legal.closing_adviser_request_untied';

    private const PEOPLE = ['askedBy:id,name,deleted_at', 'answeredBy:id,name,deleted_at'];

    /**
     * What each of these periods was tied to, oldest first.
     *
     * A period is held whoever reads it, so this is read past the reader and says no word of what was
     * asked. Every entity the books were ever linked to is asked about: a link somebody takes back
     * must not let a period go that was waiting.
     *
     * @param  iterable<ClosingPeriod>  $periods
     * @return Collection<int, object{id: int, closing_period_id: int, state: string, asked_by: string, created_at: string}>
     */
    public static function tiedTo(iterable $periods): Collection
    {
        $periods = collect($periods);

        return DB::table('legal_advice_requests as asked')
            ->join('users as adviser', 'adviser.id', '=', 'asked.asked_by')
            ->whereIn('asked.closing_period_id', $periods->pluck('id')->all())
            ->where(static fn ($whose) => $whose
                ->whereIn('asked.legal_entity_id', $periods->pluck('legal_entity_id')->filter()->unique()->all())
                ->orWhereIn('asked.legal_entity_id', DB::table('legal_entity_companies')
                    ->whereIn('company_id', $periods->pluck('company_id')->filter()->unique()->all())
                    ->select('legal_entity_id')))
            ->orderBy('asked.id')
            ->get(['asked.id', 'asked.closing_period_id', 'asked.state', 'adviser.name as asked_by', 'asked.created_at']);
    }

    /** Whether a question of this entity's adviser can be about these books at all. */
    public static function concerns(ClosingPeriod $period, int $legalEntityId): bool
    {
        return in_array($legalEntityId, self::entitiesOf($period->book()), true);
    }

    /**
     * The same as one reader sees it, and what they could still tie to it.
     *
     * What was asked for can say whose dispute or whose bill it is about, and is read by whoever may
     * read that anywhere else. One that holds the period is named all the same, by who asked and when,
     * and so is one whose company this reader cannot open: a period is not held without a word.
     *
     * @param  bool  $signed  the period is approved, and nothing in it changes
     * @return array{adviser_requests: list<array<string, mixed>>, adviser_requests_to_tie: list<array<string, mixed>>}
     */
    public static function shownTo(User $reader, ClosingPeriod $period, bool $signed): array
    {
        $entities = self::entitiesOf($period->book());
        $works = ! $signed && CompanyAuthority::holdsAt($reader, Permissions::LEGAL_PREPARE_CLOSING, $period->book())
            && ClosingDuties::whyNotPrepare($period, $reader) === null;
        $named = $reader->hasPermission(Permissions::LEGAL_VIEW_SENSITIVE_PARTIES);
        $opens = $reader->hasPermission(Permissions::LEGAL_MANAGE_ADVISORS);
        $said = static fn (LegalAdviceRequest $one): array => [
            'id' => (int) $one->id,
            'title' => $named ? (string) $one->title : null,
            'is_title_withheld' => ! $named,
            'asked_by' => $one->askedBy?->name,
            'asked_at' => $one->created_at?->toIso8601String(),
            'needed_on' => $one->needed_on?->toDateString(),
        ];
        $standing = static fn (string $state): array => ['state' => $state, 'state_said' => [
            'en' => (string) __('legal_advisers.request_state.'.$state, [], 'en'),
            'ar' => (string) __('legal_advisers.request_state.'.$state, [], 'ar'),
        ]];

        /** @var Rows<int, LegalAdviceRequest> $tied */
        $tied = LegalAdviceRequest::query()->where('closing_period_id', $period->id)->with(self::PEOPLE)->orderBy('id')->get();
        $work = WorkAbout::openOn($tied, $reader);

        $shown = $tied->toBase()->map(static fn (LegalAdviceRequest $one): array => [
            ...$said($one),
            ...$standing((string) $one->state),
            'answered_by' => $one->answeredBy?->name,
            'answered_at' => $one->answered_at?->toIso8601String(),
            // Who here has it now, and where it is answered.
            'work' => $work[(int) $one->id] ?? null,
            'link' => $opens ? RecordPage::about($one) : null,
            'may_untie' => $works && $one->isOpen() && ! self::namedByTheAdviser($one),
        ]);
        $outOfReach = self::tiedTo([$period])->whereNotIn('id', $tied->modelKeys())->map(static fn (object $one): array => [
            'id' => (int) $one->id,
            'title' => null,
            'is_title_withheld' => true,
            'asked_by' => (string) $one->asked_by,
            'asked_at' => CarbonImmutable::parse((string) $one->created_at)->toIso8601String(),
            'needed_on' => null,
            ...$standing((string) $one->state),
            'answered_by' => null,
            'answered_at' => null,
            'work' => null,
            'link' => null,
            'may_untie' => false,
        ]);

        return [
            'adviser_requests' => $shown->concat($outOfReach)->sortBy('id')->values()->all(),
            'adviser_requests_to_tie' => ! $works ? [] : LegalAdviceRequest::query()
                ->whereIn('legal_entity_id', $entities)
                ->whereNull('closing_period_id')
                ->where('state', LegalAdviceRequest::OPEN)
                ->with(self::PEOPLE)
                ->orderBy('id')
                ->get()
                ->map($said)
                ->values()->all(),
        ];
    }

    /**
     * The periods an adviser may say they are asking for, the latest first. Which periods are being closed
     * is part of the accounts, so there are none for one whose engagement does not open those.
     *
     * @return Rows<int, ClosingPeriod>
     */
    public static function offeredTo(LegalEntity $entity, UserLegalEntityAccess $engagement): Rows
    {
        return $engagement->opens_accounting !== true ? new Rows : ClosingPeriod::query()
            ->unapproved()
            ->where(static fn (Builder $books): Builder => $books
                ->whereIn('company_id', EntityBooks::verifiedCompanies($entity))
                ->orWhere(static fn (Builder $own): Builder => $own->whereNull('company_id')->where('legal_entity_id', $entity->id)))
            ->with(['company', 'legalEntity'])
            ->orderByDesc('period_end')
            ->orderBy('id')
            ->get();
    }

    /**
     * The closing a question is for, by name, to whoever may open those books. An adviser is told of one
     * only while the accounts are open to them, and has no page of it to go to.
     *
     * @return array{id: int, name: array{en: string, ar: string}, books: array{en: ?string, ar: ?string}, link: ?string}|null
     */
    public static function closingOf(LegalAdviceRequest $request, ?User $reader): ?array
    {
        $outside = $reader?->isFromOutside() === true;

        if ($request->closing_period_id === null || $reader === null || ($outside && ! $reader->hasPermission(Permissions::FINANCE_VIEW))) {
            return null;
        }

        // Past the companies being looked at: the question is read with the engagement, whichever they are.
        $period = ClosingPeriod::query()->withoutCompanyScope()->with(['company', 'legalEntity'])->find($request->closing_period_id);

        return $period === null || ! $period->book()->isHeld() ? null
            : self::named($period) + ['link' => $outside ? null : RecordPage::about($period)];
    }

    /** Whether the adviser said themselves which closing it is for. The business does not unsay it. */
    public static function namedByTheAdviser(LegalAdviceRequest $request): bool
    {
        return $request->closing_tied_by === null || (int) $request->closing_tied_by === (int) $request->asked_by;
    }

    /** @return array{id: int, name: array{en: string, ar: string}, books: array{en: ?string, ar: ?string}} */
    public static function named(ClosingPeriod $period): array
    {
        return [
            'id' => (int) $period->id,
            'name' => ['en' => PeriodName::of($period, 'en'), 'ar' => PeriodName::of($period, 'ar')],
            'books' => ['en' => $period->books('en'), 'ar' => $period->books('ar')],
        ];
    }

    /**
     * What the ones nobody has answered hold the close with.
     *
     * @param  Collection<int, object{id: int, closing_period_id: int, state: string, asked_by: string, created_at: string}>  $tied
     * @return list<array{reason: string, subject: string, detail: string, detail_ar: string}>
     */
    public static function holds(Collection $tied): array
    {
        return $tied->where('state', LegalAdviceRequest::OPEN)->map(static function (object $one): array {
            $on = BusinessTime::dayOf(CarbonImmutable::parse((string) $one->created_at));

            return [
                'reason' => 'adviser_request_unanswered',
                'subject' => 'request:'.$one->id,
                'detail' => "What {$one->asked_by}, an adviser from outside, asked for on ".PeriodName::day($on, 'en').' has not been answered.',
                'detail_ar' => "لم يُردّ بعد على ما طلبه المستشار الخارجي {$one->asked_by} بتاريخ ".PeriodName::day($on, 'ar').'.',
            ];
        })->values()->all();
    }

    /** @return list<int> the entities whose advisers can ask about these books */
    private static function entitiesOf(Book $book): array
    {
        return $book->isOwn() ? [(int) $book->entityId] : EntityBooks::ownersOf((int) $book->companyId);
    }
}
