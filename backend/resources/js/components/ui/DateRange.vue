<script setup>
/*
 * From one day to another, as one thing: two boxes and between them the way from the first to the last, with how long it is where
 * `say` puts that into words. Where the last day lies before the first the way is torn, and `wrong` says it in words.
 *
 *     <DateRange id="range" v-model:start="from" v-model:end="until" :names="[t('filters.start'), t('filters.end')]" :say="(n) => …" />
 */
import { computed } from 'vue';
import UiField from '../UiField.vue';
import UiInput from '../UiInput.vue';

const props = defineProps({
    id: { type: String, required: true },
    names: { type: Array, required: true },
    say: { type: Function, default: null },
    wrong: { type: String, default: null },
    disabled: { type: Boolean, default: false },
});
const start = defineModel('start', { type: String, default: '' });
const end = defineModel('end', { type: String, default: '' });
const DAY = 86400000;
/** Both days are counted: from a day to the same day is one. */
const long = computed(() => { const days = (Date.parse(end.value) - Date.parse(start.value)) / DAY; return Number.isFinite(days) ? Math.round(days) + 1 : null; });
const torn = computed(() => long.value !== null && long.value < 1);
</script>

<template>
  <div class="span" :class="{ 'span--torn': torn, 'span--whole': long !== null && !torn }">
    <UiField :label="names[0]" :for-id="`${id}-start`"><UiInput :id="`${id}-start`" v-model="start" type="date" :disabled="disabled" /></UiField>
    <span class="span__way"><span v-if="say && long !== null && !torn" class="span__long">{{ say(long) }}</span></span>
    <UiField :label="names[1]" :for-id="`${id}-end`" :error="torn ? wrong : null"><UiInput :id="`${id}-end`" v-model="end" type="date" :invalid="torn" :disabled="disabled" /></UiField>
  </div>
</template>

<style scoped>
.span { display: grid; grid-template-columns: minmax(0, 1fr) minmax(56px, auto) minmax(0, 1fr); align-items: start; }
.span__way { position: relative; display: grid; place-items: center; align-self: start; block-size: 46px; margin-block-start: calc(var(--type-1) * 1.5 + var(--space-2)); }
.span__way::before { content: ''; position: absolute; inset-inline: 0; inset-block: 0; block-size: 6px; margin-block: auto; background: var(--hatch); }
.span--whole .span__way::before { background: linear-gradient(to left, var(--now), var(--teal-hue)); }
html:not([dir='rtl']) .span--whole .span__way::before { background: linear-gradient(to right, var(--teal-hue), var(--now)); }
.span--torn .span__way::before { inset-inline-end: 60%; background: var(--coral-hue); }
.span__long { position: relative; margin-inline: var(--space-3); padding: var(--space-1) var(--space-3); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-0); font-weight: var(--weight-name); white-space: nowrap; }
@media (max-width: 560px) {
    .span { grid-template-columns: minmax(0, 1fr); }
    /* It runs from the foot of the one box to the head of the other, at the far end, where neither label stands. */
    .span__way { --label: calc(var(--type-1) * 1.5 + var(--space-2)); block-size: calc(var(--label) + var(--space-3)); margin-block: 0 calc(-1 * var(--label)); margin-inline: auto var(--space-6); inline-size: fit-content; }
    .span__way::before { inset-inline: 0 auto; inset-block: 0; inline-size: 6px; block-size: auto; margin-block-start: 0; }
}
</style>
