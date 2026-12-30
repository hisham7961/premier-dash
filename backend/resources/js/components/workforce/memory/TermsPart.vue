<script setup>
/* What an office agreed for each kind, drawn as its way: whether an employee may keep it without a person, how long it holds, and when its text goes. */
import { computed } from 'vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import TermsDrawn from './TermsDrawn.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useWorkforceApi, useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ meta: { type: Object, default: null } });

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.memory.terms.${key}`, values);
const office = useWorkforceApi();
const terms = useWorkforceResource((ask) => ask('/knowledge/terms'));
const dialog = useDialog(() => terms.load());
const mayAgree = computed(() => (props.meta?.may ?? []).includes('agree_on_terms'));

const kind = (row) => t(`workforce.memory.kind.${row.kind}`);
const days = (n, none) => (n === null ? word(none) : isolateFigures(tn('workforce.memory.terms.days', n, { n: formatNumber(n, { locale: locale.value }) })));
const lines = computed(() => (terms.data.value?.data ?? []).map((row) => ({
    kind: row.kind, name: kind(row), byRule: row.may_be_by_rule && row.by_rule, enters: word(row.may_be_by_rule ? (row.by_rule ? 'yes' : 'no') : 'never'),
    stays: days(row.stays_days, 'noEnd'), forget: days(row.forget_after_days, 'noForget'), goes: row.forget_after_days !== null,
})));

const change = (row) => dialog.ask({
    title: word('title', { kind: asWritten(kind(row)) }), body: word('body'), action: word('change'), said: word('saved'),
    held: { by_rule: row.by_rule, stays_days: row.stays_days, forget_after_days: row.forget_after_days },
    fields: [
        ...(row.may_be_by_rule ? [{ key: 'by_rule', type: 'yes_no', label: word('byRuleField'), hint: word('byRuleHint'), required: true, wide: true }] : []),
        { key: 'stays_days', type: 'number', label: word('staysField'), hint: word('staysHint') },
        { key: 'forget_after_days', type: 'number', label: word('forgetField'), hint: word('forgetHint') },
    ],
    send: ({ by_rule: byRule = false, stays_days: stays = null, forget_after_days: forget = null }) => office.put('/knowledge/terms', { kind: row.kind, by_rule: byRule, stays_days: stays, forget_after_days: forget }),
});
</script>

<template>
  <div class="part">
    <WorkforceRegion :title="t('workforce.memory.parts.terms')" :subtitle="word('subtitle')" :resource="terms" :rows="7">
      <TermsDrawn :terms="lines" :may-change="mayAgree" @change="(its) => change(terms.data.value.data.find((row) => row.kind === its))" />
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.part { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
</style>
