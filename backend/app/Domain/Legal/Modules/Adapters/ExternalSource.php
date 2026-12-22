<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Adapters;

use App\Domain\Legal\Modules\ComplianceModuleRegistry;

/**
 * One typed, authorised adapter for a compliance source outside this platform — R24.5.
 *
 * ## The contract is "say whether you can answer", not "answer"
 *
 * Every implementation must be able to report that it cannot answer, and the default
 * implementation for every source is the one that always does: {@see UnconfiguredSource}. §35
 * forbids paid calls and automatic external actions, and §24 forbids simulating a screening, a
 * filing or an official verification — so an adapter that would make a real call does not ship
 * until the owner has authorised that specific source with a specific credential.
 *
 * The house pattern this follows is the Odoo provider seam: one factory, a named driver per
 * source, an explicit refusal rather than a thrown exception, and the refusal carried in the
 * reason vocabulary the rest of the platform already prints.
 *
 * ## Why `query()` returns an outcome and never throws
 *
 * A blocked source is the expected state of this installation, not an error. Code that has to
 * catch an exception to render "this needs an official list nobody has configured" ends up
 * catching it in one place and forgetting in the next, and the place it forgets renders a blank
 * list — which reads as a clear result. {@see SourceOutcome} has no empty-success state for
 * exactly that reason.
 */
interface ExternalSource
{
    /** The source key, as {@see ComplianceModuleRegistry} declares it. */
    public function key(): string;

    /**
     * Whether this installation can actually reach the source.
     *
     * False for every source today. Published rather than inferred from a failed call: a reader
     * is owed the difference between "asked and got nothing" and "never able to ask".
     */
    public function isConfigured(): bool;

    /**
     * Ask the source something, and get back what it said or why it said nothing.
     *
     * @param  array<string, mixed>  $request  What to ask. Shape is the adapter's own.
     */
    public function query(array $request): SourceOutcome;
}
