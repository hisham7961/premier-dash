<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\LegalFactKey;

/**
 * Whether what a rule read is evidence this platform masks, decided from the declaration alone.
 *
 * The owner's decision: *"Do not expose raw sensitive evidence values through stored rule traces,
 * ordinary API responses, logs, reports, exports or AI tools."* The defect it answers was recorded
 * and verified first: `RuleEvaluator` wrote the held value into every `compare` and `in` leaf, and
 * `ObligationEngine` stores the whole trace in `legal_obligations.applicability_reason` — so a
 * single-row read of `shareholder.name` or `bank_account.bank_name` put a value from a protected
 * fact kind into a stored trace that ordinary API responses serve. §5 masks those kinds behind
 * `legal.view_sensitive_parties` everywhere else they appear, and a trace was the one place it did
 * not.
 *
 * ## It asks the catalogue, and keeps no list of its own
 *
 * `LegalFactKey::isSensitive()` is the one answer to *is this disclosive*, and every other masking
 * site in the module asks it. A second list here could disagree with it, and the disagreement would
 * be invisible: the entity screen would mask a shareholder while the trace beside it showed one.
 * So there is nothing to disagree with — this class holds the *placement* of the question and not
 * the answer.
 *
 * ## It is pure, and that is load-bearing
 *
 * No actor, no request, no database, no permission. {@see RuleEvaluator} is a pure static class and
 * must stay one: a verdict is a function of the expression, the declarations and the evidence, and
 * §9's re-runnability and `ObligationRegistry`'s idempotence both rest on that. A rule that answered
 * differently for a different reader would make *why was this entity registered for VAT in Q1*
 * depend on who asked.
 *
 * So masking is not a permission check. The value is **never put in the trace at all**, for anybody,
 * and the entitled reader gets it from the facts themselves through a separate, scoped, permissioned
 * read. That is the only arrangement where a stored trace is safe to serve, to log, to export and to
 * hand an assistant — which is the list the decision names.
 *
 * ## A figure worked out of the books
 *
 * What an entity sold costs `finance.view` and every company behind it wherever it is shown, and a
 * stored trace is served to whoever may open the entity's duties. So a computed figure is masked
 * too, whichever it is, and is read where its cost is asked: the thresholds and the tax position.
 * Which tax an entity is registered for has a permission of its own, and is masked for that reason.
 *
 * ## What is not masked, and why
 *
 * The rule's own literals (`value`, `values`) stay. They are the rule, they are inside
 * `expression_digest`, and the rule registry already serves them to any holder of `legal.view` as
 * public legal knowledge. Masking the thing a statute says would withhold the law to protect the
 * business.
 *
 * The leaf's `reason` stays as it was — `compared`, `membership`, `no_evidence`. A reason that
 * changed under masking would tell a reader the step was withheld rather than what the step did, and
 * `evidence_is_protected` already says the first part.
 */
final class ProtectedEvidence
{
    /**
     * Whether an input declared this way reads evidence that is masked.
     *
     * A `fact`-sourced input naming a sensitive kind, a recorded field that carries one, or any
     * figure this platform works out. Asking it of the declaration rather than of the value is what
     * keeps the integer row count covered by the same line: `FactEvidence` answers an `integer`
     * input over a multi-row kind with how many rows are in force, and a count of an entity's
     * shareholders discloses as surely as one of their names.
     *
     * @param  array<string, mixed>  $declaration
     */
    public static function isProtected(array $declaration): bool
    {
        $key = $declaration['fact_key'] ?? null;
        $record = $declaration['record_key'] ?? null;
        $derived = $declaration['derived_key'] ?? null;

        // A shareholding read through a payment is the same shareholding, so the catalogue of
        // recorded fields says which of them carry a protected fact.
        return (is_string($key) && LegalFactKey::isSensitive($key))
            || (is_string($record) && RecordAttribute::isProtected($record))
            || (is_string($derived) && $derived !== '')
            || EntityAttribute::isProtected($declaration);
    }

    /**
     * What stands in the value's place.
     *
     * The same bullets `LegalEntityFact::maskedValue()` writes, from the same constant, because a
     * reader meeting a masked figure on the entity screen and a masked figure in a trace is meeting
     * one thing. A *present* mask rather than an absent key, for that method's own reason: an absent
     * `evidence` already means something else in this trace — `no_evidence` omits it — and deleting
     * it would make *compared a protected value* indistinguishable from *had nothing to compare*.
     */
    public static function mask(): string
    {
        return LegalFactKey::MASK;
    }
}
