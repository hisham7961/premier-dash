<script setup>
/* The numbers of a term, each field beside its name, so that it can be held against its passage word by word. */
import { computed } from 'vue';
import { countryName } from '../../../lib/countries.js';
import { figure } from '../../../lib/enterprise/agreed.js';
import { formatList } from '../../../lib/format.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    term: { type: Object, required: true },
    /** The fields of its kind as the server names them. */
    fields: { type: Array, required: true },
    say: { type: Function, required: true },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`enterprise.terms.${key}`, values);
const number = (value) => figure(value, locale.value);
const money = (value) => [number(value), props.term.body.currency].filter(Boolean).join(' ');
const day = (at) => new Intl.DateTimeFormat(locale.value, { weekday: 'long', timeZone: 'UTC' }).format(new Date(Date.UTC(2026, 1, 1 + at)));
const step = (one) => {
    const from = props.term.body.measure === 'pieces' ? word('pieces', { n: number(one.from) }) : money(one.from);
    const gives = one.percent ? `${number(one.percent)}%` : word(one.each ? 'eachPiece' : 'once', { n: money(one.each ?? one.sum) });

    // Each stands apart: in Arabic a currency, a percentage and the words between them would otherwise change places.
    return word(one.is_over ? 'stepAbove' : 'stepAt', { from: `\u2068${from}\u2069`, gives: `\u2068${gives}\u2069` });
};
const said = ({ key, type, choices }, value) => {
    if (type === 'steps') return value.map(step);
    if (type === 'levels') return value.map((one) => word('level', { below: number(one.below), percent: number(one.percent) }));
    if (type === 'windows') return value.map((one) => `${day(one.day)} ${one.from}-${one.to}`);
    if (type === 'countries') return [formatList(value.map((code) => countryName(code, locale.value)), locale.value)];
    if (type === 'articles') return [word('articles', { n: number(value.length) })];
    if (type === 'flag') return [t(value ? 'app.yes' : 'app.no')];
    if (type === 'choice') return [props.say(choices.find((one) => one.value === value)?.title)];
    if (type === 'currency') return [value];
    if (key.endsWith('percent')) return [`${number(value)}%`];
    if (['fixed', 'least_each', 'most_each'].includes(key) || (key === 'least' && props.term.body.measure === 'amount')) return [money(value)];

    return [number(value)];
};
const lines = computed(() => props.fields.filter(({ key }) => props.term.body[key] !== undefined).map((one) => ({ key: one.key, title: props.say(one.title), said: said(one, props.term.body[one.key]) })));
</script>

<template>
  <dl class="numbers">
    <div v-for="line in lines" :key="line.key"><dt>{{ line.title }}</dt><dd v-for="(words, at) in line.said" :key="at"><bdi>{{ words }}</bdi></dd></div>
  </dl>
</template>

<style scoped>
.numbers { display: grid; gap: var(--space-2); margin: 0; }
.numbers > div { display: grid; grid-template-columns: minmax(8rem, 2fr) 3fr; gap: var(--space-1) var(--space-4); padding-block-end: var(--space-3); border-block-end: 1px solid var(--border); }
.numbers > div:last-child { border: 0; padding: 0; }
dt { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
dd { grid-column: 2; margin: 0; font-size: var(--type-1); font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
@media (max-width: 480px) { .numbers > div { grid-template-columns: 1fr; } dd { grid-column: 1; } }
</style>
