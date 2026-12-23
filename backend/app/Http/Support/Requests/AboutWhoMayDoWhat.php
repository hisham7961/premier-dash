<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Legal\Advisers\AdviceSubject;
use App\Domain\Legal\Guardrails\GuardedOperation;
use App\Http\Guardrails\WhatItWasAbout;
use App\Models\Approval;
use App\Models\Jurisdiction;
use App\Models\ReportExport;

/** What is asked about who may do what: a policy, one operation let through, an adviser and what they stand behind, somebody let back into their account. */
final class AboutWhoMayDoWhat implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        match ((string) $request->operation) {
            ApprovalOperation::POLICY_CHANGE, ApprovalOperation::ENFORCEMENT_ACTIVATE => $this->policy($asked, $said),
            ApprovalOperation::GUARDRAIL_RELEASE => $this->release($asked, $said),
            ApprovalOperation::ADVISER_ENGAGE => $this->engagement($asked, $said),
            ApprovalOperation::ADVISER_RULE_SIGN_OFF, ApprovalOperation::ADVISER_REPORT_APPROVAL => $this->signature($asked, $said),
            ApprovalOperation::ACCOUNT_RECOVER => $this->recovery($asked, $said),
        };
    }

    /** @param array<string, mixed> $asked */
    private function policy(array $asked, Said $said): void
    {
        $about = (array) ($asked['about'] ?? []);
        $says = (array) ($asked['says'] ?? []);
        $title = (string) ($says['title'] ?? '');
        $before = is_array($asked['replaces'] ?? null) ? $asked['replaces'] : null;

        $said->words('policy', ['en' => $title, 'ar' => (string) ($says['title_ar'] ?? $title)])
            ->words('does', self::does($says))
            ->words('instead_of', $before === null ? Said::both('nothing_before') : self::does($before))
            ->items('covers', $this->covers($about, $said))
            ->from('trigger', 'guardrails.word.trigger', $says['trigger'] ?? null)
            ->items('outranks', array_map(static fn (mixed $one): array => [
                'en' => (string) (((array) $one)['title'] ?? ''), 'ar' => (string) (((array) $one)['title'] ?? ''),
            ], (array) ($asked['speaks_before'] ?? [])))
            ->typed('why', $says['rationale'] ?? null)
            ->typed('version', $says['version_number'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $version
     * @return array{en: string, ar: string}|null
     */
    private static function does(array $version): ?array
    {
        $mode = (string) ($version['mode'] ?? '');

        return match (true) {
            ($version['ends_policy'] ?? false) === true => Said::both('ends'),
            $mode === '' => null,
            // Which of the two an advisory policy does is kept beside it.
            $mode === 'advisory' && isset($version['advice']) => Said::listed('guardrails.word.posture', (string) $version['advice']),
            default => Said::word('mode_of_policy', $mode),
        };
    }

    /**
     * Whose operations it covers and which of them. What it does not narrow has no line.
     *
     * @param  array<string, mixed>  $about
     * @return list<array{en: string, ar: string}>
     */
    private function covers(array $about, Said $said): array
    {
        $listed = static fn (string $list, string $key): ?array => is_string($about[$key] ?? null) && $about[$key] !== ''
            ? Said::listed($list, $about[$key]) : null;

        return array_values(array_filter([
            $listed('guardrails.word.scope_kind', 'scope_kind'),
            ($about['legal_entity_id'] ?? null) === null ? null : ($said->named('entity', [$about['legal_entity_id']])[0] ?? null),
            AboutTheLaw::named(Jurisdiction::query()->find($about['jurisdiction_id'] ?? null)),
            $listed('guardrails.operation', 'operation'),
            $listed('guardrails.word.violation_type', 'violation_type'),
            $listed('guardrails.word.severity_threshold', 'severity'),
            is_string($about['activity_code'] ?? null) ? ['en' => $about['activity_code'], 'ar' => $about['activity_code']] : null,
            AboutTheLaw::rules([$about['legal_rule_version_id'] ?? null])[0] ?? null,
        ]));
    }

    /** @param array<string, mixed> $asked */
    private function release(array $asked, Said $said): void
    {
        $operation = (string) ($asked['operation'] ?? '');
        $policy = is_array($asked['policy'] ?? null) ? $asked['policy'] : null;

        $said->from('operation', 'guardrails.operation', $operation)
            ->words('about', WhatItWasAbout::named($operation, (array) ($asked['summary'] ?? [])))
            ->person('asked_for_by', $asked['for_user_id'] ?? null)
            ->from('found', 'guardrails.word.finding', $asked['finding'] ?? null)
            ->words('policy', $policy === null ? null : ['en' => (string) ($policy['title'] ?? ''), 'ar' => (string) ($policy['title_ar'] ?? $policy['title'] ?? '')])
            ->typed('rule', $asked['rule_version'] ?? null)
            ->words('does', Said::both('allowed_once'));
    }

    /** @param array<string, mixed> $asked */
    private function engagement(array $asked, Said $said): void
    {
        $each = static fn (string $list, mixed $codes): array => array_map(static fn (mixed $code): array => Said::listed($list, (string) $code), array_values((array) $codes));

        $said->typed('adviser', $asked['adviser'] ?? null)
            ->from('field', 'legal_advisers.discipline', $asked['discipline'] ?? null)
            ->typed('purpose', $asked['purpose'] ?? null)
            ->days('period', $asked['from'] ?? null, $asked['until'] ?? null)
            ->items('areas', $each('legal_advisers.area', $asked['areas'] ?? []))
            ->items('opens', $each('legal_advisers.category', $asked['opens'] ?? []))
            ->words('copies', Said::both(($asked['copies'] ?? false) === true ? 'may_copy' : 'may_not_copy'));
    }

    /** @param array<string, mixed> $asked */
    private function signature(array $asked, Said $said): void
    {
        $kind = (string) ($asked['subject'] ?? '');

        $said->from('about', 'legal_advisers.subject', $kind);

        if ($kind === AdviceSubject::RULE_VERSION) {
            $said->items('rule', AboutTheLaw::rules([$asked['subject_id'] ?? null]));
        }

        if ($kind === AdviceSubject::REPORT) {
            $report = (string) ReportExport::query()->whereKey($asked['subject_id'] ?? null)->value('report_key');
            $said->words('paper', WhatItWasAbout::named(GuardedOperation::EXPORT, ['report' => $report]));
        }

        $said->person('adviser', $asked['adviser_id'] ?? null)
            ->words('covers', Said::both('signs_one_version'));
    }

    /**
     * Whose account, and how it was made sure that it is them. What was written about it is read on the
     * recovery itself, which is where this is answered.
     *
     * @param  array<string, mixed>  $asked
     */
    private function recovery(array $asked, Said $said): void
    {
        $said->person('account', $asked['user_id'] ?? null)
            ->person('opened_by', $asked['opened_by'] ?? null)
            ->from('how_checked', 'account_recovery.method', $asked['identity_method'] ?? null)
            ->from('checked_over', 'account_recovery.channel', $asked['identity_channel'] ?? null)
            ->from('their_password', 'account_recovery.password_mode', $asked['password_mode'] ?? null)
            ->items('why_two', array_map(static fn (mixed $code): array => Said::listed('account_recovery.because', (string) $code), array_values((array) ($asked['second_person_because'] ?? []))));
    }
}
