<script setup>
/*
 * What the figure that leads is made of, drawn on the piece it stands on: money that falls away or adds up, days, steps on a way,
 * parts of a whole, or the same measure beside each other. The figures behind a picture stay a press away, to the last digit.
 */
import { computed, inject } from 'vue';
import AsTable from '../AsTable.vue';
import Blocks from '../../marks/Blocks.vue';
import DayLine from '../../DayLine.vue';
import DotCount from '../../layout/DotCount.vue';
import FunnelBlock from '../blocks/FunnelBlock.vue';
import LongBars from './LongBars.vue';
import OpenableName from '../../OpenableName.vue';
import PartBands from './PartBands.vue';
import Posts from '../../marks/Posts.vue';
import Split from '../../marks/Split.vue';
import StandingByName from './StandingByName.vue';
import WorthInTime from './WorthInTime.vue';
import { ahead } from '../../../lib/ahead.js';
import { hueOf } from '../../charts/looks.js';
import { isolate, isolateFigures } from '../../figureText.js';
import { hueOfFigure } from '../../../lib/enterprise/matters.js';
import { barsOfTable, wayOf } from '../../../lib/enterprise/composition.js';
import { placeOf, placesOf, unitOf, withoutSign, written } from '../../../lib/enterprise/figures.js';
import { formatBucket, formatDate, formatList, formatNumber } from '../../../lib/format.js';
import { formatDecimal, formatPercent } from '../../../lib/money.js';
import { isEstimate } from '../../../lib/metric.js';
import { withoutCompany } from '../../../lib/enterprise/named.js';
import { layersOf } from '../../../lib/enterprise/layers.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { daysBetween, howFar } from '../../../lib/legalDuty.js';
import { today } from '../../../lib/legalRisk.js';
import { stepOf } from '../../../lib/enterprise/steps.js';
import { useI18n } from '../../../i18n/index.js';
import { useNarrow } from '../../../composables/useNarrow.js';
import { useTiles } from '../../../composables/useTiles.js';

const CourseChart = ahead(() => import('../CourseChart.vue'));
const Falls = ahead(() => import('../../current/Falls.vue'));
const Points = ahead(() => import('../../charts/Points.vue'));
const Rose = ahead(() => import('../../current/Rose.vue'));
const WaterfallChart = ahead(() => import('../../WaterfallChart.vue'));

const Weave = ahead(() => import('../../current/Weave.vue'));

const props = defineProps({
    /** As `composed` chose it. */
    drawing: { type: Object, required: true },
    lead: { type: Object, required: true },
    hue: { type: String, default: 'violet' },
    /** Beside a long list what is drawn stands higher, so that no hole is left over it. */
    isTall: Boolean,
});
const { t, tn, locale } = useI18n();
const { read } = useTiles();
const block = computed(() => props.drawing.block ?? null);
/** A page of one company does not say its name again in every name on the picture. */
const whose = inject('enterprise.whose', null);
const words = (one) => withoutCompany(sentenceOf(one?.said ?? one, locale.value), whose?.value);
const say = (metric) => written(metric, { t, tn, locale: locale.value });
/** On a picture the currency stands once, over it, and not at every figure. */
const amount = (metric) => isolate(formatDecimal(metric.value, { decimals: placesOf(metric), locale: locale.value }));
const cellOf = (metric) => say(metric) + (isEstimate(metric) ? ` (${t('metric.estimate')})` : '');
/** A table is drawn by one of its columns, and that one gives the picture its name. */
/** The five names are their own heading. */
const title = computed(() => (props.drawing.kind === 'worth' ? null : props.drawing.title ? words(props.drawing.title) : block.value ? words(props.drawing.kind === 'table' ? ofBars.value.measure : block.value.title) : null));
const label = computed(() => t('enterprise.ground.pictureOf', { title: title.value ?? props.lead.label }));
const currency = computed(() => props.drawing.metric?.currency ?? props.lead.value?.currency ?? '');
/** A cost in its own colour, the goods first; three that follow each other are never one. */
const COSTS = ['amber', 'coral', 'orchid', 'sky', 'teal', 'azure', 'coral', 'orchid', 'sky', 'teal'];

/** What a cost is called decides its colour, so that the goods or a fee are the same colour on every page they are taken from. */
const COST = { paid_from_bank: 'coral', store_given_back_of_orders: 'teal', store_goods_cost: 'amber', store_marketplace_fees: 'coral', store_payment_fees: 'orchid', store_delivery_cost: 'sky', store_way_back_cost: 'teal', store_lost_to_disputes: 'graphite', ad_spend: 'coral', goods: 'amber', marketplace_fee: 'coral', payment_fee: 'orchid', delivery: 'sky', way_back: 'teal', dispute: 'graphite' };

const way = computed(() => (props.drawing.kind === 'steps' ? wayOf(block.value) : null));
const unknownSteps = computed(() => (props.drawing.kind === 'steps' ? block.value.steps.filter(({ value }) => placeOf(value) === null).map(({ title: name }) => words(name)) : []));
const knownSteps = computed(() => (props.drawing.kind === 'steps' ? block.value.steps.filter(({ value }) => placeOf(value) !== null) : []));
const money = computed(() => (props.drawing.kind === 'steps' ? block.value.from.value.currency ?? '' : currency.value));
const falls = computed(() => ({
    sources: [{ key: 'from', name: words(block.value.from.title), value: block.value.from.value.value, say: amount(block.value.from.value), hue: 'violet' }],
    drops: knownSteps.value.filter(({ value }) => placeOf(value) !== 0).map((step, at) => ({ key: step.key ?? String(at), name: words(step.title), value: withoutSign(step.value.value), say: amount(step.value), hue: COST[step.key] ?? COSTS[at] })),
    goal: { name: words(block.value.to.title), say: amount(block.value.to.value), share: block.value.to.share ? formatPercent(block.value.to.share, { locale: locale.value, decimals: 1 }) : null, hue: 'azure' },
    total: block.value.from.value.value,
}));
const parts = computed(() => [{ ...block.value.from, key: ' from' }, ...knownSteps.value].filter(({ value }) => placeOf(value) > 0).map((one, at) => ({ key: one.key, name: words(one.title), value: one.value.value, hue: at === 0 ? /goods$/.test(block.value.from.title?.key ?? '') ? 'amber' : 'azure' : COSTS[at] })));
const bridge = computed(() => [{ key: ' from', ...block.value.from, isTotal: true }, ...knownSteps.value, { key: ' to', ...block.value.to, isTotal: true }].map(({ key, title: name, value, isTotal }) => (isTotal
    ? { id: key, label: words(name), value: value.value, sign: 0 }
    : { id: key, label: words(name), value: withoutSign(value.value), sign: placeOf(value) < 0 ? -1 : 1 })));

/** One line is a row of posts, a second in the same unit a course of dots over it; three, or two units, are lines. */
const lines = computed(() => (props.drawing.kind === 'course' ? block.value.lines.map((line) => ({ ...line, name: words(line.title) })) : []));
const unit = computed(() => lines.value.flatMap(({ values }) => values).find((value) => placeOf(value) !== null) ?? props.lead.value);
const hasBand = computed(() => block.value?.band?.some(({ low, high }) => low !== null && high !== null) ?? false);
const asPosts = computed(() => props.drawing.kind === 'days' || (lines.value.length === 1 && !hasBand.value && ['money', 'count'].includes(unitOf(unit.value)) && lines.value[0].values.every((value) => (placeOf(value) ?? 0) >= 0)));
const posts = computed(() => (props.drawing.kind === 'days'
    ? props.lead.course.map((value, at) => ({ key: at, name: String(at + 1), value: value ?? null }))
    : block.value.steps.map((step, at) => ({ key: step, name: formatBucket(step, block.value.every, locale.value, { long: true }), short: formatBucket(step, block.value.every, locale.value), value: lines.value[0].values[at]?.value ?? null }))));
/** The last day of which something was told stands now: one that has only begun, or was not told yet, is no fall to nothing. */
const lastKnown = computed(() => posts.value.findLastIndex(({ value }) => Number(value ?? 0) !== 0));
const marks = computed(() => (block.value?.marks ?? []).map((mark, index) => ({ ...mark, number: index + 1, at: stepOf(mark.day, block.value.steps, block.value.every) })));

/**
 * The figures of the view on one scale. Whole numbers with nothing more to say stand as broad blocks; amounts, what is known between two
 * ends and what says what it was before lie down with all their words, for no other place in the window tells them.
 */
const tiles = computed(() => (props.drawing.kind === 'figures' ? props.drawing.tiles.map(read) : []));
const liesDown = computed(() => tiles.value.length > 0 && (props.drawing.of || tiles.value.length > 4 || tiles.value.some((one) => one.before || one.note || one.value.currency || one.value.state !== 'ok')));
const figureBars = computed(() => { const taken = []; return tiles.value.map((one) => { const own = hueOfFigure(one.key, taken); taken.push(own); return { ...one, title: one.title, link: one.link ?? null, was: one.before ? props.drawing.tiles.find(({ key }) => key === one.key).before : null, hue: own, isSaid: one.key === props.lead.key }; }); });

/** A state in the colour of its tone; two of one tone are told apart. */
const TONES = { act: ['coral', 'orchid'], watch: ['amber', 'orchid'], good: ['teal', 'aqua'], unknown: ['graphite'] };
/** What came in by file is named by all of its files: on a thread it is called by its kind, and the row under it names them. */
const nameInWeave = (row, group) => { const name = words(row.title); return name.length > 72 && group.rows.length === 1 && group.title ? words(group.title) : name; };
const woven = computed(() => {
    if (props.drawing.kind !== 'weave') return null;
    const seen = {};
    const states = props.drawing.states.map((one) => { const of = TONES[one.tone] ?? ['sky', 'violet', 'azure']; const nth = seen[one.tone] ?? 0; seen[one.tone] = nth + 1; return { key: one.key, name: words(one), hue: of[nth % of.length], isUnsure: one.tone === 'unknown' }; });
    const groups = props.drawing.groups.map((one) => ({ key: one.key, name: one.title ? words(one.title) : '', rows: one.rows.map((row) => ({ key: row.key, name: nameInWeave(row, one), held: null, unit: null, to: row.link, state: row.state })) }));

    return { states, groups };
});

/** The sides of a score: how much each weighs, and how it stands. */
const petals = computed(() => (props.drawing.kind === 'rose' ? block.value.rows.map(({ key, link, cells }) => ({ key, link, name: words(cells[block.value.columns[0].key]), weight: placeOf(cells.weight) ?? 1, value: placeOf(cells.value), metric: cells.value ?? null })) : []));
const ROSE = ['teal', 'violet', 'azure', 'amber', 'orchid', 'sky', 'coral'];

/** The parts of one row, or things counted once each: in their order, with what lies in nobody's knowledge hatched. */
const CUT = { in_30: 'amber', in_60: 'orchid', in_90: 'violet', in_180: 'azure', later: 'teal', not_due: 'teal', week: 'amber', month: 'orchid', longer: 'coral', no_day: 'graphite', none: 'graphite', over: 'coral', up_to_30: 'amber', up_to_90: 'orchid', up_to_180: 'violet', older: 'coral' };
const cut = computed(() => (props.drawing.kind === 'cut' ? props.drawing.parts.map((one, at) => ({ key: one.key, name: words(one.title), value: one.value.value, hue: CUT[one.key] ?? HUES[at % HUES.length], open: ['no_day', 'none', 'unknown'].includes(one.key) })) : []));
const noughts = computed(() => cut.value.filter(({ value }) => Number(value) === 0).map(({ name }) => name));
/** Things on their days, today the line they are measured from. */
const far = (days) => howFar(days, { t, tn });
const along = computed(() => (props.drawing.kind === 'along' ? props.drawing.days.map((one) => ({ key: one.key, name: words(one.title), days: daysBetween(today(), one.day) })) : []));
/** A band is as thick as its piece has room for, and never thicker than a third of the window. */
const GROWS = 264;
const HUNDRED = { state: 'ok', value: 100 };
const parted = computed(() => (props.drawing.kind === 'parts' ? props.drawing.tiles.map((tile) => ({ key: tile.key, name: words(tile.title), value: tile.value.value, hue: PARTS[tile.key] ?? hueOfFigure(tile.key) })) : []));
/** What is said of a part that is drawn is said under the picture; the figure that leads says its own. */
const partNotes = computed(() => (props.drawing.kind === 'parts' ? props.drawing.tiles.filter(({ key, says }) => key !== props.lead.key && says).map(({ title: name, says }) => `${words(name)}: ${words(says)}`) : []));
const PARTS = { in_force: 'teal', waiting: 'amber', draft: 'graphite', answering: 'teal', old: 'amber', never: 'coral', new: 'orchid', again: 'violet' };
const BANDS = { goods: 'amber', marketplace_fee: 'coral', payment_fee: 'orchid', delivery: 'sky', way_back: 'teal', dispute: 'graphite', share: 'violet', free: 'azure', reserved: 'violet', damaged: 'coral', late: 'coral', this_month: 'amber', next_month: 'orchid', later: 'azure', no_day: 'graphite', critical: 'coral', high: 'amber', medium: 'sky' };
const bandHues = computed(() => (props.drawing.kind === 'bands' ? props.drawing.rows[0].parts.map(({ key }) => BANDS[key] ?? 'teal') : []));

const targets = computed(() => (props.drawing.kind === 'targets' ? props.drawing.rows.map((one, at) => ({ key: one.key, title: words(one.title), link: one.link, value: one.now, of: one.goal, isPast: props.drawing.isPast, beyond: one.tone === 'watch' || one.tone === 'act' ? 'coral' : 'teal', from: one.from, soon: one.soon, hue: hueOf(at) })) : []));
const axisOf = ({ title: name, value }) => ({ name: words(name), kind: unitOf(value) === 'money' ? 'money' : unitOf(value) === 'percent' ? 'percent' : 'number', currency: value.currency ?? null, decimals: unitOf(value) === 'money' ? 0 : placesOf(value) });
const points = computed(() => (props.drawing.kind === 'points' ? { across: axisOf(props.drawing.across), up: axisOf(props.drawing.up), items: props.drawing.points.map((one) => ({ key: one.key, name: words(one.title), across: one.across?.value ?? null, up: one.up?.value ?? null, to: one.link })) } : null));

const countNote = computed(() => (props.drawing.kind === 'count' ? read(props.drawing.tile).note : null));
/** The steps of a way in their order, as many as have room. */
const ways = computed(() => (props.drawing.kind === 'paths' ? layersOf(block.value.activities, block.value.ways).columns.flat().slice(0, 9) : []));
/** A part of bars as the server gives it, or a table by its first figure. */
const isNarrow = useNarrow('row');
const ofBars = computed(() => (props.drawing.kind === 'table' ? barsOfTable(block.value, { by: props.drawing.by ?? null, most: props.drawing.most ?? 8, isRanked: props.drawing.isRanked ?? false, says: props.drawing.says ?? null }) : props.drawing.kind === 'bars' ? block.value
    // On a phone more than four blocks, or blocks with long names, have no room for them underneath.
    : isNarrow.value && props.drawing.kind === 'figures' && (props.drawing.tiles.length > 4 || props.drawing.tiles.some(({ title: name }) => (words(name)?.length ?? 0) > 24)) ? { bars: props.drawing.tiles }
        : isNarrow.value && props.drawing.kind === 'paths' ? { bars: ways.value.map((one) => ({ ...one, value: { state: 'ok', value: one.number } })) } : null));
/** Broad blocks are for a few things with short names; others lie down, each with its whole name before it. */
const lies = computed(() => ofBars.value !== null && (ofBars.value.bars.length > 5 || ofBars.value.bars.some(({ title: name, value }) => placeOf(value) < 0 || (words(name)?.length ?? 0) > 16)));
/** The same measure of several things, broad blocks on one scale. */
const beside = computed(() => {
    const { kind, tiles } = props.drawing;
    if (kind === 'figures') { const taken = []; return tiles.map((tile) => { const hue = hueOfFigure(tile.key, taken); taken.push(hue); return { key: tile.key, name: words(tile.title), value: tile.value.value, hue, to: tile.link }; }); }
    if (kind === 'paths') return ways.value.map((one) => ({ key: one.key, name: words(one.title), value: String(one.number), to: null }));
    if (!['shares', 'bars', 'table'].includes(kind)) return [];
    const all = kind === 'shares' ? block.value.parts : ofBars.value.bars;

    return all.map((one, at) => ({ key: one.key, name: words(one.title), value: one.value?.value ?? null, hue: hueOf(at), to: one.link }));
});
const HUES = ['violet', 'azure', 'amber', 'orchid', 'teal', 'sky', 'coral', 'graphite'];
const inHues = computed(() => beside.value.map((one, at) => ({ ...one, hue: props.drawing.kind === 'figures' ? one.hue : HUES[at % HUES.length] })));
const isMany = computed(() => beside.value.length > 6 && props.drawing.kind !== 'paths');

const besideUnit = computed(() => (block.value?.whole ?? ofBars.value?.bars.find(({ value }) => placeOf(value) !== null)?.value ?? (props.drawing.title ? props.drawing.tiles[0].value : props.lead.value)));

/** To the last digit, for whoever reads a figure out of the picture. */
const table = computed(() => {
    if (props.drawing.kind === 'course') return {
        columns: [{ key: 'step', label: t(`enterprise.ground.every.${block.value.every}`) }, ...lines.value.map(({ key, name }) => ({ key, label: name }))],
        rows: block.value.steps.map((step, at) => ({ id: step, step: formatBucket(step, block.value.every, locale.value, { long: true }), ...Object.fromEntries(lines.value.map(({ key, values }) => [key, cellOf(values[at])])) })),
    };
    if (props.drawing.kind === 'steps') return {
        columns: [{ key: 'name', label: title.value }, { key: 'value', label: money.value || t('enterprise.ground.sum') }, { key: 'share', label: '%' }],
        rows: [{ key: ' from', ...block.value.from }, ...block.value.steps, { key: ' to', ...block.value.to }].map((one, at) => ({ id: one.key ?? at, name: words(one.title), value: cellOf(one.value), share: one.share ? formatPercent(one.share, { locale: locale.value, decimals: 1 }) : '' })),
    };

    if (props.drawing.kind === 'paths') return {
        columns: [{ key: 'name', label: t('enterprise.ground.step') }, { key: 'number', label: t('enterprise.ground.howOften') }, { key: 'takes', label: t('enterprise.ground.takes') }],
        rows: block.value.activities.map((one) => ({ id: one.key, name: words(one.title), number: isolate(formatNumber(one.number, { locale: locale.value })), takes: one.takes ? cellOf(one.takes) : '–' })),
    };

    if (props.drawing.kind === 'worth') return {
        columns: block.value.columns.map(({ key, title: name }) => ({ key, label: words(name) })),
        rows: props.drawing.rows.map((row) => ({ id: row.key, word: words(row.title), amount: cellOf(row.amount), cost: cellOf(row.cost), net: cellOf(row.net), improvements: cellOf(row.count) })),
    };

    if (props.drawing.kind === 'bands') return {
        columns: [{ key: 'name', label: words(block.value.columns[0].title) }, ...props.drawing.rows[0].parts.map(({ key, title: name }) => ({ key, label: words(name) }))],
        rows: props.drawing.rows.map((row) => ({ id: row.key, name: words(row.title), ...Object.fromEntries(row.parts.map(({ key, value }) => [key, cellOf(value)])) })),
    };

    // Broad blocks and parts round their figures: whoever needs the last digit finds it under them.
    if ((props.drawing.kind === 'bars' && !lies.value && !isMany.value) || props.drawing.kind === 'shares') {
        const all = props.drawing.kind === 'shares' ? block.value.parts : ofBars.value.bars;

        return {
            columns: [{ key: 'name', label: title.value ?? props.lead.label }, { key: 'value', label: words(block.value.measure) || t('enterprise.ground.sum') }],
            rows: all.map((one) => ({ id: one.key, name: words(one.title), value: cellOf(one.value) })),
        };
    }

    return null;
});
</script>

<template>
  <div class="drawn">
    <div v-if="title && title !== lead.label" class="drawn__head">
      <h3 class="drawn__title">{{ title }}<span v-if="drawing.kind === 'steps' && money" class="drawn__unit">{{ ' ' }}{{ money }}</span></h3>
      <ul v-if="lines.length > 1" class="drawn__keys"><li v-for="(line, at) in lines" :key="line.key"><i :style="{ background: hueOf(at) }" aria-hidden="true" />{{ line.name }}</li></ul>
    </div>
    <template v-if="drawing.kind === 'steps'">
      <Falls v-if="way === 'falls'" v-bind="falls" :label="label" :height="330" :most="150" :start="128" />
      <Split v-else-if="way === 'parts'" :parts="parts" :label="label" :height="112" :most="GROWS" />
      <WaterfallChart v-else :steps="bridge" :currency="money || null" :decimals="placesOf(block.from.value)" :label="label" />
      <p v-if="unknownSteps.length > 0" class="drawn__none"><i aria-hidden="true" />{{ t('enterprise.ground.notTaken', { names: isolateFigures(unknownSteps.join(t('enterprise.ground.apart'))) }) }}</p>
    </template>
    <template v-else-if="drawing.kind === 'course' || drawing.kind === 'days'">
      <Posts v-if="asPosts" :items="posts" :hue="hue" :label="label" :currency="unit.currency ?? null" :kind="unitOf(unit) === 'money' ? 'money' : 'count'" :decimals="placesOf(unit)" :now="lastKnown" :names="drawing.kind === 'course'" :height="drawing.kind === 'course' ? 236 : 200" />
      <CourseChart v-else :steps="block.steps" :every="block.every" :lines="lines" :begins="drawing.begins ? { name: t('range.today'), value: drawing.begins.value } : null" :marks="marks.filter(({ at }) => at !== null)" :band="hasBand ? block.band : null" :label="label" :height="250" />
      <ol v-if="marks.length > 0" class="drawn__marks"><li v-for="mark in marks" :key="mark.number"><b class="num">{{ mark.number }}</b>{{ ' ' }}<span class="figures">{{ formatDate(mark.day, locale) }}</span>{{ ' ' }}<OpenableName :to="mark.link">{{ isolateFigures(words(mark.said)) }}</OpenableName></li></ol>
    </template>
    <FunnelBlock v-else-if="drawing.kind === 'funnel'" :block="block" />
    <WorthInTime v-else-if="drawing.kind === 'worth'" :rows="drawing.rows" :names="Object.fromEntries(block.columns.map(({ key, title: name }) => [key, words(name)]))" :lead="lead.key" :label="label" />
    <div v-else-if="drawing.kind === 'way'" class="drawn__way"><section v-for="one in drawing.ways" :key="one.key"><h3>{{ words(one.title) }}</h3><FunnelBlock :block="one" /><p v-if="one.says" class="drawn__says">{{ isolateFigures(words(one.says)) }}</p></section></div>
    <Weave v-else-if="woven" :names="300" :label="label" :groups="woven.groups" :states="woven.states" />
    <div v-else-if="drawing.kind === 'rose'" class="drawn__rose">
      <Rose :label="label" :parts="petals" :size="260" />
      <ul><li v-for="(one, at) in petals" :key="one.key" :class="`hue-${ROSE[at % ROSE.length]}`"><i :class="{ 'is-none': one.value === null }" aria-hidden="true" /><OpenableName :to="one.link">{{ one.name }}</OpenableName><b v-if="one.value !== null" class="num">{{ say(one.metric) }}</b><span v-else>{{ t('enterprise.ground.notKnown') }}</span></li></ul>
    </div>
    <div v-else-if="drawing.kind === 'among'" class="drawn__among">
      <span v-if="drawing.of <= 160" class="drawn__each" :class="[`hue-${hueOfFigure(drawing.tile.key)}`, { 'drawn__each--many': drawing.of > 60, 'drawn__each--tall': isTall }]" aria-hidden="true"><i v-for="n in drawing.of" :key="n" :class="{ 'is-of': n <= drawing.count }" /></span>
      <DotCount v-else :count="drawing.count" :of="drawing.of" :lines="7" :hue="hueOfFigure(drawing.tile.key)" />
      <p><b>{{ t('enterprise.ground.ofThem', { n: isolate(formatNumber(drawing.count, { locale })), all: isolate(formatNumber(drawing.of, { locale })) }) }}</b> <OpenableName :to="drawing.tile.link">{{ words(drawing.tile.title) }}</OpenableName><small v-if="drawing.tile.key !== lead.key && drawing.tile.says">{{ isolateFigures(words(drawing.tile.says)) }}</small><small v-if="drawing.says">{{ words(drawing.whole) }}: {{ isolateFigures(words(drawing.says)) }}</small></p>
    </div>
    <PartBands v-else-if="drawing.kind === 'bands'" :rows="drawing.rows" :hues="bandHues" :of-hundred="drawing.isOfHundred" :is-own="drawing.isOwn" :asked="drawing.isOfHundred ? drawing.rows[0].parts.at(-1).key : null" :label="label" />
    <LongBars v-else-if="drawing.kind === 'targets'" :bars="targets" :hue="hue" />
    <Points v-else-if="points" v-bind="points" :label="label" :hue="hue" :height="340" bare />
    <template v-else-if="drawing.kind === 'cut'">
      <Split :parts="cut" :label="label" :height="112" :most="GROWS" />
      <p v-if="noughts.length > 0" class="drawn__says">{{ t('enterprise.ground.noneOf', { names: isolateFigures(formatList(noughts, locale)) }) }}</p>
    </template>
    <StandingByName v-else-if="drawing.kind === 'stands'" :stands="drawing.stands" :label="label" />
    <DayLine v-else-if="drawing.kind === 'along'" :items="along" :label="label" :today="t('legal.when.today')" :write="far" :height="250" />
    <figure v-else-if="drawing.kind === 'count'" class="drawn__count" :class="`hue-${hueOfFigure(drawing.tile.key)}`">
      <figcaption><b class="big">{{ say(drawing.tile.value) }}</b> <OpenableName :to="drawing.tile.link">{{ words(drawing.tile.title) }}</OpenableName><small v-if="countNote">{{ isolateFigures(countNote) }}</small></figcaption>
      <DotCount :count="placeOf(drawing.tile.value)" :lines="6" />
    </figure>
    <template v-else-if="drawing.kind === 'parts'">
      <Split :parts="parted" :label="label" :height="112" :most="GROWS" />
      <p v-if="partNotes.length > 0" class="drawn__says">{{ isolateFigures(partNotes.join(' ')) }}</p>
    </template>
    <LongBars v-else-if="liesDown" :bars="figureBars" :of="drawing.of ?? null" bare />
    <template v-else-if="drawing.kind === 'shares'"><Split :parts="inHues.filter(({ value }) => Number(value) > 0)" :label="label" :height="112" :most="GROWS" /></template>
    <LongBars v-else-if="lies" :bars="ofBars.bars" :of="drawing.isOfHundred ? HUNDRED : null" :measure="drawing.kind === 'bars' ? words(block.measure) : null" :hue="drawing.isRanked ? hueOfFigure(drawing.by) : hue" />
    <Posts v-else-if="isMany" :items="beside" :hue="hue" :label="label" :currency="besideUnit?.currency ?? null" :kind="besideUnit?.currency ? 'money' : 'count'" :decimals="placesOf(besideUnit)" :now="-1" :height="220" />
    <Blocks v-else-if="['figures', 'table', 'bars', 'paths'].includes(drawing.kind)" :items="inHues" :label="label" :currency="besideUnit?.currency ?? ''" :decimals="placesOf(besideUnit)" :height="250" :most="420" />
    <span v-else-if="drawing.kind === 'percent'" class="drawn__reach" :class="`hue-${hue}`" aria-hidden="true"><i :style="{ inlineSize: `${Math.max(0.5, placeOf(lead.value))}%` }" /></span>
    <DotCount v-else-if="drawing.kind === 'dots'" :count="placeOf(lead.value)" :lines="8" />
    <p v-if="block?.says && drawing.isWhole" class="drawn__says">{{ isolateFigures(words(block.says)) }}</p>
    <AsTable v-if="table" v-bind="table" />
  </div>
</template>

<style scoped>
.drawn { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.drawn:has(> .long, > .drawn__among > .drawn__each--tall) { display: flex; flex-direction: column; }
.drawn:has(> .grows, > .standing) { display: flex; flex-direction: column; }
.drawn > :deep(.long), .drawn > :deep(.grows), .drawn > :deep(.standing) { flex: 1 1 auto; }
.drawn__head { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: var(--space-1) var(--space-4); }
.drawn__title { margin: 0; color: var(--text-2); font-size: var(--type-1); font-weight: var(--weight-word); line-height: var(--leading-head); }
.drawn__unit { margin-inline-start: var(--space-2); color: var(--text-3); font-size: var(--type-0); }
.drawn__keys { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; color: var(--text-2); font-size: var(--type-0); }
.drawn__keys li { display: inline-flex; align-items: center; gap: var(--space-2); }
.drawn__keys i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-mark); }
.drawn__none { display: flex; align-items: center; gap: var(--space-2); margin: 0; color: var(--text-2); font-size: var(--type-1); }
.drawn__none i { flex: none; inline-size: 18px; block-size: 12px; border-radius: var(--corner-mark); background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 4.5px); }
.drawn__marks { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 280px), 1fr)); gap: var(--space-1) var(--space-4); margin: 0; padding: 0; list-style: none; color: var(--text-2); font-size: var(--type-0); line-height: var(--leading-body); }
.drawn__marks b { margin-inline-end: var(--space-2); color: var(--text); }
.drawn__says { max-inline-size: 76ch; margin: 0; color: var(--text-3); font-size: var(--type-0); line-height: var(--leading-body); }
.drawn__way { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: var(--space-5) var(--space-6); }
.drawn__way section { display: grid; align-content: start; gap: var(--space-3); }
.drawn__way section + section { padding-inline-start: var(--space-6); border-inline-start: 1px dashed var(--edge); }
.drawn__way h3 { margin: 0; color: var(--text-2); font-size: var(--type-1); font-weight: var(--weight-word); }
@media (max-width: 760px) { .drawn__way section + section { padding: var(--space-5) 0 0; border-inline-start: 0; border-block-start: 1px dashed var(--edge); } }
.drawn__rose { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-5) var(--space-8); }
.drawn__rose ul { display: grid; flex: 1 1 320px; max-inline-size: 520px; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-2); }
.drawn__rose li { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: baseline; gap: var(--space-3); }
.drawn__rose i { inline-size: 12px; block-size: 12px; border-radius: var(--corner-mark); background: var(--hue); }
.drawn__rose i.is-none { background: repeating-linear-gradient(135deg, var(--text-3) 0 1.5px, transparent 1.5px 4.5px); }
.drawn__rose li > span { color: var(--text-3); font-size: var(--type-1); }
.drawn__among { display: grid; gap: var(--space-3); }
/* Few enough to be counted: each is a stave, and those that are meant stand in their colour. */
.drawn__each { display: flex; gap: var(--space-1); block-size: 132px; }
/* Beside a tall block the staves take what height is left to them, up to a measure. */
@media (min-width: 641px) {
    .drawn > .drawn__among:has(> .drawn__each--tall:not(.drawn__each--many)) { display: flex; flex: 1 1 auto; flex-direction: column; justify-content: flex-end; }
    .drawn__each--tall:not(.drawn__each--many) { flex: 1 1 220px; block-size: auto; min-block-size: 220px; max-block-size: 360px; }
}
.drawn__each i { flex: 1 1 0; max-inline-size: 34px; border-radius: var(--corner-mark); background: var(--rest); }
.drawn__each i.is-of { background: var(--hue); }
.drawn__count { display: grid; gap: var(--space-4); margin: 0; }
.drawn__count b { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.drawn__count small { display: block; color: var(--text-3); font-size: var(--type-0); }
.drawn__each--many { display: grid; grid-template-columns: repeat(auto-fill, minmax(12px, 1fr)); block-size: auto; }
.drawn__each--many i { block-size: 60px; max-inline-size: none; }
.drawn__each--many.drawn__each--tall i { block-size: 92px; }
@media (max-width: 640px) { .drawn__each--many i, .drawn__each--many.drawn__each--tall i { block-size: 30px; } }
.drawn__among p { margin: 0; color: var(--text-2); font-size: var(--type-1); line-height: var(--leading-body); }
.drawn__among small { display: block; color: var(--text-3); font-size: var(--type-0); }
.drawn__reach { position: relative; display: block; block-size: 64px; overflow: hidden; border-radius: var(--corner-inner); background: repeating-linear-gradient(135deg, var(--ring-rest) 0 2px, transparent 2px 7px); }
.drawn__reach i { display: block; block-size: 100%; border-radius: var(--corner-inner); background: var(--hue); }
</style>
