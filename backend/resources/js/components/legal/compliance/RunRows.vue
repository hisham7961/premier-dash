<script setup>
/*
 * Times through a workflow, one to a row: what it is about or which workflow it is, how far it got,
 * whose turn it is and by when. Its steps open beneath it.
 */
import DateDue from './DateDue.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import WorkflowRun from './WorkflowRun.vue';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { quoted, runIsFor, said, toneOf } from '../../../lib/compliance.js';
import { formatDate, formatNumber } from '../../../lib/format.js';

defineProps({
    /** On a workflow's own row each says what it is `about`; on the page of an entry, its `title`. */
    runs: { type: Array, required: true },
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
});
/** The run whose steps are on screen. */
const shown = defineModel('shown', { type: Number, default: null });

const { t, locale } = useI18n();
const count = (n) => formatNumber(n, { locale: locale.value });
</script>

<template>
  <ul class="runs">
    <li v-for="run in runs" :key="run.id">
      <p v-if="run.about || run.title" class="what">
        <router-link v-if="run.about?.link" :to="run.about.link" class="what__link">{{ runIsFor(t, run.about, locale) }}</router-link>
        <template v-else-if="run.about">{{ runIsFor(t, run.about, locale) }}</template>
        <bdi v-else>{{ said(run, locale, 'title') }}</bdi>
      </p>
      <div class="run">
        <span>{{ t('legal.compliance.workflow.startedOn', { date: formatDate(run.started_on, locale) }) }}</span>
        <StatusChip :tone="toneOf(run.state)" :label="said(run, locale, 'state_label')" />
        <span class="quiet">{{ isolateFigures(t('legal.compliance.workflow.doneOf', { done: count(run.done), of: count(run.of) })) }}</span>
        <UiButton size="sm" variant="ghost" :aria-expanded="shown === run.id" @click="shown = shown === run.id ? null : run.id">{{ t(shown === run.id ? 'legal.compliance.workflow.hideSteps' : 'legal.compliance.workflow.showSteps') }}</UiButton>
      </div>
      <p v-if="run.now" class="now">
        <span>{{ t('legal.compliance.workflow.nowAt', { step: quoted(said(run.now, locale, 'title')) }) }}</span>
        <span class="quiet">{{ t('legal.compliance.ownedBy', { name: quoted(run.now.owner) || t('legal.compliance.nobody') }) }}</span>
        <DateDue v-if="run.now.due_on" :on="run.now.due_on" />
        <strong v-if="run.now.overdue" class="bad">{{ t('legal.compliance.control.late') }}</strong>
      </p>
      <WorkflowRun v-if="shown === run.id" :run="run.id" :entity="entity" :actions="actions" :version="version" />
    </li>
  </ul>
</template>

<style scoped>
.runs { margin: 0; padding: 0; list-style: none; }
.runs { display: grid; gap: var(--space-4); }
.what { margin: 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: var(--weight-name); color: var(--text); }
.what__link { color: inherit; text-decoration: none; }
.what__link:hover { text-decoration: underline; }
.run, .now { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); color: var(--text); }
.now { align-items: baseline; font-size: var(--type-1); }
.quiet { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.bad { font-weight: var(--weight-name); color: var(--critical); }
</style>
