<script setup>
/*
 * One time through a workflow, as a way with its steps: what is done, whose turn it is, and what is ahead with its day. The step whose
 * turn it is stands under the way with what it needs and its buttons; what was done, by whom and with which document, is told under it.
 *
 * A step that needs approval waits for somebody else
 * to read what was done, and a step that needs a document is not done without one.
 */
import { computed } from 'vue';
import DateDue from './DateDue.vue';
import EvidenceList from './EvidenceList.vue';
import ResourceState from '../../ResourceState.vue';
import Stations from '../../marks/Stations.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { compliance as api } from '../../../api/endpoints.js';
import { useEntityResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { daysUntil, quoted, said, together, toneOf, wordFor } from '../../../lib/compliance.js';
import { evidenceFields, stepFields, stopFields } from '../../../lib/complianceForms.js';
import { formatDate, formatDateTime } from '../../../lib/format.js';

const props = defineProps({
    run: { type: Number, required: true },
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
});

const { t, locale } = useI18n();

const answer = useEntityResource((entity, signal) => api.workflowRun(entity, props.run, signal), () => [props.version, props.run].join());

const TONES = { current: 'info', waiting: 'neutral', awaiting_approval: 'warning', done: 'positive' };

const run = computed(() => answer.data.value?.data ?? { steps: [] });
const words = computed(() => answer.data.value?.meta.words.step_states ?? []);
const isTurn = (step) => ['current', 'awaiting_approval'].includes(step.state);
const stations = computed(() => run.value.steps.map((step) => ({
    key: step.id, name: said(step, locale.value, 'title'),
    state: step.state === 'done' ? 'done' : isTurn(step) ? (step.due_on && daysUntil(step.due_on) < 0 ? 'late' : 'now') : 'ahead',
    stateName: step.state === 'waiting' ? null : wordFor(words.value, step.state, locale.value),
    when: step.state === 'done' ? (step.carried_out_at ? formatDateTime(step.carried_out_at, locale.value) : null) : step.due_on ? formatDate(step.due_on, locale.value) : null,
    note: step.owner?.name ?? null,
})));
const turn = computed(() => run.value.steps.filter(isTurn));
/** The steps that are behind, and those ahead that say more than their name. */
const told = computed(() => run.value.steps.filter((step) => !isTurn(step) && (step.state === 'done' || step.detail || step.evidence_wanted || step.evidence.length > 0)));

const complete = (step) => props.actions.ask({
    title: said(step, locale.value, 'title'),
    note: step.needs_approval ? t('legal.compliance.workflow.goesToApproval') : null,
    fields: stepFields(t),
    save: (values) => api.completeStep(props.entity, step.id, values),
    saveLabel: t('legal.compliance.workflow.markDone'),
});
const settle = (step) => props.actions.act(`settle-${step.id}`, () => api.completeStep(props.entity, step.id, {}));
const attach = (step) => props.actions.ask({
    title: t('legal.compliance.evidence.add'),
    about: said(step, locale.value, 'title'),
    note: step.evidence_wanted,
    fields: evidenceFields(t),
    save: (values) => api.attach(props.entity, `compliance-workflows/run-steps/${step.id}`, values),
});
const stop = () => props.actions.ask({
    title: t('legal.compliance.workflow.stop'),
    about: said(run.value.workflow, locale.value, 'title'),
    fields: stopFields(t),
    save: (values) => api.stopRun(props.entity, props.run, values),
    saveLabel: t('legal.compliance.workflow.stop'),
    danger: true,
});
</script>

<template>
  <ResourceState :resource="answer" :rows="3">
    <Stations :items="stations" :label="said(run.workflow, locale, 'title') || t('legal.compliance.workflow.steps')" class="stations" />
    <section v-for="step in turn" :key="step.id" class="turn">
      <p class="turn__head">
        <bdi class="turn__name">{{ said(step, locale, 'title') }}</bdi>
        <StatusChip :tone="TONES[step.state] ?? toneOf(step.state)" :label="wordFor(words, step.state, locale)" />
        <DateDue v-if="step.due_on" :on="step.due_on" />
        <span class="quiet">{{ t('legal.compliance.ownedBy', { name: quoted(step.owner?.name) || t('legal.compliance.nobody') }) }}</span>
      </p>
      <p v-if="step.detail" class="quiet"><bdi>{{ step.detail }}</bdi></p>
      <p v-if="step.evidence_wanted && step.evidence.length === 0" class="quiet">{{ t('legal.compliance.workflow.wants', { what: quoted(step.evidence_wanted) }) }}</p>
      <EvidenceList v-if="step.evidence.length > 0" :evidence="step.evidence" :entity="entity" />
      <p v-if="step.carried_out_at" class="quiet">{{ together([step.carried_out_by, formatDateTime(step.carried_out_at, locale)], locale) }} <bdi v-if="step.note">{{ step.note }}</bdi></p>
      <p v-if="actions.mayWrite.value && step.state === 'current'" class="do">
        <UiButton size="sm" variant="primary" @click="complete(step)">{{ t('legal.compliance.workflow.markDone') }}</UiButton>
        <UiButton size="sm" @click="attach(step)">{{ t('legal.compliance.evidence.add') }}</UiButton>
      </p>
      <p v-else-if="step.state === 'awaiting_approval'" class="do">
        <router-link to="/legal/approvals" class="link">{{ t('legal.compliance.decision.where') }}</router-link>
        <UiButton v-if="actions.mayWrite.value" size="sm" :loading="actions.busy.value === `settle-${step.id}`" @click="settle(step)">{{ t('legal.compliance.workflow.afterApproval') }}</UiButton>
      </p>
    </section>
    <ul v-if="told.length > 0" class="told">
      <li v-for="step in told" :key="step.id">
        <bdi class="told__name">{{ said(step, locale, 'title') }}</bdi>
        <p v-if="step.detail" class="quiet"><bdi>{{ step.detail }}</bdi></p>
        <p v-if="step.evidence_wanted && step.evidence.length === 0" class="quiet">{{ t('legal.compliance.workflow.wants', { what: quoted(step.evidence_wanted) }) }}</p>
        <p v-if="step.carried_out_at" class="quiet">{{ together([step.carried_out_by, formatDateTime(step.carried_out_at, locale)], locale) }} <bdi v-if="step.note">{{ step.note }}</bdi></p>
        <EvidenceList v-if="step.evidence.length > 0" :evidence="step.evidence" :entity="entity" />
      </li>
    </ul>
    <p v-if="run.stopped_because" class="quiet"><bdi>{{ run.stopped_because }}</bdi></p>
    <p v-if="actions.mayWrite.value && run.state === 'running'" class="do">
      <UiButton size="sm" variant="ghost" @click="stop">{{ t('legal.compliance.workflow.stop') }}</UiButton>
    </p>
  </ResourceState>
</template>

<style scoped>
.stations { margin-block: var(--space-4); }
.turn { display: grid; gap: var(--space-1); padding-block: var(--space-3); border-block-start: 1px solid var(--line); }
.turn__head { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: 0; font-size: var(--type-1); }
.turn__name { font-size: var(--type-3); line-height: var(--leading-head); font-weight: var(--weight-name); color: var(--text); }
.told { display: grid; gap: var(--space-3); margin: 0; padding: var(--space-3) 0 0; list-style: none; border-block-start: 1px solid var(--line); }
.told__name { font-size: var(--type-1); font-weight: var(--weight-name); color: var(--text); }
.quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text-2); }
.do { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: var(--space-2) 0 0; }
.link { font-size: var(--type-1); color: var(--text); text-decoration-line: underline; }
</style>
