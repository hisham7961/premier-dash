<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Ai\Attachments\LegalTextReader;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Business\GlobalSearch;
use App\Domain\Legal\Guardrails\FindingReader;
use App\Domain\Legal\Guardrails\IntegrationSignal;
use App\Domain\Legal\Guardrails\ReadsFindings;
use App\Domain\Legal\JurisdictionRetention;
use App\Domain\Legal\Monitoring\ReadsSourceText;
use App\Domain\Legal\Workspace\LegalSearch;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use Illuminate\Support\ServiceProvider;

/**
 * The Legal & Compliance Center's own bindings and model guards.
 *
 * The two `deleting` listeners are registered here rather than in the models' own `booted()` for the
 * reason `OdooServiceProvider` gives for the connection guard: a
 * model may not import a domain layer (ARCHITECTURE.md rule 1, enforced by `LayeringTest`), and a
 * guard that has to count rows in eight tables belongs to the domain.
 *
 * `LegalEntityContext` is still bound in `OdooServiceProvider`, where it was registered before this
 * provider existed. Moving it is a change to a binding that every legal query resolves, with no
 * behaviour to gain, so it stays where it works and is named here so nobody has to search for it.
 */
class LegalServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // An interface with one implementation, so that an outage of the registers can be rehearsed:
        // every guardrail says what it does then, and a test has to be able to make it happen.
        $this->app->bind(ReadsFindings::class, FindingReader::class);

        // The legal module may not know how accounts arrive, so it is handed the question already
        // joined to the answer the freshness line on every screen gives.
        $this->app->bind(IntegrationSignal::class, static fn ($app): IntegrationSignal => new IntegrationSignal(
            static fn (array $companyIds): ?string => $app->make(ProvenanceLine::class)->troubleWith($companyIds),
        ));

        // One search box. The legal records join it here, because neither module may name the other.
        $this->app->bind(GlobalSearch::class, static fn ($app): GlobalSearch => new GlobalSearch([
            'legal' => $app->make(LegalSearch::class)->definitions(...),
        ]));

        // The one set of file readers and the one screen for text that addresses an assistant, both of
        // which belong to the uploader's module. `Domain\Legal` names what it needs and not where it is.
        $this->app->bind(ReadsSourceText::class, LegalTextReader::class);
    }

    public function boot(): void
    {
        /*
         * Deleting a jurisdiction or an authority is guarded, from here.
         *
         * Every key pointing at `jurisdictions` is ON DELETE SET NULL except `legal_authorities`,
         * which cascades. So an unguarded delete would orphan the child jurisdictions, delete the
         * authorities, detach every entity, establishment, registration and source in that
         * jurisdiction — and null `approvals.jurisdiction_id`, leaving a record of an authorisation
         * that can no longer say what it authorised. §4 requires that specificity and §30 forbids
         * rewriting the record; none of it would have raised an error.
         *
         * A model event, so the guard holds on every path: an endpoint, a console script, a queued
         * job, a tinker session. The controller answers 409 with the counts before reaching this, so
         * that the owner meets a sentence rather than a 500; this is the backstop for every caller
         * that is not that controller.
         */
        Jurisdiction::deleting(static function (Jurisdiction $jurisdiction): void {
            JurisdictionRetention::assertSafeToDelete($jurisdiction);
        });

        LegalAuthority::deleting(static function (LegalAuthority $authority): void {
            JurisdictionRetention::assertAuthoritySafeToDelete($authority);
        });
    }
}
