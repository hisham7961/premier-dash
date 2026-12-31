<script setup>
/*
 * One piece of work in a line: whose it is, what, until when, and at the end where it stands and how far it is. It
 * leads to the one page of that task. Rows of it stand in `LineRows`.
 */
import { computed } from 'vue';
import DueDay from './DueDay.vue';
import OneLine from './OneLine.vue';
import OpenableName from '../../OpenableName.vue';
import SinceWhen from './SinceWhen.vue';
import StateMark from './StateMark.vue';
import StatusChip from '../../StatusChip.vue';
import StepsDone from './StepsDone.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ id, title, title_ar, who, stage, why, steps_done, steps_known, due, is_overdue, priority, to }`; `priority` is `low|normal|high|urgent`, null is not said. Work of another center has `of: 'task'`, says where it is `from`, and has `noSteps`. */
    order: { type: Object, required: true },
    /** What every row of its list says, `{ stage, why }`: said once under the list, and here only to whoever hears it. */
    usual: { type: Object, default: null },
    /** Without who has it, on the page of that person. */
    own: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const of = (one, key) => inLocale(one, key, locale.value);
const why = computed(() => (typeof props.order.why === 'object' ? of(props.order.why, 'text') : props.order.why));
/** A reason that says in a sentence what the state beside it says in a word is left to whoever hears the row. The page of the work says it always. */
const SAID_BY_STATE = { waiting: 'after_another', needs_approval: 'needs_approval', needs_answer: 'say_first', in_review: 'somebody_looks_at_it', paused: 'paused_by_a_person', cancelled: 'called_off' };
const isSaid = computed(() => props.order.why?.key !== undefined && SAID_BY_STATE[props.order.stage] === props.order.why.key);
const isMarked = computed(() => ['high', 'urgent'].includes(props.order.priority));
const isOver = computed(() => ['completed', 'closed', 'cancelled'].includes(props.order.stage) || props.order.noSteps === true);
/** In a line only what was counted is told, and for work under way that nobody has counted it. Its own page says it always. */
const hasSteps = computed(() => !isOver.value && (props.order.steps_known > 0 || props.order.steps_done > 0 || ['running', 'stopping'].includes(props.order.stage)));
</script>

<template>
  <OneLine :who="own ? undefined : order.who ?? null" :name="of(order, 'title')" :to="order.to ?? null">
    <template #under>
      <OpenableName v-if="!own && order.who" :to="order.who.to ?? null"><bdi>{{ of(order.who, 'name') }}</bdi></OpenableName>
      <bdi v-if="!own && order.who && of(order.who, 'title')">{{ of(order.who, 'title') }}</bdi>
      <span v-if="!own && !order.who">{{ t('workforce.parts.nobody') }}</span>
      <span v-if="order.from">{{ order.from }}</span>
      <DueDay v-if="order.due" :on="order.due" :late="order.is_overdue" />
      <StatusChip v-if="isMarked" :tone="order.priority === 'urgent' ? 'danger' : 'warning'" :label="t(`workforce.parts.priority.${order.priority}`)" />
      <p v-if="why" class="why" :class="{ 'sr-only': usual?.why || isSaid }">{{ isolateFigures(why) }}</p>
    </template>
    <template #end>
      <StepsDone v-if="hasSteps" :done="order.steps_done ?? null" :known="order.steps_known ?? null" />
      <SinceWhen v-if="usual?.stage && order.since" :since="order.since" />
      <StateMark :of="order.of ?? 'order'" :state="order.stage" :class="{ 'sr-only': usual?.stage }" />
    </template>
    <template v-if="$slots.acts" #acts><slot name="acts" /></template>
    <template v-if="$slots.default" #default><slot /></template>
  </OneLine>
</template>

<style scoped>
.why { flex: 1 0 100%; max-width: 72ch; color: var(--text-2); }
</style>
