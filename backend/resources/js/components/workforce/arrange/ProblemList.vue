<script setup>
/* What cannot be built like this, each in a sentence with the place it is at and the way there. */
import FirstFew from '../../FirstFew.vue';
import UiButton from '../../UiButton.vue';
import UiIcon from '../../UiIcon.vue';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** `{ code, on, id, other, floor }`, of the engine or of the server. */
    problems: { type: Array, required: true },
    saying: { type: Function, required: true },
    /** Where it is, in words. */
    placeOf: { type: Function, required: true },
});
defineEmits(['go']);

const { locale } = useI18n();
</script>

<template>
  <section v-if="problems.length > 0" class="wrong" :aria-label="$t('workforce.arrange.problems.title')">
    <p class="head"><UiIcon name="alert" :size="16" /><strong>{{ $t('workforce.arrange.problems.title') }}</strong><span class="num">{{ formatNumber(problems.length, { locale }) }}</span></p>
    <FirstFew v-slot="{ rows }" :rows="problems" :most="4">
      <ul><li v-for="(one, n) in rows" :key="n"><span><bdi v-if="placeOf(one)">{{ placeOf(one) }}</bdi> {{ saying(one) }}</span><UiButton v-if="one.id" size="sm" variant="ghost" :aria-label="`${$t('workforce.arrange.problems.go')}: ${placeOf(one)}`" @click="$emit('go', one.id)">{{ $t('workforce.arrange.problems.go') }}</UiButton></li></ul>
    </FirstFew>
  </section>
</template>

<style scoped>
.wrong { min-width: 0; }
.head { display: flex; align-items: center; gap: var(--space-2); margin: 0 0 var(--space-2); font-size: var(--type-1); color: var(--critical); }
.head strong { font-weight: 500; }
.num { font-variant-numeric: tabular-nums; }
ul { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
li { display: flex; align-items: center; justify-content: space-between; gap: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
bdi { font-weight: 500; }
</style>
