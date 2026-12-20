<?php

declare(strict_types=1);

namespace App\Domain\Legal\Obligations;

use App\Domain\Legal\SourceRegistry;
use App\Models\LegalObligation;
use App\Models\LegalObligationEvidence;
use App\Models\LegalSourceVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only thing that writes an obligation or its evidence.
 *
 * Every other class asks this one, for the same reason {@see SourceRegistry} exists:
 * the rules about what an obligation may say are not expressible in a controller, and a second writer
 * is a second place for them to be forgotten. The database holds the rules it can — thirteen CHECKs
 * and a trigger — and this holds the rest.
 *
 * ## What a re-run may and may not change
 *
 * {@see self::deriveOrRefresh} is called by a nightly scan, so it must be safe to call for ever. Three
 * rules make it so:
 *
 * 1. **A filed obligation is frozen.** Once its lifecycle reaches submitted, accepted, rejected,
 *    remedied or closed, the engine will not touch it — not its applicability, not its deadline, not
 *    its status. §9 requires that obligations "already filed under historical versions" be preserved,
 *    and an engine that refreshed a filed row against today's rule version would rewrite history to
 *    say the filing was made under a law that did not yet exist.
 * 2. **The engine owns the status only while nobody has picked the work up.** Applicability is a
 *    statement about law and facts and is always refreshed; compliance status is a statement about
 *    work, so once the lifecycle leaves `draft` the status belongs to whoever is doing it. A re-run
 *    that reset a reviewer's `under_review` back to `pending` every night would make the status
 *    useless.
 * 3. **An unchanged obligation is not written.** The derived columns are compared before saving, so a
 *    second run reports `unchanged` and leaves `updated_at` alone. That is what makes "scheduled
 *    evaluations are idempotent" checkable rather than asserted.
 *
 * ## Compliant is the one status this class will not set
 *
 * §9: "Compliant requires evidence and applicable approved rule coverage; pending approval is not
 * proof of fulfillment." The evidence half is the database's — a trigger refuses `compliant` on an
 * obligation with no evidence row — and the engine half is here: nothing derived ever sets
 * `compliant`. A machine that read the law and found it applies has established that something is
 * owed, not that it was done.
 */
final class ObligationRegistry
{
    /**
     * The columns a re-run may refresh on an obligation nobody has filed.
     *
     * Written out rather than inferred from the payload, so that adding a column to the table does
     * not silently add it to what a nightly job may overwrite.
     *
     * @var list<string>
     */
    private const REFRESHABLE = [
        'legal_rule_id',
        'recurrence',
        'period_start',
        'period_end',
        'applicability',
        'applicability_reason',
        'determined_rule_version_id',
        'due_on',
        'due_timezone',
        'due_basis',
        'due_rule_version_id',
    ];

    /**
     * Record what a rule says this entity owes, or refresh what was recorded before.
     *
     * The five identity columns — entity, jurisdiction, obligation key, period and trigger — are
     * §9's deduplication key, and the unique index over them is what makes this idempotent rather
     * than merely careful.
     *
     * @param  array<string, mixed>  $identity  the five identity columns
     * @param  array<string, mixed>  $derived  the columns a re-run may refresh
     * @param  array<string, mixed>  $onCreate  columns set once, at creation
     * @return array{0: LegalObligation|null, 1: list<string>, 2: string} the row, any problems, and
     *                                                                    what happened to it
     */
    public function deriveOrRefresh(array $identity, array $derived, array $onCreate = []): array
    {
        return DB::transaction(function () use ($identity, $derived, $onCreate): array {
            $existing = LegalObligation::query()
                ->where($identity)
                ->lockForUpdate()
                ->first();

            if (! $existing instanceof LegalObligation) {
                $obligation = new LegalObligation;
                $obligation->forceFill([...$identity, ...$derived, ...$onCreate]);
                $obligation->origin = LegalObligation::DERIVED;
                $obligation->determined_at = CarbonImmutable::now();
                $obligation->save();

                return [$obligation, [], 'recorded'];
            }

            if (in_array($existing->lifecycle_state, LegalObligation::FILED_STATES, true)) {
                // Frozen. The caller reports this as a skip and names the state, so a change in the
                // law against a filed obligation is visible rather than silently applied.
                return [$existing, ['already_filed:'.$existing->lifecycle_state], 'left_as_filed'];
            }

            $changes = [];

            foreach (self::REFRESHABLE as $column) {
                if (! array_key_exists($column, $derived)) {
                    continue;
                }

                if (! self::sameValue($existing->getAttribute($column), $derived[$column])) {
                    $changes[$column] = $derived[$column];
                }
            }

            // The status follows the law only while the work has not been picked up. After that it
            // is the reviewer's, and a nightly job that overwrote it would be reporting its own
            // opinion as theirs.
            if ($existing->lifecycle_state === LegalObligation::DRAFT
                && array_key_exists('compliance_status', $derived)
                && ! self::sameValue($existing->compliance_status, $derived['compliance_status'])) {
                $changes['compliance_status'] = $derived['compliance_status'];
            }

            if ($changes === []) {
                return [$existing, [], 'unchanged'];
            }

            $existing->forceFill([...$changes, 'determined_at' => CarbonImmutable::now()]);
            $existing->save();

            return [$existing, [], 'refreshed'];
        });
    }

    /**
     * Close an obligation, with the reason it is being closed.
     *
     * §9 asks for "reasons for closure", and the database holds that to its word:
     * `legal_obligations_closure_states_its_reason` refuses a closed obligation whose reason is
     * blank. So this is the only way to close one, and a caller with nothing to say cannot.
     *
     * Closing is not the same as discharging. A closed obligation may have been met, withdrawn,
     * superseded or decided never to have applied, and the compliance status is left exactly as it
     * was — there is no status this method sets, because "closed" says nothing about whether the
     * duty was performed, and writing `compliant` here would be the unevidenced clean bill §9
     * forbids.
     *
     * @return array{0: LegalObligation|null, 1: list<string>}
     */
    /**
     * Mark an obligation compliant, which only a person acting on evidence may do.
     *
     * §9: compliance "requires evidence and applicable approved rule coverage; pending approval is
     * not proof of fulfillment." Three things have to hold, and each is checked here with a reason
     * rather than left to the database trigger — a 500 from plpgsql tells the caller that something
     * is wrong and nothing about what:
     *
     * - the obligation must actually apply. An `unknown` applicability compliant would be a clean
     *   bill on a duty nobody has established exists;
     * - it must rest on a rule version, which `legal_obligations_compliant_rests_on_a_rule` also
     *   requires;
     * - at least one piece of evidence must exist, which the trigger requires too.
     *
     * The engine never calls this. Nothing derived is ever compliant.
     *
     * @return array{0: bool, 1: list<string>}
     */
    public function markCompliant(LegalObligation $obligation, ?User $by = null): array
    {
        if ($obligation->compliance_status === LegalObligation::COMPLIANT) {
            return [false, ['already_compliant']];
        }

        if ($obligation->applicability !== 'yes') {
            // Including `no`: an obligation that does not apply is not met, it is absent, and
            // `not_applicable` is the status that says so.
            return [false, ['compliance_needs_an_applicable_duty:'.(string) $obligation->applicability]];
        }

        // `legal_obligations_compliant_rests_on_a_rule` accepts either a rule version or a manual
        // origin, whose provenance stands in its place — and a manual obligation has no rule version
        // by definition. Requiring one here would have left every hand-recorded obligation
        // permanently non-compliant, with the API stricter than the database it is protecting.
        if ($obligation->determined_rule_version_id === null && $obligation->origin !== LegalObligation::MANUAL) {
            return [false, ['compliance_rests_on_a_rule_version_or_a_stated_provenance']];
        }

        if ($obligation->evidence()->count() === 0) {
            return [false, ['compliance_needs_evidence']];
        }

        $obligation->forceFill([
            'compliance_status' => LegalObligation::COMPLIANT,
            'owner_id' => $obligation->owner_id ?? $by?->id,
        ]);
        $obligation->save();

        return [true, []];
    }

    public function close(LegalObligation $obligation, string $reason, ?User $by = null): array
    {
        $reason = trim($reason);

        if ($reason === '') {
            return [null, ['closure_states_no_reason']];
        }

        if ($obligation->lifecycle_state === LegalObligation::CLOSED) {
            return [$obligation, ['already_closed']];
        }

        $obligation->forceFill([
            'lifecycle_state' => LegalObligation::CLOSED,
            'closure_reason' => $reason,
            'owner_id' => $obligation->owner_id ?? $by?->id,
        ]);
        $obligation->save();

        return [$obligation, []];
    }

    /**
     * Attach a piece of evidence to an obligation.
     *
     * The entity id is copied from the obligation rather than taken from the caller: the composite
     * foreign key onto `legal_obligations (id, legal_entity_id)` means a mismatched pair is refused
     * by the database, and copying it means a caller cannot file one entity's receipt against
     * another's obligation even by accident.
     *
     * @param  array<string, mixed>  $attributes
     * @return array{0: LegalObligationEvidence|null, 1: list<string>}
     */
    public function recordEvidence(LegalObligation $obligation, array $attributes, ?User $by = null): array
    {
        $kind = (string) ($attributes['kind'] ?? '');
        $reference = trim((string) ($attributes['reference'] ?? ''));

        $problems = [];

        if (! in_array($kind, LegalObligationEvidence::KINDS, true)) {
            $problems[] = 'unknown_kind';
        }

        if ($reference === '') {
            $problems[] = 'reference_is_blank';
        }

        $sourceVersionId = $attributes['legal_source_version_id'] ?? null;

        if ($kind === LegalObligationEvidence::SOURCE_VERSION && $sourceVersionId === null) {
            $problems[] = 'source_evidence_cites_no_version';
        }

        if ($sourceVersionId !== null && ! LegalSourceVersion::query()->whereKey($sourceVersionId)->exists()) {
            $problems[] = 'source_version_not_found';
        }

        if ($problems !== []) {
            return [null, $problems];
        }

        $evidence = new LegalObligationEvidence;
        $evidence->forceFill([
            'legal_obligation_id' => $obligation->id,
            'legal_entity_id' => $obligation->legal_entity_id,
            'kind' => $kind,
            'reference' => $reference,
            'description' => $attributes['description'] ?? null,
            'legal_source_version_id' => $sourceVersionId,
            'occurred_on' => $attributes['occurred_on'] ?? null,
            'recorded_at' => CarbonImmutable::now(),
            'recorded_by' => $by?->id,
        ]);
        $evidence->save();

        return [$evidence, []];
    }

    /**
     * Whether a stored value and a fresh one say the same thing.
     *
     * Two kinds of false difference have to be absorbed here, and either would otherwise make every
     * nightly run rewrite every obligation — leaving `updated_at` and `determined_at` meaning
     * nothing, and M3's "scheduled evaluations are idempotent" quietly false.
     *
     * **Dates.** They come back from the database as Carbon instances and go in as strings, and
     * `===` on those is false however equal the dates are.
     *
     * **`jsonb` key order.** PostgreSQL's `jsonb` does not preserve the order keys were written in —
     * it stores them sorted — so `applicability_reason` comes back rearranged and `json_encode()` of
     * the two differs on identical data. That was not foreseen: the first run of
     * `running_the_engine_again_changes_nothing` reported one refresh per run and named this column.
     * So both sides are canonicalised first — recursively, because the trace is nested, and with
     * `ksort` rather than `sort` so that a list (a branch's children, the names of the missing
     * inputs) keeps the order it was built in, that order being part of what it says.
     */
    private static function sameValue(mixed $stored, mixed $fresh): bool
    {
        if ($stored instanceof \DateTimeInterface || $fresh instanceof \DateTimeInterface) {
            if ($stored === null || $fresh === null) {
                return false;
            }

            return CarbonImmutable::parse($stored)->toDateTimeString()
                === CarbonImmutable::parse($fresh)->toDateTimeString();
        }

        if (is_array($stored) || is_array($fresh)) {
            return json_encode(self::canonical($stored)) === json_encode(self::canonical($fresh));
        }

        return $stored === $fresh;
    }

    /** The same structure with every array's keys in a settled order. */
    private static function canonical(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        $canonical = [];

        foreach ($value as $key => $item) {
            $canonical[$key] = self::canonical($item);
        }

        ksort($canonical);

        return $canonical;
    }
}
