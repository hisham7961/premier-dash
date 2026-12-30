<script setup>
/*
 * Work that is done the same way every time. What is under way leads, as the way of its steps with the one whose turn it is and its
 * buttons; what falls due stands beside it. Every way that was written down is a line under them with how often it runs, what else is
 * under way in it, its steps and the start of another.
 */
import { computed, ref } from 'vue';
import FoldedRow from '../FoldedRow.vue';
import DateDue from '../DateDue.vue';
import DueRows from '../DueRows.vue';
import Gripping from '../../../layout/Gripping.vue';
import ResourceState from '../../../ResourceState.vue';
import RunRows from '../RunRows.vue';
import Sheet from '../../../layout/Sheet.vue';
import Stations from '../../../marks/Stations.vue';
import StateBlock from '../../../StateBlock.vue';
import Tile from '../../../layout/Tile.vue';
import UiButton from '../../../UiButton.vue';
import WorkflowRun from '../WorkflowRun.vue';
import { isolateFigures } from '../../../figureText.js';
import { compliance as api } from '../../../../api/endpoints.js';
import { useEntityResource } from '../../../../composables/useLegalScope.js';
import { useI18n } from '../../../../i18n/index.js';
import { choicesFrom, isTool, quoted, runIsFor, said, wordFor } from '../../../../lib/compliance.js';
import { startFields, workflowFields, workflowHeld, workflowPayload } from '../../../../lib/complianceForms.js';
import { formatDate, formatNumber } from '../../../../lib/format.js';

const props = defineProps({
    entity: { type: Number, required: true },
    actions: { type: Object, required: true },
    version: { type: Number, default: 0 },
    workspace: { type: String, required: true },
    late: { type: Array, default: () => [] },
    ahead: { type: Array, default: () => [] },
});

const { t, tn, locale } = useI18n();

const workflows = useEntityResource((entity, signal) => api.workflows(entity, signal), () => props.version);
const rows = computed(() => workflows.data.value?.data ?? []);
const words = computed(() => workflows.data.value?.meta.words ?? {});
const count = (n) => formatNumber(n, { locale: locale.value });
/** The one under way that is read first: a late step before the others, then the nearest day. */
const leading = computed(() => rows.value.flatMap((workflow) => workflow.runs.filter((run) => run.state === 'running').map((run) => ({ ...run, workflow })))
    .sort((a, b) => Number(b.now?.overdue ?? false) - Number(a.now?.overdue ?? false) || String(a.now?.due_on ?? '9').localeCompare(String(b.now?.due_on ?? '9')))[0] ?? null);
/** The day of the step that leads is said with the step. */
const isLed = (item) => item.due_on === leading.value?.now?.due_on && said(item, locale.value, 'title') === said(leading.value.now, locale.value, 'title');
const past = computed(() => props.late.filter((item) => !isLed(item)));
const next = computed(() => props.ahead.filter((item) => !isLed(item)));
/** Its way as the list tells it: the steps of the workflow, as far as they were done. A run of another length was started before the steps were revised. */
const way = computed(() => {
    const { workflow, done, of, now } = leading.value;
    if (workflow.steps.length !== of) return [];

    return workflow.steps.map((step, n) => {
        const isNow = n === done && now;

        return {
            key: step.position, name: said(isNow ? now : step, locale.value, 'title'), state: n < done ? 'done' : isNow ? (now.overdue ? 'late' : 'now') : 'ahead',
            when: isNow && now.due_on ? formatDate(now.due_on, locale.value) : null, note: isNow ? now.owner ?? null : step.owner?.name ?? null,
        };
    });
});
const isOpened = computed(() => shown.value === leading.value?.id);
const others = (workflow) => workflow.runs.filter((run) => run.id !== leading.value?.id);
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
    note: t('legal.compliance.workflow.startNote'),
    fields: startFields(t, workflow.module),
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
    <Gripping v-if="leading" form="step" :wide="past.length + next.length > 0 ? 8 : 12" :rows="[150, 150]">
      <template #lead="{ grips }">
        <Tile rank="lead" :title="said(leading.workflow, locale, 'title')" :wide="12" :grips="grips">
          <p v-if="leading.about" class="quiet"><router-link v-if="leading.about.link" :to="leading.about.link">{{ runIsFor(t, leading.about, locale) }}</router-link><template v-else>{{ runIsFor(t, leading.about, locale) }}</template></p>
          <p class="quiet">{{ t('legal.compliance.workflow.startedOn', { date: formatDate(leading.started_on, locale) }) }} {{ isolateFigures(t('legal.compliance.workflow.doneOf', { done: count(leading.done), of: count(leading.of) })) }}</p>
          <Stations v-if="!isOpened && way.length > 1" class="way" :items="way" :label="said(leading.workflow, locale, 'title')" />
          <p v-if="!isOpened && leading.now" class="turn">
            <strong>{{ t('legal.compliance.workflow.nowAt', { step: quoted(said(leading.now, locale, 'title')) }) }}</strong>
            <span class="quiet">{{ t('legal.compliance.ownedBy', { name: quoted(leading.now.owner) || t('legal.compliance.nobody') }) }}</span>
            <DateDue v-if="leading.now.due_on" :on="leading.now.due_on" />
            <strong v-if="leading.now.overdue" class="bad">{{ t('legal.compliance.control.late') }}</strong>
          </p>
          <p class="do"><UiButton size="sm" :variant="isOpened ? 'ghost' : 'primary'" :aria-expanded="isOpened" @click="shown = isOpened ? null : leading.id">{{ t(isOpened ? 'legal.compliance.workflow.hideSteps' : 'legal.compliance.workflow.showSteps') }}</UiButton></p>
          <WorkflowRun v-if="isOpened" :key="leading.id" :run="leading.id" :entity="entity" :actions="actions" :version="version" />
        </Tile>
      </template>
      <template v-if="past.length + next.length > 0" #beside="{ grips }">
        <Tile :hue="past.length > 0 ? 'coral' : 'amber'" :title="t(past.length > 0 ? 'legal.compliance.due.passed' : 'legal.compliance.due.next')" :grips="grips"><DueRows :items="past.length > 0 ? past : next" :workspace="workspace" :entity="entity" /></Tile>
      </template>
      <template v-if="past.length > 0 && next.length > 0" #default>
        <Tile hue="amber" :title="t('legal.compliance.due.next')"><DueRows :items="next" :workspace="workspace" :entity="entity" /></Tile>
      </template>
    </Gripping>

    <Sheet :title="t('legal.compliance.workflow.title')">
      <template v-if="actions.mayWrite.value" #acts><UiButton size="sm" @click="write()">{{ t('legal.compliance.workflow.add') }}</UiButton></template>
      <StateBlock v-if="rows.length === 0" state="empty" :title="t('legal.compliance.workflow.noneTitle')" :body="t('legal.compliance.workflow.none')" />
      <div v-else class="all">
        <FoldedRow v-for="workflow in rows" :key="workflow.id" :open="rows.length === 1 || others(workflow).some((run) => run.state === 'running')">
          <template #what>
            <bdi class="name">{{ said(workflow, locale, 'title') }}</bdi>
            <span class="quiet block">{{ often(workflow) }}</span>
          </template>
          <template #stands>
            <span v-if="workflow.running > 0">{{ isolateFigures(tn('legal.compliance.workflow.running', workflow.running, { n: count(workflow.running) })) }}</span>
            <span v-if="workflow.owner"><bdi>{{ workflow.owner.name }}</bdi></span>
          </template>

          <p v-if="workflow.purpose" class="quiet"><bdi>{{ workflow.purpose }}</bdi></p>
          <RunRows v-if="others(workflow).length > 0" v-model:shown="shown" :runs="others(workflow)" :entity="entity" :actions="actions" :version="version" />
          <ol class="plan">
            <li v-for="step in workflow.steps" :key="step.position">
              <bdi>{{ said(step, locale, 'title') }}</bdi>
              <span class="quiet">{{ isolateFigures(tn('legal.compliance.workflow.afterDays', step.due_offset_days, { n: count(step.due_offset_days) })) }}</span>
              <span v-if="step.owner" class="quiet"><bdi>{{ step.owner.name }}</bdi></span>
              <span v-if="step.needs_approval" class="quiet">{{ t('legal.compliance.workflow.needsApproval') }}</span>
            </li>
          </ol>

          <p v-if="actions.mayWrite.value" class="do">
            <UiButton size="sm" :variant="leading ? 'secondary' : 'primary'" @click="start(workflow)">{{ t('legal.compliance.workflow.start') }}</UiButton>
            <UiButton size="sm" variant="ghost" @click="write(workflow)">{{ t('legal.compliance.revise') }}</UiButton>
          </p>
        </FoldedRow>
      </div>
    </Sheet>
  </ResourceState>
</template>

<style scoped>
.quiet { margin: 0; font-size: var(--type-1); font-weight: var(--weight-text); line-height: var(--leading-read); color: var(--text-2); }
.quiet a { color: var(--text); text-decoration-line: underline; }
.block { display: block; }
.name { font-weight: var(--weight-name); }
.all { padding-block-end: var(--space-3); }
.all > :not(:first-child) { border-block-start: 1px solid var(--line); }
.plan { display: grid; gap: var(--space-2); margin: 0; padding-inline-start: var(--space-5); font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
.plan .quiet { margin-inline-start: var(--space-3); }
.way { margin-block: var(--space-5) var(--space-3); }
.turn { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-3); margin: var(--space-3) 0; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); }
.turn strong { font-weight: var(--weight-name); }
.bad { color: var(--critical); }
.do { display: flex; flex-wrap: wrap; gap: var(--space-2); margin: 0; }
</style>
