<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\PasswordPolicy;
use App\Domain\Access\Recovery\IdentityCheck;
use App\Domain\Access\Recovery\MadeLink;
use App\Domain\Access\Recovery\Recoveries;
use App\Domain\Access\Recovery\RecoveryNews;
use App\Domain\Access\Recovery\RecoveryTerms;
use App\Domain\Access\Recovery\SecondPerson;
use App\Domain\Access\TwoPeople;
use App\Models\AccountRecovery;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * A recovery as each side of it is shown: the administrator, and the person with the link.
 *
 * No link, digest, secret or password is in either. What is said once is added by the act that made it.
 */
final readonly class RecoveryView
{
    public const WORDS = 'account_recovery';

    /** Where the link leads. What follows the `#` stays in the browser and reaches no server and no log. */
    public const PAGE = '/recover#';

    public function __construct(private Recoveries $recoveries, private SecondPerson $second, private RecoveryNews $news) {}

    /** The answer to anybody at the door of an account that is being recovered. */
    public static function accountIsShut(int $status): JsonResponse
    {
        return self::whileItLasts('in_recovery', $status);
    }

    /** The answer to whoever would change such an account: what is recovered is the account as it stood. */
    public static function accountWaits(): JsonResponse
    {
        return self::whileItLasts('account_waits', 409);
    }

    /** The answer to an administrator who would give such an account another password. */
    public static function passwordWaits(): JsonResponse
    {
        return self::whileItLasts('password_waits', 409);
    }

    /** @return array<string, mixed> one line of the list */
    public function row(AccountRecovery $recovery): array
    {
        return [
            'id' => (int) $recovery->id,
            'account' => self::person($recovery->user),
            'state' => self::word('state', $recovery->stateNow()),
            'is_open' => $recovery->isOpen() && $recovery->stands_until->isFuture(),
            'opened_by' => $recovery->openedBy?->name,
            'opened_at' => $recovery->created_at?->toIso8601String(),
            'usable_from' => $recovery->usable_from->toIso8601String(),
            'stands_until' => $recovery->stands_until->toIso8601String(),
            'ended_at' => $recovery->ended_at?->toIso8601String(),
            'ended_by' => $recovery->endedBy?->name,
        ];
    }

    /** @return array<string, mixed> everything whoever may recover accounts reads about one */
    public function full(AccountRecovery $recovery, User $reader): array
    {
        $against = $this->recoveries->againstALink($recovery, $reader);
        $waits = $recovery->stateNow() === AccountRecovery::WAITING;
        $isTheirs = $waits && ! in_array((int) $reader->id, [(int) $recovery->opened_by, (int) $recovery->user_id], true);
        $samePerson = $isTheirs ? TwoPeople::whyNot($reader, [(int) $recovery->opened_by]) : null;
        $gone = $this->recoveries->noLongerGood($recovery);

        return $this->row($recovery) + [
            'identity' => [
                'method' => self::word('method', (string) $recovery->identity_method),
                'channel' => self::word('channel', (string) $recovery->identity_channel),
                'checked' => $recovery->identity_checked,
            ],
            'reason' => $recovery->reason,
            'password_mode' => self::word('password_mode', (string) $recovery->password_mode),
            'second_person_because' => self::words('because', $recovery->second_person_because),
            'link' => [
                'made' => $recovery->links_made,
                'at_most' => RecoveryTerms::LINKS_AT_MOST,
                'expires_at' => $recovery->link_expires_at?->toIso8601String(),
            ],
            'may' => [
                'make_link' => $against === null,
                'withdraw' => $recovery->isOpen(),
                'answer' => $isTheirs,
                'agree' => $isTheirs && $samePerson === null,
            ],
            // Why it is not theirs to agree to. Turning it down stays open to them.
            'no_agreement_because' => $samePerson === null ? null : Refusal::sentences([$samePerson], self::WORDS)[0],
            // Only where it says something to do about it. That it is over is said by the state.
            'no_link_because' => $against === null || $against === 'already_over' ? null : Refusal::sentences([$against], self::WORDS)[0],
            // The link somebody may have already opens nothing any more, for whoever reads this.
            'no_longer_good_because' => $gone === null ? null : Refusal::sentences([$gone], self::WORDS)[0],
            'person_told' => $this->told($recovery),
            'digest' => $waits ? $this->digest($recovery) : null,
            'steps' => $this->steps($recovery),
        ];
    }

    /** What exactly a second person agrees to, as they are shown it and send it back. */
    public function digest(AccountRecovery $recovery): ?string
    {
        return $this->second->digestOf($recovery);
    }

    /** @return array<string, mixed> somebody a recovery could be opened for, and what stands against it */
    public function candidate(User $person, User $by): array
    {
        ['problems' => $problems, 'second_person_because' => $because] = $this->recoveries->outlook($person, $by);

        return self::person($person) + [
            'problems' => Refusal::sentences($problems, self::WORDS),
            'second_person_because' => self::words('because', $because),
            'must_confirm_password' => (bool) $person->is_owner,
        ];
    }

    /** @return array<string, mixed> what the forms offer, and how things stand for whoever reads them */
    public function terms(User $reader): array
    {
        return [
            'terms' => RecoveryTerms::current()->toArray() + [
                'least' => ['wait_minutes' => RecoveryTerms::LEAST_WAIT, 'wait_minutes_privileged' => RecoveryTerms::LEAST_WAIT_PRIVILEGED],
                'most' => RecoveryTerms::LONGEST_WAIT,
                'may_change' => (bool) $reader->is_owner,
            ],
            'options' => [
                'methods' => self::words('method', IdentityCheck::METHODS),
                'channels' => self::words('channel', IdentityCheck::CHANNELS),
                'password_modes' => self::words('password_mode', [AccountRecovery::CONFIRM, AccountRecovery::SET]),
            ],
            'words' => ['least' => IdentityCheck::LEAST_WORDS, 'most' => IdentityCheck::MOST_WORDS],
            // Without one of their own they can open nothing, and the page says so before the form does.
            'has_second_factor' => $reader->hasTwoFactorEnabled(),
            'others_who_can' => $this->recoveries->couldLetBackIn($reader),
        ];
    }

    /**
     * What whoever made a link is told this once: the link, and the number where one goes with it. How
     * that is told follows how they made sure who the person is, because it reaches nobody else that way.
     *
     * @return array<string, string>
     */
    public static function toldOnce(AccountRecovery $recovery, MadeLink $made): array
    {
        $note = static fn (string $name, string $said): array => [
            $name => (string) __(self::WORDS.'.'.$said, locale: 'en'),
            $name.'_ar' => (string) __(self::WORDS.'.'.$said, locale: 'ar'),
        ];

        return ['link' => url(self::PAGE.$made->word)]
            + $note('note', 'link_said_once')
            + ($made->spokenNumber === null ? [] : ['spoken_number' => $made->spokenNumber] + $note('spoken_note', 'number_said_once.'.$recovery->identity_channel));
    }

    /** @return array<string, mixed> what the person with the link is greeted with */
    public static function forTheHolder(AccountRecovery $recovery): array
    {
        return [
            'name' => $recovery->user->name,
            'signs_in_as' => $recovery->user->signInIdentifier(),
            'locale' => $recovery->user->locale,
            'password_mode' => (string) $recovery->password_mode,
            'password_policy' => PasswordPolicy::for($recovery->user),
            'works_now' => $recovery->usable_from->isPast(),
            'usable_from' => $recovery->usable_from->toIso8601String(),
            'expires_at' => $recovery->link_expires_at?->toIso8601String(),
        ];
    }

    /**
     * The answer to whoever tries to stop one too often. It names the ways that are left, because the
     * recovery goes on while they wait.
     *
     * @param  array<string, int|string>  $headers  how long to wait, from the limit that was met
     */
    public static function stopTriedTooOften(array $headers): JsonResponse
    {
        return self::said('too_many_tries', 'stop_tried_too_often', 429)->withHeaders($headers);
    }

    private static function whileItLasts(string $said, int $status): JsonResponse
    {
        return self::said('account_in_recovery', $said, $status);
    }

    private static function said(string $error, string $said, int $status): JsonResponse
    {
        return response()->json([
            'error' => $error,
            'message' => __(self::WORDS.'.'.$said, locale: 'en'),
            'message_ar' => __(self::WORDS.'.'.$said, locale: 'ar'),
        ], $status);
    }

    /** @return array{id: int, name: string, signs_in_as: string|null, is_owner: bool} */
    private static function person(User $person): array
    {
        return [
            'id' => (int) $person->id,
            'name' => (string) $person->name,
            'signs_in_as' => $person->signInIdentifier(),
            'is_owner' => (bool) $person->is_owner,
        ];
    }

    /**
     * Whether the person was told by a way that still reaches them. Where they were not, and it is open,
     * whoever reads this is asked to call them.
     *
     * @return array{code: string, en: string, ar: string, at: string|null, ask: array{code: string, en: string, ar: string}|null}|null
     */
    private function told(AccountRecovery $recovery): ?array
    {
        $told = $this->news->reached($recovery);

        return $told === null ? null : ['code' => $told->state] + self::word('person_told', implode('_', [$told->state, ...$told->by])) + [
            'at' => $told->at?->toIso8601String(),
            'ask' => $told->isLeftToSomebody() && $recovery->isOpen() && $recovery->stands_until->isFuture() ? self::word('person_told', 'call_them') : null,
        ];
    }

    /**
     * What happened to it, from the audit trail: the steps, and the attempts that were turned away.
     *
     * @return list<array<string, mixed>>
     */
    private function steps(AccountRecovery $recovery): array
    {
        return AuditLog::query()
            ->with('user:id,name,deleted_at')
            ->where('subject_type', User::class)
            ->where('subject_id', (string) $recovery->user_id)
            ->where('context->recovery_id', (int) $recovery->id)
            ->orderBy('id')
            ->get()
            ->map(static fn (AuditLog $entry): array => [
                'step' => self::word('step', (string) $entry->action),
                'by' => $entry->user?->name,
                'at' => $entry->created_at?->toIso8601String(),
                'because' => Refusal::sentences(array_values(array_filter((array) ($entry->context['because'] ?? []), is_string(...))), self::WORDS),
            ])
            ->all();
    }

    /**
     * @param  list<string>  $codes
     * @return list<array{code: string, en: string, ar: string}>
     */
    private static function words(string $list, array $codes): array
    {
        return array_map(static fn (string $code): array => self::word($list, $code), array_values($codes));
    }

    /**
     * Taken out of its list and not asked for by its path, because the steps have dots of their own.
     *
     * @return array{code: string, en: string, ar: string}
     */
    private static function word(string $list, string $code): array
    {
        $said = static fn (string $locale): string => (string) (((array) __(self::WORDS.'.'.$list, locale: $locale))[$code] ?? $code);

        return ['code' => $code, 'en' => $said('en'), 'ar' => $said('ar')];
    }
}
