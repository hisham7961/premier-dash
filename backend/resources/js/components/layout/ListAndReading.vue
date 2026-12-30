<script setup>
/*
 * A list, and beside it what the chosen row says in full: a register that is worked through and not only looked up.
 *
 *     const open = useInAddress('open');
 *     <ListAndReading v-model:chosen="open" :items="rows" :label="t('legal.inbox')" :name-of="(row) => row.title">
 *         <template #over> a piece of its own over the list: the drawing of the same rows </template>
 *         <template #bar><FilterBar … /></template>
 *         <template #item="{ item, isChosen }"> two lines </template>
 *         <template #reading="{ item }"> the record, its acts </template>
 *         <template #nothing><StateBlock … /></template>
 *         <template #foot><TablePager … /></template>
 *     </ListAndReading>
 *
 * `under` stands beneath the list, on a piece of its own. `--both-columns` on the part gives the two sides other widths, where the
 * list is drawn and the record is short; `--both-row` gives a list of names alone rows that are closer.
 *
 * In a wide window the first row is open until one is chosen, or the first that a lead above has not told already (`told`, its keys), and the arrows go through the rows. In a small one the row opens
 * in the place of the list, with the way back above it. Enter goes into the record, Escape back to its row. The head of the record
 * is given the way to its neighbours (`useTurns`), and the page of a record the order of the list it was opened from.
 */
import { computed, nextTick, ref, watch } from 'vue';
import MoreRows from '../MoreRows.vue';
import { useFirstFew } from '../../composables/useFirstFew.js';
import { offerTurns, rememberList } from '../../composables/useTurns.js';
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
    /** The rows a lead or a signal over the list has already told: the list opens on the first of the others. */
    told: { type: Array, default: () => [] },
    /** How many rows are in view until the others are asked for: for a list that comes whole and is searched by name. The neighbours of a record go through all of them. */
    most: { type: Number, default: null },
});
const emit = defineEmits(['update:chosen', 'reading']);

const { t } = useI18n();
const narrow = useNarrow();
const list = ref(null);
const pane = ref(null);
const backWay = ref(null);

const same = (item, key) => String(props.keyOf(item)) === String(key);
const named = computed(() => (props.chosen === null ? null : props.items.find((item) => same(item, props.chosen)) ?? null));
const shown = computed(() => named.value ?? (narrow.value ? null : props.items.find((item) => !props.told.some((key) => same(item, key))) ?? props.items[0] ?? null));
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
    const was = at.value;
    if (narrow.value) emit('update:chosen', null);
    await nextTick();
    rows()[Math.max(was, 0)]?.focus();
}

/* The record's neighbours in the list, for the head of the record: the row beside the one that is read is one press away. */
const at = computed(() => props.items.indexOf(shown.value));
const { shown: inView, isLong, all, toggle } = useFirstFew(() => props.items, () => props.most, at);
const step = (by) => { const to = props.items[at.value + by]; return to ? () => emit('update:chosen', props.keyOf(to)) : null; };
offerTurns(computed(() => (shown.value === null || props.items.length < 2 ? null : { at: at.value + 1, of: props.items.length, before: step(-1), after: step(1) })));
watch(() => props.items, (items) => rememberList(items.map((item) => props.keyOf(item))), { immediate: true });

function onKeydown(event) {
    const from = rows().indexOf(event.target.closest('[data-row]'));
    const to = { ArrowDown: from + 1, ArrowUp: from - 1, Home: 0, End: props.items.length - 1 }[event.key];
    if (from < 0 || to === undefined || !props.items[to]) return;
    event.preventDefault();
    rows()[to]?.focus();
    if (!narrow.value) emit('update:chosen', props.keyOf(props.items[to]));
}
</script>

<template>
  <div class="both" :class="{ 'both--over': isOver }">
    <div v-show="!isOver" class="both__side">
      <slot name="over" />
      <div class="both__list">
      <div v-if="$slots.bar" class="both__bar"><slot name="bar" /></div>
      <slot v-if="items.length === 0" name="nothing" />
      <ul v-else ref="list" class="both__rows" :aria-label="label" @keydown="onKeydown">
        <li v-for="item in inView" :key="keyOf(item)">
          <button type="button" data-row class="both__row" :class="{ ink: item === shown && !narrow }" :aria-current="item === shown ? 'true' : null" @click="choose(item, { into: item === shown })"><slot name="item" :item="item" :is-chosen="item === shown" /></button>
        </li>
      </ul>
      <div v-if="$slots.foot || isLong" class="both__foot"><slot name="foot" /><MoreRows v-if="isLong" :all="all" :count="items.length" @toggle="toggle" /></div>
      </div>
      <slot name="under" />
    </div>
    <article v-if="shown" ref="pane" class="both__reading" tabindex="-1" :aria-label="nameOf(shown)" @keydown.esc="back">
      <button v-if="isOver" ref="backWay" type="button" class="both__back" @click="back"><UiIcon name="chevron" class="both__mark" :size="18" />{{ label }}</button>
      <slot name="reading" :item="shown" />
    </article>
  </div>
  <p class="sr-only" role="status">{{ named ? t('app.nowOpen', { name: nameOf(named) }) : '' }}</p>
</template>

<style scoped>
/*
 * The rows lie on one piece and the record beside it is made of its own. The row that is read is black in the light theme and lit in the
 * dark one, with its day the lightest thing on it: the eye finds it from the far end of the page.
 */
.both { --table-inset: var(--space-3); min-width: 0; }
.both__bar { padding: 0 0 var(--space-3); }
.both__side { display: flex; flex-direction: column; gap: var(--frame-gap); min-width: 0; }
.both__list { min-width: 0; }
.both__rows { margin: 0; padding: 0; list-style: none; }
.both__row { position: relative; display: block; inline-size: 100%; min-height: var(--both-row, 64px); padding: var(--space-2) var(--table-inset); border: 0; border-radius: var(--corner-inner); background: none; color: inherit; font: inherit; text-align: start; cursor: pointer; transition: background-color var(--time-quick) var(--spring); }
.both__row:hover { background: var(--up); }
/* On black the chosen row is lighter than the others, as it is darker on white, and its quiet words are a step lighter with it. */
html[data-theme='dark'] .both__row.ink { --text-3: var(--text-2); --up: color-mix(in srgb, var(--body) 70%, var(--tile)); --ring-rest: var(--rest-lit); background: var(--body); }
.both__row:focus-visible { outline-offset: -2px; border-radius: var(--corner-inner); }
.both__foot { padding: var(--space-3) var(--table-inset) var(--space-1); }
.both__reading { --control-ground: var(--up); min-width: 0; outline: 0; border-radius: var(--corner-tile); }
.both__reading:focus-visible { outline: 2px solid var(--accent-ink); outline-offset: 3px; }
html:not([dir='rtl']) .both__mark { transform: scaleX(-1); }
.both__back { display: inline-flex; align-items: center; gap: var(--space-1); min-height: 44px; margin: 0 0 var(--space-1); padding: 0 var(--space-4) 0 var(--space-4); border: 0; border-radius: var(--corner-pill); background: var(--tile); color: var(--text-2); font: inherit; font-size: var(--type-1); cursor: pointer; }
/* A row on a handset is a piece with nothing beside it. */
@media (max-width: 899px) {
    .both__rows { display: grid; gap: var(--space-2); }
    .both__row { background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); box-shadow: inset 0 0 0 1px var(--lit-b); }
}
@media (min-width: 900px) {
    .both__list { padding: var(--space-2); border-radius: var(--corner-tile); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); box-shadow: inset 0 0 0 1px var(--lit-b), var(--sheet-shade); }
    .both:has(.both__reading) { display: grid; grid-template-columns: var(--both-columns, minmax(320px, 5fr) minmax(0, 8fr)); gap: var(--frame-gap); align-items: start; }
    /* The record keeps its place while the list is run down, and scrolls with the page once it is taller than the window. */
    .both__reading { position: sticky; inset-block-start: var(--space-3); }
    .both__row[aria-current] { background: linear-gradient(165deg, var(--up), color-mix(in srgb, var(--up) 40%, var(--tile))); color: var(--text); }
}
</style>
