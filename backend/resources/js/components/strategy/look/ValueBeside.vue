<script setup>
/*
 * What a followed thing is now, beside what it was at the visit before its last change. Only what is on both sides is compared, and only what
 * moved keeps a line: the rest is one sentence. What is on one side alone says so, and is no nought. `drawn` is what the page has drawn already
 * (`price|name of the product`): it is not told again.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import FirstFew from '../../FirstFew.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { readValue, shownOf, webAddress } from '../../../lib/strategy/look.js';
import { said } from '../../../lib/legalDuty.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    now: { type: Object, default: null },
    before: { type: Object, default: null },
    /** page | search | law */
    way: { type: String, required: true },
    name: { type: String, required: true },
    seenAt: { type: String, default: null },
    drawn: { type: String, default: null },
});

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.look.value.${key}`, values);
const count = (value) => formatNumber(value ?? 0, { locale: locale.value });

const keyOf = (fact) => [fact.attribute.code, fact.about, fact.currency, fact.unit, fact.place].join('|');
const written = (fact) => (fact ? readValue(fact, locale.value, fact.attribute.code) : null);
/** A name that repeats what the line is about says nothing. */
const facts = (side) => (side?.facts ?? []).filter((fact) => !(fact.attribute.code === 'name' && fact.value === fact.about));
const lines = computed(() => {
    const [now, before] = [new Map(facts(props.now).map((fact) => [keyOf(fact), fact])), new Map(facts(props.before).map((fact) => [keyOf(fact), fact]))];

    return [...new Set([...now.keys(), ...before.keys()])].map((key) => {
        const [is, was] = [now.get(key), before.get(key)];
        const either = is ?? was;

        return {
            id: key, code: either.attribute.code, is, was, what: said(either.attribute, locale.value), about: either.about, place: countryName(either.place, locale.value),
            now: written(is) ?? word('notShown'), before: props.before === null ? word('noBefore') : written(was) ?? word('notThere'),
            moved: is !== undefined && was !== undefined && is.value !== was.value,
            more: [is?.valid_until ? word('until', { day: formatDate(is.valid_until, locale.value) }) : null, ...(is?.doubts ?? []).map((doubt) => said(doubt, locale.value))].filter(Boolean),
        };
    }).sort((one, other) => Number(other.moved) - Number(one.moved));
});
const isSame = (line) => props.before !== null && line.is !== undefined && line.was !== undefined && !line.moved && line.more.length === 0;
const told = computed(() => lines.value.filter((line) => `${line.code}|${line.about}` !== props.drawn));
/** Until when what was drawn holds, and what is doubtful in it: the drawing does not say that. */
const ofDrawn = computed(() => lines.value.find((line) => `${line.code}|${line.about}` === props.drawn)?.more ?? []);
const shown = computed(() => told.value.filter((line) => !isSame(line)));
/** What stayed as it was: each by its name with what it is, and whose it is only where the page is about several. */
const same = computed(() => {
    const some = told.value.filter(isSame);
    const several = new Set(lines.value.map(({ about }) => about)).size > 1;

    return some.length === 0 ? null : t('strategy.look.item.asItWas', { what: formatList(some.slice(0, 8).map((line) => isolateFigures(`${several && line.about ? `${line.about}${locale.value === 'ar' ? '،' : ','} ` : ''}${line.what}: ${line.now}`)), locale.value) }) + (some.length > 8 ? ` +${count(some.length - 8)}` : '');
});
const columns = computed(() => [
    { key: 'about', label: word('what'), prose: true },
    { key: 'now', label: word('now'), numeric: true, sentence: true },
    { key: 'before', label: word('before'), numeric: true, sentence: true },
]);
const found = computed(() => [
    { key: 'found', label: word('found'), value: count(props.now?.found), sentence: true },
    { key: 'new', label: word('new'), value: count(props.now?.new), sentence: true },
    { key: 'read', label: word('read'), value: count(props.now?.read), sentence: true },
    { key: 'waiting', label: word('waiting'), value: props.now?.waiting ? count(props.now.waiting) : null, sentence: true },
]);
const part = computed(() => shownOf(props.now));
const law = computed(() => [
    { key: 'now', label: word('now'), value: sentenceOf(props.now?.law?.said, locale.value), sentence: true },
    { key: 'before', label: word('before'), value: props.before ? sentenceOf(props.before.law?.said, locale.value) : word('noBefore'), sentence: true },
    { key: 'references', label: word('references'), value: count(props.now?.references), sentence: true },
    { key: 'as_of', label: word('asOf'), value: props.now?.as_of ? formatDate(props.now.as_of, locale.value) : null, sentence: true },
]);
</script>

<template>
  <template v-if="way === 'page'">
    <p v-for="more in ofDrawn" :key="more" class="note">{{ isolateFigures(more) }}</p>
    <ul v-if="before === null && shown.length > 0" class="values"><li v-for="line in shown.slice(0, 8)" :key="line.id"><small>{{ [line.what, line.place].filter(Boolean).join('. ') }}</small><b><bdi>{{ line.now }}</bdi></b><span v-if="line.about">{{ line.about }}</span><small v-for="more in line.more" :key="more">{{ isolateFigures(more) }}</small></li></ul>
    <DataTable v-if="lines.length === 0 || (before !== null && shown.length > 0) || shown.length > 8" :columns="columns" :rows="shown" :most="10" :empty-text="word('nothingRead')">
      <template #cell-about="{ row }">
        <bdi>{{ row.about || row.what }}</bdi>
        <small>{{ [row.about ? row.what : null, row.place].filter(Boolean).join('. ') }}</small>
        <small v-for="line in row.more" :key="line">{{ line }}</small>
      </template>
      <template #cell-now="{ row }"><strong v-if="row.moved"><bdi>{{ row.now }}</bdi></strong><bdi v-else>{{ row.now }}</bdi></template>
      <template #cell-before="{ row }"><bdi>{{ row.before }}</bdi></template>
    </DataTable>
    <p v-if="same" class="note">{{ same }}</p>
    <p v-if="now?.unclear > 0" class="note">{{ word('unclear', { n: count(now.unclear) }) }}</p>
  </template>
  <div v-else-if="way === 'search'">
    <ul class="values values--count"><li v-for="one in found.filter(({ value }) => value !== null)" :key="one.key"><b class="num">{{ one.value }}</b><span>{{ one.label }}</span></li></ul>
    <FirstFew v-slot="{ rows }" :rows="now?.pages ?? []" :most="8">
      <ul class="pages"><li v-for="address in rows" :key="address"><a v-if="webAddress(address)" :href="address" target="_blank" rel="noopener noreferrer"><bdi>{{ address }}</bdi></a><bdi v-else>{{ address }}</bdi></li></ul>
    </FirstFew>
    <p v-if="part" class="note">{{ word('shownOf', { n: count(part.n), all: count(part.all) }) }}</p>
  </div>
  <div v-else><FactList :facts="law" /></div>
</template>

<style scoped>
small { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-3); }
.values { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 11rem), 1fr)); gap: var(--space-4) var(--space-5); margin: auto 0; padding: 0; list-style: none; }
.values li { display: grid; align-content: start; gap: var(--space-1); font-size: var(--type-1); color: var(--text-2); }
.values b { font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); color: var(--text); }
.values--count b { font-size: var(--type-5); }
.note { margin: var(--space-2) 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.pages { margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); }
.pages li { overflow-wrap: anywhere; }
.pages a { color: var(--text); text-decoration-line: underline; }
</style>
