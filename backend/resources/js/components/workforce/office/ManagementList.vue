<script setup>
/*
 * The management view: whoever is in the picture as a list that can be searched, sorted by what presses most,
 * and read without the picture. It holds the same figures, sentences and counts, and opens the same panel.
 */
import { computed, provide, ref } from 'vue';
import DataTable from '../../DataTable.vue';
import FirstFew from '../../FirstFew.vue';
import MarkSign from '../../office/MarkSign.vue';
import OpenableName from '../../OpenableName.vue';
import ProgressBar from '../../ProgressBar.vue';
import SearchField from '../../legal/SearchField.vue';
import WhoFace from '../shared/WhoFace.vue';
import { STANDINGS, floorOf, handsOf, roomOf, signOf, whoIs } from '../../../lib/workforce/office.js';
import { formatDateTime } from '../../../lib/format.js';
import { inLocale, saidIn } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';

const props = defineProps({
    figures: { type: Array, required: true },
    layout: { type: Object, default: null },
    picked: { type: String, default: null },
    zone: { type: String, default: undefined },
});
defineEmits(['pick']);

const { t, tn, locale } = useI18n();
const word = (key) => t(`workforce.office.list.${key}`);
const term = ref('');
/** On a phone each has a card of their own, with every word whole; a table would cut them. */
const isNarrow = useNarrow('row');
const atHand = (row) => (handsOf(row) === 'waiting' ? isolateFigures(tn('workforce.office.panel.waiting', row.waiting)) : handsOf(row) ? word(handsOf(row)) : null);
provide('table.named', computed(() => ({ 'aria-label': t('workforce.office.list.name') })));
const FIRST = ['failed', 'waiting', 'still', 'unknown', 'reviewing', 'meeting', 'working', 'queued', 'done', 'available', 'away'];
const urgency = ({ state }) => FIRST.indexOf(STANDINGS.find(({ states }) => states.includes(state))?.key);
const plain = (text) => String(text ?? '').normalize('NFKD').replace(/[\u0300-\u036f\u064b-\u0652]/g, '').replace(/[أإآ]/g, 'ا').toLowerCase();

function placeOf(one) {
    const at = one.room ?? one.desk?.room;
    const floor = props.layout?.floors.find(({ id }) => id === floorOf(props.layout, one));

    return at ? [roomOf(props.layout, at), floor].map((place) => (place ? inLocale(place, 'label', locale.value) : null)).filter(Boolean) : [];
}
const rows = computed(() => props.figures.map((one) => ({ ...one, who: whoIs(one), place: placeOf(one) })).sort((a, b) => urgency(a) - urgency(b)));
const found = computed(() => rows.value.filter((one) => plain([one.name, one.name_ar, one.title, one.title_ar, one.who.department, one.who.department_ar, one.doing?.title, ...one.place].join(' ')).includes(plain(term.value))));
const columns = computed(() => ['who', 'state', 'doing', 'place', 'since'].map((key) => ({ key, label: word(key), primary: key === 'who' })));
</script>

<template>
  <div class="list">
    <div class="list__head"><SearchField id="office-people" v-model="term" class="list__search" :label="word('search')" /><slot /></div>
    <template v-if="isNarrow">
      <FirstFew v-if="found.length > 0" v-slot="{ rows: some }" :rows="found" :most="15">
        <ul class="each" :aria-label="t('workforce.office.list.name')">
          <li v-for="row in some" :key="row.id" class="each__one" :class="{ 'each__one--chosen': row.id === picked }">
            <button type="button" class="each__who" :aria-pressed="row.id === picked" @click="$emit('pick', row.id)">
              <WhoFace :who="row.who" :size="40" />
              <span><bdi class="list__name">{{ inLocale(row, 'name', locale) }}</bdi><small v-if="inLocale(row.who, 'title', locale)"><bdi>{{ inLocale(row.who, 'title', locale) }}</bdi></small></span>
            </button>
            <p class="list__state"><MarkSign :sign="signOf(row)" :size="17" /><span><strong>{{ saidIn(row.said, locale) }}</strong><small v-if="row.why">{{ isolateFigures(saidIn(row.why, locale)) }}</small></span></p>
            <div v-if="row.doing" class="list__doing">
              <OpenableName :to="row.doing.to"><bdi>{{ row.doing.title }}</bdi></OpenableName>
              <small v-if="row.doing.steps_said">{{ isolateFigures(saidIn(row.doing.steps_said, locale)) }}</small>
              <ProgressBar v-if="row.doing.steps_known" :percent="(row.doing.steps_done / row.doing.steps_known) * 100" :height="5" aria-hidden="true" />
            </div>
            <p v-else-if="atHand(row)" class="list__none">{{ atHand(row) }}</p>
            <p class="each__where"><span><bdi v-for="(one, index) in row.place" :key="one">{{ index > 0 ? (locale === 'ar' ? '، ' : ', ') : '' }}{{ one }}</bdi><template v-if="row.place.length === 0">{{ word('noPlace') }}</template></span><time v-if="row.since" :datetime="row.since">{{ formatDateTime(row.since, locale, zone) }}</time><span v-else>{{ word('notKnown') }}</span></p>
          </li>
        </ul>
      </FirstFew>
      <p v-else class="list__none">{{ word(term ? 'notFound' : 'nobody') }}</p>
    </template>
    <DataTable v-else :columns="columns" :rows="found" :most="15" framed :empty-text="word(term ? 'notFound' : 'nobody')">
      <template #cell-who="{ row }">
        <button type="button" class="list__who" :class="{ 'list__who--chosen': row.id === picked }" :aria-pressed="row.id === picked" @click="$emit('pick', row.id)">
          <WhoFace :who="row.who" :size="36" />
          <span><bdi class="list__name">{{ inLocale(row, 'name', locale) }}</bdi><small><bdi v-if="inLocale(row.who, 'title', locale)">{{ inLocale(row.who, 'title', locale) }}</bdi></small></span>
        </button>
      </template>
      <template #cell-state="{ row }"><span class="list__state"><MarkSign :sign="signOf(row)" :size="17" /><span>{{ saidIn(row.said, locale) }}<small v-if="row.why">{{ isolateFigures(saidIn(row.why, locale)) }}</small></span></span></template>
      <template #cell-doing="{ row }">
        <div v-if="row.doing" class="list__doing">
          <OpenableName :to="row.doing.to"><bdi>{{ row.doing.title }}</bdi></OpenableName>
          <small v-if="row.doing.steps_said">{{ isolateFigures(saidIn(row.doing.steps_said, locale)) }}</small>
          <ProgressBar v-if="row.doing.steps_known" :percent="(row.doing.steps_done / row.doing.steps_known) * 100" :height="5" aria-hidden="true" />
        </div>
        <span v-else class="list__none">{{ atHand(row) ?? '—' }}</span>
      </template>
      <template #cell-place="{ row }"><span class="list__place"><bdi v-for="one in row.place" :key="one">{{ one }}</bdi><span v-if="row.place.length === 0" class="list__none">{{ word('noPlace') }}</span></span></template>
      <template #cell-since="{ row }"><time v-if="row.since" :datetime="row.since">{{ formatDateTime(row.since, locale, zone) }}</time><span v-else class="list__none">{{ word('notKnown') }}</span></template>
    </DataTable>
  </div>
</template>

<style scoped>
.list { display: grid; gap: var(--space-3); min-width: 0; }
.list__head { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: var(--space-2); margin-block-start: var(--space-3); }
.list__search { flex: 1 1 260px; max-width: 420px; }
.list__who { display: flex; align-items: center; gap: var(--space-2); min-height: 44px; padding: var(--space-1) var(--space-2); margin-inline-start: calc(-1 * var(--space-2)); font: inherit; text-align: start; color: inherit; background: none; border: 0; border-radius: var(--corner-inner); cursor: pointer; }
.list__who:hover, .list__who--chosen { background: var(--hq-tint); }
.list__who:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 0; }
.list__who > :last-child, .list__state > :last-child, .list__doing, .list__place { display: grid; gap: 0; min-width: 0; }
.list__name { font-weight: var(--weight-figure); }
.list small { font-size: var(--type-0); line-height: var(--leading-body); color: var(--hq-muted); }
.list__state { display: flex; align-items: flex-start; gap: var(--space-2); }
.list__state > :first-child { margin-block-start: var(--space-1); }
.list__doing { gap: var(--space-1); overflow-wrap: anywhere; }
.list__place > :nth-child(2), .list__none { color: var(--hq-muted); }
.each { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; }
.each__one { display: grid; gap: var(--space-2); padding: var(--space-3) var(--space-4) var(--space-4); background: var(--hq-card); border-radius: var(--corner-inner); }
.each__one--chosen { box-shadow: inset 0 0 0 2px var(--hq-chosen); }
.each__one p { margin: 0; }
.each__who { display: flex; align-items: center; gap: var(--space-4); width: 100%; min-height: 48px; padding: 0; font: inherit; text-align: start; color: inherit; background: none; border: 0; border-radius: var(--corner-small); cursor: pointer; }
.each__who:focus-visible { outline: 2px solid var(--hq-lead); outline-offset: 2px; }
.each__who > :last-child { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-2); min-width: 0; font-size: var(--type-3); line-height: var(--leading-head); }
.each__who small { font-size: var(--type-1); }
.each .list__state strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.each .list__doing { font-size: var(--type-2); line-height: var(--leading-body); }
.each__where { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-3); font-size: var(--type-0); line-height: var(--leading-body); color: var(--hq-muted); }
</style>
