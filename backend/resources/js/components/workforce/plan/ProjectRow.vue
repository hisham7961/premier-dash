<script setup>
/* One project in a line: what it is, where it stands and why, how many of its parts are done, who answers for it, and why it comes before the others. */
import { computed } from 'vue';
import OneLine from '../shared/OneLine.vue';
import StateMark from '../shared/StateMark.vue';
import StepsDone from '../shared/StepsDone.vue';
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
  <OneLine :who="project.responsible" :name="project.title" :to="project.to">
    <template #under>
      <bdi v-if="project.responsible">{{ inLocale(project.responsible, 'name', locale) }}</bdi>
      <span v-else>{{ t('workforce.parts.nobody') }}</span>
      <span v-for="one in says" :key="one">{{ isolateFigures(one) }}</span>
      <p v-if="because.length > 0" class="whole">{{ word('because') }} {{ isolateFigures(formatFacts(because, locale)) }}</p>
    </template>
    <template #end>
      <StepsDone v-if="project.steps" :done="project.steps.done" :known="project.steps.all" />
      <span v-else>{{ word('noPlan') }}</span>
      <StateMark of="project" :state="project.state" :why="project.why" />
    </template>
  </OneLine>
</template>

<style scoped>
.whole { flex: 0 0 100%; padding-inline-end: max(0px, 100% - 72ch); }
</style>
