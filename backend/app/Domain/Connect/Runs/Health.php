<?php

declare(strict_types=1);

namespace App\Domain\Connect\Runs;

use App\Domain\Access\LegalEntityContext;
use App\Domain\Connect\Contracts\Refused;
use App\Domain\Connect\Contracts\SaysWhetherToRead;
use App\Domain\Connect\Manifest\Manifests;
use App\Domain\Connect\Way\Gate;
use App\Domain\Connect\Way\Pace;
use App\Domain\Fabric\Contracts\Covered;
use App\Models\ConnectAccount;
use App\Models\ConnectSecret;
use App\Models\ConnectSource;
use App\Models\ConnectStream;
use Carbon\CarbonImmutable;

/**
 * How an account does. That it let somebody in, or answered, is no reason to call it well: only a reading that came to
 * its end is, and one of each that was chosen. The states are those an Odoo account has, and beside them that nobody lets it read.
 *
 * Told of the sources in scope alone. That it holds others, for companies the reader does not see, is not said.
 */
final readonly class Health
{
    public function __construct(private LegalEntityContext $entities, private Coverage $coverage, private Stops $stops, private SaysWhetherToRead $switch, private Manifests $manifests) {}

    public function of(ConnectAccount $account): AccountState
    {
        $sources = ConnectSource::query()->where('connect_account_id', $account->id)->where('state', ConnectSource::GIVEN)->get()->keyBy('id');
        $streams = ConnectStream::query()->whereIn('connect_source_id', $sources->keys())->where('is_on', true)->get();
        $covered = $streams->map(fn (ConnectStream $stream): Covered => $this->coverage->told($sources[$stream->connect_source_id], $account, $stream->dataset, $stream));
        $count = static fn (string ...$states): int => $covered->filter(static fn (Covered $one): bool => in_array($one->state, $states, true))->count();
        $broken = $covered->filter(static fn (Covered $one): bool => $one->state === Covered::PARTIAL || ($one->state === Covered::NEVER && $one->why !== null));
        // One nothing came of yet: on its way, or for so long that it is late.
        $never = $streams->filter(static fn (ConnectStream $stream, int $nth): bool => $covered[$nth]->state === Covered::NEVER && $covered[$nth]->why === null);
        $neverAndLate = $never->filter(static fn (ConnectStream $stream): bool => Rhythm::isLate($stream, null))->count();
        $breaker = Gate::breakerOf($account);
        $aDay = $this->aDay($account);
        $evidence = [
            'asked_at' => $account->asked_at, 'answered_at' => $account->answered_at, 'whole_at' => $streams->max('whole_at'), 'failing_since' => $account->failing_since, 'resting_until' => $breaker->retryAt(),
            'streams' => $streams->count(), 'well' => $count(Covered::WHOLE), 'late' => $count(Covered::LATE) + $neverAndLate, 'broken' => $broken->count(), 'never' => $never->count(), 'with_holes' => $count(Covered::HOLES),
            'kept_aside' => (int) $covered->sum('keptAside'), 'asked_today' => $aDay === null ? null : Pace::usedToday((int) $account->id), 'a_day' => $aDay, 'right_ends_at' => $this->rightEndsAt($account),
        ];
        [$state, $why, $next] = $this->concluded($account, $evidence, $broken->first()?->why);

        return new AccountState($state, $why, $next, $evidence);
    }

    /**
     * What stands in the way before what is missing, and that before what is only late.
     *
     * @param  array<string, mixed>  $its
     * @return array{0: string, 1: ?string, 2: ?string}
     */
    private function concluded(ConnectAccount $account, array $its, ?string $why): array
    {
        $off = $this->switch->whyNot((int) $account->legal_entity_id) ?? ($this->stops->holds($account) ? 'stopped' : null);

        return match (true) {
            $off !== null => [AccountState::HALTED, $off, $off === 'off' ? 'turn_on' : 'let_go_on'],
            $account->state === ConnectAccount::NEEDS_AUTHORITY => [AccountState::FAILING, 'state_needs_authority', 'renew_the_right'],
            in_array($account->state, [ConnectAccount::PAUSED, ConnectAccount::DISCONNECTED, ConnectAccount::RETIRED], true) => [AccountState::HALTED, 'state_'.$account->state, $account->state === ConnectAccount::PAUSED ? 'resume' : null],
            $account->state !== ConnectAccount::ACTIVE => [AccountState::UNKNOWN, 'state_'.$account->state, 'finish_connecting'],
            $its['failing_since'] !== null => [AccountState::FAILING, (string) $account->failing_why, match ($account->failing_why) {
                Refused::AUTHORITY_ENDED => 'renew_the_right',
                Refused::NOT_ALLOWED => 'widen_the_right',
                Refused::BAD_QUESTION, Refused::ERROR_INSIDE, Refused::NOT_AN_ANSWER => 'look_at_the_run',
                default => 'wait',
            }],
            $its['streams'] === 0 => [AccountState::UNKNOWN, 'nothing_chosen', 'choose_what_is_read'],
            $its['broken'] > 0 => [AccountState::DEGRADED, $why ?? 'partial', 'look_at_the_run'],
            $its['whole_at'] === null => [AccountState::UNKNOWN, 'never', 'wait'],
            $its['late'] > 0 => [AccountState::DEGRADED, 'late', 'read_now'],
            $its['with_holes'] > 0 => [AccountState::DEGRADED, 'holes', 'read_the_days'],
            $its['never'] > 0 => [AccountState::UNKNOWN, 'never', 'wait'],
            $its['kept_aside'] > 0 => [AccountState::DEGRADED, 'kept_aside', 'look_at_what_was_refused'],
            $its['right_ends_at']?->lessThan(now()->addDays(7)) === true => [AccountState::HEALTHY, 'right_ends_soon', 'renew_the_right'],
            default => [AccountState::HEALTHY, null, null],
        };
    }

    private function aDay(ConnectAccount $account): ?int
    {
        try {
            $aDay = $account->origin === ConnectAccount::FILE ? null : $this->manifests->of($account)->limits['a_day'] ?? null;
        } catch (Refused) {
            $aDay = null;
        }

        return $aDay === null ? null : (int) $aDay;
    }

    /** A short right that is exchanged by itself is no end anybody has to know of. */
    private function rightEndsAt(ConnectAccount $account): ?CarbonImmutable
    {
        $ends = $this->entities->runOnly((int) $account->legal_entity_id, static fn (): mixed => ConnectSecret::query()->where('connect_account_id', $account->id)->whereNull('ended_at')->where('key', '<>', 'short')->min('ends_at'));

        return $ends === null ? null : CarbonImmutable::parse($ends);
    }
}
