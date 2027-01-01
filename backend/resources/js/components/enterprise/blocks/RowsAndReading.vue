<script setup>
/*
 * Rows that are worked through one by one: their names and how they stand in a list, and beside it everything the server says of the one
 * that is open, each with its name. A table of the same eleven columns ran out of the page and was read by nobody.
 *
 * Order and page stay the server's. `textOf(column, value)` writes a cell as the table does.
 */
import { computed, ref, watch } from 'vue';
import ListAndReading from '../../layout/ListAndReading.vue';
import OpenableName from '../../OpenableName.vue';
import StatusChip from '../../StatusChip.vue';
import ToneMark from '../ToneMark.vue';
import UiSelect from '../../UiSelect.vue';
import ViewFigure from '../ViewFigure.vue';
import { isolateFigures } from '../../figureText.js';
import { runs } from '../../../lib/bilingual.js';
import { chipOf } from '../../../lib/enterprise/tones.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The columns of the block that tell the rows apart, as the server gives them. */
    columns: { type: Array, required: true },
    rows: { type: Array, required: true },
    label: { type: String, required: true },
    textOf: { type: Function, required: true },
    isMissing: { type: Function, required: true },
    /** What the rows are in the order of, and the orders there are: `{ value, label }`. */
    sorted: { type: String, default: null },
    orders: { type: Array, default: () => [] },
});
const emit = defineEmits(['order']);
const { t, locale } = useI18n();
const chosen = ref(null);
watch(() => props.rows, () => { chosen.value = null; });

const name = computed(() => props.columns[0]);
const state = computed(() => props.columns.find(({ type }) => type === 'state') ?? null);
const day = computed(() => props.columns.find(({ type }) => ['day', 'moment'].includes(type)) ?? null);
/** A sentence stands under the name; what is a word, a day or a figure is a fact beside the others. */
const LONG = 48;
const others = computed(() => props.columns.filter((column) => column !== name.value && column !== state.value));
const written = (row, column) => props.textOf(column, row.cells[column.key] ?? null);
const isLong = (row, column) => column.type === 'words' && (written(row, column)?.length ?? 0) > LONG;
const readings = (row) => others.value.filter((column) => isLong(row, column));
const facts = (row) => others.value.filter((column) => !isLong(row, column) && !props.isMissing(row.cells[column.key] ?? null));
/** How it stands is named among what is not known as well: nothing beside its name would say it. */
const none = (row) => [...others.value, ...(state.value && state.value !== name.value ? [state.value] : [])].filter((column) => props.isMissing(row.cells[column.key] ?? null)).map(({ title }) => sentenceOf(title, locale.value));
/** How the row stands, where no state beside its name says the same already. */
const toneOf = (row) => (row.tone && row.tone !== (state.value && row.cells[state.value.key]?.tone) ? row.tone : null);
const nameOf = (row) => isolateFigures(written(row, name.value) ?? t('enterprise.ground.unnamed'));
/** Two rows of one name that stand alike are told apart by the first word they differ in: the store, and not only once they are open. */
const isTwin = (one, other) => written(one, name.value) === written(other, name.value) && (state.value === null || written(one, state.value) === written(other, state.value));
const isApartByDay = (row) => !props.rows.some((one) => one !== row && isTwin(one, row) && one.cells[day.value.key] === row.cells[day.value.key]);
function apartOf(row) {
    const twins = props.rows.filter((one) => isTwin(one, row));
    const column = twins.length < 2 ? null : others.value.find((one) => one.type === 'words' && new Set(twins.map((twin) => written(twin, one))).size === twins.length);

    return column ? isolateFigures(written(row, column) ?? '') : null;
}
</script>

<template>
  <div class="worked">
  <ListAndReading v-model:chosen="chosen" :items="rows" :label="label" :key-of="({ key }) => key" :name-of="nameOf">
    <template v-if="orders.length > 1" #bar><UiSelect :model-value="sorted" :options="orders" :placeholder="t('enterprise.ground.order')" :aria-label="t('enterprise.ground.order')" @update:model-value="emit('order', $event)" /></template>
    <template #item="{ item }">
      <span class="worked__row">
        <span class="worked__name" :dir="runs(nameOf(item), locale)"><ToneMark v-if="toneOf(item)" :tone="toneOf(item)" class="worked__tone" />{{ nameOf(item) }}</span>
        <StatusChip v-if="state && item.cells[state.key]" class="worked__state" :tone="chipOf(item.cells[state.key].tone)" :label="sentenceOf(item.cells[state.key].said, locale)" />
        <span v-if="day && item.cells[day.key]" class="worked__day figures">{{ textOf(day, item.cells[day.key]) }}</span>
        <span v-if="apartOf(item) && !(day && item.cells[day.key] && isApartByDay(item))" class="worked__day"><bdi>{{ apartOf(item) }}</bdi></span>
      </span>
    </template>
    <template #reading="{ item }">
      <div class="worked__one ink">
        <p class="worked__kind"><StatusChip v-if="state && item.cells[state.key]" :tone="chipOf(item.cells[state.key].tone)" :label="sentenceOf(item.cells[state.key].said, locale)" /><ToneMark v-if="toneOf(item)" :tone="toneOf(item)" /></p>
        <h3 class="worked__title" :dir="runs(nameOf(item), locale)"><OpenableName :to="item.link">{{ nameOf(item) }}</OpenableName></h3>
        <div v-for="column in readings(item)" :key="column.key" class="worked__reading"><h4>{{ sentenceOf(column.title, locale) }}</h4><p>{{ isolateFigures(written(item, column)) }}</p></div>
        <dl class="worked__facts">
          <div v-for="column in facts(item)" :key="column.key"><dt>{{ sentenceOf(column.title, locale) }}</dt><dd :class="{ 'worked__figure big': column.type === 'figure' }"><ViewFigure v-if="column.type === 'figure'" :metric="item.cells[column.key]" /><template v-else>{{ isolateFigures(written(item, column)) }}</template></dd></div>
        </dl>
        <p v-if="none(item).length > 0" class="worked__none">{{ t('enterprise.ground.notKnownOf', { names: none(item).join(t('enterprise.ground.apart')) }) }}</p>
      </div>
    </template>
    <template v-if="$slots.foot" #foot><slot name="foot" /></template>
  </ListAndReading>
  </div>
</template>

<style scoped>
.worked__tone { margin-inline-end: var(--space-1); vertical-align: middle; }
.worked__row { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0 var(--space-3); }
.worked__name { min-width: 0; font-size: var(--type-1); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
.worked__state { grid-row: span 2; }
.worked__day { color: var(--text-3); font-size: var(--type-0); }
.worked__one { display: flex; flex-direction: column; gap: var(--space-4); min-block-size: 420px; padding: var(--space-5) var(--space-6) var(--space-6); border-radius: var(--corner-tile); background: linear-gradient(165deg, var(--fill-a), var(--fill-b)); color: var(--text); }
.worked__kind { margin: 0; min-block-size: 24px; }
.worked__title { margin: 0; font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); overflow-wrap: anywhere; }
.worked__title :deep(a) { color: inherit; text-decoration-color: var(--edge); text-underline-offset: 0.2em; }
.worked__reading h4 { margin: 0; color: var(--text-3); font-size: var(--type-0); font-weight: var(--weight-word); }
.worked__reading p { max-inline-size: 68ch; margin: var(--space-1) 0 0; font-size: var(--type-2); line-height: var(--leading-body); }
.worked__facts { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 150px), 1fr)); gap: var(--space-4); margin: 0; }
.worked__facts dt { color: var(--text-3); font-size: var(--type-0); }
.worked__facts dd { margin: var(--space-1) 0 0; font-size: var(--type-1); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.worked__facts .worked__figure { font-size: var(--figure-middle); }
.worked__none { margin: 0; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
/* Twenty-five names run in a window of their own, so that what is read beside them and what follows stay in sight: both pieces end on one line, what it is said large, and its facts at the foot. */
@media (min-width: 900px) {
    .worked :deep(.both__rows) { max-block-size: 64vh; overflow-y: auto; overscroll-behavior: contain; scrollbar-width: thin; }
    .worked > :deep(.both) { align-items: stretch; }
    .worked > :deep(.both) > .both__reading { position: static; display: grid; }
    .worked__reading { margin-block-start: var(--space-3); }
    .worked__reading:first-of-type p { max-inline-size: 56ch; font-size: var(--type-3); line-height: var(--leading-read); }
    .worked__facts { margin-block-start: auto; padding-block-start: var(--space-4); border-block-start: 1px solid var(--line); }
}
@media (max-width: 899px) { .worked { --both-row: 52px; } }
@media (max-width: 640px) { .worked__one { min-block-size: 0; padding: var(--space-4); } .worked__title { font-size: var(--type-4); } }
</style>
