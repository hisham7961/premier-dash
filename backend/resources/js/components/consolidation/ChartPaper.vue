<script setup>
/*
 * The accounts of the group, and where each account of each company stands among them. A draft is
 * written on the page: an account of the group at a time, and the placings of one company together.
 */
import { computed } from 'vue';
import ChartPlacings from './ChartPlacings.vue';
import DataTable from '../DataTable.vue';
import LegalDialog from '../legal/LegalDialog.vue';
import NothingYet from '../legal/NothingYet.vue';
import PageSection from '../PageSection.vue';
import UiButton from '../UiButton.vue';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { choicesOf, said } from '../../lib/consolidation.js';
import { formatNumber } from '../../lib/format.js';
import { isolateFigures } from '../figureText.js';
import { consolidation as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useGroup } from '../../composables/useGroup.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    paper: { type: Object, required: true },
    /** A draft this reader may change. */
    editable: { type: Boolean, default: false },
});
const emit = defineEmits(['changed']);

const { t, tn, locale } = useI18n();
const { id } = useGroup();
const word = (key, params) => t(`consolidation.chart.${key}`, params);
const number = (n) => formatNumber(n, { locale: locale.value });
const dialog = useDialog((answer) => emit('changed', answer));

const accounts = computed(() => props.paper.accounts.map((account) => ({ ...account, id: account.code })));
const columns = computed(() => [
    { key: 'code', label: word('code'), mono: true, nowrap: true },
    { key: 'name', label: word('name'), primary: true },
    { key: 'class', label: word('class') },
    { key: 'placed', label: word('placedHere'), numeric: true },
    ...(props.editable ? [{ key: 'act', label: '', align: 'end' }] : []),
]);

/** The whole list goes back each time. An account that keeps its code keeps what stands on it. */
const send = (list) => api.change(id.value, 'charts', props.paper.id, {
    effective_from: props.paper.effective_from,
    note: props.paper.note,
    accounts: list.map(({ code, name, name_ar: nameAr, class: ofClass }) => ({ code, name, name_ar: nameAr, class: ofClass.code ?? ofClass })),
});

/** `account` is the one in hand, or null for a new one. */
const write = (account) => dialog.ask(async () => {
    const { data: options } = await api.options();

    return {
        title: account ? word('changeTitle', { account: asWritten(inLocale(account, 'name', locale.value)) }) : word('add'),
        action: t('app.save'),
        body: account ? word('changeBody') : null,
        held: account ? { ...account, class: account.class.code } : {},
        fields: [
            { key: 'code', type: 'text', label: word('code'), required: true, hint: word('codeHint') },
            { key: 'class', type: 'choice', label: word('class'), required: true, options: choicesOf(options.classes, locale.value) },
            { key: 'name', type: 'text', label: word('nameEn'), required: true, wide: true },
            { key: 'name_ar', type: 'text', label: word('nameAr'), required: true, wide: true },
        ],
        send: (body) => send([...props.paper.accounts.filter(({ code }) => code !== account?.code), body].sort((a, b) => a.code.localeCompare(b.code, 'en', { numeric: true }))),
        said: word('saved'),
    };
}, account?.code ?? 'new');

const remove = (account) => dialog.ask({
    title: word('removeTitle', { account: asWritten(inLocale(account, 'name', locale.value)) }),
    action: word('remove'),
    body: account.placed > 0 ? tn('consolidation.chart.removeBody', account.placed, { n: number(account.placed) }) : null,
    danger: true,
    send: () => send(props.paper.accounts.filter(({ code }) => code !== account.code)),
    said: word('saved'),
});
</script>

<template>
  <PageSection :title="word('accounts')" :subtitle="isolateFigures(tn('consolidation.chart.count', accounts.length, { n: number(accounts.length) }))" :framed="accounts.length > 0">
    <template v-if="editable" #actions><UiButton size="sm" :loading="dialog.opening.value === 'new'" @click="write(null)">{{ word('add') }}</UiButton></template>
    <DataTable v-if="accounts.length > 0" :columns="columns" :rows="accounts">
      <template #cell-name="{ row }"><bdi>{{ inLocale(row, 'name', locale) }}</bdi></template>
      <template #cell-class="{ value }">{{ said(value, locale) }}</template>
      <template #cell-placed="{ value }">{{ number(value) }}</template>
      <template #cell-act="{ row }">
        <span class="acts">
          <UiButton size="sm" variant="ghost" :aria-label="word('changeTitle', { account: row.code })" @click="write(row)">{{ t('app.edit') }}</UiButton>
          <UiButton size="sm" variant="ghost" :aria-label="word('removeTitle', { account: row.code })" @click="remove(row)">{{ word('remove') }}</UiButton>
        </span>
      </template>
    </DataTable>
    <NothingYet v-else :text="word('none')" />
  </PageSection>

  <ChartPlacings v-if="accounts.length > 0" :paper="paper" :editable="editable" @changed="emit('changed', $event)" />
  <LegalDialog :dialog="dialog" />
</template>

<style scoped>
.acts { display: inline-flex; flex-wrap: wrap; gap: var(--space-1); }
</style>
