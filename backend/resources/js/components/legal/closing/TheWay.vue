<script setup>
/*
 * The way of one period to its approval, in one line: preparing it, its review, its approval. Preparing is as many cells as it has
 * steps, each filled as it is done and coral where the books themselves hold it; an approval that takes two people is two cells. Where the
 * period stands now is lit. Under each part stands who did it, or who can.
 */
import { computed } from 'vue';
import { asWritten } from '../../../lib/bilingual.js';
import { formatNumber } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** As the server lists them: `{ step, state, takes, done_by, could }`. */
    parts: { type: Array, required: true },
    /** The steps of the checklist. */
    steps: { type: Array, default: () => [] },
    /** Who was named to review it. */
    reviewer: { type: String, default: null },
});
const { t, locale } = useI18n();

/** One name and how many more: the page says the others where it says whose turn it is. */
function who(part) {
    const names = part.done_by.length > 0 ? part.done_by.map(({ name }) => name) : part.step === 'review' && props.reviewer ? [props.reviewer] : part.could;
    if (names.length === 0) return t('legal.closing.turn.nobody');

    return names.length > 1 ? t('legal.closing.turn.andMore', { names: asWritten(names[0]), n: formatNumber(names.length - 1, { locale: locale.value }) }) : asWritten(names[0]);
}
function cellsOf(part) {
    if (part.step === 'prepare' && props.steps.length > 0) {
        return [...props.steps].sort((a, b) => Number(b.complete) - Number(a.complete)).map((step) => (step.complete || part.state === 'done' ? 'done' : step.held_by ? 'held' : part.state === 'now' ? 'now' : 'later'));
    }

    return Array.from({ length: part.takes ?? 1 }, (_, n) => (part.state === 'done' || n < part.done_by.length ? 'done' : part.state));
}
const all = computed(() => props.parts.map((part) => ({ key: part.step, state: part.state, name: t(`legal.closing.parts.${part.step}`), word: t(`legal.closing.parts.state.${part.state}`), who: who(part), cells: cellsOf(part) })));
</script>

<template>
  <ol class="passage" :aria-label="t('legal.closing.parts.title')">
    <li v-for="part in all" :key="part.key" :class="[`is-${part.state}`, `passage--${part.key}`]">
      <span class="passage__cells" aria-hidden="true"><i v-for="(cell, n) in part.cells" :key="n" :class="`cell-${cell}`" /></span>
      <p class="passage__name">{{ part.name }}<small>{{ part.word }}</small></p>
      <p class="passage__who">{{ part.who }}</p>
    </li>
  </ol>
</template>

<style scoped>
.passage { display: grid; grid-template-columns: minmax(0, 6fr) minmax(0, 3fr) minmax(0, 3fr); gap: var(--space-3); margin: 0; padding: 0; list-style: none; }
.passage li { min-inline-size: 0; }
.passage p { margin: 0; overflow-wrap: anywhere; }
.passage__cells { display: flex; gap: 4px; block-size: 84px; margin-block-end: var(--space-3); }
.passage__cells i { flex: 1; border-radius: var(--corner-small); }
.cell-done { background: linear-gradient(to top, var(--sky-hue), color-mix(in srgb, var(--sky-hue) 72%, white)); }
.cell-held { background: var(--coral-hue); }
.cell-now { background: repeating-linear-gradient(115deg, color-mix(in srgb, var(--now) 70%, transparent) 0 3px, transparent 3px 9px); box-shadow: inset 0 0 0 2px var(--now); }
.cell-later { background: repeating-linear-gradient(115deg, var(--rest-lit) 0 2px, transparent 2px 9px); box-shadow: inset 0 0 0 1.5px var(--rest-lit); }
.passage__name { font-size: var(--type-2); font-weight: var(--weight-name); }
.passage__name small { margin-inline-start: var(--space-2); font-size: var(--type-1); font-weight: var(--weight-text); color: var(--text-2); }
.is-now .passage__name small { font-weight: var(--weight-name); color: var(--now-ink, var(--text)); }
.passage__who { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
@media (max-width: 640px) { .passage { grid-template-columns: 1fr; } .passage__cells { block-size: 44px; margin-block-end: var(--space-2); } }
</style>
