<script setup>
/* What goes through somebody's hands: what they have to do, to review and to answer for, a disc a piece of work. What is nought is
 * not there, but for what they have to do: that nothing waits for them is told here, and the page has no empty list for it. */
import { computed } from 'vue';
import FigureText from '../../ui/FigureText.vue';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `in_hand`, `to_review` and `answered_for` of `GET colleagues/{user}`. */
    one: { type: Object, required: true },
});
const { t } = useI18n();
/** More discs than this are not counted by eye: the bar is full and the figure tells it. */
const MOST = 40;
const holds = computed(() => ['in_hand', 'to_review', 'answered_for'].some((key) => props.one[key] > 0));
const parts = computed(() => (holds.value ? [['in_hand', 'lime'], ['to_review', 'sky'], ['answered_for', 'orchid']] : []).filter(([key]) => key === 'in_hand' || props.one[key] > 0).map(([key, hue]) => ({ key, hue, count: props.one[key], discs: Math.min(MOST, props.one[key]) })));
</script>

<template>
  <dl v-if="parts.length > 0" class="carries">
    <div v-for="{ key, hue, count, discs } in parts" :key="key">
      <dt>{{ t(`workforce.people.person.carries.${key}`) }}</dt>
      <dd><strong><FigureText :value="count" kind="count" /></strong><span aria-hidden="true" :class="`hue-${hue}`"><i v-for="n in discs" :key="n" /></span></dd>
    </div>
  </dl>
  <p v-else class="none">{{ t('workforce.people.person.workNone') }}</p>
</template>

<style scoped>
.carries { display: grid; gap: var(--space-4); margin: 0; }
.carries dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.carries dd { display: grid; grid-template-columns: 3rem minmax(0, 1fr); align-items: center; gap: var(--space-3); margin: 0; }
.carries strong { font-size: var(--type-5); line-height: var(--leading-tight); font-weight: var(--weight-lead); }
.carries dd > span { display: flex; flex-wrap: wrap; gap: var(--space-1); }
.carries i { inline-size: 16px; block-size: 16px; border-radius: var(--corner-pill); background: linear-gradient(var(--hue-lit), var(--hue)); }
.none { margin: 0; font-size: var(--type-4); line-height: var(--leading-head); font-weight: var(--weight-name); }
</style>
