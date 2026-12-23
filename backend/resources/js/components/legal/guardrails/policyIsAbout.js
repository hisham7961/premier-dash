/* What a policy covers, as facts: whose operations, which of them, and what narrows it further. */
import { inLocale } from '../../../lib/bilingual.js';

/** `words` is what `useGuardrailWords()` and `useI18n()` give, together. */
export function policyIsAbout(about, { t, locale, operation, word, pick }) {
    const nameOf = (thing) => inLocale(thing, 'name', locale.value);

    return [
        { key: 'whose', label: t('legal.guardrail.whose'), value: nameOf(about.entity) ?? nameOf(about.company) ?? word('scope_kind', about.scope_kind) },
        { key: 'operation', label: t('legal.guardrail.operation'), value: about.operation ? operation(about.operation) : t('legal.guardrail.everyOperation') },
        { key: 'rule', label: t('legal.guardrail.rule'), value: pick(about.rule_version?.called) || about.rule_version?.label },
        { key: 'type', label: t('legal.guardrail.breachKind'), value: about.violation_type ? word('violation_type', about.violation_type) : null },
        { key: 'severity', label: t('legal.guardrail.breachSeverity'), value: about.severity ? word('severity_threshold', about.severity) : null },
        { key: 'place', label: t('legal.guardrail.place'), value: nameOf(about.jurisdiction) },
        { key: 'activity', label: t('legal.guardrail.activity'), value: about.activity ?? about.activity_code },
    ];
}
