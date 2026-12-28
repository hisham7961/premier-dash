<script setup>
/*
 * A list, and beside it what the chosen row says in full: a register that is worked through and not only looked up.
 *
 *     const open = useInAddress('open');
 *     <ListAndReading v-model:chosen="open" :items="rows" :label="t('legal.inbox')" :name-of="(row) => row.title">
 *         <template #bar><FilterBar … /></template>
 *         <template #item="{ item, isChosen }"> two lines </template>
 *         <template #reading="{ item }"> the record, its acts </template>
 *         <template #nothing><StateBlock … /></template>
 *         <template #foot><TablePager … /></template>
 *     </ListAndReading>
 *
 * In a wide window the first row is open until one is chosen, and the arrows go through the rows. In a small one the row opens
 * in the place of the list, with the way back above it. Enter goes into the record, Escape back to its row.
 */
import { computed, nextTick, ref, watch } from 'vue';
import UiIcon from '../UiIcon.vue';
import { useNarrow } from '../../composables/useNarrow.js';
import { useI18n } from '../../i18n/index.js';

const props = defineProps({
    items: { type: Array, required: true },
    chosen: { type: [String, Number], default: null },
    /** What the list is called for whoever does not see it. */
    label: { type: String, required: true },
    keyOf: { type: Function, default: (item) => item.id },
    nameOf: { type: Function, required: true },
});
const emit = defineEmits(['update:chosen', 'reading']);

const { t } = useI18n();
const narrow = useNarrow();
const list = ref(null);
const pane = ref(null);
const backWay = ref(null);

const same = (item, key) => String(props.keyOf(item)) === String(key);
const named = computed(() => (props.chosen === null ? null : props.items.find((item) => same(item, props.chosen)) ?? null));
const shown = computed(() => named.value ?? (narrow.value ? null : props.items[0] ?? null));
const isOver = computed(() => narrow.value && shown.value !== null);

/*
 * Which row is being read, told to whoever has to fetch it. Not the same as `chosen`: in a wide window the first row
 * is read before anybody chooses one, and putting that row into the address would make every link to the list a link
 * to its first row.
 */
watch(shown, (item) => emit('reading', item === null ? null : props.keyOf(item)), { immediate: true });
const rows = () => [...list.value?.querySelectorAll('[data-row]') ?? []];

async function choose(item, { into = false } = {}) {
    emit('update:chosen', props.keyOf(item));
    await nextTick();
    if (narrow.value) backWay.value?.focus();
    else if (into) pane.value?.focus();
}

async function back() {
    const at = props.items.indexOf(shown.value);
    if (narrow.value) emit('update:chosen', null);
    await nextTick();
    rows()[Math.max(at, 0)]?.focus();
}

function onKeydown(event) {
    const at = rows().indexOf(event.target.closest('[data-row]'));
    const to = { ArrowDown: at + 1, ArrowUp: at - 1, Home: 0, End: props.items.length - 1 }[event.key];
    if (at < 0 || to === undefined || !props.items[to]) return;
    event.preventDefault();
    rows()[to]?.focus();
    if (!narrow.value) emit('update:chosen', props.keyOf(props.items[to]));
}
</script>

<template>
  <div class="both" :class="{ 'both--over': isOver }">
    <div v-show="!isOver" class="both__list">
      <div v-if="$slots.bar" class="both__bar"><slot name="bar" /></div>
      <slot v-if="items.length === 0" name="nothing" />
      <ul v-else ref="list" class="both__rows" :aria-label="label" @keydown="onKeydown">
        <li v-for="item in items" :key="keyOf(item)">
          <button type="button" data-row class="both__row" :aria-current="item === shown ? 'true' : null" @click="choose(item, { into: item === shown })"><slot name="item" :item="item" :is-chosen="item === shown" /></button>
        </li>
      </ul>
      <div v-if="$slots.foot" class="both__foot"><slot name="foot" /></div>
    </div>
    <article v-if="shown" ref="pane" class="both__reading" tabindex="-1" :aria-label="nameOf(shown)" @keydown.esc="back">
      <button v-if="isOver" ref="backWay" type="button" class="both__back" @click="back"><UiIcon name="chevron" class="both__mark" :size="18" />{{ label }}</button>
      <slot name="reading" :item="shown" />
    </article>
  </div>
  <p class="sr-only" role="status">{{ named ? t('app.nowOpen', { name: nameOf(named) }) : '' }}</p>
</template>

<style scoped>
.both { --table-inset: var(--space-5); --control-ground: var(--up); min-width: 0; background: var(--tile); border-radius: var(--corner-tile); overflow: clip; }
/* The one hairline of the list: under its head. Nothing is ruled below it — the rows run under it held apart by space. */
.both__bar { padding: var(--space-3); border-block-end: 1px solid var(--line); }
.both__rows { margin: 0; padding: 0; list-style: none; }
/* Rows are held apart by space and alignment: the one hairline of a register is under its head (SYSTEM.md, 28 Dec). */
.both__row { display: block; inline-size: 100%; min-height: 56px; padding: var(--space-3) var(--table-inset); border: 0; background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.both__row:hover { background: var(--control); }
.both__row:focus-visible { outline-offset: -2px; }
.both__foot { padding: var(--space-3) var(--table-inset); border-block-start: 1px solid var(--line); }
.both__reading { --table-inset: 0px; min-width: 0; padding: var(--space-5); outline: 0; }
.both__reading:focus-visible { box-shadow: inset 0 0 0 2px var(--signal-ink); }
html:not([dir='rtl']) .both__mark { transform: scaleX(-1); }
.both__back { display: inline-flex; align-items: center; gap: var(--space-1); min-height: 44px; margin: calc(var(--space-3) * -1) 0 var(--space-2); padding: 0; border: 0; background: none; color: var(--text-2); font: inherit; font-size: var(--type-1); cursor: pointer; }
/* A row on a handset is the only control there is, so it keeps the height a thumb needs. */
@media (max-width: 640px) { .both { --table-inset: var(--space-4); } .both__row { padding-block: var(--space-4); } .both__reading { padding: var(--space-4); } }
@media (min-width: 900px) {
    .both:has(.both__reading) { display: grid; grid-template-columns: minmax(300px, 5fr) minmax(0, 8fr); align-items: start; }
    /*
     * The record keeps its place while the list is run down, and it is not a scrolling box of its own: one page, one
     * scrollbar. A record taller than the window simply scrolls with the page until its foot, which is what sticky
     * does, instead of asking the reader to find out which of two boxes their wheel is over.
     */
    .both__reading { position: sticky; inset-block-start: var(--space-3); }
    .both:has(.both__reading) .both__list { align-self: stretch; border-inline-end: 1px solid var(--line); }
    .both__row[aria-current] { background: var(--up); }
}
</style>
