<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\AdvisorAccountEvent;
use App\Models\AdvisorInvitation;
use App\Models\FederatedIdentity;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Whether an adviser's account is in the adviser's own hands, on the word of a colleague who asked them.
 *
 * The link that opens such an account goes through the hands of whoever made it, and nothing here can
 * tell who then chose the password. So a professional's name is put under something only once somebody
 * else says that the account is theirs, and how they know. That is not whoever let them in, nor anybody
 * who is the same person as those to {@see TwoPeople}. Where a signature is asked for it is not whoever
 * asks either.
 *
 * What a colleague says holds until somebody else does something to the account.
 * {@see AdviserAccountWatch} writes that down wherever it is done, so nobody has to think of it.
 */
final class Vouching
{
    public const GIVEN = 'advisor.account_vouched_for';

    public const TAKEN_BACK = 'advisor.vouching_taken_back';

    public const ENDED = 'advisor.vouching_ended';

    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Say that the account is the adviser's own.
     *
     * @param  string  $how  how they know, which stays with the record and is not repeated on the trail
     * @return list<string> what stands against it, as keys
     */
    public function vouch(User $by, User $adviser, string $how): array
    {
        return DB::transaction(function () use ($by, $adviser, $how): array {
            $held = self::held($adviser);
            $problems = $this->whyNotVouch($by, $held);

            if ($problems === []) {
                self::write($held, AdvisorAccountEvent::VOUCHED, (int) $by->id, trim($how));
                $this->audit->log(self::GIVEN, $held, [], [], $by);
            }

            return $problems;
        });
    }

    /**
     * Say that this does not hold any longer, whoever said it.
     *
     * @return list<string>
     */
    public function takeBack(User $by, User $adviser, string $because): array
    {
        return DB::transaction(function () use ($by, $adviser, $because): array {
            $held = self::held($adviser);

            if ($this->standing($held)->isEmpty()) {
                return ['no_vouching_stands'];
            }

            self::write($held, AdvisorAccountEvent::TAKEN_BACK, (int) $by->id, trim($because));
            $this->audit->log(self::TAKEN_BACK, $held, [], [], $by);

            return [];
        });
    }

    /**
     * Write down what somebody else did to the account. What a colleague had said of it ends there, and
     * the trail says so.
     *
     * @param  ?int  $by  nobody where it was done on the server itself
     */
    public function changed(User $adviser, string $what, ?int $by): void
    {
        $stood = $this->standing($adviser)->isNotEmpty();
        self::write($adviser, $what, $by);

        if ($stood) {
            $this->audit->log(self::ENDED, $adviser, [], ['because' => $what]);
        }
    }

    /** @return list<string> what keeps this person from saying whose account it is, as keys */
    public function whyNotVouch(User $by, User $adviser): array
    {
        $account = match (true) {
            $by->is($adviser) => 'not_your_own',
            ! $adviser->isFromOutside(), ! $adviser->is_active, $adviser->trashed() => 'not_an_adviser',
            $adviser->recovering_since !== null => 'account_is_being_recovered',
            self::isUnopened($adviser) => 'account_not_opened',
            $adviser->password_set_by !== null && (int) $adviser->password_set_by !== (int) $adviser->id => 'password_was_given_here',
            default => null,
        };

        if ($account !== null) {
            return [$account];
        }

        $letIn = self::whoLetThemIn($adviser);

        return array_slice(array_keys(array_filter([
            'you_let_them_in' => in_array((int) $by->id, $letIn, true),
            'same_as_who_let_them_in' => TwoPeople::whyNot($by, $letIn) !== null,
            'you_vouch_already' => $this->standing($adviser)->contains('done_by', $by->id),
        ])), 0, 1);
    }

    /**
     * Why this person cannot be asked for the adviser's signature yet, or nothing.
     *
     * @param  ?int  $askedBy  whoever asks for it, or nobody where no signature is asked for
     */
    public function whyNotSign(User $adviser, ?int $askedBy): ?string
    {
        return match (true) {
            $this->standing($adviser)->isEmpty() => 'nobody_vouches',
            $this->reliedOn($adviser, $askedBy) === null => 'only_who_asks_vouches',
            default => null,
        };
    }

    /** The word a signature would rest on: the first that stands of somebody else than whoever asks for it. */
    public function reliedOn(User $adviser, ?int $askedBy): ?AdvisorAccountEvent
    {
        return $this->standing($adviser)->first(static fn (AdvisorAccountEvent $said): bool => $askedBy === null || $said->doneBy === null
            || ((int) $said->done_by !== $askedBy && TwoPeople::whyNot($said->doneBy, [$askedBy]) === null));
    }

    /**
     * What colleagues have said that holds now, the first of them first.
     *
     * @return Collection<int, AdvisorAccountEvent>
     */
    public function standing(User $adviser): Collection
    {
        $ended = (int) self::of($adviser)->where('kind', '<>', AdvisorAccountEvent::VOUCHED)->max('id');

        return self::of($adviser)->where('id', '>', $ended)->with('doneBy')->orderBy('id')->get();
    }

    /** What ended the last word there was, where none stands now. */
    public function endedBy(User $adviser): ?AdvisorAccountEvent
    {
        $last = (int) self::of($adviser)->where('kind', AdvisorAccountEvent::VOUCHED)->max('id');

        return $last === 0 ? null : self::of($adviser)->where('id', '>', $last)
            ->where('kind', '<>', AdvisorAccountEvent::VOUCHED)->with('doneBy')->orderBy('id')->first();
    }

    /**
     * Where an account was linked to this one, so that it opens without the password. Whoever was inside
     * can have done that, so a colleague asks the adviser about it as well.
     *
     * @return list<string> the providers, by key
     */
    public function linkedAt(User $adviser): array
    {
        return FederatedIdentity::query()->where('user_id', $adviser->id)->orderBy('provider')->pluck('provider')->unique()->values()->all();
    }

    /**
     * Which of these advisers somebody vouches for now.
     *
     * @param  list<int>  $advisers
     * @return list<int>
     */
    public function among(array $advisers): array
    {
        return AdvisorAccountEvent::query()
            ->whereIn('id', AdvisorAccountEvent::query()->whereIn('user_id', $advisers)->selectRaw('max(id)')->groupBy('user_id'))
            ->where('kind', AdvisorAccountEvent::VOUCHED)
            ->pluck('user_id')->map(static fn (int|string $id): int => (int) $id)->all();
    }

    /**
     * Whoever had a way into the account since its password was last chosen or given.
     *
     * @return list<int>
     */
    private static function whoLetThemIn(User $adviser): array
    {
        $since = self::of($adviser)->whereIn('kind', AdvisorAccountEvent::STARTS_ANEW)->max('id');
        $those = self::of($adviser)->whereIn('kind', AdvisorAccountEvent::LETS_IN)->where('id', '>=', (int) $since)->pluck('done_by');

        // Of an account older than this list, all that is known is who made it.
        return $those->when($since === null, static fn ($those) => $those->push($adviser->created_by))
            ->filter()->map(static fn (int|string $id): int => (int) $id)->unique()->values()->all();
    }

    /** Whether nobody has chosen a password for it yet, so that there is nothing to say of it. */
    private static function isUnopened(User $adviser): bool
    {
        $invited = AdvisorInvitation::query()->where('user_id', $adviser->id);

        return $adviser->password_set_by === null && $invited->clone()->exists() && $invited->whereNotNull('accepted_at')->doesntExist();
    }

    /** The account as it is now, held so that two words about it wait for each other. */
    private static function held(User $adviser): User
    {
        return User::query()->withTrashed()->with('role')->whereKey($adviser->id)->lockForUpdate()->firstOrFail();
    }

    private static function write(User $adviser, string $kind, ?int $by, ?string $said = null): void
    {
        AdvisorAccountEvent::query()->create([
            'user_id' => $adviser->id, 'kind' => $kind, 'done_by' => $by, 'done_at' => now(), 'said' => $said,
        ]);
    }

    /** @return Builder<AdvisorAccountEvent> */
    private static function of(User $adviser): Builder
    {
        return AdvisorAccountEvent::query()->where('user_id', $adviser->id);
    }
}
