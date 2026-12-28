<script setup>
/*
 * Work somebody was given because of this letter, and the day it has to be done by.
 *
 * It is the same work as on everybody's list of tasks. Finishing it here says what was done or
 * shows the paper.
 */
import { computed, ref } from 'vue';
import WorkBehind from '../../workforce/shared/WorkBehind.vue';
import ActForm from '../ActForm.vue';
import FinishWork from '../work/FinishWork.vue';
import HandOn from '../work/HandOn.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { calledApart } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { isOver } from '../../../lib/letterSteps.js';
import { noDeadlineOf } from '../../../lib/legalWork.js';
import { isolateFigures } from '../../figureText.js';
import { legal as api, legalWork } from '../../../api/endpoints.js';
import { useLetterActs } from './useLetterActs.js';
import { useResource } from '../../../composables/useResource.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ letter: { type: Object, required: true } });
const emit = defineEmits(['changed']);

const { t, locale } = useI18n();
const { here, answered, mayOblige } = useLetterActs(props, emit);

const date = (value) => formatDate(value, locale.value);
const TONES = { open: 'info', in_progress: 'info', blocked: 'warning', done: 'positive', cancelled: 'neutral' };
const rows = computed(() => props.letter.tasks);

const lines = (task) => [
    task.assignee_name ?? t('legal.letter.tasks.nobody'),
    task.target_on && !task.is_settled && t('legal.letter.tasks.by', { date: date(task.target_on) }),
    task.completed_at && t('legal.letter.tasks.done', { when: date(task.completed_at) }),
].filter(Boolean);

/** They are all about this letter, so why it gives no day is said once. */
const noDeadline = computed(() => rows.value.filter((task) => !task.is_settled).map(noDeadlineOf).find(Boolean));

/* ── Giving one ───────────────────────────────────────────────────────────────────────── */

const people = useResource((signal) => legalWork.holders({ kind: 'correspondence_action', entity: props.letter.legal_entity_id, company: props.letter.company_id, letter: props.letter.id }, signal));
const giving = ref(false);
const fields = computed(() => [
    { key: 'title', type: 'text', label: t('legal.letter.tasks.name'), required: true, wide: true },
    { key: 'assign_to', type: 'choice', label: t('legal.letter.tasks.who'), placeholder: t('legal.letter.tasks.nobody'), options: (people.data.value?.data ?? []).map((person) => ({ value: person.id, label: calledApart(person) })) },
    { key: 'target_on', type: 'date', label: t('legal.letter.tasks.target') },
    { key: 'detail', type: 'long', label: t('legal.letter.tasks.detail') },
]);
function give() {
    people.load();
    giving.value = true;
}
const open = (body) => api.actOnLetter(...here(), 'tasks', { ...body, ...(body.assign_to ? { assign_to: Number(body.assign_to) } : {}) });

/* ── Finishing one ────────────────────────────────────────────────────────────────────── */

const finishing = ref(null);
const finish = async (body) => answered(await api.updateTask(finishing.value.id, { state: 'done', ...body }));
</script>

<template>
  <PageSection :title="t('legal.letter.tasks.title')" :subtitle="noDeadline ? t(`legal.shared.noDeadline.${noDeadline}`) : null">
    <template #actions>
      <UiButton v-if="mayOblige && !letter.masked && !isOver(letter)" size="sm" variant="ghost" @click="give">{{ t('legal.letter.tasks.add') }}</UiButton>
    </template>

    <p v-if="rows.length === 0" class="none">{{ t('legal.letter.tasks.none') }}</p>
    <ul v-else class="tasks">
      <li v-for="task in rows" :key="task.id">
        <div class="tasks__what">
          <div class="tasks__head">
            <h3><bdi v-if="!task.masked">{{ task.title }}</bdi><template v-else>{{ t('legal.letter.tasks.withheld') }}</template></h3>
            <StatusChip :tone="TONES[task.state] ?? 'neutral'" :label="t(`legal.letter.tasks.state.${task.state}`)" />
          </div>
          <div class="tasks__lines"><div v-for="line in lines(task)" :key="line">{{ isolateFigures(line) }}</div></div>
          <p v-if="task.target_misses_the_deadline" class="tasks__late">{{ t('legal.letter.tasks.late') }}</p>
          <p v-for="words in task.masked ? [] : [task.detail, task.blocked_reason, task.completion_note].filter(Boolean)" :key="words"><bdi>{{ words }}</bdi></p>
        </div>
        <div class="tasks__acts">
          <HandOn :work="task.hand_on" :title="task.masked ? null : task.title" @done="answered()" />
          <UiButton v-if="mayOblige && !task.masked && !task.is_settled" size="sm" variant="secondary" @click="finishing = task">{{ t('legal.letter.tasks.finish') }}</UiButton>
        </div>
      </li>
    </ul>
    <WorkBehind :tasks="rows" />
  </PageSection>

  <ActForm :open="giving" :title="t('legal.letter.tasks.add')" :action="t('legal.letter.tasks.save')" :fields="fields" :send="open" @close="giving = false" @done="answered" />

  <FinishWork
    :open="finishing !== null"
    :title="t('legal.letter.tasks.finish')"
    :action="t('legal.letter.tasks.finish')"
    :body="t('legal.letter.tasks.finishBody')"
    :entity="letter.legal_entity_id"
    needed
    :send="finish"
    @close="finishing = null"
    @done="finishing = null"
  />
</template>

<style scoped>
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.tasks { margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.tasks li { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: var(--space-2) var(--space-4); padding-block: var(--space-3); border-block-end: 1px solid var(--border); }
.tasks li:first-child { padding-block-start: var(--space-1); }
.tasks li:last-child { border-block-end: 0; }
.tasks__what { flex: 1 1 16rem; min-width: 0; }
.tasks__head { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); }
.tasks__head h3 { margin: 0; font-size: var(--type-2); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.tasks__lines { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); }
.tasks__acts { display: flex; flex-wrap: wrap; gap: var(--space-2); }
.tasks p { margin: 0; overflow-wrap: anywhere; }
.tasks .tasks__late { color: var(--danger-text); }
</style>
