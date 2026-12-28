<script setup>
/*
 * What a followed thing is now, beside what it was at the visit before its last change. Only what is on
 * both sides is compared; what is on one side alone says so, and is no nought.
 */
import { computed } from 'vue';
import DataTable from '../../DataTable.vue';
import FactList from '../../legal/FactList.vue';
import FirstFew from '../../FirstFew.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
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
            id: key, what: said(either.attribute, locale.value), about: either.about, place: countryName(either.place, locale.value),
            now: written(is) ?? word('notShown'), before: props.before === null ? word('noBefore') : written(was) ?? word('notThere'),
            moved: is !== undefined && was !== undefined && is.value !== was.value,
            more: [is?.valid_until ? word('until', { day: formatDate(is.valid_until, locale.value) }) : null, ...(is?.doubts ?? []).map((doubt) => said(doubt, locale.value))].filter(Boolean),
        };
    }).sort((one, other) => Number(other.moved) - Number(one.moved));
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
    <DataTable :columns="columns" :rows="lines" :most="10" :empty-text="word('nothingRead')">
      <template #cell-about="{ row }">
        <bdi>{{ row.about || row.what }}</bdi>
        <small>{{ [row.about ? row.what : null, row.place].filter(Boolean).join('. ') }}</small>
        <small v-for="line in row.more" :key="line">{{ line }}</small>
      </template>
      <template #cell-now="{ row }"><strong v-if="row.moved"><bdi>{{ row.now }}</bdi></strong><bdi v-else>{{ row.now }}</bdi></template>
      <template #cell-before="{ row }"><bdi>{{ row.before }}</bdi></template>
    </DataTable>
    <p v-if="now?.unclear > 0" class="note">{{ word('unclear', { n: count(now.unclear) }) }}</p>
  </template>
  <div v-else-if="way === 'search'" class="inside">
    <FactList :facts="found" />
    <FirstFew v-slot="{ rows }" :rows="now?.pages ?? []" :most="8">
      <ul class="pages"><li v-for="address in rows" :key="address"><a v-if="webAddress(address)" :href="address" target="_blank" rel="noopener noreferrer"><bdi>{{ address }}</bdi></a><bdi v-else>{{ address }}</bdi></li></ul>
    </FirstFew>
    <p v-if="part" class="note">{{ word('shownOf', { n: count(part.n), all: count(part.all) }) }}</p>
  </div>
  <div v-else class="inside"><FactList :facts="law" /></div>
</template>

<style scoped>
small { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.inside { padding: var(--space-2) var(--space-5) var(--space-4); }
.note { margin: var(--space-2) 0 0; padding: 0 var(--space-5) var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
@media (max-width: 640px) { .inside, .note { padding: 0; } }
.pages { margin: var(--space-2) 0 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-read); }
.pages li { overflow-wrap: anywhere; }
.pages a { color: var(--brand-ink); text-decoration-line: underline; }
</style>
