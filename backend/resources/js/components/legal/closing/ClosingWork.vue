<script setup>
/*
 * What is left of one closing: what the books themselves still need, the steps, and what other
 * people were asked for.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ClosingExceptions from './ClosingExceptions.vue';
import ClosingMissing from './ClosingMissing.vue';
import PageSection from '../../PageSection.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { closing as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { heldByTheBooks } from '../../../lib/closing.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    one: { type: Object, required: true },
    dialog: { type: Object, required: true },
});

const { t, locale } = useI18n();
const route = useRoute();

const readiness = computed(() => props.one.readiness);
const said = (holds) => holds.map((hold) => ({ key: `${hold.reason}:${hold.subject}`, about: [inLocale(hold, 'detail', locale.value)] }));
const books = computed(() => said(heldByTheBooks(readiness.value)));
const since = computed(() => said(readiness.value.noticed_since_approval ?? []));

const figure = (number) => formatNumber(number, { locale: locale.value });
const progress = computed(() => {
    const { items } = readiness.value.checklist;

    return isolateFigures(t('legal.closing.work.progress', { done: figure(items.filter(({ complete }) => complete).length), all: figure(items.length) }));
});

const label = (step) => inLocale(step, 'label', locale.value);
const steps = computed(() => readiness.value.checklist.items.map((step) => ({
    key: step.key,
    step,
    done: step.complete,
    name: label(step),
    about: [
        step.complete
            ? t('legal.closing.work.doneBy', { name: asWritten(step.completed_by), date: formatDate(step.completed_at, locale.value) })
            : inLocale(step, 'evidence', locale.value),
        step.evidence_reference && t('legal.closing.work.evidence', { what: asWritten(step.evidence_reference) }),
        step.held_by && { text: t('legal.closing.work.heldBy', { what: inLocale(step.held_by, 'detail', locale.value) }), tone: 'danger' },
    ],
    quote: step.note,
    state: !step.blocking && !step.complete ? t('legal.closing.work.optional') : null,
})));
const mayRecord = (step) => props.one.may.steps.includes(step.key);

/** Somebody who could still review or approve the period gives that up by working on it, and is told so first. */
const wouldGiveUp = computed(() => props.one.steps.some(({ step, why_not: why }) => step !== 'prepare' && why === null));

const complete = (step) => ({
    title: label(step),
    action: t('legal.closing.work.markDone'),
    body: [inLocale(step, 'evidence', locale.value), wouldGiveUp.value && t('legal.closing.work.countsAsPreparing')].filter(Boolean).join(' '),
    fields: [
        { key: 'evidence_reference', type: 'text', label: t('legal.closing.work.reference'), hint: t('legal.closing.work.referenceHint'), wide: true },
        { key: 'note', type: 'long', label: t('legal.closing.work.note') },
    ],
    send: (body) => api.complete(props.one.id, step.key, body),
});

const undo = (step) => ({
    title: t('legal.closing.work.undoTitle'),
    action: t('legal.closing.work.undo'),
    body: t('legal.closing.work.undoBody'),
    send: () => api.undo(props.one.id, step.key),
});
</script>

<template>
  <PageSection v-if="books.length > 0" :title="t('legal.closing.work.books')" :subtitle="t('legal.closing.work.booksNote')">
    <template #actions><router-link :to="{ query: { ...route.query, view: 'figures' } }" replace class="more">{{ t('legal.closing.work.seeChecks') }}</router-link></template>
    <RowList :rows="books" />
  </PageSection>

  <PageSection v-if="since.length > 0" :title="t('legal.closing.work.since')"><RowList :rows="since" /></PageSection>

  <PageSection :title="t('legal.closing.work.checklist')" :subtitle="progress">
    <RowList :rows="steps">
      <template #acts="{ row }">
        <router-link v-if="mayRecord(row.step) && !row.done && row.step.held_by" :to="{ query: { ...route.query, view: 'figures' } }" replace class="more">{{ t('legal.closing.work.seeChecks') }}</router-link>
        <UiButton v-else-if="mayRecord(row.step) && !row.done" variant="secondary" size="sm" @click="dialog.ask(complete(row.step))">{{ t('legal.closing.work.markDone') }}</UiButton>
        <UiButton v-else-if="mayRecord(row.step)" variant="ghost" size="sm" @click="dialog.ask(undo(row.step))">{{ t('legal.closing.work.undo') }}</UiButton>
      </template>
    </RowList>
    <details v-if="readiness.checklist.retired.length > 0" class="retired">
      <summary>{{ t('legal.closing.work.retired') }}</summary>
      <p v-for="step in readiness.checklist.retired" :key="step.key">{{ label(step) ?? step.key }}</p>
    </details>
  </PageSection>

  <ClosingMissing :one="one" :dialog="dialog" />
  <ClosingExceptions :one="one" :dialog="dialog" />
</template>

<style scoped>
.more { font-size: 13.5px; font-weight: 600; color: var(--brand-ink); }
.retired { padding: 10px 2px 0; font-size: 13.5px; line-height: 1.7; color: var(--text-muted); }
.retired summary { cursor: pointer; font-weight: 600; }
.retired p { margin: 4px 0 0; }
</style>
