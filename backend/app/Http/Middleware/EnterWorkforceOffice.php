<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions;
use App\Domain\Workforce\Offices\OfficeContext;
use App\Domain\Workforce\Offices\OfficeIsClosed;
use App\Domain\Workforce\Offices\OfficesInReach;
use App\Http\Support\WorkforceDoor;
use App\Models\User;
use App\Models\WorkforceOffice;
use Closure;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * In front of every address of one office, `workforce/offices/{office}/…`.
 *
 * In this order: an office the reader may not know of is not there, whoever may not open the center or view a group
 * is told that, whoever holds only part of the books is told why it is closed to them, and last that it is off.
 * Behind it exactly one office is in scope with its companies.
 *
 * It runs ahead of route binding, which then finds the records of this office alone.
 */
final readonly class EnterWorkforceOffice
{
    /** For the address that turns it on, which is asked while it is off. */
    public const WHILE_OFF = 'while_off';

    public function __construct(private OfficeContext $offices) {}

    public function handle(Request $request, Closure $next, ?string $evenIf = null): Response
    {
        $reader = $request->user();
        $id = (int) $request->route('office');

        if (! $reader instanceof User) {
            throw new AuthenticationException;
        }

        try {
            $this->offices->enter($id, $reader, $evenIf === self::WHILE_OFF);
        } catch (OfficeIsClosed $closed) {
            if ($closed->why === OfficesInReach::NOT_THERE) {
                throw (new ModelNotFoundException)->setModel(WorkforceOffice::class, [$id]);
            }

            if ($closed->why === OfficesInReach::NOT_PERMITTED) {
                $office = WorkforceOffice::query()->whateverTheOffice()->findOrFail($id);

                throw MissingPermission::of(OfficesInReach::lacks($reader, $office) ?? Permissions::WORKFORCE_VIEW, $reader);
            }

            return WorkforceDoor::closed($closed->why);
        }

        return $next($request);
    }
}
