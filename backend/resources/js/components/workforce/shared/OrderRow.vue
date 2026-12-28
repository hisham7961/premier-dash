<script setup>
/*
 * One piece of work in a line: what, who has it, where it stands, how far it is and until when. It leads to
 * the one page of that task. `rows` of them stand in a `ul`; a long list is a `DataTable`.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from './StateMark.vue';
import StatusChip from '../../StatusChip.vue';
import StepsDone from './StepsDone.vue';
import WhoLine from './WhoLine.vue';
import { isolateFigures } from '../../figureText.js';
import { inLocale } from '../../../lib/bilingual.js';
import { formatDate } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ id, title, title_ar, who, stage, why, steps_done, steps_known, due, is_overdue, priority, to }`; `priority` is `low|normal|high|urgent`, null is not said. Work of another center has `of: 'task'`, says where it is `from`, and has `noSteps`. */
    order: { type: Object, required: true },
    /** Without who has it, on the page of that person. */
    own: { type: Boolean, default: false },
    /** In a narrow column, on a screen of any width. */
    compact: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const isMarked = computed(() => ['high', 'urgent'].includes(props.order.priority));
const isOver = computed(() => ['completed', 'closed', 'cancelled'].includes(props.order.stage) || props.order.noSteps === true);
/** In a line only what was counted is told, and for work under way that nobody has counted it. Its own page says it always. */
const hasSteps = computed(() => !isOver.value && (props.order.steps_known > 0 || props.order.steps_done > 0 || ['running', 'stopping'].includes(props.order.stage)));
</script>

<template>
  <li class="order" :class="{ 'order--wide': !compact, 'order--own': own && !compact }">
    <div class="order__what">
      <p class="order__title"><OpenableName :to="order.to ?? null"><bdi>{{ inLocale(order, 'title', locale) }}</bdi></OpenableName></p>
      <p class="order__about">
        <StateMark :of="order.of ?? 'order'" :state="order.stage" :why="order.why" />
        <span v-if="order.from" class="order__from">{{ order.from }}</span>
        <StatusChip v-if="isMarked" :tone="order.priority === 'urgent' ? 'danger' : 'warning'" :label="t(`workforce.parts.priority.${order.priority}`)" />
        <span v-if="order.due" class="order__due" :class="{ 'order__due--late': order.is_overdue }">{{ isolateFigures(t(order.is_overdue ? 'workforce.parts.order.late' : 'workforce.parts.order.due', { day: formatDate(order.due, locale) })) }}</span>
      </p>
      <slot />
    </div>
    <WhoLine v-if="!own" :who="order.who" :size="32" />
    <StepsDone v-if="hasSteps" :done="order.steps_done ?? null" :known="order.steps_known ?? null" />
  </li>
</template>

<style scoped>
.order { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2) var(--space-4); padding: var(--space-3) 0; border-block-end: 1px solid var(--border); }
.order:last-child { border-block-end: 0; }
.order p { margin: 0; }
.order__title { font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
.order__about { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-2); margin-block-start: var(--space-1) !important; }
.order__from { font-size: var(--type-1); color: var(--text-muted); }
.order__due { font-size: var(--type-1); color: var(--text-muted); }
.order__due--late { color: var(--danger-text); font-weight: 500; }
@media (min-width: 760px) {
    .order--wide { grid-template-columns: minmax(0, 1fr) minmax(180px, 260px) 150px; align-items: center; }
    .order--own { grid-template-columns: minmax(0, 1fr) 150px; }
}
</style>
