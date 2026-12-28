<script setup>
/* What an office agreed for each kind: whether an employee may keep it without a person, how long it holds, and when its text goes. */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import LegalDialog from '../../legal/LegalDialog.vue';
import UiButton from '../../UiButton.vue';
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
const columns = computed(() => [...['kind', 'byRule', 'stays', 'forget'].map((key) => ({ key, label: word(key), sentence: true, primary: key === 'kind' })), ...(mayAgree.value ? [{ key: 'act', label: t('workforce.shell.settings.act') }] : [])]);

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
    <p class="lead">{{ word('subtitle') }}</p>
    <WorkforceRegion framed quiet :title="t('workforce.memory.parts.terms')" :resource="terms" :rows="7">
      <DataTable :columns="columns" :rows="terms.data.value?.data ?? []" row-key="kind">
        <template #cell-kind="{ row }">{{ kind(row) }}</template>
        <template #cell-byRule="{ row }">{{ word(row.may_be_by_rule ? (row.by_rule ? 'yes' : 'no') : 'never') }}</template>
        <template #cell-stays="{ row }">{{ days(row.stays_days, 'noEnd') }}</template>
        <template #cell-forget="{ row }">{{ days(row.forget_after_days, 'noForget') }}</template>
        <template #cell-act="{ row }"><UiButton size="sm" :aria-label="`${word('change')}: ${kind(row)}`" @click="change(row)">{{ word('change') }}</UiButton></template>
      </DataTable>
    </WorkforceRegion>
    <LegalDialog :dialog="dialog" />
  </div>
</template>

<style scoped>
.part { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
.lead { margin: 0; max-width: 78ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
