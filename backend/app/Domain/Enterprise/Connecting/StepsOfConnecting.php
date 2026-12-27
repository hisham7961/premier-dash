<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Connecting;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Life\AccountDesk;
use App\Domain\Connect\Life\HostDesk;
use App\Domain\Connect\Manifest\Manifest;
use App\Models\ConnectAccount;
use App\Models\ConnectHost;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Illuminate\Contracts\Database\Eloquent\Builder;

/**
 * The way from a name to an account that is read, as it stands now: what is done, what that proves and what it does not,
 * and what comes next. Worked out each time from what happened, so it is left and gone on with wherever somebody opens it.
 */
final readonly class StepsOfConnecting
{
    public const DONE = 'done';

    /** The first that is open: this is what somebody does now. */
    public const NOW = 'now';

    /** Somebody else has to say yes first. */
    public const WAITS = 'waits';

    public const LATER = 'later';

    public function __construct(private AccountDesk $desk, private LegalEntityContext $entities, private HostDesk $hosts) {}

    /** @return list<array{key: string, state: string, title: array{en: string, ar: string}, says: array{en: string, ar: string}}> */
    public function of(ConnectAccount $account, ?Manifest $manifest): array
    {
        $sources = $this->desk->sourcesOf($account, static fn (Builder $its) => $its->get(['id', 'legal_entity_id', 'state', 'held_back_at']));
        $given = $sources->where('state', ConnectSource::GIVEN);
        $free = $sources->where('state', ConnectSource::FOUND)->count();
        // What is read of a source is chosen by the company it belongs to. Of the others it is said that this is done there, and not how it stands.
        [$here, $elsewhere] = $given->partition('legal_entity_id', (int) $account->legal_entity_id);
        $chosen = $here->isEmpty() ? 0 : $this->entities->runOnly((int) $account->legal_entity_id, static fn (): int => ConnectStream::query()->whereIn('connect_source_id', $here->pluck('id'))->where('is_on', true)->count());
        $hasRight = ! in_array($account->state, [ConnectAccount::DRAFT, ConnectAccount::VALIDATED, ConnectAccount::NEEDS_AUTHORITY], true);
        // Which server it is, is known once the fields are filled in.
        $server = $manifest === null || $account->state === ConnectAccount::DRAFT ? null : $this->hosts->standingOf($account, $manifest);

        // By its key: whether it is done, the words of how it stands, and which sentence of it, where there are several.
        $steps = array_filter([
            'described' => [$account->state !== ConnectAccount::DRAFT, []],
            'server' => $server === null ? null : [$server === ConnectHost::APPROVED, []],
            'right' => [$hasRight, []],
            'looked' => [$hasRight && $sources->isNotEmpty(), ['count' => $sources->count()]],
            'whose' => [$given->whereNull('held_back_at')->isNotEmpty(), ['count' => $given->count(), 'free' => $free], $free > 0 ? '_in_part' : ''],
            'tried' => [$hasRight && $account->proven_at !== null, []],
            'chosen' => [$chosen > 0 || ($here->isEmpty() && $elsewhere->isNotEmpty()), ['count' => $chosen], match (true) {
                $elsewhere->isEmpty() => '',
                $here->isEmpty() => '_elsewhere',
                default => '_in_part',
            }],
            'on' => [in_array($account->state, [ConnectAccount::ACTIVE, ConnectAccount::PAUSED], true), []],
        ]);
        $isOpen = false;

        return array_map(static function (string $key, array $step) use (&$isOpen, $server): array {
            [$isDone, $with] = $step;
            $state = match (true) {
                $isDone => self::DONE,
                // The way goes on beside it: a right can be typed before the server is let through, and is not used.
                $key === 'server' => $server === ConnectHost::ASKED ? self::WAITS : self::NOW,
                $isOpen => self::LATER,
                default => self::NOW,
            };
            $isOpen = $isOpen || $state === self::NOW;
            $said = 'enterprise_center.steps.'.$key.'.'.($isDone ? 'proves' : 'open').($isDone ? $step[2] ?? '' : '');

            return ['key' => $key, 'state' => $state, 'title' => self::both("enterprise_center.steps.{$key}.title", $with), 'says' => self::both($said, $with)];
        }, array_keys($steps), $steps);
    }

    /**
     * @param  array<string, int>  $with
     * @return array{en: string, ar: string}
     */
    private static function both(string $key, array $with): array
    {
        return ['en' => trans_choice($key, $with['count'] ?? 1, $with, 'en'), 'ar' => trans_choice($key, $with['count'] ?? 1, $with, 'ar')];
    }
}
