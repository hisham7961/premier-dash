<script setup>
/* What cannot be built like this, each in a sentence with the place it is at and the way there. */
import { computed } from 'vue';
import FirstFew from '../../FirstFew.vue';
import UiButton from '../../UiButton.vue';
import { formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ code, on, id, other, floor }`, of the engine or of the server. */
    problems: { type: Array, required: true },
    saying: { type: Function, required: true },
    /** Where it is, in words. */
    placeOf: { type: Function, required: true },
});
defineEmits(['go']);

const { tn } = useI18n();
const count = computed(() => isolateFigures(tn('workforce.arrange.problems.count', props.problems.length, { n: formatNumber(props.problems.length) })));
</script>

<template>
  <section v-if="problems.length > 0" class="wrong" :aria-label="$t('workforce.arrange.problems.title')">
    <h3>{{ count }}</h3>
    <FirstFew v-slot="{ rows }" :rows="problems" :most="4">
      <ul><li v-for="(one, n) in rows" :key="n"><span><bdi v-if="placeOf(one)">{{ placeOf(one) }}</bdi> {{ saying(one) }}</span><UiButton v-if="one.id" size="sm" variant="ghost" :aria-label="`${$t('workforce.arrange.problems.go')}: ${placeOf(one)}`" @click="$emit('go', one.id)">{{ $t('workforce.arrange.problems.go') }}</UiButton></li></ul>
    </FirstFew>
  </section>
</template>

<style scoped>
.wrong { padding: var(--space-3) var(--space-4); border: 1px solid color-mix(in srgb, var(--danger) 28%, transparent); border-radius: var(--radius-md); background: var(--danger-tint); }
h3 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: 500; color: var(--danger-text); }
ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
bdi { font-weight: 500; }
</style>
