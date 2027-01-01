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
 *
 * The bar is one line. Where its controls do not fit beside what is typed they fold behind one button all together, and stand in rows of
 * their own while it is pressed, those of `more` with them: one press shows all there is. What is set in them stands as a chip meanwhile.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import UiIcon from '../UiIcon.vue';
import { formatNumber } from '../../lib/format.js';
import { foldAtWidth } from '../../lib/foldAtWidth.js';
import { useFilterBar } from '../../composables/useNarrowing.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    /** How many of the filters behind the button narrow the list now. */
    hidden: { type: Number, default: 0 },
    /** Lets go of everything the bar is narrowed to, given while it is narrowed to something. */
    clear: { type: Function, default: null },
    /** On a phone the bar is its button alone, though its controls would hold in one line: the page has a place for a button and none for a row. */
    slim: { type: Boolean, default: false },
});

const { t, locale } = useI18n();
const more = ref(null);
/** The box opens under its button: from the end of the bar where the button stands in the second half of it, and never far from the hand over what lies at the start. */
const isLate = ref(false);
function place() {
    const button = more.value?.querySelector('summary')?.getBoundingClientRect?.();
    const bar = more.value?.parentElement?.getBoundingClientRect?.();
    if (!more.value?.open || !button || !bar || isLaidOut.value) return;
    const past = (button.left + button.right) / 2 - (bar.left + bar.right) / 2;
    isLate.value = bar.width >= WIDEST && (document.dir === 'rtl' ? past < 0 : past > 0);
}
/** As wide as the box may be; a narrower bar is all under it. */
const WIDEST = 720;
const controls = useFilterBar();
const bar = ref(null);
const isFolded = ref(false);
const isOpen = ref(false);
/** What stands out of sight and is set. */
const isLaidOut = computed(() => isFolded.value && isOpen.value);
const isAway = (el) => !isLaidOut.value && ((more.value?.contains?.(el) ?? false) || (isFolded.value && !el?.matches?.("[type='search']")));
const set = computed(() => [...controls].filter(({ said }) => said.value !== null));
const chosen = computed(() => set.value.filter(({ el }) => isAway(el.value))
    .map((control) => ({ control, what: [control.label(), control.said.value].filter(Boolean).join(': ') })));

/*
 * Whether the bar holds in one line. It folds at the width at which something fell under it, or at which what the search looks in could no
 * longer be read, and is tried again once there is more room.
 */
function isUnread(input) {
    const pen = input?.placeholder ? document.createElement('canvas').getContext?.('2d') : null;
    if (!pen) return false;
    const drawn = getComputedStyle(input);
    pen.font = `${drawn.fontWeight} ${drawn.fontSize} ${drawn.fontFamily}`;
    return pen.measureText(input.placeholder).width > input.clientWidth - parseFloat(drawn.paddingInlineStart) - parseFloat(drawn.paddingInlineEnd);
}
const room = foldAtWidth();
const phone = globalThis.matchMedia?.('(max-width: 640px)') ?? null;
const folds = (one) => !one.querySelector?.("[type='search']") && one.matches?.('.field, .switch, .select, details');
/** What its width hangs on: the words of what the page puts into it, and what is chosen in each. */
const held = (el) => [...el.children].filter((one) => !one.matches('.filters__chosen, .filters__clear, .filters__fold, .filters__more'))
    .map((one) => [one.textContent, ...[...one.querySelectorAll('select')].map((menu) => menu.value)].join('|')).join('||');
function measure() {
    const el = bar.value;
    // What the reader has opened stands under the line on a phone, and is no reason to fold it away again.
    if (!el?.clientWidth || isOpen.value || more.value?.open) return;
    if (props.slim && phone?.matches) { isFolded.value = true; return; }
    if (isFolded.value) { if (room.hasRoom(el.clientWidth, held(el))) isFolded.value = false; return; }
    const all = [...el.children].filter((one) => one.offsetHeight > 0 && !one.matches('.filters__chosen, .filters__clear, .filters__fold'));
    if (all.filter(folds).length === 0 || all.length < 2) return;
    if (isUnread(el.querySelector("[type='search']")) || all.some((one) => one.offsetTop >= all[0].offsetTop + all[0].offsetHeight)) { room.fold(el.clientWidth, held(el)); isFolded.value = true; }
    else if ([...el.children].filter(folds).every((one) => one.offsetHeight > 0)) room.stood();
}
let sized = null;
let changed = null;
onMounted(() => {
    measure();
    if (typeof ResizeObserver === 'undefined' || !bar.value) return;
    sized = new ResizeObserver(measure);
    sized.observe(bar.value);
    if (typeof MutationObserver === 'undefined') return;
    changed = new MutationObserver(measure);
    changed.observe(bar.value, { childList: true, characterData: true, subtree: true });
});
onBeforeUnmount(() => { sized?.disconnect(); changed?.disconnect(); });
watch([isFolded, isOpen, () => controls.size], async () => { await nextTick(); measure(); }, { flush: 'post' });

watch(isLaidOut, (is) => { if (more.value) more.value.open = is; }, { flush: 'post' });

/** A press beside what floats closes it, and so does Escape, which leads back to the button. */
function beside(event) {
    if (!isLaidOut.value && more.value?.open && !more.value.contains(event.target)) more.value.open = false;
}
function onEscape(event) {
    if (!more.value?.open) return;
    event.stopPropagation();
    if (isLaidOut.value) { isOpen.value = false; bar.value?.querySelector('.filters__fold')?.focus(); return; }
    more.value.open = false;
    more.value.querySelector('summary')?.focus();
}
onMounted(() => document.addEventListener?.('pointerdown', beside));
onBeforeUnmount(() => document.removeEventListener?.('pointerdown', beside));
</script>

<template>
  <div ref="bar" class="filters" :class="{ 'filters--folded': isFolded, 'is-open': isFolded && isOpen }">
    <button v-if="isFolded" type="button" class="filters__fold" :aria-expanded="isOpen" :aria-label="t('records.filters')" @click="isOpen = !isOpen">
      <UiIcon name="sliders" :size="18" /><span class="filters__word">{{ t('records.filters') }}</span>
      <span v-if="set.length > 0" class="filters__set num">{{ formatNumber(set.length, { locale }) }}</span>
    </button>
    <slot />
    <details v-if="$slots.more" ref="more" class="filters__more" :class="{ 'is-late': isLate }" @toggle="place" @keydown.esc="onEscape">
      <summary>
        <UiIcon name="sliders" :size="16" /><span class="filters__word filters__word--rest">{{ t('legal.frame.moreFilters') }}</span>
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
.filters > :deep(.field) > :is(.select, .input) { flex: 1 1 auto; width: auto; min-width: 0; border: 0; background-color: transparent; box-shadow: none; padding-inline: var(--space-1) var(--space-3); border-radius: var(--corner-pill); }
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

/* Folded: what is typed, the button and the order keep the line; pressed, the rest stands in rows under them. */
.filters--folded > :deep(.field:has(> [type='search'])) { order: -2; }
.filters--folded > .filters__fold { order: -1; }
.filters--folded:not(.is-open) > :deep(:is(.field:not(:has(> [type='search'])), .switch, .select)), .filters--folded:not(.is-open) > .filters__more { display: none; }
.filters--folded.is-open::before { content: ''; order: 1; flex: 1 0 100%; block-size: 0; margin-block-start: calc(var(--space-2) * -1); }
.filters--folded.is-open > :deep(:is(.field:not(:has(> [type='search'])), .switch, .select)), .filters--folded.is-open > .filters__more { order: 2; }
.filters--folded > :is(.filters__chosen, .filters__clear) { order: 3; }
.filters__fold[aria-expanded='true'] { background: var(--bone); color: var(--on-bone); }
.filters__fold[aria-expanded='true'] .filters__set { background: var(--on-bone); color: var(--bone); }

.filters__more { min-width: 0; }
.filters__fold,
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
.filters__fold:not([aria-expanded='true']):hover,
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
    /* Beside a short row of acts the bar is no wider than its button, and what it opens still wants room for two menus. */
    min-inline-size: min(30rem, 80vw);
    padding: var(--space-5);
    background: var(--float);
    border-radius: var(--corner-tile);
    box-shadow: var(--e3);
}
.is-late > .filters__rest { inset-inline: auto 0; }
/* On a phone what is typed keeps the width, the choices stand two by two, and what is opened stands in the page. */
@media (max-width: 640px) {
    .filters:not(.filters--folded) > :deep(.field:has(> [type='search'])),
    .filters > :deep(.input) { flex-basis: 100%; }
    .filters--folded > :deep(.field:has(> [type='search'])) { flex: 1 1 140px; }
    .filters__word:not(.filters__word--rest) { position: absolute; inline-size: 1px; block-size: 1px; overflow: hidden; clip-path: inset(50%); }
    .filters--folded:not(.is-open) > :deep(.order) { display: none; }
    .filters--folded.is-open > :deep(.order) { order: 2; flex: 1 1 100%; }
    .filters > :deep(.field:not(:has(> [type='search']))) { flex: 1 1 calc(50% - var(--space-2)); flex-flow: column; align-items: stretch; padding: var(--space-2) var(--space-2) 0 var(--space-4); padding-inline: var(--space-3) var(--space-1); }
    .filters > :deep(.field) > .field__label { font-size: var(--type-0); }
    .filters > :deep(.field:not(:has(> [type='search']))) > :is(.select, .input) { min-height: 36px; max-width: none; padding-inline: 0 var(--space-6); text-overflow: ellipsis; }
    .filters > :deep(.select) { flex: 1 1 calc(50% - var(--space-2)); }
    .filters__more[open] { flex-basis: 100%; }
    .filters__rest { position: static; width: 100%; min-inline-size: 0; margin-block-start: var(--space-2); box-shadow: none; background: var(--tile); }
}
.filters__clear { min-height: 44px; padding: 0; font: inherit; font-size: var(--type-1); color: var(--text-2); text-decoration: underline; text-decoration-color: var(--control); text-underline-offset: 4px; background: none; border: 0; cursor: pointer; }
.filters__clear:hover { color: var(--text); }
.filters--folded.is-open > .filters__more { flex: 1 0 100%; }
.filters--folded.is-open > .filters__more > summary { display: none; }
.filters--folded.is-open .filters__rest { position: static; display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 150px), 1fr)); gap: var(--space-2); inline-size: 100%; min-inline-size: 0; max-block-size: none; margin: 0; padding: 0; background: none; border: 0; box-shadow: none; }
</style>
