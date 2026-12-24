<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Legal\Profile\Statement;
use App\Http\Controllers\Controller;
use App\Http\Support\EntityRecords;
use App\Http\Support\Refusal;
use App\Jobs\ReevaluateAfterChange;
use App\Models\LegalEntity;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the controllers of an entity's records share: who is asking, since when, and how a refusal
 * reads.
 *
 * A refusal names the field each problem is about, so a form can put the sentence beside the box it
 * belongs to. A record out of reach is a 404 with the words a record that never existed gets.
 */
abstract class EntityRecordController extends Controller
{
    /** The language file this controller's refusals are worded in. */
    protected const CATALOGUE = 'legal_entities';

    /** Problems that mean the reader does not reach the record, whatever else is wrong. */
    private const OUT_OF_REACH = ['unknown:legal_entity', 'unknown:fact', 'unknown:record', 'unknown:case', 'unknown:import'];

    public function __construct(protected readonly AuditLogger $audit) {}

    protected function actor(Request $request): User
    {
        /** @var User $actor */
        $actor = $request->user();

        return $actor;
    }

    protected function records(Request $request): EntityRecords
    {
        return EntityRecords::for($request->user());
    }

    /** The entity named in the address, where the reader's scope reaches it. */
    protected function reach(int $entity): ?LegalEntity
    {
        return LegalEntity::query()->whereKey($entity)->first();
    }

    protected function statement(Request $request, string $dateField): Statement
    {
        return Statement::read($request->all(), $this->today($request), $dateField);
    }

    /**
     * What the entity owes is worked out again, because the rules read what was just written.
     *
     * Once for a request, however many rows it moved, and by whoever answers it.
     */
    protected function workOutAgain(int $entity): void
    {
        ReevaluateAfterChange::ask($entity);
    }

    /** The day it is where the entity in the address is. */
    protected function today(Request $request): string
    {
        $entity = $this->reach((int) $request->route('entity'));

        // Out of reach it is refused in a moment, and which day it is there is not said.
        return ($entity === null ? BusinessTime::today() : (new EntityClock)->today($entity))->toDateString();
    }

    /** The day a page is about: the one asked for, or today. Null where what was asked is no day. */
    protected function asOf(Request $request): ?string
    {
        $asked = $request->string('as_of')->trim()->value();

        return match (true) {
            $asked === '' => $this->today($request),
            Statement::isDate($asked) => $asked,
            default => null,
        };
    }

    /**
     * @param  list<string>  $problems
     * @param  array<string, mixed>  $with  the figures behind them
     */
    protected function refused(array $problems, array $with = []): JsonResponse
    {
        $response = array_intersect($problems, self::OUT_OF_REACH) === []
            ? Refusal::because($problems, static::CATALOGUE)
            : Refusal::notFound(static::CATALOGUE);

        return $response->setData([...$response->getData(true), 'problems' => $problems, ...$with]);
    }

    protected function notFound(): JsonResponse
    {
        return Refusal::notFound(static::CATALOGUE);
    }
}
