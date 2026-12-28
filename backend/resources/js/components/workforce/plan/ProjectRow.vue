<script setup>
/* One project in a line: what it is, where it stands and why, how many of its parts are done, who answers for it, and why it comes before the others. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import StepsDone from '../shared/StepsDone.vue';
import WhoLine from '../shared/WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { amidLine, inLocale } from '../../../lib/bilingual.js';
import { formatDate, formatFacts } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** A line of `GET projects`. */
    project: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`workforce.chief.list.${key}`, values);
/** The two that weigh most. That its priority is the usual one is no reason worth a line. */
const because = computed(() => (props.project.comes_first?.because ?? []).filter(({ key }) => key !== 'pressed' || ['high', 'urgent'].includes(props.project.priority))
    .slice(0, 2).map((one) => amidLine(inLocale(one, 'text', locale.value))));
const says = computed(() => [
    props.project.due_on ? word('due', { day: formatDate(props.project.due_on, locale.value) }) : null,
    props.project.steps?.without > 0 ? tn('workforce.chief.list.without', props.project.steps.without) : null,
].filter(Boolean));
</script>

<template>
  <li class="project">
    <div class="project__what">
      <p class="project__title"><OpenableName :to="project.to"><bdi>{{ project.title }}</bdi></OpenableName></p>
      <p class="project__about"><StateMark of="project" :state="project.state" :why="project.why" /><span v-for="one in says" :key="one">{{ isolateFigures(one) }}</span></p>
      <p v-if="because.length > 0" class="project__why">{{ word('because') }} {{ isolateFigures(formatFacts(because, locale)) }}</p>
    </div>
    <WhoLine :who="project.responsible" :size="32" />
    <StepsDone v-if="project.steps" :done="project.steps.done" :known="project.steps.all" />
    <span v-else class="project__none">{{ word('noPlan') }}</span>
  </li>
</template>

<style scoped>
.project { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) var(--space-4); padding: var(--space-4) 0; border-block-end: 1px solid var(--border); }
.project:last-child { border-block-end: 0; }
.project p { margin: 0; }
.project__title { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.project__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-3); margin-block-start: var(--space-1) !important; font-size: var(--type-1); color: var(--text-muted); }
.project__why { margin-block-start: var(--space-1) !important; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.project__none { font-size: var(--type-1); color: var(--text-muted); }
@media (min-width: 900px) { .project { grid-template-columns: minmax(0, 1fr) minmax(180px, 240px) 150px; align-items: center; } }
</style>
