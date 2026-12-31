<script setup>
/*
 * What is left of one closing: the steps, those still open first, and beside them what the books themselves still need and what other
 * people were asked for.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ClosingAdvice from './ClosingAdvice.vue';
import ClosingExceptions from './ClosingExceptions.vue';
import ClosingMissing from './ClosingMissing.vue';
import NoteLine from '../../ui/NoteLine.vue';
import Tile from '../../layout/Tile.vue';
import UiIcon from '../../UiIcon.vue';
import RowList from '../RowList.vue';
import UiButton from '../../UiButton.vue';
import { isolateFigures } from '../../figureText.js';
import { closing as api } from '../../../api/endpoints.js';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { heldByTheBooks, wouldGiveUp } from '../../../lib/closing.js';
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
/** With how many of the records that were read it is about, where a check of the books says it. */
const books = computed(() => heldByTheBooks(readiness.value).map((hold) => {
    const found = readiness.value.reconciliation.findings.find(({ key }) => key === hold.subject);

    return { ...said([hold])[0], of: found?.affected > 0 && found.examined > 0 ? found : null };
}));
const since = computed(() => said(readiness.value.noticed_since_approval ?? []));

const figure = (number) => formatNumber(number, { locale: locale.value });
const progress = computed(() => {
    const { items } = readiness.value.checklist;

    return isolateFigures(t('legal.closing.work.progress', { done: figure(items.filter(({ complete }) => complete).length), all: figure(items.length) }));
});

const label = (step) => inLocale(step, 'label', locale.value);
const doneBy = (step) => t('legal.closing.work.doneBy', { name: asWritten(step.completed_by), date: formatDate(step.completed_at, locale.value) });
/** Who did the steps and when, once over the list where it was the same for three of them or more. */
const byOne = computed(() => { const done = readiness.value.checklist.items.filter(({ complete }) => complete).map(doneBy); return done.length > 2 && new Set(done).size === 1 ? done[0] : null; });
/** What is still open comes first, in the order of the list. */
const steps = computed(() => [...readiness.value.checklist.items].sort((a, b) => Number(a.complete) - Number(b.complete)).map((step) => ({
    key: step.key,
    step,
    done: step.complete,
    name: label(step),
    about: [
        step.complete
            ? !byOne.value && doneBy(step)
            : inLocale(step, 'evidence', locale.value),
        step.evidence_reference && t('legal.closing.work.evidence', { what: asWritten(step.evidence_reference) }),
    ].filter(Boolean),
    quote: step.note,
    state: !step.blocking && !step.complete ? t('legal.closing.work.optional') : null,
})));
const mayRecord = (step) => props.one.may.steps.includes(step.key);

const complete = (step) => ({
    title: label(step),
    action: t('legal.closing.work.markDone'),
    body: [inLocale(step, 'evidence', locale.value), wouldGiveUp(props.one) && t('legal.closing.work.countsAsPreparing')].filter(Boolean).join(' '),
    fields: [
        { key: 'evidence_reference', type: 'text', label: t('legal.closing.work.reference'), hint: t('legal.closing.work.referenceHint'), wide: true },
        { key: 'note', type: 'long', label: t('legal.closing.work.note') },
    ],
    send: (body) => api.complete(props.one.id, step.key, body),
});

const undo = (step) => ({
    title: t('legal.closing.work.undoTitle'),
    about: label(step),
    action: t('legal.closing.work.undo'),
    body: t('legal.closing.work.undoBody'),
    send: () => api.undo(props.one.id, step.key),
});
</script>

<template>
  <div class="work">
    <div class="work__own">
      <Tile v-if="since.length > 0" :title="t('legal.closing.work.since')"><RowList bare :rows="since" /></Tile>

      <Tile :title="t('legal.closing.work.checklist')">
        <p class="steps__by">{{ isolateFigures(progress) }}</p>
        <p v-if="byOne" class="steps__by">{{ isolateFigures(byOne) }}</p>
        <ul class="steps">
          <li v-for="row in steps" :key="row.key" :class="{ 'is-done': row.done, 'is-held': row.step.held_by }">
            <span class="steps__mark" aria-hidden="true"><UiIcon v-if="row.done" name="check" :size="16" /></span>
            <div>
              <h3>{{ row.name }}<span class="sr-only">{{ ' ' }}{{ t(row.done ? 'legal.frame.done' : 'legal.frame.notDone') }}</span></h3>
              <p v-for="line in row.about" :key="line">{{ isolateFigures(line) }}</p>
              <p v-if="row.step.held_by" class="steps__held">{{ isolateFigures(t('legal.closing.work.heldBy', { what: inLocale(row.step.held_by, 'detail', locale) })) }}</p>
              <blockquote v-if="row.quote"><bdi>{{ row.quote }}</bdi></blockquote>
              <p v-if="row.state">{{ row.state }}</p>
            </div>
            <div class="steps__acts">
              <router-link v-if="mayRecord(row.step) && !row.done && row.step.held_by" :to="{ query: { ...route.query, view: 'figures' } }" replace class="more">{{ t('legal.closing.work.seeChecks') }}</router-link>
              <UiButton v-else-if="mayRecord(row.step) && !row.done" variant="secondary" size="sm" @click="dialog.ask(complete(row.step))">{{ t('legal.closing.work.markDone') }}</UiButton>
              <UiButton v-else-if="mayRecord(row.step)" variant="ghost" size="sm" @click="dialog.ask(undo(row.step))">{{ t('legal.closing.work.undo') }}</UiButton>
            </div>
          </li>
        </ul>
        <details v-if="readiness.checklist.retired.length > 0" class="retired">
          <summary>{{ t('legal.closing.work.retired') }}</summary>
          <p v-for="step in readiness.checklist.retired" :key="step.key">{{ label(step) ?? step.key }}</p>
        </details>
      </Tile>

      <!-- What the books still hold, against all that was read: it settles itself once they do. -->
      <Tile v-if="books.length > 0" :title="t('legal.closing.work.books')">
        <template #acts><router-link :to="{ query: { ...route.query, view: 'figures' } }" replace class="more">{{ t('legal.closing.work.seeChecks') }}</router-link></template>
        <ul class="books">
          <li v-for="row in books" :key="row.key">
            <p>{{ isolateFigures(row.about[0]) }}</p>
            <span v-if="row.of" class="books__of" aria-hidden="true"><i :style="{ inlineSize: `${Math.max(3, (row.of.affected / row.of.examined) * 100)}%` }" /></span>
          </li>
        </ul>
        <NoteLine :notes="[t('legal.closing.work.booksNote')]" />
      </Tile>
      <ClosingExceptions :one="one" :dialog="dialog" />
    </div>

    <div class="work__others">
      <ClosingMissing :one="one" :dialog="dialog" />
      <ClosingAdvice :one="one" :dialog="dialog" />
    </div>
  </div>
</template>

<style scoped>
.work, .work__own, .work__others { display: grid; align-content: start; gap: var(--space-2); min-inline-size: 0; }
.work__own > :deep(*), .work__others > :deep(*) { grid-column: auto; }
@media (min-width: 1100px) { .work { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
.steps__by { margin: 0 0 var(--space-3); font-size: var(--type-1); color: var(--text-2); }
.steps { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.steps li { display: grid; grid-template-columns: 32px minmax(0, 1fr) auto; gap: 0 var(--space-3); padding-block: var(--space-3); }
.steps li.is-done { padding-block: var(--space-2); }
.steps__mark { display: grid; place-items: center; inline-size: 32px; block-size: 32px; border-radius: var(--corner-small); box-shadow: inset 0 0 0 2px var(--rest-lit); }
.is-done > .steps__mark { background: var(--sky-hue); color: var(--sky-on); box-shadow: none; }
.is-held > .steps__mark { background: var(--coral-hue); box-shadow: none; }
.steps :is(h3, p) { margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.steps h3 { font-size: var(--type-3); font-weight: var(--weight-name); }
.is-done h3 { font-size: var(--type-2); font-weight: var(--weight-word); }
.steps p { max-inline-size: 62ch; font-size: var(--type-1); color: var(--text-2); }
.steps .steps__held { font-weight: var(--weight-word); color: var(--critical); }
.steps blockquote { margin: var(--space-1) 0; font-size: var(--type-2); }
.steps__acts { align-self: start; }
.more { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); text-underline-offset: 3px; }
.retired { font-size: var(--type-1); color: var(--text-2); }
.books { display: grid; gap: var(--space-3); margin: 0 0 var(--space-3); padding: 0; list-style: none; }
.books p { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); }
.books__of { display: block; block-size: 14px; margin-block-start: var(--space-2); overflow: hidden; border-radius: var(--corner-pill); background: var(--rest); }
.books__of i { display: block; block-size: 100%; border-radius: inherit; background: var(--coral-hue); }
@media (max-width: 480px) { .steps li { grid-template-columns: 32px minmax(0, 1fr); } .steps__acts { grid-column: 2; padding-block-start: var(--space-2); } .steps__acts:empty { display: none; } }
</style>
