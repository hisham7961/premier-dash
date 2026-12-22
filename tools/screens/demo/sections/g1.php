<?php

declare(strict_types=1);

/*
 * Guardrails with something to say: a breach on record, policies at every strength and every stage
 * of being agreed, and operations they let through, warned about, held and refused.
 *
 * On the same invented companies as `legal.php`. The rule, the breach and every name are made up.
 */

use App\Domain\Access\Permissions;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Models\Approval;
use App\Models\Company;
use App\Models\LegalGuardrailDecision;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

return static function (LegalDemoWorld $world): void {
    (function (): void {
        /** @var LegalDemoWorld $this */
        $clock = static function (?CarbonImmutable $when): void {
            Carbon::setTestNow($when);
            CarbonImmutable::setTestNow($when);
        };
        $at = static function (int $hoursAgo) use ($clock): void {
            $clock(null);
            $clock($hoursAgo === 0 ? null : CarbonImmutable::now('UTC')->subHours($hoursAgo));
            // The mirror was built once, and these days are spread over a month.
            DB::table('sync_checkpoints')->update(['last_success_at' => now()->subMinutes(10), 'last_attempt_at' => now()->subMinutes(10)]);
        };
        $try = function (User $as, string $method, string $path, array $body = []): ?array {
            try {
                return $this->call($as, $method, $path, $body);
            } catch (RuntimeException $e) {
                // Being held or refused is what most of these are for.
                if (preg_match('/answered 4(09|23)/', $e->getMessage()) !== 1) {
                    throw $e;
                }

                return null;
            }
        };

        $trading = $this->entities['trading'];
        $gulf = $this->entities['emirates'];
        $first = Company::query()->orderBy('id')->firstOrFail();

        // ── A rule nobody wrote, and a breach of it somebody established ─────────────────────
        // The same one the expansion pages quote, where their section has already written it.
        $rule = LegalRule::query()->where('key', 'formation.records')
            ->whereRelation('pack', 'jurisdiction_id', $this->kuwait->id)->first()?->activeVersion();
        if (! $rule instanceof LegalRuleVersion) {
            $rule = $this->approvedRule($this->kuwait, RuleOutcome::RECORD_KEEPING, ['years' => 5],
                key: 'formation.records', packCode: 'KW.company_formation', topic: 'company_formation');
            LegalRule::query()->whereKey($rule->legal_rule_id)->update(['title' => 'Keep the books for five years (example)', 'title_ar' => 'الاحتفاظ بالدفاتر خمس سنوات (مثال)']);
        }

        $breach = (int) $this->call($this->owner, 'POST', "/legal/entities/{$trading->id}/risks", [
            'title' => 'The purchase ledger for 2024 is missing two months', 'title_ar' => 'دفتر المشتريات لعام 2024 ينقصه شهران',
            'description' => 'Example record. Nothing in it is real.', 'description_ar' => 'سجل تجريبي لا يمتّ إلى الواقع بصلة.',
            'severity' => 'high', 'likelihood' => 'almost_certain', 'provenance' => 'observed',
            'detected_on' => now()->subDays(26)->toDateString(), 'jurisdiction_id' => $this->kuwait->id, 'legal_rule_version_id' => $rule->id,
        ])['data']['id'];
        $this->call($this->owner, 'POST', "/legal/entities/{$trading->id}/risks/{$breach}/evidence", [
            'kind' => 'filing_receipt', 'reference' => 'EXAMPLE-LEDGER-2024', 'provenance' => 'observed',
        ]);
        $this->call($this->owner, 'POST', "/legal/entities/{$trading->id}/risks/{$breach}/promotion", ['determination' => 'established']);

        // ── Policies, and how far each has got ───────────────────────────────────────────────
        $policy = fn (array $about, array $says): array => $this->call($this->owner, 'POST', '/legal/guardrails/policies', $about + $says + [
            'mode' => 'advisory', 'advice' => 'observe', 'trigger' => 'on_finding',
            'on_outage' => 'proceed', 'on_stale_rule' => 'proceed', 'on_integration_unavailable' => 'proceed', 'on_missing_evidence' => 'proceed',
        ])['data'];
        $agree = function (array $policy): array {
            $approval = Approval::query()->withoutGlobalScopes()->findOrFail($policy['proposed']['approval']['id']);

            return $this->call($this->second(), 'POST', "/legal/approvals/{$approval->id}/approval", [
                'seen_digest' => (string) $approval->payload_digest, 'qualification' => 'Example compliance officer',
            ]);
        };
        $start = function (array $policy) use ($agree): array {
            $agree($policy);

            return $this->call($this->owner, 'POST', "/legal/guardrails/versions/{$policy['proposed']['id']}/activation")['data'];
        };
        $entity = ['scope_kind' => 'legal_entity', 'legal_entity_id' => $trading->id];

        $at(24 * 21);
        $start($policy(['scope_kind' => 'global'], [
            'advice' => 'warn', 'title' => 'Say so whenever a breach is on record', 'title_ar' => 'التنبيه كلما كانت هناك مخالفة مسجَّلة',
            'rationale' => 'Whoever is working should know that something about the company is not settled.',
        ]));
        $files = $start($policy($entity + ['operation' => 'export.produce', 'severity' => 'high'], [
            'mode' => 'approval', 'title' => 'Files wait while the ledger is incomplete', 'title_ar' => 'الملفات تنتظر ما دام الدفتر ناقصاً',
            'rationale' => 'A report drawn from incomplete books should be looked at by somebody before it is handed to anybody.',
            'on_outage' => 'hold', 'escalate_after_hours' => 24,
        ]));

        $at(24 * 14);
        $start($this->call($this->owner, 'POST', "/legal/guardrails/policies/{$files['id']}/versions", [
            'mode' => 'approval', 'advice' => 'observe', 'trigger' => 'on_finding',
            'title' => 'Files wait while the ledger is incomplete', 'title_ar' => 'الملفات تنتظر ما دام الدفتر ناقصاً',
            'rationale' => 'A report drawn from incomplete books should be looked at by somebody before it is handed to anybody. Shortened to a working day so that nobody waits over a weekend.',
            'on_outage' => 'hold', 'on_stale_rule' => 'proceed', 'on_integration_unavailable' => 'proceed', 'on_missing_evidence' => 'proceed',
            'escalate_after_hours' => 8,
        ])['data']);
        $start($policy($entity + ['operation' => 'closing.advance', 'legal_rule_version_id' => $rule->id], [
            'mode' => 'enforcement', 'title' => 'No closing on incomplete books', 'title_ar' => 'لا إقفال على دفاتر ناقصة',
            'rationale' => 'Two months of purchases are missing. A month signed on top of them would have to be opened again.',
            'on_outage' => 'hold', 'on_stale_rule' => 'hold',
        ]));

        // Waiting to be agreed, agreed and waiting to be started, and one that has been ended.
        $at(24 * 3);
        $policy($entity + ['operation' => 'draft.finalise', 'legal_rule_version_id' => $rule->id], [
            'mode' => 'enforcement', 'title' => 'No final letter about the ledger', 'title_ar' => 'لا خطاب نهائي بشأن الدفتر',
            'rationale' => 'Nothing should be marked as ready to go out while the ledger it describes is incomplete.', 'on_stale_rule' => 'hold',
        ]);
        $agree($policy(['scope_kind' => 'legal_entity', 'legal_entity_id' => $gulf->id, 'operation' => 'approval.grant'], [
            'mode' => 'approval', 'trigger' => 'every_time', 'title' => 'A second look at every approval in the free zone company',
            'title_ar' => 'نظرة ثانية على كل اعتماد في شركة المنطقة الحرة', 'rationale' => 'The company is new and its approvers are still learning what they may agree to.',
        ]));
        $ended = $start($policy(['scope_kind' => 'legal_entity', 'legal_entity_id' => $gulf->id, 'operation' => 'export.produce'], [
            'advice' => 'warn', 'trigger' => 'every_time', 'title' => 'Note every file', 'title_ar' => 'تدوين كل ملف', 'rationale' => 'To see how many files leave in a week.',
        ]));
        $start($this->call($this->owner, 'POST', "/legal/guardrails/policies/{$ended['id']}/ending", ['reason' => 'A week was enough to see it.'])['data']);

        // ── What people tried ────────────────────────────────────────────────────────────────
        $clerk = $this->person('Example clerk with a long name, accounts and reporting', 'clerk@example.test', [
            Permissions::REPORTS_EXPORT, Permissions::SALES_VIEW, Permissions::PRODUCTS_VIEW, Permissions::FINANCE_VIEW, Permissions::INVENTORY_VIEW, Permissions::REPORTS_VIEW_COMBINED, Permissions::FINANCE_VIEW_RECEIVABLES, Permissions::SALES_VIEW_CUSTOMERS,
        ]);
        $clerk->companies()->sync([$first->id]);
        $clerk = $clerk->fresh() ?? $clerk;
        $file = static fn (string $report, string $format = 'xlsx'): array => ['report' => $report, 'format' => $format, 'range' => 'last_month'];

        foreach ([[300, 'sales_by_product'], [220, 'sales_by_customer'], [100, 'invoices']] as [$ago, $report]) {
            $at($ago);
            $try($clerk, 'POST', '/exports', $file($report));
        }

        $held = LegalGuardrailDecision::query()->withoutGlobalScopes()->where('effect', 'held')->orderBy('id')->pluck('id')->all();

        if (count($held) >= 3) {
            $at(290);
            $this->call($this->second(), 'POST', "/legal/guardrails/decisions/{$held[0]}/override", [
                'reason' => 'The bank asked for this report by Thursday and the missing months are not in it.', 'hours' => 48,
            ]);
            $at(289);
            $try($clerk, 'POST', '/exports', $file('sales_by_product'));
            $at(219);
            $approval = Approval::query()->withoutGlobalScopes()->where('subject_id', $held[1])->where('operation', 'like', '%guardrail%')->where('status', 'pending')->firstOrFail();
            $this->call($this->second(), 'POST', "/legal/approvals/{$approval->id}/approval", ['seen_digest' => (string) $approval->payload_digest]);
            $at(218);
            $try($clerk, 'POST', '/exports', $file('sales_by_customer'));
        }

        $at(20);
        $try($clerk, 'POST', '/exports', $file('receivables_ageing', 'pdf'));
        $at(3);
        $try($this->owner, 'POST', '/exports', $file('financial_summary'));

        // ── Who opens the trading company, beside the people who hold it ─────────────────────
        // They hold no company: a person who does is let in by that, and is not given a second way.
        $this->person('Example adviser from an outside tax office with a long name', 'adviser@example.test', [Permissions::LEGAL_VIEW])->companies()->sync([]);
        $this->person('Example planner', 'planner@example.test', [])->companies()->sync([]);
        $access = fn (string $who, string $kind, string $purpose, ?string $until): array => $this->call($this->owner, 'POST', "/legal/entities/{$trading->id}/access", [
            'sign_in_name' => $who, 'kind' => $kind, 'purpose' => $purpose, 'until' => $until,
        ])['data'];

        $at(24 * 30);
        $planner = $access('planner@example.test', 'colleague', 'Preparing the budget for next year', null);
        $access('adviser@example.test', 'advisor', 'Reading the 2024 purchase ledger before the review', now()->addDays(40)->toDateString());
        $at(24 * 5);
        $this->call($this->owner, 'POST', "/legal/entities/{$trading->id}/access/{$planner['id']}/revocation", ['reason' => 'The budget has been agreed.']);
        $access('planner@example.test', 'colleague', 'Following the purchase ledger until it is complete', null);
        $at(0);
    })->call($world);
};
