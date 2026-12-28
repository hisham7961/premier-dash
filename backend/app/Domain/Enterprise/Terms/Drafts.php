<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\AuditLogger;
use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Approvals\ApprovalDigest;
use App\Domain\Approvals\ApprovalGate;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Approvals\DecisionRule;
use App\Domain\Approvals\HearsWhenDropped;
use App\Domain\Approvals\HoldsItsRecord;
use App\Domain\Approvals\NamesWhoPrepared;
use App\Domain\Approvals\ToldOnlyToSome;
use App\Domain\Enterprise\Contracts\ProposesTerms;
use App\Domain\Enterprise\Terms\Reading\ByRules;
use App\Domain\Enterprise\Terms\Reading\Numbers;
use App\Domain\Enterprise\Terms\Reading\Passaged;
use App\Domain\Enterprise\Terms\Reading\Place;
use App\Domain\Enterprise\Terms\Reading\Proposal;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Legal\Workspace\ContractReading;
use App\Models\Approval;
use App\Models\ConnectSource;
use App\Models\EnterpriseTerm;
use App\Models\FabricEntity;
use App\Models\LegalDocument;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * From a passage of a contract to a term that counts. What rules or a model find is a draft with its passage beside it, and
 * nothing is worked out from it. A person says what the passage leaves open, and somebody who wrote none of it and may open
 * the contract verifies it. A newer one takes the place of an older one from its first day; the older keeps its own days.
 */
final readonly class Drafts implements DecisionRule, HearsWhenDropped, HoldsItsRecord, NamesWhoPrepared, ToldOnlyToSome
{
    public function __construct(private ApprovalGate $gate, private AuditLogger $trail, private EntityClock $clock, private ContractReading $contracts, private PriceTable $table) {}

    /** Why nothing is read out of this contract, or null where it can be. */
    public function whyNot(LegalDocument $paper): ?string
    {
        return $this->contracts->refusal($paper);
    }

    /**
     * Reads a contract for what it promises. Read twice, a clause is the draft it was, with everything a person said of it.
     *
     * @return array{made: int, known: int, thrown_away: int, by_model: bool}
     */
    public function read(LegalEntity $company, LegalDocument $paper, User $by): array
    {
        $why = $this->whyNot($paper);
        $why === null || throw new NotAgreed([$why]);
        $reading = $paper->latestExtraction;
        $reading?->text !== null || throw new NotAgreed([ContractReading::NOT_READ]);
        $places = Passaged::of($reading);
        $model = app()->bound(ProposesTerms::class) ? app(ProposesTerms::class) : null;
        [$said, $thrown] = $model === null || $model->whyNot($company, $paper) !== null ? [null, 0] : self::proven($places, $model->propose($company, array_map(static fn (Place $one): array => ['at' => $one->at, 'words' => $one->words], $places)));

        return DB::transaction(function () use ($company, $paper, $reading, $by, $places, $said, $thrown): array {
            DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', ['enterprise_terms_of_a_paper', $paper->id]);
            $known = EnterpriseTerm::query()->where('legal_document_id', $paper->id)->pluck('id', 'clause_key')->all();
            [$made, $met, $times] = [0, 0, []];

            foreach ([[EnterpriseTerm::BY_RULES, ByRules::read($places, FigureNow::currencyOf($company))], [EnterpriseTerm::BY_MODEL, $said ?? []]] as [$how, $proposals]) {
                $seen = [];

                foreach ($proposals as $one) {
                    $at = $one->key(0);
                    $key = $one->key($seen[$at] = ($seen[$at] ?? 0) + 1);

                    if (isset($known[$key])) {
                        // The rules and a model that find the same clause found one thing.
                        $met += isset($times[$key]) ? 0 : 1;

                        continue;
                    }

                    $known[$key] = $times[$key] = true;
                    $made++;
                    EnterpriseTerm::query()->create([
                        'legal_entity_id' => $company->id, 'legal_document_id' => $paper->id, 'legal_document_extraction_id' => $reading->id, ...$one->place->columns(), 'clause_key' => $key, 'kind' => $one->kind, 'body' => (object) $one->body,
                        'holds_from' => $one->from, 'holds_to' => $one->to, 'notice_days' => $one->noticeDays, 'claim_days' => $one->claimDays, 'read_how' => $how, 'read_by' => $by->id, 'writers' => [(int) $by->id],
                    ]);
                }
            }

            $this->trail->log('enterprise.term.read', $paper, [], ['legal_entity_id' => (int) $company->id, 'made' => $made, 'known' => $met], $by);

            return ['made' => $made, 'known' => $met, 'thrown_away' => $thrown, 'by_model' => $said !== null];
        });
    }

    /** One that rules did not see: a person says of which passage it is, and what kind. */
    public function write(LegalEntity $company, LegalDocument $paper, int $at, string $kind, User $by): EnterpriseTerm
    {
        $why = $this->whyNot($paper);
        $why === null || throw new NotAgreed([$why]);
        $place = array_find(Passaged::of($paper->latestExtraction), static fn (Place $one): bool => $one->at === $at) ?? throw new NotAgreed(['no_such_passage']);

        return DB::transaction(function () use ($company, $paper, $place, $kind, $by): EnterpriseTerm {
            DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', ['enterprise_terms_of_a_paper', $paper->id]);
            $nth = 1;

            while (($there = EnterpriseTerm::query()->where('legal_document_id', $paper->id)->where('clause_key', Proposal::keyOf($kind, $place->words, $nth))->first()) !== null) {
                // The same words further down are another clause; at the same place it is the one that is there.
                $there->passage_at === $place->at && $there->legal_document_extraction_id === $paper->latestExtraction->id && throw new NotAgreed(['stands_already']);
                $nth++;
            }

            $term = EnterpriseTerm::query()->create([
                'legal_entity_id' => $company->id, 'legal_document_id' => $paper->id, 'legal_document_extraction_id' => $paper->latestExtraction->id, ...$place->columns(), 'clause_key' => Proposal::keyOf($kind, $place->words, $nth), 'kind' => $kind, 'body' => (object) [],
                'read_how' => EnterpriseTerm::BY_PERSON, 'read_by' => $by->id, 'writers' => [(int) $by->id],
            ])->refresh();
            $this->trail->log('enterprise.term.written', $term, [], self::named($term), $by);

            return $term;
        });
    }

    /**
     * What a person says of a draft.
     *
     * @param  array{body: array<string, mixed>, supplier: int|string|null, source: ?int, service: ?string, partner: ?string, owes: ?string, from: ?string, to: ?string, notice_days: ?int, claim_days: ?int, replaces: ?int, table: ?int}  $said  `table` is a list of prices brought in; without it the one that was taken stays
     */
    public function change(EnterpriseTerm $term, array $said, int $seen, User $by): EnterpriseTerm
    {
        return DB::transaction(function () use ($term, $said, $seen, $by): EnterpriseTerm {
            $held = $this->draft($term, $seen);
            [$body, $wrong] = Body::clean($held->kind, $said['body']);
            $company = (int) $held->legal_entity_id;
            // Whoever may not see who the books buy from cannot name one of them, and leaves the one that is there.
            $isOfBooks = is_string($said['supplier']);
            $inBooks = ! $isOfBooks ? null : ($by->hasPermission(Permissions::PURCHASES_VIEW) || $said['supplier'] === $held->supplier_key ? SuppliersInTheBooks::nameOf($company, $said['supplier']) : null);
            $its = static fn (string $what, bool $isThere): array => $isThere ? [] : [$what];
            // One that this person is not told of stays as somebody else said it.
            $replaces = $said['replaces'] ?? ($held->replaces === null || Terms::opens($held->replaces->paper, $by) ? null : $held->replaces_id);
            $problems = [
                ...$wrong,
                ...$its('no_such_supplier', $said['supplier'] === null || $inBooks !== null || FabricEntity::query()->where('legal_entity_id', $company)->where('kind', 'supplier')->whereNull('joined_into_id')->whereKey((int) $said['supplier'])->exists()),
                ...$its('no_such_source', $said['source'] === null || ConnectSource::query()->where('legal_entity_id', $company)->whereKey($said['source'])->exists()),
                ...$its('one_partner', $said['supplier'] === null || $said['source'] === null),
                ...$its('no_such_article', self::articlesAreThere($company, [...$body['articles'] ?? [], ...$body['not_articles'] ?? []])),
                ...$its('ends_before_it_begins', $said['to'] === null || ($said['from'] !== null && $said['to'] >= $said['from'])),
                ...$its('no_such_term', $replaces === null || $replaces === $held->replaces_id || $this->mayTakeThePlaceOf($held, $replaces, $by)),
            ];
            $problems === [] || throw new NotAgreed($problems);
            $held->update([
                'body' => (object) $body, 'fabric_entity_id' => $isOfBooks ? null : $said['supplier'], 'supplier_key' => $isOfBooks ? $said['supplier'] : null, 'connect_source_id' => $said['source'], 'service_key' => $said['source'] === null ? null : $said['service'], 'partner' => $inBooks ?? ($said['supplier'] === null && $said['source'] === null ? $said['partner'] : null),
                'owes' => $said['owes'], 'holds_from' => $said['from'], 'holds_to' => $said['to'], 'notice_days' => $said['notice_days'], 'claim_days' => $said['claim_days'], 'replaces_id' => $replaces,
                'writers' => array_values(array_unique([...array_map(intval(...), $held->writers), (int) $by->id])), 'changed_by' => $by->id, 'changed_at' => now(), 'lock_version' => $held->lock_version + 1, 'approval_id' => null,
            ]);
            $said['table'] === null || $this->table->takeFrom($held, $said['table']);
            $this->trail->log('enterprise.term.changed', $held, [], self::named($held), $by);

            return $held;
        });
    }

    /** It is no promise, or one nobody needs here. Read again it stays away. */
    public function drop(EnterpriseTerm $term, int $seen, User $by): EnterpriseTerm
    {
        return DB::transaction(function () use ($term, $seen, $by): EnterpriseTerm {
            $held = $this->draft($term, $seen);
            $held->update(['state' => EnterpriseTerm::DROPPED, 'changed_by' => $by->id, 'changed_at' => now(), 'lock_version' => $held->lock_version + 1]);
            $this->trail->log('enterprise.term.dropped', $held, [], self::named($held), $by);

            return $held;
        });
    }

    /** Taken up again after it was put away. */
    public function takeUp(EnterpriseTerm $term, User $by): EnterpriseTerm
    {
        return DB::transaction(function () use ($term, $by): EnterpriseTerm {
            $held = EnterpriseTerm::query()->lockForUpdate()->findOrFail($term->id);
            $held->state === EnterpriseTerm::DROPPED || throw new NotAgreed(['not_a_draft']);
            $held->update(['state' => EnterpriseTerm::DRAFT, 'changed_by' => $by->id, 'changed_at' => now(), 'lock_version' => $held->lock_version + 1]);
            $this->trail->log('enterprise.term.taken_up', $held, [], self::named($held), $by);

            return $held;
        });
    }

    /** Asks somebody else to hold it against its passage. */
    public function ask(EnterpriseTerm $term, int $seen, User $by): EnterpriseTerm
    {
        return DB::transaction(function () use ($term, $seen, $by): EnterpriseTerm {
            $held = $this->draft($term, $seen);
            $lacks = self::lacks($held);
            $lacks === [] || throw new NotAgreed(array_map(static fn (string $one): string => 'lacks_'.$one, $lacks));
            Passaged::wordsOf($held) !== null || throw new NotAgreed(['passage_is_gone']);
            $this->inTheWay($held, $by);
            [$request, $problems] = $this->gate->request(
                ApprovalOperation::ENTERPRISE_TERM_VERIFY, $by, self::asked($held), legalEntityId: (int) $held->legal_entity_id, subjectType: EnterpriseTerm::class, subjectId: (int) $held->id, subjectVersion: (string) $held->lock_version,
            );
            $request === null && throw new NotAgreed($problems);
            $held->update(['approval_id' => $request->id]);

            return $held;
        });
    }

    /** One that holds ends on a day a person names. Nothing takes its place by that, and what it said of the days before stays. */
    public function end(LegalEntity $company, EnterpriseTerm $term, string $lastDay, User $by): EnterpriseTerm
    {
        return DB::transaction(function () use ($company, $term, $lastDay, $by): EnterpriseTerm {
            self::takeTurns((int) $company->id);
            $held = EnterpriseTerm::query()->lockForUpdate()->findOrFail($term->id);
            $held->state === EnterpriseTerm::VERIFIED || throw new NotAgreed(['not_in_force']);
            $lastDay >= $held->holds_from->toDateString() || throw new NotAgreed(['ends_before_it_begins']);
            $held->holds_to === null || $lastDay <= $held->holds_to->toDateString() || throw new NotAgreed(['ends_already']);
            $lastDay <= $this->clock->today($company)->addYears(10)->toDateString() || throw new NotAgreed(['wrong_day']);
            $held->update(['state' => EnterpriseTerm::ENDED, 'holds_to' => $lastDay, 'ended_by' => $by->id, 'ended_at' => now(), 'lock_version' => $held->lock_version + 1]);
            $this->trail->log('enterprise.term.ended', $held, [], [...self::named($held), 'last_day' => $lastDay], $by);

            return $held;
        });
    }

    /** @return list<string> what somebody still has to say before it can be verified */
    public static function lacks(EnterpriseTerm $term): array
    {
        return [
            ...Body::missing($term->kind, $term->body), ...($term->owes === null ? ['owes'] : []), ...($term->holds_from === null ? ['holds_from'] : []),
            ...($term->fabric_entity_id === null && $term->connect_source_id === null && trim((string) $term->partner) === '' ? ['partner'] : []),
            ...($term->kind === EnterpriseTerm::SERVICE && $term->connect_source_id !== null && $term->service_key === null ? ['service'] : []),
            ...($term->kind === EnterpriseTerm::PRICE_LIST && PriceTable::count($term) === 0 ? ['table'] : []),
        ];
    }

    /** @return list<string>|null its numbers that its own passage does not say; null where the passage can no longer be read */
    public static function notInThePassage(EnterpriseTerm $term): ?array
    {
        $words = Passaged::wordsOf($term);

        return $words === null ? null : Numbers::in($words)->without(Body::numbers($term->body));
    }

    /**
     * What was asked and counts for anything. A request is read by more people than a contract, so it names no partner, no
     * number and no word of it: the hash says whether anything of it moved.
     *
     * @return array<string, mixed>
     */
    public static function asked(EnterpriseTerm $term): array
    {
        return ['term' => (int) $term->id, 'version' => $term->lock_version, 'words' => hash('sha256', json_encode([
            $term->kind, $term->body, $term->legal_document_id, $term->legal_document_extraction_id, $term->passage_at, trim($term->passage_sha256), $term->fabric_entity_id, $term->supplier_key, $term->connect_source_id, $term->service_key, $term->partner, $term->owes,
            $term->holds_from?->toDateString(), $term->holds_to?->toDateString(), $term->notice_days, $term->claim_days, $term->replaces_id, PriceTable::markOf($term),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE))];
    }

    public function entrusts(Approval $request, User $by): bool
    {
        return false;
    }

    public function preparers(Approval $request): array
    {
        return array_map(intval(...), self::behind($request)?->writers ?? []);
    }

    public function isKeptFrom(Approval $request, User $reader): bool
    {
        $term = self::behind($request);

        return $term !== null && ! Terms::opens($term->paper, $reader);
    }

    public function objections(Approval $request, User $by, string $decision): array
    {
        $term = self::behind($request);

        return match (true) {
            $term === null || ! CompanyAuthority::holdsForEntity($by, Permissions::ENTERPRISE_KEEP_TERMS, (int) $request->legal_entity_id) || ! Terms::opens($term->paper, $by) => ['not_permitted'],
            $decision === Approval::APPROVED && (! $term->isDraft() || $term->approval_id !== (int) $request->id || ! ApprovalDigest::matches(self::asked($term), (string) $request->payload_digest) || Passaged::wordsOf($term) === null || Terms::inTheWayOf($term, $term->holds_from->toDateString()) !== null || ! self::beginsAfter($term)) => ['state_moved'],
            default => [],
        };
    }

    public function hold(Approval $request): void
    {
        self::takeTurns((int) $request->legal_entity_id);
        self::behind($request, true);
    }

    public function changedSince(Approval $request, User $by, string $act): array
    {
        return $act === Approval::APPROVED ? $this->objections($request, $by, $act) : [];
    }

    public function decided(Approval $decided, User $by): void
    {
        $term = self::behind($decided, true);

        if ($term === null) {
            return;
        }

        if ($decided->isApproved()) {
            // The one before keeps its days up to the day this one begins, also where it had a last day of its own.
            $before = $term->replaces_id === null ? null : EnterpriseTerm::query()->withoutGlobalScopes()->lockForUpdate()->find($term->replaces_id);
            $lastDay = $term->holds_from->subDay();
            $before?->update(['state' => EnterpriseTerm::REPLACED, 'holds_to' => $before->holds_to === null ? $lastDay : $before->holds_to->min($lastDay), 'lock_version' => $before->lock_version + 1]);
            $this->gate->consume(ApprovalOperation::ENTERPRISE_TERM_VERIFY, (int) $decided->id, $by, (array) $decided->payload, 'enterprise_term:'.$term->id);
            $term->update(['state' => EnterpriseTerm::VERIFIED, 'verified_by' => $by->id, 'verified_at' => now()]);
        } else {
            $term->update(['approval_id' => null]);
        }

        $this->trail->log($decided->isApproved() ? 'enterprise.term.verified' : 'enterprise.term.refused', $term, [], self::named($term), $by);
    }

    public function dropped(Approval $request, ?User $by): void
    {
        $term = self::behind($request, true);

        if ($term?->isDraft() === true && $term->approval_id === (int) $request->id) {
            $term->update(['approval_id' => null]);
            $this->trail->log('enterprise.term.withdrawn', $term, [], self::named($term), $by);
        }
    }

    /**
     * Only what the sentence it names really says is kept of what a model answered.
     *
     * @param  list<Place>  $places
     * @param  list<array{at: int, kind: string, body: array<string, mixed>}>  $said
     * @return array{0: list<Proposal>, 1: int}
     */
    private static function proven(array $places, array $said): array
    {
        $kept = [];

        foreach ($said as $one) {
            $place = array_find($places, static fn (Place $its): bool => $its->at === ($one['at'] ?? null));

            if ($place === null || ! in_array($one['kind'] ?? null, EnterpriseTerm::KINDS, true) || ! is_array($one['body'] ?? null)) {
                continue;
            }

            [$body, $wrong] = Body::clean($one['kind'], $one['body']);

            if ($wrong === [] && Numbers::in($place->words)->without(Body::numbers($body)) === []) {
                $kept[] = new Proposal($one['kind'], $body, $place);
            }
        }

        return [$kept, count($said) - count($kept)];
    }

    private function draft(EnterpriseTerm $term, int $seen): EnterpriseTerm
    {
        $held = EnterpriseTerm::query()->lockForUpdate()->findOrFail($term->id);
        $held->isDraft() || throw new NotAgreed(['not_a_draft']);
        $held->lock_version === $seen || throw new NotAgreed(['changed_meanwhile']);
        $held->approval?->isPending() === true && throw new NotAgreed(['waits_for_an_answer']);

        return $held;
    }

    /** Of a term whose contract they may not open they are not told, and not that it is what stands in the way. */
    private function inTheWay(EnterpriseTerm $term, User $by): void
    {
        $other = Terms::inTheWayOf($term, $term->holds_from->toDateString());
        $which = $other === null ? (self::beginsAfter($term) ? null : 'begins_before_the_other') : 'says_the_same_days';
        $which === null || throw new NotAgreed([Terms::opens(($other ?? $term->replaces)->paper, $by) ? $which : 'not_for_you_to_ask']);
    }

    /** Two answers about terms of one company, and an end beside an answer, come one after the other. */
    private static function takeTurns(int $company): void
    {
        DB::statement('select pg_advisory_xact_lock(hashtext(?), ?)', ['enterprise_terms', $company]);
    }

    /** What takes the place of another begins after it did. */
    private static function beginsAfter(EnterpriseTerm $term): bool
    {
        $before = $term->replaces_id === null ? null : EnterpriseTerm::query()->withoutGlobalScopes()->find($term->replaces_id);

        return $before === null || ($before->state === EnterpriseTerm::VERIFIED && $before->holds_from->lessThan(CarbonImmutable::parse($term->holds_from->toDateString())));
    }

    private function mayTakeThePlaceOf(EnterpriseTerm $term, int $other, User $by): bool
    {
        $its = EnterpriseTerm::query()->where('legal_entity_id', $term->legal_entity_id)->where('kind', $term->kind)->where('state', EnterpriseTerm::VERIFIED)->whereKeyNot($term->id)->find($other);

        return $its !== null && Terms::opens($its->paper, $by);
    }

    /** @param  list<int>  $articles */
    private static function articlesAreThere(int $company, array $articles): bool
    {
        $articles = array_values(array_unique($articles));

        return $articles === [] || FabricEntity::query()->where('legal_entity_id', $company)->where('kind', 'product')->whereNull('joined_into_id')->whereKey($articles)->count() === count($articles);
    }

    private static function behind(Approval $request, bool $lock = false): ?EnterpriseTerm
    {
        return $request->legal_entity_id === null ? null : EnterpriseTerm::query()->withoutGlobalScopes()->where('legal_entity_id', $request->legal_entity_id)->when($lock, static fn (Builder $its): Builder => $its->lockForUpdate())->find($request->subject_id);
    }

    /** @return array<string, mixed> for the trail, which more people read than a contract */
    private static function named(EnterpriseTerm $term): array
    {
        return ['legal_entity_id' => (int) $term->legal_entity_id, 'paper' => (int) $term->legal_document_id, 'kind' => $term->kind, 'version' => $term->lock_version];
    }
}
