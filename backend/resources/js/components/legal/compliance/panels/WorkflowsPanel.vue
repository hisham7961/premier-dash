<script setup>
/* Work that is done the same way every time: its steps, who is on which one now, and what is late. */
import { computed, ref } from 'vue';
import DateDue from '../DateDue.vue';
import FoldedRow from '../FoldedRow.vue';
import PageSection from '../../../PageSection.vue';
import ResourceState from '../../../ResourceState.vue';
import StateBlock from '../../../StateBlock.vue';
import StatusChip from '../../../StatusChip.vue';
import UiButton from '../../../UiButton.vue';
import WorkflowRun from '../WorkflowRun.vue';
import { isolateFigures } from '../../../figureText.js';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { choicesFrom, isTool, runIsFor, said, toneOf, wordFor } from '../../../../lib/compliance.js';
import { startFields, workflowFields, workflowHeld, workflowPayload } from '../../../../lib/complianceForms.js';
import { formatDate, formatNumber } from '../../../../lib/format.js';

const props = defineProps({
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
});

const { t, tn, locale } = useI18n();

const workflows = useEntityResource((entity, signal) => api.workflows(entity, signal), () => props.version);
const rows = computed(() => workflows.data.value?.data ?? []);
const words = computed(() => workflows.data.value?.meta.words ?? {});
const count = (n) => formatNumber(n, { locale: locale.value });
/** The run whose steps are on screen. */
const shown = ref(null);

const often = (workflow) => (workflow.recurrence
    ? wordFor(words.value.recurrences, workflow.recurrence, locale.value)
    : t('legal.compliance.workflow.whenStarted'));

/** The duties a workflow can belong to, from both halves, asked for when the form opens. */
async function write(workflow = null) {
    const halves = await Promise.all(['controls', 'technology'].map((half) => api.modules(props.entity, half)));
    const duties = new Map(halves.flatMap(({ data }) => data.modules).filter((one) => one.permitted && !isTool(one)).map((one) => [one.key, { ...one, value: one.key }]));
    const modules = choicesFrom([...duties.values()], locale.value);

    props.actions.ask({
        title: workflow ? said(workflow, locale.value, 'title') : t('legal.compliance.workflow.add'),
        note: workflow && workflow.running > 0 ? t('legal.compliance.workflow.runsKeepTheirSteps') : null,
        fields: workflowFields(t, words.value, modules),
        held: workflow ? workflowHeld(workflow) : [],
        save: (values) => (workflow
            ? api.reviseWorkflow(props.entity, workflow.id, workflowPayload(values))
            : api.addWorkflow(props.entity, workflowPayload(values))),
    });
}
const start = (workflow) => props.actions.ask({
    title: said(workflow, locale.value, 'title'),
    fields: startFields(t),
    saveLabel: t('legal.compliance.workflow.start'),
    save: async (values) => {
        const answer = await api.startRun(props.entity, workflow.id, values);
        shown.value = answer.data.id;

        return answer;
    },
    done: () => t('legal.compliance.workflow.started'),
});
</script>

<template>
  <ResourceState :resource="workflows" :rows="4">
    <PageSection :title="t('legal.compliance.workflow.title')">
      <template v-if="actions.mayWrite.value" #actions><UiButton size="sm" @click="write()">{{ t('legal.compliance.workflow.add') }}</UiButton></template>
      <StateBlock v-if="rows.length === 0" state="empty" :title="t('legal.compliance.workflow.noneTitle')" :body="t('legal.compliance.workflow.none')" />
      <div v-else class="frame">
        <FoldedRow v-for="workflow in rows" :key="workflow.id" :open="workflow.running > 0">
          <template #what>
            <bdi>{{ said(workflow, locale, 'title') }}</bdi>
            <span class="quiet block">{{ often(workflow) }}</span>
          </template>
          <template #stands>
            <StatusChip v-if="workflow.running > 0" tone="info" :label="isolateFigures(tn('legal.compliance.workflow.running', workflow.running, { n: count(workflow.running) }))" />
            <span v-if="workflow.owner"><bdi>{{ workflow.owner.name }}</bdi></span>
          </template>

          <p v-if="workflow.purpose" class="quiet"><bdi>{{ workflow.purpose }}</bdi></p>
          <ul v-if="workflow.runs.length > 0" class="runs">
            <li v-for="run in workflow.runs" :key="run.id">
              <p v-if="run.about" class="about">{{ runIsFor(t, run.about, locale) }}</p>
              <div class="run">
                <span>{{ t('legal.compliance.workflow.startedOn', { date: formatDate(run.started_on, locale) }) }}</span>
                <StatusChip :tone="toneOf(run.state)" :label="wordFor(words.run_states, run.state, locale)" />
                <span class="quiet">{{ isolateFigures(t('legal.compliance.workflow.doneOf', { done: count(run.done), of: count(run.of) })) }}</span>
                <span v-if="run.now" class="run__now"><bdi>{{ said(run.now, locale, 'title') }}</bdi> <DateDue :on="run.now.due_on" /> <strong v-if="run.now.overdue" class="bad">{{ t('legal.compliance.control.late') }}</strong></span>
                <UiButton size="sm" variant="ghost" @click="shown = shown === run.id ? null : run.id">{{ t(shown === run.id ? 'legal.compliance.workflow.hideSteps' : 'legal.compliance.workflow.showSteps') }}</UiButton>
              </div>
              <WorkflowRun v-if="shown === run.id" :run="run.id" :entity="entity" :actions="actions" :version="version" />
            </li>
          </ul>

          <ol v-else class="plan">
            <li v-for="step in workflow.steps" :key="step.position">
              <bdi>{{ said(step, locale, 'title') }}</bdi>
              <span class="quiet">{{ isolateFigures(tn('legal.compliance.workflow.afterDays', step.due_offset_days, { n: count(step.due_offset_days) })) }}</span>
              <span v-if="step.needs_approval" class="quiet">{{ t('legal.compliance.workflow.needsApproval') }}</span>
            </li>
          </ol>

          <p v-if="actions.mayWrite.value" class="do">
            <UiButton size="sm" @click="start(workflow)">{{ t('legal.compliance.workflow.start') }}</UiButton>
            <UiButton size="sm" variant="ghost" @click="write(workflow)">{{ t('legal.compliance.revise') }}</UiButton>
          </p>
        </FoldedRow>
      </div>
    </PageSection>
  </ResourceState>
</template>

<style scoped>
.frame { overflow: hidden; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.quiet { font-size: 13px; font-weight: 450; line-height: 1.7; color: var(--text-muted); }
.block { display: block; }
.bad { font-weight: 600; color: var(--danger-text); }
.runs { margin: 0; padding: 0; list-style: none; }
.runs > li { padding-block: 8px; border-block-start: 1px solid var(--border); }
.about { margin: 0; font-size: 14px; font-weight: 600; color: var(--text); }
.run { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; font-size: 14px; color: var(--text); }
.run__now { display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 0 10px; font-size: 13.5px; }
.plan { margin: 0; padding-inline-start: 1.5rem; font-size: 14px; line-height: 1.8; color: var(--text); }
.plan li { padding-inline-start: 4px; }
.plan .quiet { margin-inline-start: 12px; }
.do { display: flex; flex-wrap: wrap; gap: 8px; margin: 0; }
</style>
