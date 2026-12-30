<script setup>
/* The steps of a record with the one it stands at. Those before it are done; where it was stopped, it says so. */
import { computed } from 'vue';
import { isolateFigures } from '../figureText.js';
import { formatNumber } from '../../lib/format.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** `[{ key, label }]` in their order. */
    steps: { type: Array, required: true },
    /** The key of the one it stands at. */
    at: { type: String, required: true },
    stopped: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const place = computed(() => props.steps.findIndex(({ key }) => key === props.at));
const says = computed(() => {
    const stage = props.steps[place.value]?.label ?? '';
    if (props.stopped) return t('strategy.parts.stage.stopped', { stage });

    return t('strategy.parts.stage.at', { stage, n: formatNumber(place.value + 1, { locale: locale.value }), of: formatNumber(props.steps.length, { locale: locale.value }) });
});
</script>

<template>
  <div v-if="place >= 0" class="stage" :class="{ 'stage--stopped': stopped, 'stage--many': steps.length > 10 }">
    <p class="stage__says">{{ isolateFigures(says) }}</p>
    <ol :aria-label="t('strategy.parts.stage.label')">
      <li v-for="(step, index) in steps" :key="step.key" :class="{ 'is-done': index < place, 'is-at': index === place }" :aria-current="index === place ? 'step' : null">
        <span>{{ step.label }}</span>
      </li>
    </ol>
  </div>
</template>

<style scoped>
.stage { container-type: inline-size; }
.stage__says { margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.stage ol { display: flex; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.stage li { flex: 1 1 0; min-width: 0; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); hyphens: auto; }
/* One bar in as many pieces as there are steps: what was done is solid, where it stands is bone, what is to come is hatched. */
.stage li::before {
    content: '';
    display: block;
    block-size: 12px;
    margin-block-end: var(--space-2);
    border-radius: var(--corner-mark);
    background: repeating-linear-gradient(135deg, var(--edge) 0 1.5px, transparent 1.5px 6px);
    opacity: 0.7;
}
.stage li:first-child::before { border-start-start-radius: var(--corner-pill); border-end-start-radius: var(--corner-pill); }
.stage li:last-child::before { border-start-end-radius: var(--corner-pill); border-end-end-radius: var(--corner-pill); }
.stage li.is-done { color: var(--text-2); }
.stage li.is-done::before { background: var(--body); opacity: 1; }
.stage li.is-at { font-weight: 500; color: var(--text); }
.stage li.is-at::before { background: var(--bone); opacity: 1; }
.stage--stopped li.is-at::before { background: var(--critical); }
/* Too narrow for every name: the line above says the one that counts, and a screen reader hears them all. */
@container (max-width: 44rem) {
    .stage li::before { margin: 0; }
    .stage li span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
}
@container (max-width: 50rem) {
    .stage--many li::before { margin: 0; }
    .stage--many li span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
}
</style>
