<script setup>
/*
 * What is on its way into the books a company keeps here: drafts, what waits to be reviewed, and what
 * waits to be approved. Nothing in these lists counts yet.
 *
 * Three people stand behind an entry that counts. The server says which step the reader may take with
 * which record, and nobody is offered one on work of their own.
 */
import { computed } from 'vue';
import Paper from '../Paper.vue';
import ResourceState from '../../ResourceState.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { amount, nameOf } from '../../../lib/entityWords.js';
import { contentsOf, recordName, TONES, wayOf } from '../../../lib/ownBooks.js';
import { formatNumber } from '../../../lib/format.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useI18n } from '../../../i18n/index.js';

defineEmits(['change']);

const { t, tn, locale } = useI18n();
const { entityId, dialog } = useEntityRecord();
const hand = useAbout((entity, signal) => api.booksInHand(entity, signal));
const words = computed(() => ({ t, tn, locale: locale.value }));
const LISTS = ['to_approve', 'to_review', 'mine', 'of_others'];
/** The name of these two lists is the state of every row in them. */
const SAID_ABOVE = ['to_approve', 'to_review'];
/** What it is, then its day and what it rests on, then who had it in hand. What wants attention has a line of its own. */
function linesOf(one) {
    const [what, ...rest] = contentsOf(one, words.value);
    const way = wayOf(one, words.value);

    return [what, rest.join('. '), way.filter((line) => typeof line === 'string').join('. '), ...way.filter((line) => typeof line !== 'string')];
}
const lists = computed(() => LISTS.map((key) => ({
    key, name: t(`legal.books.hand.lists.${key}`),
    rows: (hand.data.value?.data[key] ?? []).map((one) => ({
        key: one.id, record: one,
        name: recordName(one, words.value), about: linesOf(one),
        amount: one.amount ? amount(one.amount, one.currency, locale.value) : null,
        ...(SAID_ABOVE.includes(key) ? {} : { state: nameOf(one.state_name, locale.value), tone: TONES[one.state] }),
    })),
})).filter(({ rows }) => rows.length > 0));

const cut = computed(() => LISTS.some((key) => (hand.data.value?.data[key] ?? []).length >= (hand.data.value?.meta?.at_most ?? Infinity)));

/** Several wait under each other, so a step says which of them it is taken with, and for how much. */
const step = (record, name, more = {}) => dialog.ask({
    about: recordName(record, words.value), note: record.amount ? amount(record.amount, record.currency, locale.value) : null,
    title: t(`legal.books.hand.${name}`), body: t(`legal.books.hand.${name}Body`), action: t(`legal.books.hand.${name}`), said: t(`legal.books.hand.${name}Said`),
    send: (sent) => api.bookStep(entityId.value, record.id, name, sent), ...more,
});
const why = () => [{ key: 'reason', type: 'text', label: t('legal.shared.why'), required: true, wide: true }];
const ACTS = [
    ['approve', 'approve', (one) => step(one, 'approve', { send: () => api.bookStep(entityId.value, one.id, 'approve', { seen_digest: one.digest }) })],
    ['review', 'review', (one) => step(one, 'review')],
    ['hand_in', 'hand-in', (one) => step(one, 'hand-in')],
];
const more = {
    back: (one) => step(one, 'return', { fields: why() }),
    away: (one) => step(one, 'close', { danger: true, send: () => (one.kind === 'file' ? api.closeBooks(entityId.value, one.id, {}) : api.discardDraft(entityId.value, one.id)) }),
};
</script>

<template>
  <Paper v-if="lists.length > 0 || hand.state.value !== 'ready'" :title="t('legal.books.hand.title')" :subtitle="t('legal.books.hand.body')">
    <ResourceState :resource="hand" :rows="2">
      <p v-if="cut" class="hand__cut">{{ t('legal.books.hand.firstOnly', { n: formatNumber(hand.data.value.meta.at_most, { locale }) }) }}</p>
      <div class="hands">
      <div v-for="list in lists" :key="list.key" class="hand">
        <h3 class="hand__name">{{ list.name }}</h3>
        <RowList :rows="list.rows">
          <template #aside="{ row }"><bdi v-if="row.amount" class="hand__amount">{{ row.amount }}</bdi></template>
          <template #acts="{ row }">
            <template v-for="[key, name, act] in ACTS" :key="key">
              <UiButton v-if="row.record.may[key]" size="sm" variant="primary" @click="act(row.record)">{{ t(`legal.books.hand.${name}`) }}</UiButton>
            </template>
            <UiButton v-if="row.record.may.change" size="sm" @click="$emit('change', row.record)">{{ t('legal.books.hand.change') }}</UiButton>
            <UiButton v-if="row.record.may.send_back" size="sm" variant="ghost" @click="more.back(row.record)">{{ t('legal.books.hand.return') }}</UiButton>
            <UiButton v-if="row.record.may.put_away" size="sm" variant="ghost" @click="more.away(row.record)">{{ t('legal.books.hand.close') }}</UiButton>
          </template>
        </RowList>
      </div>
      </div>
    </ResourceState>
  </Paper>
</template>

<style scoped>
/* The lists are of very different lengths: they run on from column to column, so that a long one does not stand alone in a row. */
.hands { columns: 24rem; column-gap: var(--space-6); }
.hand { break-inside: avoid; padding-block-end: var(--space-5); }
.hand__name { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text); }
.hand__cut { margin: 0 0 var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.hand__amount { font-size: var(--type-1); font-weight: var(--weight-word); font-variant-numeric: tabular-nums; color: var(--text); white-space: nowrap; }
</style>
