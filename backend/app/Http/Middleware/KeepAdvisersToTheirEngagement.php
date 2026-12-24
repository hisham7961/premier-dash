<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\AdviserAssignments;
use App\Domain\Access\AuditLogger;
use App\Domain\Access\Engagement;
use App\Domain\Access\EngagementInForce;
use App\Domain\Access\ScopeSelection;
use App\Domain\Legal\Capabilities\CapabilityRegister;
use App\Domain\Legal\Capabilities\CapabilityStates;
use App\Http\Support\AdviserDoors;
use App\Http\Support\Refusal;
use App\Models\ReportExport;
use App\Models\User;
use App\Models\UserLegalEntityAccess;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * The door for people from outside the business.
 *
 * An adviser reaches what {@see AdviserDoors} lists and nothing else, one engagement at a time.
 * Which one a request is about comes from its address, and from there on everything it may read
 * follows from that engagement: this runs before the companies and the legal entity of a request are
 * worked out, because both are worked out from it.
 *
 * It asks on every request whether the engagement stands. A session opened while it did opens
 * nothing afterwards.
 *
 * Another entity's address answers as an address nobody has. An adviser's own engagement that has
 * ended is said to have ended, because they were told of it when it began.
 */
final class KeepAdvisersToTheirEngagement
{
    /** Where an address names the entity it is about. */
    private const NAMES_AN_ENTITY = ['entity', 'legalEntity'];

    public function __construct(
        private readonly EngagementInForce $engagements,
        private readonly AdviserAssignments $assignments,
        private readonly CapabilityStates $parts,
        private readonly AuditLogger $audit,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $this->engagements->release();
        $user = $request->user();

        if (! $user instanceof User || ! $user->isFromOutside()) {
            return $next($request);
        }

        $route = $request->route()?->getName();
        $heading = AdviserDoors::headingOf($route);

        if ($heading === null) {
            return $this->refuse($user, $route, 'outside_engagement');
        }

        if ($heading === AdviserDoors::ACCOUNT) {
            return $next($request);
        }

        $about = $this->entityOf($request, $user, $heading);

        if ($about === false) {
            return $this->refuse($user, $route, 'one_entity_at_a_time');
        }

        if ($about !== null) {
            $engagement = $this->engagements->forEntity($user, $about);

            // One that was never theirs is an address like any other that nobody has.
            if ($engagement === null) {
                return $this->unknown($user, $route, $about);
            }

            return $this->under($engagement, $heading, $request, $next);
        }

        // Names and places, and the list of what they are engaged for: held to nothing, and so to
        // the least that all of their engagements allow.
        if ($heading === AdviserDoors::COMMON || $heading === AdviserDoors::WORK) {
            return $next($request);
        }

        if ($heading === AdviserDoors::FILES) {
            return $this->unknown($user, $route, null);
        }

        $standing = $this->engagements->standing($user);
        $naming = $standing->filter(static fn (UserLegalEntityAccess $one): bool => in_array($heading, $one->areas ?? [], true));

        return match (true) {
            $standing->isEmpty() => $this->refuse($user, $route, 'no_engagement'),
            $naming->isEmpty() => $this->refuse($user, $route, 'outside_engagement'),
            $naming->count() > 1 => $this->refuse($user, $route, 'which_engagement', 422),
            default => $this->under($naming->first(), $heading, $request, $next),
        };
    }

    /** The request goes on under this engagement, or is told why it may not. */
    private function under(UserLegalEntityAccess $engagement, string $heading, Request $request, Closure $next): Response
    {
        /** @var User $user */
        $user = $request->user();
        $route = $request->route()?->getName();
        $state = Engagement::stateOf($engagement);

        if ($state !== Engagement::STANDING) {
            return $this->refuse($user, $route, 'engagement_'.$state, about: $engagement);
        }

        // Turned off, it is turned off for whoever comes in through it, whatever page they ask for.
        if (! $this->parts->isOn(CapabilityRegister::ADVISORS, (int) $engagement->legal_entity_id)) {
            return $this->refuse($user, $route, 'turned_off', about: $engagement);
        }

        $isAnArea = in_array($heading, Engagement::AREAS, true);

        if ($isAnArea && ! in_array($heading, $engagement->areas ?? [], true)) {
            return $this->refuse($user, $route, 'outside_engagement', about: $engagement);
        }

        if (AdviserDoors::givesACopy($route) && ! $engagement->may_take_copies) {
            return $this->refuse($user, $route, 'no_copies', about: $engagement);
        }

        $this->engagements->hold($user, $engagement);
        $register = $heading === AdviserDoors::FILES ? $this->registerOfFile($user, $request->route()?->parameters() ?? []) : AdviserDoors::registerOf($request);

        // The page itself, or the file made of it, has to have been given and still be.
        if ($heading === AdviserDoors::FILES || $register !== null) {
            if ($register === null || ! $this->assignments->opensRegister($user, $register, (int) $engagement->legal_entity_id)) {
                return $this->refuse($user, $route, 'not_assigned', about: $engagement);
            }

            if (AdviserDoors::givesACopy($route) && ! $this->assignments->mayTakeRegister($user, $register)) {
                return $this->refuse($user, $route, 'no_copies', about: $engagement);
            }
        }

        $this->engagements->hold($user, $engagement, $register === null ? AdviserDoors::workedOutFrom($route) : AdviserAssignments::readBy($register));
        $answer = $next($request);

        if ($isAnArea && $answer->isSuccessful()) {
            $this->recordReading($request, $user, $engagement, $heading);
        }

        return $answer;
    }

    /**
     * The entity a request says it is about: its number, null where it names none, and false where
     * it asks for several together.
     */
    private function entityOf(Request $request, User $user, string $heading): int|false|null
    {
        $address = $request->route()?->parameters() ?? [];

        foreach (self::NAMES_AN_ENTITY as $name) {
            if (isset($address[$name])) {
                return (int) $address[$name];
            }
        }

        if ($heading === AdviserDoors::FILES) {
            return $this->entityOfFile($user, $address);
        }

        $asked = $request->input('entities', $request->input('legal_entity_id'));

        if (filled($asked)) {
            $named = is_array($asked) ? $asked : explode(',', (string) $asked);
            $ids = array_values(array_unique(array_filter(array_map(static fn ($one): int => is_scalar($one) ? (int) $one : 0, $named))));

            return count($ids) === 1 && strtolower(trim((string) ($named[0] ?? ''))) !== ScopeSelection::ALL ? $ids[0] : false;
        }

        return $this->entityOfRecord($user, $address);
    }

    /**
     * Whose the record at an address of its own is, among the entities this person was ever engaged
     * for. A record of any other is not looked for.
     *
     * @param  array<string, mixed>  $address
     */
    private function entityOfRecord(User $user, array $address): ?int
    {
        foreach ($address as $parameter => $value) {
            $table = AdviserDoors::tableOf((string) $parameter);

            if ($table === null || ! ctype_digit((string) $value)) {
                continue;
            }

            $entity = DB::table($table)
                ->whereIn('legal_entity_id', $this->engagements->ever($user)->pluck('legal_entity_id'))
                ->where('id', (int) $value)
                ->value('legal_entity_id');

            if ($entity !== null) {
                return (int) $entity;
            }
        }

        return null;
    }

    /**
     * The one entity a file of theirs is about, as it was written down when the file was made.
     *
     * @param  array<string, mixed>  $address
     */
    private function entityOfFile(User $user, array $address): ?int
    {
        $about = $this->file($user, $address)?->legalEntityIds() ?? [];

        return count($about) === 1 ? $about[0] : null;
    }

    /**
     * The page a file of theirs was made of. An adviser makes files of nothing else.
     *
     * @param  array<string, mixed>  $address
     */
    private function registerOfFile(User $user, array $address): ?string
    {
        $made = $this->file($user, $address)?->filters ?? [];

        return ($made['view'] ?? null) === 'compliance_report' && is_string($made['dataset'] ?? null) ? AdviserAssignments::REPORT.$made['dataset'] : null;
    }

    /** @param  array<string, mixed>  $address */
    private function file(User $user, array $address): ?ReportExport
    {
        return ReportExport::query()
            ->where('user_id', $user->id)
            ->when(
                isset($address['token']),
                static fn ($files) => $files->where('download_token', (string) $address['token']),
                static fn ($files) => $files->whereKey((int) ($address['export'] ?? 0)),
            )
            ->first();
    }

    private function unknown(User $user, ?string $route, ?int $asked): JsonResponse
    {
        $this->record($user, $route, 'unknown', null, $asked);

        [$english, $arabic] = Refusal::words('not_found');

        // Word for word what an address nobody has answers.
        return response()->json(['error' => 'not_found', 'message' => $english, 'message_ar' => $arabic], 404);
    }

    private function refuse(User $user, ?string $route, string $why, int $status = 403, ?UserLegalEntityAccess $about = null): JsonResponse
    {
        $this->record($user, $route, $why, $about);

        return response()->json([
            'error' => $why,
            'message' => __('legal_advisers.doors.'.$why, locale: 'en'),
            'message_ar' => __('legal_advisers.doors.'.$why, locale: 'ar'),
        ], $status);
    }

    /** That a page was opened, once an hour for each address: a page asks for the same thing often. */
    private function recordReading(Request $request, User $user, UserLegalEntityAccess $engagement, string $area): void
    {
        if (! Cache::add('adviser-read:'.$user->id.':'.hash('sha256', $engagement->id.':'.$request->path()), true, now()->addHour())) {
            return;
        }

        // Which record it was, so that the trail answers who opened what.
        $records = array_map(intval(...), array_filter(
            array_diff_key($request->route()?->originalParameters() ?? [], array_flip(self::NAMES_AN_ENTITY)),
            static fn (mixed $value): bool => is_scalar($value) && ctype_digit((string) $value),
        ));

        $this->audit->log('advisor.read', $user, [], [
            'legal_entity_id' => (int) $engagement->legal_entity_id,
            'engagement_id' => (int) $engagement->id,
            'area' => $area,
            'route' => $request->route()?->getName(),
        ] + array_filter(['records' => $records, 'page' => AdviserDoors::registerOf($request)]), $user);
    }

    /**
     * That it was tried, once an hour for each address, so that a page asking again and again does
     * not bury the entry that matters.
     */
    private function record(User $user, ?string $route, string $why, ?UserLegalEntityAccess $about, ?int $asked = null): void
    {
        $entity = $about === null ? null : (int) $about->legal_entity_id;

        if (! Cache::add('adviser-refused:'.implode(':', [$user->id, $route ?? '-', $why, $entity ?? $asked ?? 0]), true, now()->addHour())) {
            return;
        }

        $this->audit->log('advisor.refused', $user, [], array_filter([
            'legal_entity_id' => $entity,
            'engagement_id' => $about?->id,
            'route' => $route,
            'why' => $why,
            'asked_for_entity' => $asked,
        ], static fn (mixed $value): bool => $value !== null), $user);
    }
}
