<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\KeptAnswer;
use App\Domain\Support\ReadOnce;
use App\Models\User;
use Closure;
use Generator;
use Illuminate\Contracts\Database\Query\Builder;
use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Contracts\Support\Renderable;
use Illuminate\Contracts\Support\Responsable;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\LazyCollection;
use LogicException;
use Symfony\Component\HttpFoundation\StreamedResponse;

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
 *
 * What the work answers with is what was read under it. Whatever reads only once it is used is refused,
 * by itself or in a list ({@see self::isReadLater()}). A record that comes out is as it was read; what it
 * is asked for afterwards, a relation that was not loaded among it, is asked without the ceiling.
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

            if (self::isReadLater($answer)) {
                throw new LogicException('What is left to be read after the ceiling is lifted would be read without it.');
            }

            return $answer;
        } finally {
            [$this->list, $this->mark] = $before;
        }
    }

    /** A query, a page or a file still to be written, a list read line by line, or something of the kind in a list. */
    private static function isReadLater(mixed $answer): bool
    {
        return match (true) {
            is_array($answer) => array_any($answer, self::isReadLater(...)),
            $answer instanceof Collection => array_any($answer->all(), self::isReadLater(...)),
            $answer instanceof Paginator, $answer instanceof CursorPaginator => array_any($answer->items(), self::isReadLater(...)),
            default => $answer instanceof Closure || $answer instanceof Generator || $answer instanceof LazyCollection
                || $answer instanceof Builder || $answer instanceof JsonResource || $answer instanceof Responsable
                || $answer instanceof Renderable || $answer instanceof StreamedResponse,
        };
    }

    /**
     * Whether what somebody said on record still stands, asked of their own rights and not of those of the
     * work that finds it: a yes the owner gave does not lapse because an employee looks at it.
     *
     * It answers yes or no and gives the work nothing. Whether the work itself may go on is asked with
     * {@see self::allows()} as everywhere. Each place that asks is known to the architecture test.
     *
     * @param  Closure(): bool  $word
     */
    public function ofTheirOwn(Closure $word): bool
    {
        if ($this->list === null) {
            return $word();
        }

        $before = [$this->list, $this->mark];
        [$this->list, $this->mark] = [null, ''];

        try {
            return ReadOnce::apart('', $word);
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

    /**
     * What a reader lacks for the figures of this permission, or what work done for nobody does. Work for
     * nobody lacks nothing where no ceiling stands: whoever hands its answer out asks then.
     */
    public function missingForFigures(?User $reader, string $permission): ?string
    {
        return $reader === null
            ? array_find(Permissions::figuresNeed($permission), fn (string $one): bool => ! $this->allows($one))
            : $reader->missingForFiguresOf($permission);
    }

    /** Whether this reader holds it, or nothing keeps work done for nobody from it. */
    public function opens(?User $reader, string $permission): bool
    {
        return $reader === null ? $this->allows($permission) : $reader->hasPermission($permission);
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
