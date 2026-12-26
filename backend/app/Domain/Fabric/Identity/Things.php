<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Identity;

use App\Domain\Access\AuditLogger;
use App\Domain\Fabric\Contracts\Reference;
use App\Models\FabricEntity;
use App\Models\FabricEntityChange;
use App\Models\FabricEntityLink;
use App\Models\User;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The things of a company, and every decision of a person about which of them are one.
 *
 * Each decision needs a reason and the state of the thing its reader had before them, ends and begins links and removes
 * none, stands on the trail and can be taken back. It changes what is held here and never a record of Odoo or a source.
 */
final readonly class Things
{
    public function __construct(private AuditLogger $trail) {}

    /**
     * Those of a kind that stand, inside the companies in scope.
     *
     * @return Builder<FabricEntity>
     */
    public static function of(string $kind, int $company): Builder
    {
        return FabricEntity::query()->where('legal_entity_id', $company)->where('kind', $kind)->where('state', FabricEntity::STANDS);
    }

    /** What a key of an origin means in the companies in scope, or null where nobody linked it. A thing of a source and one of the mirror are asked alike. */
    public static function linkedTo(Reference $what): ?FabricEntity
    {
        return FabricEntity::query()->whereIn('id', FabricEntityLink::query()->select('fabric_entity_id')
            ->where('kind', $what->kind)->where('origin', $what->origin)->where('key', $what->key)->where('state', FabricEntityLink::LINKED)->whereNull('valid_to'))->orderBy('id')->first();
    }

    /** Yes: what was asked about is this thing. All that is known to be it already comes along. */
    public function link(FabricEntityLink $question, Decision $decision): FabricEntityChange
    {
        return $this->decide($question->legal_entity_id, $question->kind, function () use ($question, $decision): FabricEntityChange {
            [$row, $thing, $other] = $this->asked($question, $decision);

            return $this->putTogether($thing, $other, $row, FabricEntityChange::LINK, $decision, [(int) $row->id]);
        });
    }

    /** It is another one than was thought: the question is refused, and the key goes to the thing somebody chose. */
    public function linkInstead(FabricEntityLink $question, FabricEntity $chosen, Decision $decision): FabricEntityChange
    {
        return $this->decide($question->legal_entity_id, $question->kind, function () use ($question, $chosen, $decision): FabricEntityChange {
            [$row, $thing, $other] = $this->asked($question, $decision);
            $chosen = $this->locked((int) $chosen->id, $question);

            if ((int) $chosen->id === (int) $thing->id || (int) $chosen->id === (int) $other?->id) {
                throw new DecisionRefused('is_the_same');
            }

            $this->refuse($row, $thing, $other, $decision);

            return $this->putTogether($chosen, $other, $row, FabricEntityChange::LINK, $decision, []);
        });
    }

    /** No: they are two. It is not asked again before one of them says something else of itself. */
    public function reject(FabricEntityLink $question, Decision $decision): FabricEntityChange
    {
        return $this->decide($question->legal_entity_id, $question->kind, function () use ($question, $decision): FabricEntityChange {
            [$row, $thing, $other] = $this->asked($question, $decision);

            return $this->refuse($row, $thing, $other, $decision);
        });
    }

    /**
     * The same answer to many questions, only where all of them rest on the same rule with the same evidence and nothing
     * speaks against any.
     *
     * @param  list<array{question: FabricEntityLink, lock: int}>  $questions
     * @return list<FabricEntityChange> all of them, or none is carried out
     */
    public function several(array $questions, bool $yes, string $why, User $by): array
    {
        $kinds = array_unique(array_map(static fn (array $one): string => json_encode([
            $one['question']->kind, $one['question']->rule, $one['question']->rule_version, $one['question']->sureness, array_column($one['question']->evidence, 'code'), $one['question']->against === [],
        ], JSON_THROW_ON_ERROR), $questions));

        if (count($kinds) !== 1 || array_any($questions, static fn (array $one): bool => $one['question']->against !== [])) {
            throw new DecisionRefused('not_alike');
        }

        // Two answers in one go may be about one thing, which has moved by the second. What was read is judged first.
        return DB::transaction(function () use ($questions, $yes, $why, $by): array {
            $locks = FabricEntity::query()->whereKey(array_map(static fn (array $one): int => $one['question']->fabric_entity_id, $questions))->orderBy('id')->lockForUpdate()->pluck('lock_version', 'id');
            $done = [];

            foreach ($questions as ['question' => $question, 'lock' => $lock]) {
                if ((int) $locks[$question->fabric_entity_id] !== $lock) {
                    throw new DecisionRefused('changed_meanwhile', 409);
                }
            }

            foreach ($questions as ['question' => $question]) {
                $stands = (int) FabricEntity::query()->whereKey($question->fabric_entity_id)->value('lock_version');
                $decision = new Decision($by, $why, $stands);
                $done[] = $yes ? $this->link($question, $decision) : $this->reject($question, $decision);
            }

            return $done;
        });
    }

    /** Two things somebody knows to be one. The first stays. */
    public function join(FabricEntity $stays, FabricEntity $goes, int $lockOfTheOther, Decision $decision): FabricEntityChange
    {
        return $this->decide((int) $stays->legal_entity_id, $stays->kind, function () use ($stays, $goes, $lockOfTheOther, $decision): FabricEntityChange {
            if ((int) $stays->id === (int) $goes->id) {
                throw new DecisionRefused('is_the_same');
            }

            // Whoever joins them the other way round at this moment waits, and does not wait for each other.
            FabricEntity::query()->whereKey([$stays->id, $goes->id])->orderBy('id')->lockForUpdate()->get();
            [$one, $other] = [$this->locked((int) $stays->id, $stays, $decision->lock), $this->locked((int) $goes->id, $stays, $lockOfTheOther)];

            return $this->putTogether($one, $other, null, FabricEntityChange::JOIN, $decision, []);
        });
    }

    /**
     * Some keys of a thing are something else: they become a thing of their own, and no rule puts them back.
     *
     * @param  list<int>  $links
     */
    public function split(FabricEntity $thing, array $links, Decision $decision): FabricEntityChange
    {
        return $this->decide((int) $thing->legal_entity_id, $thing->kind, function () use ($thing, $links, $decision): FabricEntityChange {
            $thing = $this->locked((int) $thing->id, $thing, $decision->lock);
            $all = Hands::rows("fabric_entity_id = ? and state = 'linked'", [$thing->id]);
            $goes = array_values(array_filter($all, static fn (object $row): bool => in_array((int) $row->id, $links, true)));
            $stays = array_values(array_filter($all, static fn (object $row): bool => ! in_array((int) $row->id, $links, true)));

            if ($goes === [] || $stays === [] || count($goes) !== count(array_unique($links))) {
                throw new DecisionRefused('not_these_links');
            }

            $new = FabricEntity::query()->create(['legal_entity_id' => $thing->legal_entity_id, 'kind' => $thing->kind, 'name' => $thing->name]);
            Hands::end(Hands::ids($goes));
            $begun = Hands::begin(array_map(static fn (object $row): array => ['fabric_entity_id' => $new->id, ...Hands::byHand()] + (array) $row, $goes), $decision->by, $decision->why);
            $before = self::refusalsOf((int) $thing->id, $goes);
            $begun = [...$begun, ...$this->keepApart($goes, $stays, (int) $thing->id, $decision)];
            Hands::moved((int) $thing->id);

            return Hands::remember((int) $thing->legal_entity_id, $thing->kind, (int) $thing->id, (int) $new->id, FabricEntityChange::SPLIT, [...Hands::ids($goes), ...$before], $begun, $decision->why, $decision->by);
        });
    }

    /**
     * Takes a decision back: the links it ended hold again, those it began do not. Where something was decided on top of
     * it, that goes first. Where no question between the two is open again, it is taken back as "they are not one", or a
     * rule would do it. What a rule hung on the thing since, because of what leaves it, leaves with it.
     */
    public function undo(FabricEntityChange $change, Decision $decision): FabricEntityChange
    {
        return $this->decide((int) $change->legal_entity_id, $change->kind, function () use ($change, $decision): FabricEntityChange {
            $change = FabricEntityChange::query()->whereKey($change->id)->lockForUpdate()->firstOrFail();

            if ($change->act === FabricEntityChange::UNDO || $change->undone_by_id !== null) {
                throw new DecisionRefused('undone_already', 409);
            }

            $things = FabricEntity::query()->whereKey(array_filter([$change->fabric_entity_id, $change->other_entity_id]))->orderBy('id')->lockForUpdate()->get()->keyBy('id');

            if ((int) $things[$change->fabric_entity_id]->lock_version !== $decision->lock) {
                throw new DecisionRefused('changed_meanwhile', 409);
            }

            $began = self::byNumber($change->begun);
            $firm = array_filter($began, static fn (object $row): bool => $row->state !== FabricEntityLink::PROPOSED);

            // Links in the hands of a later decision are ended, and those that came to the thing since are nobody's to move here.
            if (array_any($firm, static fn (object $row): bool => $row->valid_to !== null)) {
                throw new DecisionRefused('decided_on_since', 409);
            }

            $was = self::byNumber($change->ended);
            $since = $change->act === FabricEntityChange::SPLIT || $change->other_entity_id === null ? [] : self::hungSince($change, $was);
            Hands::end(array_map(static fn (object $row): int => (int) $row->id, array_filter($began, static fn (object $row): bool => $row->valid_to === null)), FabricEntityLink::UNDONE);

            if ($change->act === FabricEntityChange::SPLIT) {
                DB::table('fabric_entities')->where('legal_entity_id', $change->legal_entity_id)->where('id', $change->other_entity_id)->update(['state' => FabricEntity::JOINED, 'joined_into_id' => $change->fabric_entity_id, 'updated_at' => now()]);
            } elseif ($change->other_entity_id !== null) {
                DB::table('fabric_entities')->where('legal_entity_id', $change->legal_entity_id)->where('id', $change->other_entity_id)->update(['state' => FabricEntity::STANDS, 'joined_into_id' => null, 'updated_at' => now()]);
                self::comeAlong((int) $change->legal_entity_id, (int) $change->other_entity_id);
            }

            $isFirm = static fn (object $row): bool => $row->state !== FabricEntityLink::PROPOSED;
            $plain = static fn (object $row): array => (array) $row;
            Hands::end(Hands::ids($since));
            $begun = Hands::begin([...array_map($plain, array_values(array_filter($was, $isFirm))), ...array_map(static fn (object $row): array => ['fabric_entity_id' => $change->other_entity_id] + (array) $row, $since)], null, null);

            if ($change->made_by === null || ($change->act === FabricEntityChange::JOIN && ! self::isAskedAgain($change, $was))) {
                $begun = [...$begun, ...$this->keepApart([...array_values(array_filter($was, $isFirm)), ...$since], Hands::rows("fabric_entity_id = ? and state = 'linked'", [$change->fabric_entity_id]), $change->fabric_entity_id, $decision)];
            }

            if ($change->made_by !== null) {
                $begun = [...$begun, ...Hands::askAgain(array_map($plain, array_values(array_filter($was, static fn (object $row): bool => ! $isFirm($row)))))];
            }

            foreach ($things as $thing) {
                Hands::moved((int) $thing->id);
            }

            $undone = Hands::remember((int) $change->legal_entity_id, $change->kind, $change->fabric_entity_id, $change->other_entity_id, FabricEntityChange::UNDO, [...$change->begun, ...Hands::ids($since)], $begun, $decision->why, $decision->by);
            $change->forceFill(['undone_by_id' => $undone->id])->save();

            return $undone;
        });
    }

    /** @param  list<int>  $settled */
    private function putTogether(FabricEntity $stays, ?FabricEntity $goes, ?object $asked, string $act, Decision $decision, array $settled): FabricEntityChange
    {
        $how = $asked === null ? Hands::byHand() : ['way' => $asked->way, 'rule' => $asked->rule, 'rule_version' => $asked->rule_version, 'sureness' => $asked->sureness, 'evidence' => $asked->evidence, 'against' => $asked->against];
        [$company, $kind] = [(int) $stays->legal_entity_id, $stays->kind];
        // Whoever says they are one takes back that they are two.
        $refused = $this->refusalsBetween($stays, $goes, $asked);
        Hands::end($refused);

        if ($goes !== null) {
            return Hands::join($company, $kind, (int) $goes->id, (int) $stays->id, $how, $act, $decision->why, $decision->by, [...$settled, ...$refused]);
        }

        // A key of the mirror nothing hangs on yet.
        Hands::end($settled);
        $begun = Hands::begin([['fabric_entity_id' => $stays->id, 'state' => FabricEntityLink::LINKED, 'told' => '{}', ...$how] + (array) $asked], $decision->by, $decision->why);
        $ended = [...$settled, ...$refused, ...Hands::settle((int) $stays->id)];
        Hands::moved((int) $stays->id);

        return Hands::remember($company, $kind, (int) $stays->id, null, $act, $ended, $begun, $decision->why, $decision->by);
    }

    /** They are two, by whichever key of the other it is asked. */
    private function refuse(object $row, FabricEntity $thing, ?FabricEntity $other, Decision $decision): FabricEntityChange
    {
        $beside = $other === null ? [] : array_values(array_filter(Hands::rows("fabric_entity_id = ? and state = 'linked'", [$other->id]), static fn (object $one): bool => $one->origin !== $row->origin || $one->key !== $row->key));
        $before = self::refusalsOf((int) $thing->id, [$row, ...$beside]);
        Hands::end([(int) $row->id, ...$before]);
        $told = Hands::toldBy(Hands::rows("fabric_entity_id = ? and state = 'linked'", [$thing->id]));
        $as = ['fabric_entity_id' => $thing->id, 'state' => FabricEntityLink::REJECTED, 'told' => $told] + array_intersect_key((array) $row, array_flip(['way', 'rule', 'rule_version', 'sureness', 'evidence', 'against']));
        $begun = Hands::begin([$as + (array) $row, ...array_map(static fn (object $one): array => $as + (array) $one, $beside)], $decision->by, $decision->why);
        Hands::moved((int) $thing->id);

        return Hands::remember((int) $thing->legal_entity_id, $thing->kind, (int) $thing->id, null, FabricEntityChange::REJECT, [(int) $row->id, ...$before], $begun, $decision->why, $decision->by);
    }

    /**
     * None of these is one of those, whatever a rule finds.
     *
     * @param  list<object>  $these
     * @param  list<object>  $those
     * @return list<int>
     */
    private function keepApart(array $these, array $those, int $from, Decision $decision): array
    {
        $told = Hands::toldBy($those);
        Hands::end(self::refusalsOf($from, $these));

        return Hands::begin(array_map(static fn (object $row): array => ['fabric_entity_id' => $from, 'state' => FabricEntityLink::REJECTED, 'told' => $told, ...Hands::byHand()] + (array) $row, $these), $decision->by, $decision->why);
    }

    /**
     * @param  list<object>  $these
     * @return list<int> refusals of these keys that stand at a thing already
     */
    private static function refusalsOf(int $thing, array $these): array
    {
        return array_merge([], ...array_map(static fn (object $row): array => Hands::ids(Hands::rows("fabric_entity_id = ? and origin = ? and key = ? and state = 'rejected'", [$thing, $row->origin, $row->key])), $these));
    }

    /** @return list<int> refusals that say these two are two */
    private function refusalsBetween(FabricEntity $stays, ?FabricEntity $goes, ?object $asked): array
    {
        $ours = Hands::rows("fabric_entity_id = ? and state = 'linked'", [$stays->id]);
        $theirs = $goes === null ? array_filter([$asked]) : Hands::rows("fabric_entity_id = ? and state = 'linked'", [$goes->id]);
        $refs = static fn (array $rows): string => json_encode(array_values(array_map(static fn (object $row): string => $row->origin.'|'.$row->key, $rows)), JSON_THROW_ON_ERROR);

        return Hands::ids(DB::select(<<<'SQL'
            with ours as (select jsonb_array_elements_text(?::jsonb) as ref), theirs as (select jsonb_array_elements_text(?::jsonb) as ref)
            select r.id from fabric_entity_links r where r.legal_entity_id = ? and r.kind = ? and r.state = 'rejected' and r.valid_to is null and (
                (r.origin || '|' || r.key in (select ref from ours) and exists (select 1 from theirs t where jsonb_exists(r.told, t.ref)))
                or (r.origin || '|' || r.key in (select ref from theirs) and exists (select 1 from ours o where jsonb_exists(r.told, o.ref))))
            SQL, [$refs($ours), $refs($theirs), $stays->legal_entity_id, $stays->kind]));
    }

    /**
     * The question as it stands now, the thing it hangs on and the one its key hangs on already.
     *
     * @return array{object, FabricEntity, ?FabricEntity}
     */
    private function asked(FabricEntityLink $question, Decision $decision): array
    {
        // The second of two waits here, and finds it answered.
        $row = DB::selectOne('select * from fabric_entity_links where id = ? and legal_entity_id = ? for update', [$question->id, $question->legal_entity_id]);

        if ($row === null || $row->state !== FabricEntityLink::PROPOSED || $row->valid_to !== null) {
            throw new DecisionRefused('answered_already', 409);
        }

        $held = DB::table('fabric_entity_links')->where('legal_entity_id', $row->legal_entity_id)->where('kind', $row->kind)->where('origin', $row->origin)->where('key', $row->key)
            ->where('state', FabricEntityLink::LINKED)->whereNull('valid_to')->value('fabric_entity_id');
        FabricEntity::query()->whereKey(array_filter([$row->fabric_entity_id, $held]))->orderBy('id')->lockForUpdate()->get();
        $thing = $this->locked((int) $row->fabric_entity_id, $question, $decision->lock);

        return [$row, $thing, $held === null || (int) $held === (int) $thing->id ? null : $this->locked((int) $held, $question)];
    }

    private function locked(int $id, FabricEntity|FabricEntityLink $of, ?int $asRead = null): FabricEntity
    {
        $thing = FabricEntity::query()->where('legal_entity_id', $of->legal_entity_id)->where('kind', $of->kind)->whereKey($id)->lockForUpdate()->first();

        if ($thing === null || $thing->state !== FabricEntity::STANDS || ($asRead !== null && $thing->lock_version !== $asRead)) {
            throw new DecisionRefused('changed_meanwhile', 409);
        }

        return $thing;
    }

    /** @param  Closure(): FabricEntityChange  $work */
    private function decide(int|string $company, string $kind, Closure $work): FabricEntityChange
    {
        return Turn::orRefused(fn (): FabricEntityChange => DB::transaction(function () use ($company, $kind, $work): FabricEntityChange {
            Turn::forAPerson((int) $company, $kind);
            $change = $work();
            // What a person typed stands with the change and is not repeated on the trail.
            $this->trail->log('enterprise.identity.'.$change->act, $change, [], ['legal_entity_id' => (int) $company, 'kind' => $kind, 'thing' => $change->fabric_entity_id, 'other' => $change->other_entity_id], $change->madeBy()->first());
            IdentityChanged::dispatch((int) $company, $kind, array_values(array_filter([$change->fabric_entity_id, $change->other_entity_id])), (int) $change->id);

            return $change;
        }));
    }

    /**
     * What a rule hung on a thing after another one had gone into it, by what that one had brought along and by nothing
     * else. The things that came that way go with it.
     *
     * @param  list<object>  $was  the links the change ended
     * @return list<object>
     */
    private static function hungSince(FabricEntityChange $change, array $was): array
    {
        $ref = static fn (object $row): string => $row->origin.'|'.$row->key;
        $leaves = array_fill_keys(array_map($ref, array_filter($was, static fn (object $row): bool => $row->state === FabricEntityLink::LINKED && (int) $row->fabric_entity_id === $change->other_entity_id)), true);
        $new = array_filter(Hands::rows("fabric_entity_id = ? and state = 'linked'", [$change->fabric_entity_id]), static fn (object $row): bool => ! in_array((int) $row->id, $change->begun, true));
        [$late, $old] = [array_filter($new, static fn (object $row): bool => $row->decided_by === null && (int) $row->id > max([0, ...$change->begun])), []];

        foreach ($new as $at => $row) {
            isset($late[$at]) || $old[$ref($row)] = true;
        }

        $by = [];

        // What one was found by is written with either of the two.
        foreach ($late as $row) {
            foreach (array_keys((array) json_decode($row->told, true)) as $other) {
                $by[$ref($row)][$other] = $by[$other][$ref($row)] = true;
            }
        }

        $reach = static function (array $from) use ($by): array {
            for ($next = $from; $next !== [];) {
                $next = array_diff_key(array_replace([], ...array_values(array_intersect_key($by, $next))), $from);
                $from += $next;
            }

            return $from;
        };
        $stays = $reach($old);
        $goes = array_diff_key($reach($leaves), $stays);
        $since = array_values(array_filter($late, static fn (object $row): bool => isset($goes[$ref($row)])));
        $ids = '{'.implode(',', Hands::ids($since)).'}';
        DB::update(<<<'SQL'
            update fabric_entities e set joined_into_id = ? from fabric_entity_changes c
            where c.legal_entity_id = ? and c.fabric_entity_id = ? and c.id > ? and c.act = 'join' and c.made_by is null and c.undone_by_id is null and e.id = c.other_entity_id and e.legal_entity_id = c.legal_entity_id and e.state = 'joined'
                and exists (select 1 from jsonb_array_elements_text(c.begun) b where b::bigint = any(?::bigint[]))
            SQL, [$change->other_entity_id, $change->legal_entity_id, $change->fabric_entity_id, $change->id, $ids]);

        return $since;
    }

    /**
     * Whether taking it back opens a question between the two again.
     *
     * @param  list<object>  $was
     */
    private static function isAskedAgain(FabricEntityChange $change, array $was): bool
    {
        $theirs = array_map(static fn (object $row): string => $row->origin.'|'.$row->key, array_filter($was, static fn (object $row): bool => $row->state === FabricEntityLink::LINKED));

        return array_any($was, static fn (object $row): bool => $row->state === FabricEntityLink::PROPOSED && ((int) $row->fabric_entity_id === $change->fabric_entity_id
            ? in_array($row->origin.'|'.$row->key, $theirs, true)
            : Hands::rows("fabric_entity_id = ? and origin = ? and key = ? and state = 'linked'", [$change->fabric_entity_id, $row->origin, $row->key]) !== []));
    }

    /** What had become part of a thing before it went into another one is part of it again. */
    private static function comeAlong(int $company, int $thing): void
    {
        DB::update(<<<'SQL'
            with recursive its (id) as (
                select c.other_entity_id from fabric_entity_changes c where c.legal_entity_id = ? and c.fabric_entity_id = ? and c.other_entity_id is not null and ((c.act in ('join', 'link') and c.undone_by_id is null) or (c.act = 'split' and c.undone_by_id is not null))
                union select c.other_entity_id from its join fabric_entity_changes c on c.fabric_entity_id = its.id and c.other_entity_id is not null and ((c.act in ('join', 'link') and c.undone_by_id is null) or (c.act = 'split' and c.undone_by_id is not null))
            )
            update fabric_entities e set joined_into_id = ? from its where e.id = its.id and e.legal_entity_id = ? and e.state = 'joined' and e.id <> ?
            SQL, [$company, $thing, $thing, $company, $thing]);
    }

    /**
     * @param  list<int>  $ids
     * @return list<object>
     */
    private static function byNumber(array $ids): array
    {
        return Hands::rows('id = any(?::bigint[])', ['{'.implode(',', $ids).'}'], standing: false);
    }
}
