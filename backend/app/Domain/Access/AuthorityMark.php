<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Models\User;
use App\Models\UserCompanyAccess;
use App\Models\UserCompanyPermission;
use App\Models\UserEntityPermission;
use App\Models\UserLegalEntityAccess;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A short mark of everything that decides what one person may see today, on every answer they are given.
 *
 * A client holds the mark it was signed in with. An answer that carries another one tells it that its
 * menus, and whatever is on the screen, were drawn for rights that are no longer these. The mark says
 * nothing else to anybody: it is made with the key of this installation and compared, never read.
 *
 * The companies chosen at the top are not part of it. What was given for named companies is told with
 * those companies, so choosing another changes no answer about what is held.
 */
final readonly class AuthorityMark
{
    public const HEADER = 'X-Authority';

    public function __construct(private EngagementInForce $engagements, private AdviserAssignments $assignments) {}

    public function of(User $reader): string
    {
        return substr(hash_hmac('sha256', (string) json_encode([
            (int) $reader->id,
            (bool) $reader->is_owner,
            $reader->isFromOutside() ? [$this->engaged($reader), $this->assignments->given($reader)] : [self::sorted($reader->permissionKeys()), self::given($reader)],
        ]), (string) config('app.key')), 0, 20);
    }

    /**
     * Whether somebody may still see what they could when something that takes a while was begun. They are read anew, for
     * what is known of a person is kept as long as a request lasts.
     */
    public function stillStands(string $mark, User $reader): bool
    {
        $now = User::query()->find($reader->id);

        return $now !== null && $now->is_active && hash_equals($mark, $this->of($now));
    }

    /**
     * What each engagement opens, whichever of them this request is held to.
     *
     * @return list<array<array-key, mixed>>
     */
    private function engaged(User $reader): array
    {
        return $this->engagements->standing($reader)
            ->map(static fn (UserLegalEntityAccess $one): array => [
                (int) $one->id, (int) $one->legal_entity_id, self::sorted($one->areas ?? []), self::sorted(Engagement::keysOf($one)),
                (bool) $one->may_take_copies, (bool) $one->opens_accounting,
            ])
            ->sortBy(0)->values()->all();
    }

    /**
     * The companies they were given, and what they were given for one company or one legal entity by
     * name. One question, because this stands on every answer.
     *
     * @return list<string>
     */
    private static function given(User $reader): array
    {
        // A company taken out of the platform is nobody's, as `ScopeSelection` has it.
        $companies = DB::table('companies as c')->where('c.is_active', true)->where('c.is_selected', true)
            ->when(! $reader->is_owner, static fn (Builder $theirs): Builder => $theirs
                ->join((new UserCompanyAccess)->getTable().' as a', 'a.company_id', '=', 'c.id')
                ->where('a.user_id', $reader->id))
            ->selectRaw("'c' as kind, 0 as key_id, c.id as about");

        if (! $reader->is_owner) {
            foreach ([[(new UserCompanyPermission)->getTable(), 'company_id', 'p'], [UserEntityPermission::TABLE, 'legal_entity_id', 'e']] as [$table, $about, $kind]) {
                $companies->unionAll(StandingGrant::only(DB::table($table), $table)
                    ->where($table.'.user_id', $reader->id)
                    ->selectRaw("'{$kind}' as kind, permission_id as key_id, {$about} as about"));
            }
        }

        return self::sorted($companies->get()->map(static fn (object $row): string => $row->kind.$row->key_id.':'.$row->about)->all());
    }

    /**
     * @param  array<array-key, mixed>  $list
     * @return list<mixed>
     */
    private static function sorted(array $list): array
    {
        $list = array_values(array_unique($list));
        sort($list);

        return $list;
    }
}
