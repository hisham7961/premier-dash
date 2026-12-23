<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use App\Models\AuditLog;
use Carbon\CarbonImmutable;

/**
 * Something happened to the platform's own security.
 *
 * Read from the audit log rather than raised inline from the auth code, deliberately: the
 * audit trail is already the record of record, it is append-only, and a detector over it
 * cannot miss an event because somebody added a new code path and forgot to notify. A sign-in
 * from an unfamiliar address, a locked account, a change to who can see what.
 *
 * Successful ordinary sign-ins are not here. An owner who is told every time they log in
 * stops reading the channel, and that is how a real one gets missed.
 */
final class SecurityEventDetector implements Detector, ReportsTruncation
{
    // For atMost(): this detector reads the audit log rather than the mirror, but the row
    // limit and the record of having reached it are the same problem.
    use ReadsTheMirror;

    /**
     * The actions worth waking somebody for, and how each should read.
     *
     * @var array<string, array{severity: string, title: string, title_ar: string}>
     */
    private const WATCHED = [
        'auth.locked_out' => [
            'severity' => 'danger',
            'title' => 'An account was locked after repeated failed sign-ins',
            'title_ar' => 'تم قفل حساب بعد محاولات دخول فاشلة متكررة',
        ],
        'auth.2fa_failed' => [
            'severity' => 'warning',
            'title' => 'A two-factor code was rejected',
            'title_ar' => 'تم رفض رمز التحقق بخطوتين',
        ],
        'auth.recovery_code_used' => [
            'severity' => 'warning',
            'title' => 'A two-factor recovery code was used',
            'title_ar' => 'تم استخدام رمز استرداد للتحقق بخطوتين',
        ],
        'auth.2fa_disabled' => [
            'severity' => 'danger',
            'title' => 'Two-factor authentication was switched off',
            'title_ar' => 'تم إيقاف التحقق بخطوتين',
        ],
        'auth.password_reset_by_console' => [
            'severity' => 'danger',
            'title' => 'A password was reset from the server console',
            'title_ar' => 'تمت إعادة تعيين كلمة مرور من وحدة تحكم الخادم',
        ],
        'admin.user_created' => [
            'severity' => 'warning',
            'title' => 'A new account was created',
            'title_ar' => 'تم إنشاء حساب جديد',
        ],
        'admin.role_permissions_narrowed' => [
            'severity' => 'info',
            'title' => 'A role\'s permissions were changed',
            'title_ar' => 'تم تغيير صلاحيات دور',
        ],
        'admin.role_updated' => [
            'severity' => 'info',
            'title' => 'A role was changed',
            'title_ar' => 'تم تعديل دور',
        ],
        'admin.user_tokens_revoked' => [
            'severity' => 'info',
            'title' => 'An account\'s sessions were revoked',
            'title_ar' => 'تم إلغاء جلسات حساب',
        ],
        'odoo.readonly_verification_failed' => [
            'severity' => 'danger',
            'title' => 'The Odoo integration user is not read-only',
            'title_ar' => 'مستخدم تكامل أودو ليس للقراءة فقط',
        ],
        'odoo.key_install_rejected' => [
            'severity' => 'warning',
            'title' => 'An Odoo API key was rejected on installation',
            'title_ar' => 'تم رفض مفتاح أودو عند التثبيت',
        ],
        'audit.integrity_failed' => [
            'severity' => 'danger',
            'title' => 'Entries in the audit log were changed or removed after they were written',
            'title_ar' => 'عُدِّلت قيود في سجل التدقيق أو حُذفت بعد كتابتها',
        ],
        'admin.company_authority_given' => [
            'severity' => 'warning',
            'title' => 'Somebody was given a permission for a named company',
            'title_ar' => 'مُنح شخص صلاحية على شركة بعينها',
        ],
        'legal.entity.access_granted' => [
            'severity' => 'warning',
            'title' => 'Somebody was given direct access to a legal entity\'s records',
            'title_ar' => 'مُنح شخص وصولاً مباشراً إلى سجلات كيان قانوني',
        ],
        'legal.guardrail.enforcement_activated' => [
            'severity' => 'info',
            'title' => 'A guardrail policy can now refuse operations',
            'title_ar' => 'صار بوسع إحدى سياسات الضوابط رفض العمليات',
        ],
        'legal.guardrail.enforcement_removed' => [
            'severity' => 'warning',
            'title' => 'A guardrail policy no longer refuses operations',
            'title_ar' => 'لم تعد إحدى سياسات الضوابط ترفض العمليات',
        ],
        'legal.guardrail.emergency_release' => [
            'severity' => 'warning',
            'title' => 'An operation was released by hand while a guardrail could not be checked',
            'title_ar' => 'أُذن بعملية يدوياً وقت تعذّر فحص الضوابط',
        ],
    ];

    public function type(): string
    {
        return NotificationTypes::SECURITY_EVENT;
    }

    public function detect(DetectionWindow $window): iterable
    {
        // Newest first. Unlike the money detectors there is no threshold to make the
        // dropped ones the uninteresting ones, so a truncated pass here means security
        // events went unreported — which is why atMost() says so out loud.
        $entries = $this->atMost(
            AuditLog::query()
                ->whereIn('action', array_keys(self::WATCHED))
                ->where('created_at', '>=', $window->appearedSince())
                ->orderByDesc('id'),
            $this->readLimit(),
        );

        foreach ($entries as $entry) {
            $meta = self::WATCHED[(string) $entry->action];
            $who = $this->describeActor($entry);
            $occurredAt = $entry->created_at !== null
                ? CarbonImmutable::parse($entry->created_at)
                : null;

            yield new Candidate(
                type: $this->type(),
                companyId: $entry->company_id !== null ? (int) $entry->company_id : null,
                // The audit row's own id. It is append-only, so the key can never describe
                // two different events.
                dedupeKey: "security:{$entry->id}",
                severity: $meta['severity'],
                title: $meta['title'],
                titleAr: $meta['title_ar'],
                body: $who,
                bodyAr: $who,
                data: [
                    'audit_log_id' => (int) $entry->id,
                    'action' => (string) $entry->action,
                    'ip' => $entry->ip,
                    'at' => $occurredAt?->toIso8601String(),
                ],
                deepLink: '/admin/audit',
                occurredAt: $occurredAt,
            );
        }
    }

    /**
     * Who and from where, in one line, with nothing sensitive in it.
     *
     * The audit row's context can hold anything a call site put there, so none of it is
     * quoted into the notification body — only the actor label and the address, both of
     * which the audit endpoint already shows to anyone who can read this alert.
     */
    private function describeActor(AuditLog $entry): string
    {
        $label = $entry->actor_label ?: ($entry->actor_type === 'console' ? 'The server console' : 'Someone');
        $ip = $entry->ip !== null && $entry->ip !== '' ? " from {$entry->ip}" : '';

        return "{$label}{$ip}.";
    }
}
