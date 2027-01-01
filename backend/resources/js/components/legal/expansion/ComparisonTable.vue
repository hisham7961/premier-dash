<script setup>
/*
 * The places side by side, subject by subject.
 *
 * Nothing here is put in order or added up: the subjects share no unit, and a lower figure under
 * other conditions is the answer to another question. Where that is so the row says it.
 */
import { computed, nextTick, ref } from 'vue';
import PlaceAnswer from './PlaceAnswer.vue';
import { answeredGroups, isAnswered } from '../../../lib/legalExpansion.js';
import { formatList, formatNumber } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    /** `data` of a comparison. */
    comparison: { type: Object, required: true },
    /** `(subject) => boolean`: whether this reader may write down something newer on it. */
    writable: { type: Function, default: () => false },
});
const emit = defineEmits(['correct']);

const { t, tn, locale } = useI18n();

const places = computed(() => props.comparison.jurisdictions.filter(({ contributes }) => contributes));
const groups = computed(() => answeredGroups(props.comparison.dimensions, places.value));
const called = (place) => inLanguage(locale.value, place.name, place.name_ar);
const cellsOf = (group) => group.rows.flatMap((row) => places.value.map(({ id }) => row.cells[id]));

/*
 * Whether it can be done at all is read first, and so is any part in which a place refuses. The other
 * parts are folded, and each says how much it holds and how many of its answers nobody has given. A comparison
 * that is short is open whole. In a hand the first part is folded as well: how each place answers it stands in the head of the page.
 */
const SHORT = 8;
const isShort = computed(() => groups.value.reduce((sum, { rows }) => sum + rows.length, 0) <= SHORT);
const narrow = useNarrow();
const turned = ref({});
const isOpen = (group) => turned.value[group.key]
    ?? (isShort.value || (group === groups.value[0] && !narrow.value) || cellsOf(group).some((cell) => cell?.for_this_study?.outcome === 'not_permitted'));
const turn = (group) => { turned.value = { ...turned.value, [group.key]: !isOpen(group) }; };
/** A place without an answer in a whole part says so once, beside all of its rows: where nobody has one for the same reason. */
const whyNone = ({ rules, unavailable, dimension }) => (rules ? dimension : unavailable?.reason);
const isBare = (group, place) => group.rows.length > 1
    && group.rows.every((row) => !isAnswered(row.cells[place.id]) && whyNone(row.cells[place.id]) === whyNone(group.rows[0].cells[place.id]));
/** Opens the part a subject is in and goes to it, to the answer of one place where that is named. */
const host = ref(null);
async function show(subject, place) {
    const group = groups.value.find(({ rows }) => rows.some(({ dimension }) => dimension === subject));
    if (!group) return;
    if (!isOpen(group)) turn(group);
    await nextTick();
    const row = host.value.querySelector(`[data-subject="${subject}"]`), to = row?.parentElement.querySelector(`[data-place="${place}"]`) ?? row;
    to?.scrollIntoView({ block: 'center' });
    to?.focus({ preventScroll: true });
}
defineExpose({ show });

function holds(group) {
    const without = cellsOf(group).filter((cell) => !isAnswered(cell)).length;
    const said = (key, n) => tn(`legal.expansion.${key}`, n, { n: formatNumber(n, { locale: locale.value }) });

    return formatList([said('subjects', group.rows.length), ...(without > 0 ? [said('withoutAnswer', without)] : [])], locale.value);
}
const headOf = (row) => Object.values(row.cells)[0];

/**
 * Said once: on the first of the two rows whose rates are never set against each other, and that
 * none of the risks has come about.
 */
function apart(row) {
    if (row.dimension === 'risks') return inLanguage(locale.value, headOf(row).note, headOf(row).note_ar);
    if (row.comparability.state !== 'conditions_differ' && row.dimension !== 'taxes') return null;

    return inLanguage(locale.value, row.comparability.note, row.comparability.note_ar);
}
</script>

<template>
  <div ref="host" class="matrix">
    <table class="matrix__table" :style="{ '--places': places.length }">
      <caption class="sr-only">{{ t('legal.expansion.tableOf', { places: formatList(places.map((place) => nameIn(called(place))), locale) }) }}</caption>
      <thead>
        <tr>
          <th scope="col" class="matrix__subject">{{ t('legal.expansion.subject') }}</th>
          <th v-for="place in places" :key="place.id" scope="col"><bdi>{{ called(place) }}</bdi></th>
        </tr>
      </thead>
      <tbody v-for="group in groups" :key="group.key">
        <tr class="matrix__group"><th :colspan="places.length + 1" scope="rowgroup">
          <button type="button" class="matrix__turn" :aria-expanded="isOpen(group)" @click="turn(group)">
            <span>{{ t(`legal.expansion.group.${group.key}`) }}</span>
            <span class="matrix__holds">{{ holds(group) }}</span>
          </button>
        </th></tr>
        <tr v-for="(row, at) in isOpen(group) ? group.rows : []" :key="row.dimension">
          <th scope="row" class="matrix__subject" tabindex="-1" :data-subject="row.dimension">
            {{ inLanguage(locale, headOf(row).label, headOf(row).label_ar) }}
            <span v-if="apart(row)" class="matrix__apart">{{ apart(row) }}</span>
          </th>
          <template v-for="place in places" :key="place.id">
          <td v-if="at === 0 || !isBare(group, place)" :rowspan="isBare(group, place) ? group.rows.length : null" tabindex="-1" :data-place="place.id">
            <p class="matrix__place" aria-hidden="true"><bdi>{{ called(place) }}</bdi></p>
            <PlaceAnswer :cell="row.cells[place.id]" :writable="writable(row)" @correct="emit('correct', { cell: row.cells[place.id], place })" />
          </td>
          </template>
        </tr>
      </tbody>
    </table>
  </div>
</template>

<style scoped>
.matrix {
    overflow-x: auto;
}
.matrix__table { width: 100%; min-width: calc(13rem + var(--places) * 16rem); border-collapse: collapse; table-layout: fixed; }
th, td { padding: var(--space-3) var(--space-4); text-align: start; vertical-align: top; }
thead th { font-size: var(--type-2); font-weight: var(--weight-name); color: var(--text); border-block-end: 1px solid var(--border); }
thead .matrix__subject { width: 13rem; font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
.matrix__group th {
    padding-block: var(--space-2);
    font-size: var(--type-1);
    font-weight: 500;
    color: var(--text-muted);
}
tbody .matrix__group th { padding: 0; }
.matrix__turn {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: var(--space-1) var(--space-3);
    width: 100%;
    min-height: 44px;
    padding: var(--space-3) 0;
    border: 0;
    background: none;
    font: inherit;
    font-size: var(--type-2);
    font-weight: var(--weight-name);
    color: var(--text);
    text-align: start;
    cursor: pointer;
}
.matrix__turn::before {
    content: '';
    width: 6px;
    height: 6px;
    border-inline-end: 1.5px solid var(--text-muted);
    border-block-end: 1.5px solid var(--text-muted);
    transform: rotate(45deg) translate(-2px, -2px);
}
.matrix__turn[aria-expanded='true']::before { transform: rotate(225deg); }
.matrix__turn:focus-visible { outline: 2px solid var(--brand-ink); outline-offset: -2px; }
.matrix__holds { font-size: var(--type-1); font-weight: 400; color: var(--text-muted); }
tbody .matrix__subject { font-size: var(--type-1); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
:is(.matrix__subject, td):focus { outline: none; background: var(--surface-sunken); border-radius: var(--corner-small); }
.matrix__apart { display: block; margin-block-start: var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); font-weight: 400; color: var(--text-muted); }
.matrix__place { display: none; }

/* A place beside a place does not fit a phone, so each subject stands as a block and names the place
   above its answer. */
@media (max-width: 640px) {
    .matrix { overflow: visible; background: none; border: 0; border-radius: 0; }
    .matrix__table { min-width: 0; }
    .matrix__table, tbody, tr, th, td { display: block; }
    thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
    tbody tr:not(.matrix__group) { margin-block-end: var(--space-4); }
    .matrix__group th, tbody + tbody .matrix__group th { padding: var(--space-1) 0; background: none; border: 0; }
    .matrix__turn { padding-inline: var(--space-1); }
    tbody .matrix__subject { padding: var(--space-3) 0 var(--space-1); font-size: var(--type-2); }
    td { padding: var(--space-3) 0; }
    .matrix__place { display: block; margin: 0 0 var(--space-1); font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
}
</style>
