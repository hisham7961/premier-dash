<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\ReadOnce;
use App\Models\User;

/**
 * Whether two accounts are two people, where one of them asks and the other has to agree.
 *
 * Whoever set the password somebody signs in with can sign in as them, and so could whoever made the
 * account before handing it over. A yes from there would be no second person's. A password stops being
 * known to anybody else once its holder has chosen another. Who made an account stays as it is.
 *
 * An owner makes most of the accounts of a business and says the passwords out loud, and what a
 * colleague asks for is an owner's to decide. So of an owner only one thing counts: nobody is a
 * second person for what an owner asked while they still sign in with the password the owner gave
 * them.
 *
 * Somebody from outside chose their own password behind a link. Who vouches for such an account is
 * asked where their name is put under something.
 *
 * The answers are the keys of the approval gate's sentences, which is where this is asked.
 */
final class TwoPeople
{
    public const THEY_MADE_YOUR_ACCOUNT = 'they_made_your_account';

    public const YOU_MADE_THEIR_ACCOUNT = 'you_made_their_account';

    public const THEY_SET_YOUR_PASSWORD = 'they_set_your_password';

    public const YOU_SET_THEIR_PASSWORD = 'you_set_their_password';

    /** In the order they are said in: what nobody can change goes before what somebody can. */
    public const REASONS = [
        self::THEY_MADE_YOUR_ACCOUNT, self::YOU_MADE_THEIR_ACCOUNT, self::THEY_SET_YOUR_PASSWORD, self::YOU_SET_THEIR_PASSWORD,
    ];

    /**
     * What makes this person and one of the others the same, or null where they are two people.
     *
     * @param  list<int>  $others  whoever asked for it, did the work or took another step of it
     */
    public static function whyNot(User $answers, array $others): ?string
    {
        $others = array_values(array_diff(array_unique(array_map(intval(...), $others)), [0, (int) $answers->id]));

        if ($others === []) {
            return null;
        }

        // Read here, because whoever is asked about may be a list's or an hour's old copy.
        $asked = [...$others, (int) $answers->id];
        $people = collect(self::accounts($asked))->filter();
        $answers = $people->get((int) $answers->id);
        $found = $people->except([(int) $answers->id])->flatMap(static fn (User $other): array => self::between($answers, $other))->all();

        return array_values(array_intersect(self::REASONS, $found))[0] ?? null;
    }

    /**
     * Asks of all of these people at once, before {@see whyNot()} is asked of each.
     *
     * @param  iterable<User|int|null>  $people
     */
    public static function ahead(iterable $people): void
    {
        ReadOnce::isGoingOn() && self::accounts(array_values(array_filter(array_map(static fn (User|int|null $one): int => (int) ($one instanceof User ? $one->id : $one), array_values([...$people])))));
    }

    /**
     * @param  list<int>  $of
     * @return array<int, User|null>
     */
    private static function accounts(array $of): array
    {
        return ReadOnce::among('whose account this is ', $of, static fn (array $some): array => User::query()->withTrashed()
            ->with('role:id,key')->whereKey($some)
            ->get(['id', 'is_owner', 'role_id', 'created_by', 'password_set_by'])->keyBy('id')->all());
    }

    /** @return list<string> */
    private static function between(User $answers, User $other): array
    {
        return array_keys(array_filter([
            self::THEY_MADE_YOUR_ACCOUNT => ! $other->is_owner && ! $answers->isFromOutside() && $answers->created_by === $other->id,
            self::YOU_MADE_THEIR_ACCOUNT => ! $answers->actsAsOwner() && ! $other->isFromOutside() && $other->created_by === $answers->id,
            self::THEY_SET_YOUR_PASSWORD => $answers->password_set_by === $other->id,
            self::YOU_SET_THEIR_PASSWORD => ! $answers->actsAsOwner() && $other->password_set_by === $answers->id,
        ]));
    }
}
