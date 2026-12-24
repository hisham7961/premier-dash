<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\Redactor;
use App\Models\AuditLog;
use App\Models\Company;
use App\Models\LegalEntity;
use App\Models\ReportExport;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Writes the audit trail.
 *
 * Every entry passes through Redactor, so a payload that happens to carry a token, key or
 * password is masked before it reaches the database. An audit log that leaks the secret it
 * was recording is worse than none.
 */
class AuditLogger
{
    /** Actions that are security-relevant and also go to the security log channel. */
    private const SECURITY_ACTIONS = [
        'auth.login',
        'auth.login_failed',
        // A wrong password typed inside a session, at any of the three handlers that ask for
        // it again. Security-relevant for the same reason `auth.login_failed` is: a run of
        // them is somebody working through guesses.
        'auth.password_check_failed',
        // Somebody asked the assistant how to get past the second factor.
        'ai.second_factor_refused',
        'auth.locked_out',
        'auth.logout',
        'auth.token_revoked',
        'auth.password_changed',
        'auth.2fa_enabled',
        'auth.2fa_disabled',
        'auth.2fa_failed',
        'auth.recovery_code_used',
        'admin.user_created',
        /*
         * The other two halves of an account's life, which were written to the audit table but
         * not mirrored to the security channel. Creation was, so a reader of that channel saw
         * accounts appear and never saw one re-scoped or taken away — and the question the
         * owner asks of this trail ("did an account I did not create appear, and has anybody
         * touched the ones I did?") needs all three to answer.
         */
        'admin.user_updated',
        'admin.user_deactivated',
        // Brought back, with a password somebody was told.
        'admin.user_restored',
        // An administrator setting somebody else's password. There is no e-mail-based reset
        // here — an account need not have an address — so this is the only way a forgotten
        // password is replaced, and it is indistinguishable, from the outside, from taking
        // over the account. It belongs in the security channel for that reason alone.
        'admin.user_password_set',
        // A way into the network behind this server, step by step.
        'admin.odoo_private_requested',
        'admin.odoo_private_approved',
        'admin.odoo_private_tested',
        'admin.odoo_private_activated',
        'admin.odoo_private_closed',
        // Letting somebody back in who lost their second factor, step by step, and every attempt at it
        // that was turned away. A way into an account besides signing in to it is watched the closest.
        'admin.account_recovery_opened',
        'admin.account_recovery_approved',
        'admin.account_recovery_declined',
        'admin.account_recovery_link_made',
        'admin.account_recovery_withdrawn',
        'admin.account_recovery_refused',
        'admin.account_recovery_terms_changed',
        'auth.account_recovery_begun',
        'auth.account_recovery_finished',
        'auth.account_recovery_contested',
        'auth.account_recovery_expired',
        'auth.account_recovery_refused',
        'admin.permissions_changed',
        'admin.company_access_changed',
        'admin.company_authority_given',
        'admin.company_authority_taken_back',
        // A role is the authority of everybody who holds it.
        'admin.role_created',
        'admin.role_updated',
        'admin.role_permissions_narrowed',
        'admin.role_deleted',
        'odoo.key_installed',
        'odoo.key_end_changed',
        'odoo.connection_tested',
        'odoo.provider_switched',
        'export.downloaded',
        'export.integrity_failed',
        'audit.integrity_failed',
        // A file with something harmful in it, what was decided about it, and whether anything still looks.
        'files.set_aside',
        'files.refused_at_the_door',
        'files.set_aside_kept',
        'files.set_aside_destroyed',
        'files.scanner_silent',
        'files.scanner_answers',
        'platform_encryption.renewed',
        'platform_installation.settled_after_restore',
        'platform_installation.work_set_aside',
        'platform_installation.upgraded',

        /*
         * V4 §22 R22.16. A legal document's bytes are the densest sensitive material this platform
         * holds — a shareholder register, a bank letter, a contract and its price — so taking a copy
         * out is a disclosure in the same sense an export download is, and it belongs on the
         * security channel beside it. The integrity failure is here for the opposite reason: it
         * means the bytes on the disk are not the bytes that arrived, which is the one event in
         * this module that nobody should have to go looking for.
         */
        'legal.document.downloaded',
        'legal.document.integrity_failed',
        'legal.document.privileged_read',

        // Two of the owner's businesses may now be read side by side, or no longer. Either is a
        // change in who can see what, and nobody's own permissions were touched to make it.
        'legal.intercompany_relationship_approved',
        'legal.intercompany_relationship_revoked',

        // A letter approved, recorded as sent, or answered, and whose mailbox may be read.
        'legal.correspondence.state_changed',
        'legal.correspondence.approval_refused',
        'legal.correspondence.mailbox_authorised',
        'legal.correspondence.mailbox_withdrawn',

        // Who may read a legal person's records, changed by hand.
        'legal.entity.access_granted',
        'legal.entity.access_revoked',

        // Somebody from outside the business let in, turned away at a door, taking a copy, or let go,
        // the qualification their signature rests on, and whose word it is that the account is theirs.
        'advisor.invited',
        'advisor.invitation_renewed',
        'advisor.invitation_withdrawn',
        'advisor.account_opened',
        'advisor.engagement_requested',
        'advisor.engaged',
        'advisor.engagement_ended',
        'advisor.assigned',
        'advisor.assignment_ended',
        'advisor.refused',
        'advisor.report_downloaded',
        'advisor.standing_recorded',
        'advisor.standing_withdrawn',
        'advisor.account_vouched_for',
        'advisor.vouching_taken_back',
        'advisor.vouching_ended',
        'advisor.note_privilege_changed',

        // Papers shown to somebody who has no account here at all.
        'dataroom.released',
        'dataroom.link_issued',
        'dataroom.link_revoked',
        'dataroom.ended',
        'dataroom.entered',
        'dataroom.document_viewed',
        'dataroom.document_downloaded',
        'dataroom.access_refused',
        'dataroom.redacted_copy_made',
        'legal.entity.put_back',

        // Who let what through. An approval is authority handed over, a refusal turned on or off
        // changes what the platform will stop, and a release is somebody deciding that it should
        // not have stopped this time.
        'legal.approval.granted',
        'legal.approval.taken_back',
        'legal.approval.decision_refused',
        'legal.guardrail.enforcement_activated',
        'legal.guardrail.enforcement_removed',
        'legal.guardrail.blocked',
        'legal.guardrail.overridden',
        'legal.guardrail.corrected',
        'legal.guardrail.emergency_release',
        'legal.guardrail.release_revoked',

        /*
         * A duty changing its status, and every way a person can make it change. Whoever wanted a
         * business to look compliant when it was not would do it through one of these.
         */
        'obligation.status_changed',
        'legal.obligation_evidence_accepted',
        'legal.obligation_evidence_withdrawn',
        'legal.obligation_evidence_held',
        'legal.obligation_evidence_released',
        'legal.obligation_override_requested',
        'legal.obligation_override_approved',
        'legal.obligation_override_ended',
        'legal.obligation_closed',

        // A set of books signed, refused or opened again, a signature taken back, what it was closed
        // without, and a file taken out of a close.
        'legal.closing_approved',
        'legal.closing_first_signature',
        'legal.closing_approval_refused',
        'legal.closing_approval_taken_back',
        'legal.closing_period_reopened',
        'legal.closing_exception_accepted',
        'legal.closing_document_downloaded',
        'legal.closing_document_altered',
        'legal.closing_package_downloaded',

        // What was said to an authority in the owner's name: signed, refused, taken out of here,
        // handed in and answered. And an address this platform was allowed to talk to.
        'legal.filing_approved',
        'legal.filing_approval_refused',
        'legal.filing_document_downloaded',
        'legal.filing_submission_recorded',
        'legal.filing_outcome_recorded',
        'legal.filing_sending_failed',
        'legal.filing_address_allowed',

        // Everything that was tried outside, whether it was stopped here or not, and what somebody
        // says was done there. And leave for the legal officer to work by itself.
        'legal.outward.blocked',
        'legal.outward.handed_over',
        'legal.outward.no_answer',
        'legal.outward_outcome.recorded',
        'legal.officer.leave_given',
        'legal.officer.leave_ended',
    ];

    /** Set while a run of the legal officer is at work, and carried by whatever it puts in a queue. */
    public const ACTING_RUN = 'legal_officer_run_id';

    public function __construct(private readonly ?Request $request = null) {}

    /**
     * @param  array<string, mixed>  $changes
     * @param  array<string, mixed>  $context
     */
    public function log(
        string $action,
        ?Model $subject = null,
        array $changes = [],
        array $context = [],
        ?User $actor = null,
        ?int $companyId = null,
    ): AuditLog {
        $actor ??= $this->currentUser();
        $request = $this->request ?? request();
        $entityId = self::legalEntityOf($subject, $context);

        if ($entityId !== null) {
            // An act on a legal person's record names that person, and the company whose trail it
            // belongs to, whether or not the caller remembered either.
            $context += ['legal_entity_id' => $entityId];
            $companyId ??= self::companyFor($entityId, $subject);
        }

        // Whose record it is, or whose figures are in the file, where the caller did not say: what is
        // filed under nobody is read by everybody who reads the trail.
        $companyId ??= $subject === null ? null : self::companyOf($subject, $subject->getAttributes());

        if ($subject instanceof ReportExport) {
            $companyId ??= count($subject->companyIds()) === 1 ? $subject->companyIds()[0] : null;
            // Several of either, and the entry is read by whoever holds them all.
            $context += ($context['filters'] ?? null) !== null ? [] : array_filter([
                'companies' => count($subject->companyIds()) > 1 ? $subject->companyIds() : [],
                'legal_entity_ids' => count($subject->legalEntityIds()) > 1 ? $subject->legalEntityIds() : [],
            ]);
        }

        // What a run of the legal officer does, it does on somebody's authority and not by their hand.
        // The entry names both.
        $run = Context::get(self::ACTING_RUN);

        if (is_int($run)) {
            $context += [self::ACTING_RUN => $run];
        }

        $entry = AuditLog::create([
            'user_id' => $actor?->id,
            'actor_type' => $actor !== null ? 'user' : (app()->runningInConsole() ? 'scheduler' : 'system'),
            // `signInLabel()` rather than `email`, which is nullable since the owner began
            // creating accounts by hand. An account with a username and no address wrote a
            // null label here, so every administrative act it performed was recorded against a
            // blank — the one column a reader of the audit trail scans to see who did what.
            'actor_label' => $actor?->signInLabel() ?? (app()->runningInConsole() ? 'console' : null),
            'action' => $action,
            'subject_type' => $subject !== null ? $subject::class : null,
            'subject_id' => $subject !== null ? (string) $subject->getKey() : null,
            'company_id' => $companyId,
            'legal_entity_id' => $entityId,
            'ip' => $request?->ip(),
            'user_agent' => $request !== null ? mb_substr((string) $request->userAgent(), 0, 512) : null,
            'changes' => $changes === [] ? null : Redactor::array($changes),
            'context' => $context === [] ? null : Redactor::array($context),
        ]);

        if (in_array($action, self::SECURITY_ACTIONS, true)) {
            Log::channel('security')->info($action, [
                'audit_id' => $entry->id,
                'user_id' => $actor?->id,
                'ip' => $request?->ip(),
                ...Redactor::array($context),
            ]);
        }

        return $entry;
    }

    /**
     * Record a model change as before/after, with unchanged attributes omitted. It is filed under the
     * company the record belongs to, so what is read here is read by whoever may see that company.
     *
     * Of a record that was another company's until now the entry says so, and which fields changed. What
     * they held is left out, because it was the other one's.
     *
     * @param  array<string, mixed>  $before
     * @param  list<string>  $unsaid  the ones a person writes in: the entry says that they changed,
     *                                and what they say stays with the record and its own readers
     */
    public function logChange(string $action, Model $subject, array $before, ?User $actor = null, array $unsaid = []): AuditLog
    {
        $after = $subject->getAttributes();
        $changes = [];

        foreach ($after as $key => $value) {
            $old = $before[$key] ?? null;

            if ($old !== $value) {
                $changes[$key] = ['from' => $old, 'to' => $value];
            }
        }

        $company = self::companyOf($subject, $after);
        $wasAnothers = ! in_array(self::companyOf($subject, $before), [null, $company], true);
        $kept = $wasAnothers ? array_diff_key($changes, ['company_id' => true]) : array_intersect_key($changes, array_flip($unsaid));

        return $this->log(
            $action,
            $subject,
            array_diff_key($changes, $kept),
            $kept === [] ? [] : ['fields' => array_keys($changes)],
            $actor,
            $company,
        );
    }

    /**
     * The company a record belonged to while it held this. A company belongs to itself.
     *
     * @param  array<string, mixed>  $held
     */
    private static function companyOf(Model $subject, array $held): ?int
    {
        $company = $subject instanceof Company ? $subject->getKey() : $held['company_id'] ?? null;

        return is_numeric($company) ? (int) $company : null;
    }

    /**
     * The legal person this act was on, or null where it was on nothing of theirs.
     *
     * Rules, sources, country packs and jurisdictions are public legal knowledge and belong to
     * nobody, so an act on one of those carries no company and is right not to.
     *
     * @param  array<string, mixed>  $context
     */
    private static function legalEntityOf(?Model $subject, array $context): ?int
    {
        if ($subject instanceof LegalEntity) {
            return (int) $subject->getKey();
        }

        // A file has no such column. It is about whoever the request that made it was about.
        $id = $subject?->getAttributes()['legal_entity_id'] ?? $context['legal_entity_id']
            ?? ($subject instanceof ReportExport ? $subject->legalEntityIds()[0] ?? null : null);

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * The company an act on a legal person's record is filed under.
     *
     * The record's own company where it names one, otherwise the lowest of the companies verifiably
     * linked to the entity: the same choice the deadline notices make, so one entity's trail and its
     * notices land under one company. A proposed link counts for nothing here, as it does everywhere
     * else. Null only where the entity has no company, which is a standalone or planned one.
     *
     * Resolved here rather than by each caller because every caller left it out: the fifth argument
     * is the actor and the sixth is the company, and thirty call sites stopped at the fifth.
     */
    private static function companyFor(int $entityId, ?Model $subject): ?int
    {
        $own = $subject?->getAttributes()['company_id'] ?? null;

        if (is_numeric($own)) {
            return (int) $own;
        }

        $company = DB::table('legal_entity_companies')
            ->where('legal_entity_id', $entityId)
            ->where('link_state', 'verified')
            ->min('company_id');

        return $company === null ? null : (int) $company;
    }

    private function currentUser(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }
}
