<script setup>
/*
 * The one bar over a register: what is typed first, then what is chosen every day, each control with its name in it, and
 * the rest behind one button that says how many of them are set. What is set out of sight stands beside it as a chip that
 * is taken off by a press, so that a list narrowed out of sight never looks like all of it.
 *
 *     <FilterBar :hidden="2">
 *       <SearchField .../> <UiField label="..."><UiSelect .../></UiField>
 *       <template #more><UiField .../></template>
 *     </FilterBar>
 */
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import UiIcon from '../UiIcon.vue';
import { formatNumber } from '../../lib/format.js';
import { useFilterBar } from '../../composables/useNarrowing.js';
import { useI18n } from '../../i18n/index.js';

defineProps({
    /** How many of the filters behind the button narrow the list now. */
    hidden: { type: Number, default: 0 },
    /** Lets go of everything the bar is narrowed to, given while it is narrowed to something. */
    clear: { type: Function, default: null },
});

const { t, locale } = useI18n();
const more = ref(null);
const controls = useFilterBar();
const chosen = computed(() => [...controls].filter(({ el, said }) => said.value !== null && more.value?.contains?.(el.value))
    .map((control) => ({ control, what: [control.label(), control.said.value].filter(Boolean).join(': ') })));

/** A press beside what floats closes it, and so does Escape, which leads back to the button. */
function beside(event) {
    if (more.value?.open && !more.value.contains(event.target)) more.value.open = false;
}
function onEscape(event) {
    if (!more.value?.open) return;
    event.stopPropagation();
    more.value.open = false;
    more.value.querySelector('summary')?.focus();
}
onMounted(() => document.addEventListener?.('pointerdown', beside));
onBeforeUnmount(() => document.removeEventListener?.('pointerdown', beside));
</script>

<template>
  <div class="filters">
    <slot />
    <details v-if="$slots.more" ref="more" class="filters__more" @keydown.esc="onEscape">
      <summary>
        <UiIcon name="sliders" :size="16" />{{ t('legal.frame.moreFilters') }}
        <span v-if="hidden > 0" class="filters__set num">{{ formatNumber(hidden, { locale }) }}</span>
      </summary>
      <div class="filters__rest"><slot name="more" /></div>
    </details>
    <button v-for="{ control, what } in chosen" :key="what" type="button" class="filters__chosen" :aria-label="t('app.takeOff', { what })" @click="control.clear()">
      <bdi>{{ what }}</bdi><UiIcon name="close" :size="14" />
    </button>
    <button v-if="clear" type="button" class="filters__clear" @click="clear()">{{ t('legal.frame.clearFilters') }}</button>
  </div>
</template>

<style scoped>
.filters { position: relative; display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2); }
/* A control in the bar is a pill on the page: its name, quiet, and what is chosen, in one line. */
.filters > :deep(.field) {
    flex: 0 1 auto;
    flex-flow: row wrap;
    align-items: center;
    gap: 0 var(--space-2);
    min-width: 0;
    max-width: 100%;
    padding-inline: var(--space-4) var(--space-1);
    background: var(--control-ground, var(--tile));
    border-radius: var(--corner-tile);
}
.filters > :deep(.field) > .field__label { flex: none; font-size: var(--type-1); font-weight: 400; color: var(--text-3); }
.filters > :deep(.field) > :is(.select, .input) { flex: 1 1 auto; width: auto; min-width: 0; border: 0; padding-inline: var(--space-1) var(--space-3); border-radius: var(--corner-pill); }
/* The letters that go under the line are Arabic ones for the most part, and a field cuts off at its line. */
.filters :deep(.input) { line-height: var(--leading-read); }
/* The mark at the end of a list keeps its own room beside the words. */
.filters > :deep(.field) > .select { max-width: 260px; padding-inline-end: calc(var(--space-6) + var(--space-1)); }
.filters > :deep(.field) > .select--chosen { font-weight: 500; }
.filters > :deep(.field:has(.select--chosen)) { box-shadow: inset 0 0 0 1px var(--edge); }
.filters > :deep(.field:focus-within) { outline: 2px solid var(--signal-ink); outline-offset: 2px; }
.filters > :deep(.field) > :focus-visible { outline: none; }
.filters > :deep(.field) > :is(.field__error, .field__hint) { flex-basis: 100%; padding-block-end: var(--space-2); }
/* What is typed comes first and takes the room that is left. Its mark says what it is. */
.filters > :deep(.field:has(> [type='search'])) { flex: 1 1 180px; flex-wrap: nowrap; }
.filters > :deep(.field:has(> [type='search'])) > .field__label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
.filters > :deep(.field:has(> [type='search']))::before {
    content: '';
    flex: none;
    inline-size: 16px;
    block-size: 16px;
    background: var(--text-3);
    mask: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%23000' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Ccircle cx='11' cy='11' r='8'/%3E%3Cpath d='m21 21-4.3-4.3'/%3E%3C/svg%3E") center / contain no-repeat;
}
/* One that stands there without a name. */
.filters > :deep(:is(.select, .input)) { width: auto; min-width: 0; padding-inline: var(--space-4); border: 0; border-radius: var(--corner-tile); background-color: var(--control-ground, var(--tile)); }
.filters > :deep(.input) { flex: 1 1 180px; }
.filters > :deep(.select) { flex: 0 1 auto; max-width: 280px; padding-inline-end: calc(var(--space-6) + var(--space-1)); }
.filters > :deep(.switch) { min-height: 44px; padding-inline: var(--space-4); border-radius: var(--corner-tile); background: var(--control-ground, var(--tile)); }

.filters__more { min-width: 0; }
.filters__more summary,
.filters__chosen {
    display: inline-flex;
    align-items: center;
    gap: var(--space-2);
    min-height: 44px;
    padding-inline: var(--space-4);
    border: 0;
    border-radius: var(--corner-tile);
    background: var(--control-ground, var(--tile));
    font: inherit;
    font-size: var(--type-1);
    color: var(--text-2);
    cursor: pointer;
}
.filters__more summary::before { content: none; }
.filters__more summary:hover,
.filters__more[open] summary { color: var(--text); background: var(--up); }
.filters__set { min-width: 20px; padding-inline: var(--space-1); border-radius: var(--corner-pill); background: var(--bone); color: var(--on-bone); font-size: var(--type-0); text-align: center; }
.filters__chosen { color: var(--text); box-shadow: inset 0 0 0 1px var(--edge); }
.filters__chosen:hover { background: var(--up); }
.filters__rest {
    position: absolute;
    inset-inline: 0 auto;
    inset-block-start: calc(100% + var(--space-2));
    z-index: 20;
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 200px), 1fr));
    gap: var(--space-4);
    width: min(720px, 100%);
    padding: var(--space-5);
    background: var(--float);
    border-radius: var(--corner-tile);
    box-shadow: var(--e3);
}
/* On a phone what is typed keeps the width, the choices stand two by two, and what is opened stands in the page. */
@media (max-width: 640px) {
    .filters > :deep(.field:has(> [type='search'])),
    .filters > :deep(.input) { flex-basis: 100%; }
    .filters > :deep(.field:not(:has(> [type='search']))) { flex: 1 1 calc(50% - var(--space-2)); flex-flow: column; align-items: stretch; padding: var(--space-2) var(--space-2) 0 var(--space-4); padding-inline: var(--space-3) var(--space-1); }
    .filters > :deep(.field) > .field__label { font-size: var(--type-0); }
    .filters > :deep(.field:not(:has(> [type='search']))) > :is(.select, .input) { min-height: 36px; max-width: none; padding-inline-start: 0; }
    .filters > :deep(.select) { flex: 1 1 calc(50% - var(--space-2)); }
    .filters__more[open] { flex-basis: 100%; }
    .filters__rest { position: static; width: 100%; margin-block-start: var(--space-2); box-shadow: none; background: var(--tile); }
}
.filters__clear { min-height: 44px; padding: 0; font: inherit; font-size: var(--type-1); color: var(--text-2); text-decoration: underline; text-decoration-color: var(--control); text-underline-offset: 4px; background: none; border: 0; cursor: pointer; }
.filters__clear:hover { color: var(--text); }
</style>
