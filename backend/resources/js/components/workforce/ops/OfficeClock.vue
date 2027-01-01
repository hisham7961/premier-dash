<script setup>
/* By which clock an office keeps its times, when nothing begins, and that its weekend is not on record where it is not; the quiet hours are changed from here where the reader may. */
import { computed } from 'vue';
import UiButton from '../../UiButton.vue';
import { clockOf } from '../../../lib/workforce/ops.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ zone, quiet_hours, off_days, may }` of `GET schedules`. */
    meta: { type: Object, required: true },
});
defineEmits(['quiet']);

const { t, locale } = useI18n();
const word = (key, words) => t(`workforce.ops.schedules.${key}`, words);
const says = computed(() => [word('clock', { clock: clockOf(props.meta.zone, locale.value) }), props.meta.off_days === null ? word('noWeekend') : null, props.meta.quiet_hours ? word('quiet', props.meta.quiet_hours) : word('noQuiet')].filter(Boolean).join(' '));
</script>

<template>
  <div class="clock">
    <p>{{ isolateFigures(says) }}<slot /></p>
    <UiButton v-if="meta.may.includes('keep_quiet')" size="sm" variant="ghost" icon="dark" @click="$emit('quiet')">{{ word('setQuiet') }}</UiButton>
  </div>
</template>

<style scoped>
.clock { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); inline-size: 100%; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.clock p { flex: 1 1 280px; margin: 0; }
</style>
