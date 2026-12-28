<script setup>
/*
 * Several companies beside one another by what each part of the center says of them. A line is drawn for what it
 * holds, whichever part sent it, and one company's answer never stands in for another's.
 */
import { computed } from 'vue';
import CompareTable from '../CompareTable.vue';
import FactCell from './FactCell.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ListNotes from '../../legal/ListNotes.vue';
import NothingYet from '../../legal/NothingYet.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { callsBy, inOrder, isTold, pageOf } from '../../../lib/strategy/group.js';
import { countryName } from '../../../lib/countries.js';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** `{ companies, lines }` */
    overview: { type: Object, required: true },
    scope: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.group.lines.${key}`, values);
const called = computed(() => callsBy(props.scope, locale.value));
const things = computed(() => props.overview.companies.map((one) => ({ key: String(one.id), name: called.value(one.id), to: pageOf('/strategy/knowledge', one.id), note: one.is_planned ? word('isPlanned') : null })));
const all = computed(() => inOrder(props.overview.lines).map((line) => ({
    key: line.key, isKnown: line.of.some(isTold), label: sentenceOf(line.title, locale.value), facts: Object.fromEntries(line.of.map((of) => [String(of.company_id), of])),
})));

/** A line on which no company has anything says little nine times over, and stands folded below the others. */
const lines = computed(() => all.value.filter(({ isKnown }) => isKnown));
const unknown = computed(() => all.value.filter(({ isKnown }) => !isKnown));

const names = (list, of = (one) => inLocale(one, 'name', locale.value)) => (list?.length > 0 ? formatList(list.map(of), locale.value) : null);
const countries = (list) => names(list, (code) => countryName(code, locale.value));
const ABOUT = {
    countries: ({ places }) => countries(places?.countries),
    planned: ({ places }) => countries(places?.planned_countries),
    activities: ({ places }) => names(places?.activities),
    models: ({ places }) => names(places?.models),
    books: ({ books }) => (books ? sentenceOf(books.why_not_read, locale.value) ?? sentenceOf(books.why_not_added, locale.value) ?? word('booksIn', { currency: books.currency }) : null),
};
const byId = computed(() => Object.fromEntries(props.overview.companies.map((one) => [String(one.id), one])));
const about = computed(() => Object.keys(ABOUT).map((key) => ({ key, label: word(key) })));
/** Without a profile nobody can say that a company has no market, only that none is written down. */
const saysOf = (key, id) => ABOUT[key](byId.value[id]) ?? word(byId.value[id].places?.is_known && !(byId.value[id].places.withheld.length > 0) ? 'noneWritten' : 'notKnown');

const notes = computed(() => props.overview.companies.flatMap((one) => [
    one.standing ? `${asWritten(called.value(one.id))}: ${sentenceOf(one.standing, locale.value)}` : null,
    one.parts_that_failed > 0 ? tn('strategy.group.lines.failed', one.parts_that_failed, { company: asWritten(called.value(one.id)) }) : null,
    one.withheld ? word('withheld', { company: asWritten(called.value(one.id)) }) : null,
]).filter(Boolean));
</script>

<template>
  <div class="beside">
    <CompareTable v-if="lines.length > 0" :things="things" :lines="lines" :caption="word('caption')">
      <template v-for="line in lines" :key="line.key" #[`cell-${line.key}`]="{ fact }"><FactCell v-if="fact" :of="fact" /></template>
    </CompareTable>
    <NothingYet v-else :text="word('none')" />
    <FoldedPart v-if="unknown.length > 0" :label="word('unknown')">
      <CompareTable :things="things" :lines="unknown" :caption="word('unknown')">
        <template v-for="line in unknown" :key="line.key" #[`cell-${line.key}`]="{ fact }"><FactCell v-if="fact" :of="fact" /></template>
      </CompareTable>
    </FoldedPart>
    <ListNotes :notes="notes" />
    <h3 class="beside__title">{{ word('who') }}</h3>
    <CompareTable :things="things" :lines="about" :caption="word('who')">
      <template v-for="line in about" :key="line.key" #[`cell-${line.key}`]="{ thing }"><span class="beside__says">{{ isolateFigures(saysOf(line.key, thing.key)) }}</span></template>
    </CompareTable>
  </div>
</template>

<style scoped>
.beside { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.beside__title { margin: var(--space-3) 0 0; font-size: var(--type-2); line-height: var(--leading-body); font-weight: 500; color: var(--text); }
.beside__says { font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
</style>
