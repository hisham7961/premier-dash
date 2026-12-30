<script setup>
/*
 * Where a document stands, as a way with stations: a band as thick as a finger that is filled as far as it has gone, and a round station
 * for each step the document has.
 *
 *     <Way :label="t('record.standing')" :steps="[{ key, label, at, when, icon, to }]" hue="violet" />
 *
 * `at` is `done`, `part`, `none`, `here` for the one it stands at now, `late` for one whose day has passed, or `off` for a step this document
 * does not have; `label` is the server's word for its own field. Nobody
 * measured how much of the way is behind, so the band is whole up to a station that is done, hatched to one that is part done and open
 * after it. The mark in the station says the same as its word, so that colour never says it alone. A station with `to` leads to what it
 * speaks of. On a phone a way whose stations say who and when stands upright, a line for each. `icon` is what the station is of: `file`, `invoices`, `deliveries`.
 */
import { computed } from 'vue';
import { RouterLink } from 'vue-router';
import UiIcon from '../UiIcon.vue';
import { useI18n } from '../../i18n/index.js';
import { useOpenable } from '../../composables/useOpenable.js';

const props = defineProps({
    label: { type: String, required: true },
    steps: { type: Array, required: true },
    hue: { type: String, default: 'violet' },
});
const openable = useOpenable();
const { t } = useI18n();
const MARKS = { done: 'check', off: 'close', late: 'alert' };
/** Where something is late, or it stands somewhere now, that station carries the weight and what is behind it rests. */
const hasOne = computed(() => props.steps.some(({ at }) => at === 'late'));
const stations = computed(() => props.steps.map((step, n) => ({ ...step, next: props.steps[n + 1]?.at ?? null, way: step.to ? openable(step.to) : null, mark: step.icon ?? MARKS[step.at] ?? null })));
</script>

<template>
  <ol class="way" :class="[`hue-${hue}`, { 'way--late': hasOne, 'way--tells': stations.some(({ when }) => when) }]" :aria-label="label">
    <li v-for="step in stations" :key="step.key" class="way__step" :class="[`is-${step.at}`, step.next ? `to-${step.next}` : null]">
      <span class="way__mark" aria-hidden="true"><UiIcon v-if="step.mark" :name="step.mark" :size="18" /><i v-if="step.icon && MARKS[step.at]" class="way__told"><UiIcon :name="MARKS[step.at]" :size="11" /></i></span>
      <component :is="step.way ? RouterLink : 'span'" :to="step.way ?? undefined" class="way__said">
        <span class="way__label">{{ step.label }}</span>
        <span v-if="step.at !== 'off'" class="sr-only">, {{ t(`record.step.${step.at}`) }}</span>
        <span v-if="step.when" class="way__when"><bdi>{{ step.when }}</bdi></span>
      </component>
    </li>
  </ol>
</template>

<style scoped>
.way { display: flex; min-inline-size: 0; margin: 0; padding: 0; list-style: none; }
.way__step { position: relative; flex: 1 1 0; min-inline-size: 0; }
.way__step:last-child { flex: 0 1 auto; }
/* The stretch on to the next station is whole where that one is reached, hatched where it is in part, and open where it is not. */
.way__step:not(:last-child)::after { content: ''; position: absolute; inset-block-start: 15px; inset-inline: 38px -4px; block-size: 14px; background: var(--ring-rest); }
.way__mark { position: relative; z-index: 1; display: grid; place-items: center; inline-size: 44px; block-size: 44px; border-radius: var(--corner-pill); background: var(--ring-rest); color: var(--text-2); }
.is-done .way__mark { background: linear-gradient(180deg, var(--hue), var(--hue-deep)); color: var(--violet-on); }
.is-part .way__mark { background: repeating-linear-gradient(135deg, var(--hue) 0 2px, var(--tile) 2px 6px); box-shadow: inset 0 0 0 2px var(--hue); }
.is-part .way__mark > .icon { box-sizing: content-box; padding: var(--space-1); border-radius: var(--corner-pill); background: var(--tile); color: var(--text); }
.is-here .way__mark { background: linear-gradient(180deg, var(--hue), var(--hue-deep)); color: var(--violet-on); box-shadow: 0 0 0 3px var(--tile), 0 0 0 5px var(--hue); }
.is-here .way__mark:not(:has(.icon))::before { content: ''; inline-size: 14px; block-size: 14px; border-radius: var(--corner-pill); background: currentColor; }
.is-late .way__mark { background: linear-gradient(180deg, var(--coral-lit), var(--coral)); color: var(--coral-on); box-shadow: 0 0 0 3px var(--tile), 0 0 0 5px var(--coral); }
.is-late .way__label, .is-here .way__label { font-size: var(--type-2); font-weight: var(--weight-lead); }
/* What is done rests where something is late: the eye goes to what waits. */
.way--late .is-done .way__mark { background: var(--rest-lit); color: var(--text); }
.way--late .is-done .way__label { font-weight: var(--weight-word); color: var(--text-2); }
.way__told { position: absolute; inset-block-start: -3px; inset-inline-end: -3px; display: grid; place-items: center; inline-size: 18px; block-size: 18px; border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); }
.way__step:is(.to-done, .to-here)::after { background: linear-gradient(180deg, var(--hue), var(--hue-deep)); }
.way--late .way__step:is(.to-done, .to-late)::after { background: var(--rest-lit); }
.way__step.to-part::after { background: repeating-linear-gradient(135deg, var(--hue) 0 2px, var(--ring-rest) 2px 6px); }
.is-off .way__mark { opacity: 0.6; }
.way__said { display: block; margin-block-start: var(--space-2); padding-inline-end: var(--space-3); color: inherit; font-size: var(--type-1); line-height: var(--leading-head); text-decoration: none; }
a.way__said:hover .way__label { text-decoration: underline; text-underline-offset: 4px; }
.way__label { display: block; font-weight: var(--weight-name); overflow-wrap: anywhere; }
.is-none .way__label, .is-off .way__label { font-weight: var(--weight-word); color: var(--text-2); }
.way__when { display: block; font-size: var(--type-0); color: var(--text-3); }
@media (max-width: 640px) {
    .way--tells { flex-direction: column; gap: var(--space-4); }
    .way--tells .way__step { display: flex; align-items: center; gap: var(--space-3); }
    .way--tells .way__mark { flex: none; }
    .way--tells .way__said { margin: 0; }
    .way--tells .way__step:not(:last-child)::after { inset-block: 38px calc(-1 * var(--space-4) - 4px); inset-inline: 15px auto; inline-size: 14px; block-size: auto; }
}
</style>
