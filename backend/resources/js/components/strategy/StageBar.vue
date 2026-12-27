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
  <div v-if="place >= 0" class="stage" :class="{ 'stage--stopped': stopped }">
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
.stage li { flex: 1 1 0; min-width: 0; padding-block-start: var(--space-2); font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); border-block-start: 5px solid var(--border); overflow-wrap: break-word; hyphens: auto; }
.stage li.is-done { border-color: var(--brand-300); }
.stage li.is-at { border-color: var(--brand-600); font-weight: 500; color: var(--text); }
.stage--stopped li.is-at { border-color: var(--danger); }
/* Too narrow for every name: the line above says the one that counts, and a screen reader hears them all. */
@container (max-width: 44rem) {
    .stage li { height: 5px; padding: 0; }
    .stage li span { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); white-space: nowrap; }
}
</style>
