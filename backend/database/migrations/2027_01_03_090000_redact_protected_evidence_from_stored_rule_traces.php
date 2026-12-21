<?php

declare(strict_types=1);

use App\Domain\Legal\Rules\ProtectedEvidence;
use App\Models\LegalObligation;
use App\Models\LegalRuleVersion;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Take protected evidence out of the traces that are already stored.
 *
 * The owner's decision says *"apply the policy to existing and future evaluation traces"*, and the
 * code change only covers the future: `RuleEvaluator` no longer writes a protected value, but every
 * `legal_obligations.applicability_reason` written before it still holds one. Those rows are served
 * by ordinary API responses, so leaving them would mean the policy applied to new obligations and
 * not to the ones an entity already owes.
 *
 * ## It classifies the same way the engine does
 *
 * Each leaf names the input it read; the rule version the obligation names holds the declarations;
 * `ProtectedEvidence::isProtected()` answers from the declaration. So the redaction asks exactly the
 * question the evaluator now asks, through the same class — rather than guessing from the value,
 * which cannot be done at all: `'AE'` is a country code whether it came from a market or a bank
 * account.
 *
 * ## It fails closed
 *
 * A leaf whose input cannot be classified — the rule version is gone, the declarations no longer
 * parse, the input was renamed — is **masked**, not left. The alternative is leaving a value nobody
 * could vouch for in a served payload, and the cost of over-masking is that one historical trace
 * explains less than it could while an entitled reader can still read the facts themselves.
 *
 * ## What is lost, stated rather than glossed
 *
 * - **The value, from the trace.** For a row written before this, there is no record of which fact
 *   rows were read — `evidence_refs` is written going forward and cannot be reconstructed
 *   backwards, because the facts have moved on. So a historical protected leaf says *a protected
 *   value was compared and the answer was no*, and the value itself is only in the facts as they
 *   stand now.
 * - **Backups.** A dump taken before today holds the values. That is outside anything a migration
 *   can reach and is recorded for the owner rather than implied away.
 *
 * Filed and closed obligations are redacted too. A filing is a statement about what was owed, and
 * nothing about it needs the shareholder's name that proved it applied.
 */
return new class extends Migration
{
    public function up(): void
    {
        $declarations = [];

        LegalObligation::query()
            ->withoutLegalEntityScope()
            ->whereNotNull('applicability_reason')
            ->orderBy('id')
            ->chunkById(200, function ($rows) use (&$declarations): void {
                foreach ($rows as $obligation) {
                    $reason = $obligation->applicability_reason;

                    if (! is_array($reason) || ! isset($reason['trace']) || ! is_array($reason['trace'])) {
                        continue;
                    }

                    $versionId = (int) ($obligation->determined_rule_version_id ?? 0);

                    if (! array_key_exists($versionId, $declarations)) {
                        $inputs = $versionId > 0
                            ? LegalRuleVersion::query()->whereKey($versionId)->value('inputs')
                            : null;

                        $declarations[$versionId] = is_array($inputs) ? $inputs : [];
                    }

                    $redacted = self::redact($reason['trace'], $declarations[$versionId]);

                    if ($redacted === $reason['trace']) {
                        continue;
                    }

                    $reason['trace'] = $redacted;

                    // `applicability_reason` alone. Not `determined_at`, not the compliance status,
                    // not the lifecycle state: this is a redaction and not a re-evaluation, and a
                    // migration that moved a date would make every obligation look newly decided.
                    DB::table('legal_obligations')
                        ->where('id', $obligation->id)
                        ->update(['applicability_reason' => json_encode($reason)]);
                }
            });
    }

    public function down(): void
    {
        // Nothing to undo. The values are gone from these rows, which is the point, and a `down()`
        // that pretended otherwise would be a lie in a file somebody reads to understand what
        // happened. Re-running the engine rebuilds every trace from the facts as they stand.
    }

    /**
     * One trace, with every protected leaf's evidence masked.
     *
     * @param  array<string, mixed>  $node
     * @param  array<string, mixed>  $declarations
     * @return array<string, mixed>
     */
    private static function redact(array $node, array $declarations): array
    {
        if (isset($node['input']) && is_string($node['input'])) {
            $declaration = $declarations[$node['input']] ?? null;

            // Fails closed: an input the declarations no longer describe is treated as protected.
            $protected = ! is_array($declaration) || ProtectedEvidence::isProtected($declaration);

            $node['evidence_is_protected'] = $protected;

            if ($protected && array_key_exists('evidence', $node)) {
                $node['evidence'] = ProtectedEvidence::mask();
            }
        }

        if (isset($node['children']) && is_array($node['children'])) {
            $node['children'] = array_map(
                static fn (mixed $child): mixed => is_array($child) ? self::redact($child, $declarations) : $child,
                $node['children'],
            );
        }

        return $node;
    }
};
