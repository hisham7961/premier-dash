<?php

declare(strict_types=1);

namespace App\Domain\Workforce\Office;

use App\Domain\Workforce\Actor;
use App\Domain\Workforce\Contracts\Projection as Contract;
use App\Domain\Workforce\Contracts\Seats;
use App\Domain\Workforce\Events\EventType;
use App\Domain\Workforce\Events\OfficeEvents;
use App\Domain\Workforce\Offices\OfficeClock;
use App\Domain\Workforce\Rhythm\OfficeHours;
use App\Models\Scopes\OfficeNeedsScope;
use App\Models\User;
use App\Models\WorkforceEvent;
use App\Models\WorkforceHold;
use App\Models\WorkforceOffice;
use App\Models\WorkforceReview;
use Illuminate\Support\Facades\Cache;

/**
 * The office as one reader may see it: whole, and then what changed.
 *
 * The number of an office is read before its records. What happens between the two is told once more by the next
 * asking, and never left out. What a page was shown last is known by a digest it hands back: of each figure only a
 * short print is remembered, so that also what changes without an event (a moment that is over, a right that was
 * taken away) reaches the page, and nothing of a former answer is ever given out again.
 */
final readonly class Projection implements Contract
{
    /** What concerns the picture. Messages and drafts of terms have their own pages and readers. */
    private const TOLD = [
        EventType::OrderGiven, EventType::OrderStage, EventType::RunBegan, EventType::RunStep, EventType::RunEnded, EventType::DeliverableMade, EventType::CheckFailed, EventType::ReviewAsked, EventType::ReviewGiven,
        EventType::ApprovalAsked, EventType::ApprovalGiven, EventType::MeetingOpened, EventType::MeetingJoined, EventType::MeetingEnded, EventType::DeploymentStage, EventType::DeploymentPlaced, EventType::DepartmentChanged,
        EventType::HoldPlaced, EventType::HoldLifted, EventType::ScheduleMissed, EventType::LayoutChanged, EventType::SeatChanged, EventType::PersonStanding, EventType::PersonPlaced,
    ];

    /** Told only with the work they are about, and not at all where that is not open to the reader or not named. */
    private const OF_WORK = [
        EventType::OrderGiven, EventType::OrderStage, EventType::RunBegan, EventType::RunStep, EventType::RunEnded, EventType::DeliverableMade, EventType::CheckFailed, EventType::ReviewAsked, EventType::ReviewGiven,
        EventType::ApprovalAsked, EventType::ApprovalGiven, EventType::ScheduleMissed,
    ];

    public function __construct(private Picture $picture, private Seats $seats, private OfficeEvents $events, private OfficeClock $clock) {}

    public function now(WorkforceOffice $office, User $reader): array
    {
        [$seq, $house, $records, $drawn] = $this->draw($office, $reader);
        $known = $this->remember($office, $reader, $this->standsOn($reader, $house, $drawn['held']), $drawn['figures']);

        return [
            ...$this->head($office, $seq, $drawn['moves']), 'known' => $known, 'office' => $this->office($office, $records, $drawn['may']), 'layout' => $house['layout'] ?? null,
            'figures' => array_values($drawn['figures']), 'gatherings' => $drawn['gatherings'], 'counts' => $drawn['counts'], 'why' => $house === null ? 'house_is_being_built' : null,
        ];
    }

    public function after(WorkforceOffice $office, User $reader, int $seq, ?string $known = null): array
    {
        [$last, $house, $records, $drawn] = $this->draw($office, $reader);
        $standsOn = $this->standsOn($reader, $house, $drawn['held']);
        $before = $known === null ? null : Cache::get(self::key($office, $reader, $standsOn, $known));
        $events = $seq > $last ? [] : array_values(array_filter($this->events->after($office, $seq, $this->most() + 1), static fn (WorkforceEvent $one): bool => $one->seq <= $last));

        if (! is_array($before) || $seq > $last || count($events) > $this->most()) {
            return [...$this->head($office, $last, $drawn['moves']), 'resync' => true, 'known' => null, 'office' => null, 'events' => [], 'errands' => [], 'figures' => [], 'gone' => [], 'gatherings' => [], 'counts' => null];
        }

        $prints = self::prints($drawn['figures']);
        [$told, $errands] = $this->told($events, $office, $reader, $drawn['figures']);

        return [
            ...$this->head($office, $last, $drawn['moves']), 'resync' => false, 'known' => $this->remember($office, $reader, $standsOn, $drawn['figures']), 'office' => $this->office($office, $records, $drawn['may']),
            'events' => $told, 'errands' => $errands, 'figures' => array_values(array_intersect_key($drawn['figures'], array_diff_assoc($prints, $before['figures']))), 'gone' => array_keys(array_diff_key($before['figures'], $prints)),
            'gatherings' => $drawn['gatherings'], 'counts' => $drawn['counts'],
        ];
    }

    /**
     * What happened, as far as this reader may know of it, and what of it somebody is seen carrying.
     *
     * @param  list<WorkforceEvent>  $events
     * @param  array<string, array<string, mixed>>  $figures
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>}
     */
    public function told(array $events, WorkforceOffice $office, User $reader, array $figures = []): array
    {
        $open = OfficeRecords::openAmong(array_values(array_unique(array_filter(array_map(static fn (WorkforceEvent $one): ?int => $one->order_id === null ? null : (int) $one->order_id, $events)))), $reader);
        $events = array_values(array_filter($events, static fn (WorkforceEvent $one): bool => in_array($one->type, self::TOLD, true) && ($one->order_id === null ? ! in_array($one->type, self::OF_WORK, true) && $one->run_id === null : isset($open[(int) $one->order_id]))));

        $zone = $this->clock->zone($office);

        return [
            array_map(static fn (WorkforceEvent $one): array => [
                'seq' => $one->seq, 'type' => $one->type->value, 'at' => $one->at->utc()->toIso8601ZuluString(), 'there' => OfficeHours::there($one->at, $zone), 'by' => self::by($one), 'figure' => $one->deployment_id === null ? null : 'd'.$one->deployment_id,
                'order' => $one->order_id === null ? null : (int) $one->order_id, 'title' => $one->order_id === null ? null : (string) $open[(int) $one->order_id]->title, 'meeting' => $one->meeting_id === null ? null : (int) $one->meeting_id, 'said' => PictureWords::event($one),
            ], $events),
            $figures === [] ? [] : $this->errands($events, $office, $reader, $open, $figures),
        ];
    }

    /**
     * Somebody takes work to somebody: once for each time it was handed over or sent for its review, and only between
     * two who are both in the picture.
     *
     * @param  list<WorkforceEvent>  $events
     * @param  array<int, object>  $open
     * @param  array<string, array<string, mixed>>  $figures
     * @return list<array{id: string, from: string, to: string, thing: string, said: array{en: string, ar: string}}>
     */
    private function errands(array $events, WorkforceOffice $office, User $reader, array $open, array $figures): array
    {
        $asked = array_filter(array_map(static fn (WorkforceEvent $one): ?int => $one->type === EventType::ReviewAsked ? (int) ($one->facts['review'] ?? 0) : null, $events));
        $reviews = $asked === [] ? [] : OfficeNeedsScope::openTo(WorkforceReview::query()->where('office_id', $office->id)->whereKey(array_values($asked)), $reader)->get(['id', 'reviewer_user_id', 'reviewer_deployment_id'])->keyBy('id')->all();
        $errands = [];

        foreach ($events as $one) {
            [$from, $to, $what] = match ($one->type) {
                EventType::OrderGiven => [self::by($one), self::figure($open[(int) $one->order_id]->deployment_id, $open[(int) $one->order_id]->assigned_to), 'given'],
                EventType::ReviewAsked => [$one->deployment_id === null ? null : 'd'.$one->deployment_id, isset($reviews[$id = (int) ($one->facts['review'] ?? 0)]) ? self::figure($reviews[$id]->reviewer_deployment_id, $reviews[$id]->reviewer_user_id) : null, 'for_review'],
                default => [null, null, null],
            };

            if ($from !== null && $to !== null && $from !== $to && ($figures[$from]['room'] ?? null) !== null && ($figures[$to]['room'] ?? null) !== null) {
                $errands[] = ['id' => 'e'.$one->seq, 'from' => $from, 'to' => $to, 'thing' => $what === 'given' ? 'folder' : 'tablet', 'said' => PictureWords::say('errand.'.$what)];
            }
        }

        return $errands;
    }

    /** @return array{0: int, 1: array<string, mixed>|null, 2: Records, 3: array{figures: array<string, array<string, mixed>>, gatherings: list<array<string, mixed>>, counts: array<string, mixed>, moves: bool, may: list<string>, held: list<string>}} */
    private function draw(WorkforceOffice $office, User $reader): array
    {
        $house = $this->seats->of($office);
        $seq = (int) WorkforceOffice::query()->whereKey($office->id)->value('last_seq');
        $records = OfficeRecords::of([$office], $reader);

        return [$seq, $house, $records, $this->picture->of($office, $reader, $records, $house)];
    }

    /** @return array<string, mixed> */
    private function head(WorkforceOffice $office, int $seq, bool $moves): array
    {
        return ['seq' => $seq, 'office_id' => (int) $office->id, ...Picture::moment('as_of', now(), $this->clock->zone($office)), 'poll_after' => (int) ($moves ? config('premier.workforce.picture.poll_busy') : config('premier.workforce.picture.poll_quiet'))];
    }

    /**
     * @param  list<string>  $may
     * @return array<string, mixed>
     */
    private function office(WorkforceOffice $office, OfficeRecords $records, array $may): array
    {
        return [
            'id' => (int) $office->id, 'kind' => $office->kind, 'name' => $office->displayName('en'), 'name_ar' => $office->displayName('ar'), 'state' => $office->state, 'zone' => $this->clock->zone($office),
            // Why somebody pressed it is their own sentence and stands on the page of pauses and stops.
            'holds' => array_map(static fn (WorkforceHold $one): array => ['scope' => $one->scope, 'kind' => $one->kind, 'since' => $one->asked_at->utc()->toIso8601ZuluString(), 'said' => PictureWords::say('why.held_'.$one->scope), 'to' => '/workforce/emergency?office='.$office->id], $records->holdsOver($office)),
            'may' => $may,
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $figures
     * @return string by which the page names what it was shown
     */
    private function remember(WorkforceOffice $office, User $reader, string $standsOn, array $figures): string
    {
        $shown = ['figures' => self::prints($figures)];
        $known = substr(hash('sha256', (string) json_encode([$standsOn, $shown])), 0, 32);
        Cache::put(self::key($office, $reader, $standsOn, $known), $shown, now()->addMinutes((int) config('premier.workforce.picture.known_minutes')));

        return $known;
    }

    /**
     * The house and the rights an answer rests on. Where one of them is another now, everything is given anew.
     *
     * @param  array<string, mixed>|null  $house
     * @param  list<string>  $held
     */
    private function standsOn(User $reader, ?array $house, array $held): string
    {
        sort($held);

        return hash('sha256', (string) json_encode([$house['layout'] ?? null, $held, $reader->actsAsOwner()]));
    }

    private static function key(WorkforceOffice $office, User $reader, string $standsOn, string $known): string
    {
        return "workforce.picture.{$office->id}.{$reader->id}.{$standsOn}.{$known}";
    }

    /**
     * @param  array<string, array<string, mixed>>  $figures
     * @return array<string, string>
     */
    private static function prints(array $figures): array
    {
        return array_map(static fn (array $one): string => substr(hash('sha256', (string) json_encode($one)), 0, 16), $figures);
    }

    private static function by(WorkforceEvent $one): ?string
    {
        return $one->actor_id === null ? null : match ($one->actor_kind) {
            Actor::EMPLOYEE => 'd'.$one->actor_id,
            Actor::PERSON => 'u'.$one->actor_id,
            default => null,
        };
    }

    private static function figure(?int $deployment, ?int $person): ?string
    {
        return $deployment !== null ? 'd'.$deployment : ($person !== null ? 'u'.$person : null);
    }

    private function most(): int
    {
        return (int) config('premier.workforce.picture.events');
    }
}
