<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology;

use App\Domain\Intelligence\Technology\Subscribed;
use App\Domain\Intelligence\Technology\Terms;
use App\Domain\Intelligence\Told\ToldSources;
use App\Domain\Support\ReadOnce;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;

/**
 * The subscriptions of one company with every state a source told of them, out of the records the facts came from.
 *
 * Beside `Business\Subscriptions`, which reads those that stand in the books: a subscription is in one or in the other.
 */
final readonly class Subscriptions
{
    private const array FIELDS = ['state', 'price', 'currency', 'every', 'every_count', 'reduction', 'reduction_ends_at', 'plan_key', 'project_key', 'ended_at'];

    /** @return list<Subscribed> */
    public static function of(int $company): array
    {
        return ReadOnce::of('subscriptions of company '.$company, static fn (): array => self::read($company));
    }

    /**
     * The currencies their prices are in.
     *
     * @param  list<Subscribed>  $all
     * @return list<string>
     */
    public static function currencies(array $all): array
    {
        $found = [];

        foreach ($all as $one) {
            foreach ($one->states as $state) {
                $state->currency === null || $found[$state->currency] = true;
            }
        }

        return array_keys($found);
    }

    /** @return list<Subscribed> */
    private static function read(int $company): array
    {
        $facts = Told::rows(ToldSources::SUBSCRIPTIONS, $company, withGone: true);

        if ($facts === null) {
            return [];
        }

        $projects = Projects::of($company);
        $rows = $facts->join('fabric_records as r', static fn (JoinClause $on): JoinClause => $on->on('r.connect_source_id', '=', 'f.connect_source_id')->on('r.legal_entity_id', '=', 'f.legal_entity_id')->on('r.key', '=', 'f.key')->where('r.dataset', 'subscriptions'))
            ->select(['f.id', 'f.connect_source_id as source', 'f.key', 'f.customer', 'f.started_at', 'f.trial_ends_at', 'f.to_at', 'r.seen_at', 'r.is_gone'])
            ->selectRaw(implode(', ', array_map(static fn (string $one): string => "r.body ->> '{$one}' as said_{$one}", self::FIELDS)))
            ->orderBy('f.id')->orderBy('r.seen_at')->orderBy('r.revision')->cursor();
        [$all, $last, $states] = [[], null, []];

        foreach ($rows as $row) {
            if ($last !== null && $last->id !== $row->id) {
                $all[] = self::one($last, $states);
                $states = [];
            }

            $states[] = self::terms($row, $projects, $states === [] ? null : $states[count($states) - 1]);
            $last = $row;
        }

        return $last === null ? $all : [...$all, self::one($last, $states)];
    }

    /** @param  non-empty-list<Terms>  $states */
    private static function one(object $row, array $states): Subscribed
    {
        // What was not given to an address or a number of the source is a person of this one source only.
        $customer = $row->customer === null ? null : (in_array($row->customer[0], ['e', 't', 'a'], true) ? $row->customer : $row->source.':'.$row->customer);

        return new Subscribed($row->source.':'.$row->key, $customer, self::moment($row->started_at), $states, self::moment($row->trial_ends_at), self::moment($row->to_at));
    }

    private static function terms(object $row, Projects $projects, ?Terms $before): Terms
    {
        $at = self::moment($row->seen_at);

        // The source no longer has it. Unless it said before that it ended, how it stands from then on is not known.
        if ($row->is_gone && $before !== null) {
            return $before->during($at, $before->state === 'ended' ? 'ended' : 'unknown');
        }

        return new Terms($at, $row->is_gone ? 'unknown' : ($row->said_state ?? 'unknown'), $row->said_price, $row->said_currency, $row->said_every, (int) ($row->said_every_count ?? 1), $row->said_reduction, self::moment($row->said_reduction_ends_at),
            $row->said_plan_key, $projects->meant((int) $row->source, $row->said_project_key), self::moment($row->said_ended_at));
    }

    /** @return ($moment is null ? null : CarbonImmutable) */
    private static function moment(?string $moment): ?CarbonImmutable
    {
        static $read = [];

        // Thousands are read of one moment, and reading one out of its words is what costs.
        if (count($read) > 10_000) {
            $read = [];
        }

        return $moment === null ? null : $read[$moment] ??= CarbonImmutable::parse($moment)->utc();
    }
}
