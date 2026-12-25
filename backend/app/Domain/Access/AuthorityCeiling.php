<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\KeptAnswer;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use Closure;
use Generator;
use Illuminate\Support\LazyCollection;
use LogicException;

/**
 * The most that may be done for a while, whoever is asking.
 *
 * While it stands no right outside its list is held by anybody, an owner included, who then stands
 * where everybody stands ({@see User::actsAsOwner()}). It gives nothing: whoever lacks a right on the
 * list still lacks it, and whose companies somebody reaches is not its business. One inside another
 * leaves what is on both lists.
 *
 * It is lifted when the work ends, also where it ends by an exception, and nothing that was read or
 * kept on one side of it is told on the other. A job put on the queue runs later and without it.
 */
final class AuthorityCeiling
{
    /** @var array<string, true>|null null where none stands */
    private ?array $list = null;

    private string $mark = '';

    /**
     * @template T
     *
     * @param  list<string>  $permissions  A refinement without the permission it refines opens nothing, here as on an account
     * @param  Closure(): T  $work
     * @return T
     */
    public function within(array $permissions, Closure $work): mixed
    {
        $before = [$this->list, $this->mark];
        $list = array_intersect_key(array_fill_keys($permissions, true), Permissions::catalogue(), $this->list ?? Permissions::catalogue());
        $list = array_filter($list, static fn (string $key): bool => Permissions::opensWith($key, $list), ARRAY_FILTER_USE_KEY);
        ksort($list);

        $this->list = $list;
        $this->mark = 'within:'.substr(hash('sha256', implode(',', array_keys($list))), 0, 24);

        try {
            $answer = ReadOnce::apart($this->mark, $work);

            if ($answer instanceof Generator || $answer instanceof LazyCollection || $answer instanceof Closure) {
                throw new LogicException('What is left to be read after the ceiling is lifted would be read without it.');
            }

            return $answer;
        } finally {
            [$this->list, $this->mark] = $before;
        }
    }

    public function stands(): bool
    {
        return $this->list !== null;
    }

    /** @param  string  $permission  also as it is kept for one company: {@see CompanyAuthority::FOR_ONE} */
    public function allows(string $permission): bool
    {
        return $this->list === null || isset($this->list[strstr($permission, CompanyAuthority::FOR_ONE, true) ?: $permission]);
    }

    /** @return list<string>|null null where none stands */
    public function permissions(): ?array
    {
        return $this->list === null ? null : array_keys($this->list);
    }

    /**
     * @param  list<string>  $permissions
     * @return list<string>
     */
    public function cut(array $permissions): array
    {
        return $this->list === null ? $permissions : array_values(array_filter($permissions, $this->allows(...)));
    }

    /**
     * @template T
     *
     * @param  array<string, T>  $given  by permission
     * @return array<string, T>
     */
    public function cutKeys(array $given): array
    {
        return $this->list === null ? $given : array_intersect_key($given, $this->list);
    }

    /**
     * What belongs in the key of whatever is kept for a reader, and nothing where no ceiling stands.
     * {@see ReadOnce} and {@see KeptAnswer} have it by themselves.
     */
    public function mark(): string
    {
        return $this->mark;
    }
}
