<script setup>
/*
 * One time through a workflow, step by step.
 *
 * The step whose turn it is carries the buttons. A step that needs approval waits for somebody else
 * to read what was done, and a step that needs a document is not done without one.
 */
import DateDue from './DateDue.vue';
import EvidenceList from './EvidenceList.vue';
import ResourceState from '../../ResourceState.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { compliance as api } from '../../../api/endpoints.js';
import { useEntityResource } from '../../../composables/useLegalScope.js';
import { useI18n } from '../../../i18n/index.js';
import { quoted, said, together, toneOf, wordFor } from '../../../lib/compliance.js';
import { evidenceFields, stepFields, stopFields } from '../../../lib/complianceForms.js';
import { formatDateTime } from '../../../lib/format.js';

const props = defineProps({
    run: { type: Number, required: true },
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
});

const { t, locale } = useI18n();

const answer = useEntityResource((entity, signal) => api.workflowRun(entity, props.run, signal), () => [props.version, props.run].join());

const TONES = { current: 'info', waiting: 'neutral', awaiting_approval: 'warning', done: 'positive' };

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
    note: step.evidence_wanted,
    fields: evidenceFields(t),
    save: (values) => api.attach(props.entity, `compliance-workflows/run-steps/${step.id}`, values),
});
const stop = () => props.actions.ask({
    title: t('legal.compliance.workflow.stop'),
    fields: stopFields(t),
    save: (values) => api.stopRun(props.entity, props.run, values),
    saveLabel: t('legal.compliance.workflow.stop'),
    danger: true,
});
</script>

<template>
  <ResourceState :resource="answer" :rows="3">
    <ol class="steps">
      <li v-for="step in answer.data.value.data.steps" :key="step.id" class="step" :class="`step--${step.state}`">
        <div class="step__head">
          <span class="step__name"><bdi>{{ said(step, locale, 'title') }}</bdi></span>
          <StatusChip :tone="TONES[step.state] ?? toneOf(step.state)" :label="wordFor(answer.data.value.meta.words.step_states, step.state, locale)" />
          <DateDue v-if="step.due_on && step.state !== 'done'" :on="step.due_on" />
          <span v-if="step.state !== 'done' && (step.owner || step.state === 'current')" class="step__who">{{ t('legal.compliance.ownedBy', { name: quoted(step.owner?.name) || t('legal.compliance.nobody') }) }}</span>
        </div>
        <p v-if="step.detail" class="quiet"><bdi>{{ step.detail }}</bdi></p>
        <p v-if="step.evidence_wanted && step.evidence.length === 0" class="quiet">{{ t('legal.compliance.workflow.wants', { what: quoted(step.evidence_wanted) }) }}</p>
        <EvidenceList v-if="step.evidence.length > 0" :evidence="step.evidence" :entity="entity" />
        <p v-if="step.carried_out_at" class="quiet">
          {{ together([step.carried_out_by, formatDateTime(step.carried_out_at, locale)], locale) }}
          <span v-if="step.note" class="step__note"><bdi>{{ step.note }}</bdi></span>
        </p>
        <p v-if="actions.mayWrite.value && step.state === 'current'" class="do">
          <UiButton size="sm" variant="primary" @click="complete(step)">{{ t('legal.compliance.workflow.markDone') }}</UiButton>
          <UiButton size="sm" @click="attach(step)">{{ t('legal.compliance.evidence.add') }}</UiButton>
        </p>
        <p v-else-if="step.state === 'awaiting_approval'" class="do">
          <router-link to="/legal/approvals" class="link">{{ t('legal.compliance.decision.where') }}</router-link>
          <UiButton v-if="actions.mayWrite.value" size="sm" :loading="actions.busy.value === `settle-${step.id}`" @click="settle(step)">{{ t('legal.compliance.workflow.afterApproval') }}</UiButton>
        </p>
      </li>
    </ol>
    <p v-if="answer.data.value.data.stopped_because" class="quiet"><bdi>{{ answer.data.value.data.stopped_because }}</bdi></p>
    <p v-if="actions.mayWrite.value && answer.data.value.data.state === 'running'" class="do">
      <UiButton size="sm" variant="ghost" @click="stop">{{ t('legal.compliance.workflow.stop') }}</UiButton>
    </p>
  </ResourceState>
</template>

<style scoped>
.steps { display: grid; gap: 0; margin: 0; padding-inline-start: var(--space-5); }
.step { padding-block: var(--space-3); padding-inline-start: var(--space-1); }
.step + .step { border-block-start: 1px solid var(--border); }
.step::marker { font-weight: 500; color: var(--text-muted); }
.step__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); font-size: var(--type-1); }
.step__name { font-size: var(--type-2); font-weight: 500; color: var(--text); }
.step--waiting .step__name { font-weight: 500; color: var(--text-muted); }
.step__who { color: var(--text-muted); }
.step__note { display: block; }
.quiet { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.do { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); margin: var(--space-2) 0 0; }
.link { font-size: var(--type-1); color: var(--brand-ink); text-decoration-line: underline; }
</style>
