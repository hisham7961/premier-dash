<script setup>
/* What came of one time of a schedule: whether it was begun, why not where it was not, and the work it became. */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import StateMark from '../shared/StateMark.vue';
import { hereOf } from '../../../lib/workforce/gov.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ came_to, why: { en, ar }, order: { title, stage, to }, project: { title, state, to } }` */
    last: { type: Object, required: true },
});

const { t, locale } = useI18n();
const isClosed = computed(() => props.last.order != null && props.last.order.title === null);
</script>

<template>
  <span class="last">
    <StateMark of="turn" :state="last.came_to" :why="saidIn(last.why, locale)" />
    <OpenableName v-if="last.order && !isClosed" :to="hereOf(last.order.to)"><bdi>{{ last.order.title }}</bdi></OpenableName>
    <span v-else-if="isClosed" class="last__closed">{{ t('workforce.ops.list.closed') }}</span>
    <StateMark v-if="last.order && !isClosed" of="order" :state="last.order.stage" />
    <template v-if="last.project"><OpenableName :to="hereOf(last.project.to)"><bdi>{{ last.project.title }}</bdi></OpenableName> <StateMark of="project" :state="last.project.state" /></template>
  </span>
</template>

<style scoped>
.last { display: inline-flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-2); overflow-wrap: anywhere; }
.last__closed { color: var(--text-muted); }
</style>
