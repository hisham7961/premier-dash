<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Ai\Attachments\LegalTextReader;
use App\Domain\Ai\Research\ChangeExplainer;
use App\Domain\Legal\JurisdictionRetention;
use App\Domain\Legal\Monitoring\ReadsSourceText;
use App\Domain\Legal\Monitoring\Watch\ExplainsChanges;
use App\Domain\Legal\Monitoring\Watch\ReadsTheBooks;
use App\Domain\Notifications\LegalNotices;
use App\Models\Jurisdiction;
use App\Models\LegalAuthority;
use App\Providers\Legal\BooksForMonitoring;
use App\Providers\Legal\CentreNotices;
use Illuminate\Support\ServiceProvider;

/**
 * The Legal & Compliance Center's own bindings and model guards.
 *
 * Two `deleting` listeners, and the readers a source's text goes through. The listeners are
 * registered here rather than in the models' own `booted()` for the reason `OdooServiceProvider` gives for the connection guard: a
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
        // The one set of file readers and the one screen for text that addresses an assistant, both of
        // which belong to the uploader's module. `Domain\Legal` names what it needs and not where it is.
        $this->app->bind(ReadsSourceText::class, LegalTextReader::class);

        // What a scheduled look reads of the books, and what may put a changed text into plain words.
        // Both live in modules `Domain\Legal` does not import.
        $this->app->bind(ReadsTheBooks::class, BooksForMonitoring::class);
        $this->app->bind(ExplainsChanges::class, ChangeExplainer::class);

        // What the centre has to tell anybody, for the one place that tells people.
        $this->app->bind(LegalNotices::class, CentreNotices::class);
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
