<script setup>
/*
 * The accounts of books kept here that only some people may see, and the two acts on them. It stands with
 * the rights of one company and on the page that gives the accounts of Odoo their roles.
 */
import { computed } from 'vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate } from '../../../lib/format.js';
import { nameIn } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    entityId: { type: Number, required: true },
    closed: { type: Array, required: true },
    /** What could be marked besides. */
    accounts: { type: Array, required: true },
    /** The dialog of the page it stands on, which reads the page again afterwards. */
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const date = (value) => formatDate(value, locale.value);
const rows = computed(() => (props.closed).map((one) => ({ key: one.id, one, name: [one.name, one.code].filter(Boolean).join(' '), about: [t('legal.record.byOn', { who: nameIn(one.marked_by), on: date(one.marked_at) })] })));
const keyOf = ({ code, name }) => JSON.stringify([code, name]);
const mark = () => props.dialog.ask({
    title: t('legal.books.rights.close'), body: t('legal.books.rights.closeBody'), action: t('legal.books.rights.close'),
    fields: [{ key: 'account', type: 'choice', label: t('legal.books.account'), required: true, wide: true, options: props.accounts.map((one) => ({ value: keyOf(one), label: [one.name, one.code].filter(Boolean).join(' ') })) }],
    send: ({ account }) => { const [code, name] = JSON.parse(account); return api.closeAccount(props.entityId, { code, name, sensitive: true }); },
});
const open = (one) => props.dialog.ask({
    title: t('legal.books.rights.open'), about: [one.name, one.code].filter(Boolean).join(' '), body: t('legal.books.rights.openBody'), action: t('legal.books.rights.open'),
    send: () => api.closeAccount(props.entityId, { code: one.code, name: one.name, sensitive: false }),
});
</script>

<template>
  <RowList v-if="rows.length > 0" :rows="rows">
    <template #acts="{ row }"><UiButton size="sm" variant="ghost" @click="open(row.one)">{{ t('legal.books.rights.open') }}</UiButton></template>
  </RowList>
  <p v-else class="say">{{ t('legal.books.rights.noneClosed') }}</p>
  <div v-if="accounts.length > 0" class="acts"><UiButton size="sm" @click="mark">{{ t('legal.books.rights.close') }}</UiButton></div>
</template>

<style scoped>
.say { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.acts { display: flex; flex-wrap: wrap; gap: var(--space-2); margin-block-start: var(--space-2); }
</style>
