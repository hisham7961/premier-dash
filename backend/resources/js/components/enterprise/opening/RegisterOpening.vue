<script setup>
/*
 * The head of a view that is a register: how many there are, how they stand or how much each is, and beside it what asks for somebody.
 * Where the server says no sentence of that, it is the gravest state of the rows here, with the first of them by name. The rows
 * follow under it, whole.
 */
import { computed } from 'vue';
import DayLine from '../../DayLine.vue';
import DotCount from '../../layout/DotCount.vue';
import Gripping from '../../layout/Gripping.vue';
import OpenableName from '../../OpenableName.vue';
import OpeningDrawing from './OpeningDrawing.vue';
import OpeningNeeds from './OpeningNeeds.vue';
import Split from '../../marks/Split.vue';
import Tile from '../../layout/Tile.vue';
import { isolateFigures } from '../../figureText.js';
import { runs } from '../../../lib/bilingual.js';
import { allOf } from '../../../lib/enterprise/blocks.js';
import { daysBetween, howFar } from '../../../lib/legalDuty.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { written } from '../../../lib/enterprise/figures.js';
import { hueOfFigure } from '../../../lib/enterprise/matters.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { today } from '../../../lib/legalRisk.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ opening: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const words = (one) => sentenceOf(one?.said ?? one, locale.value) ?? '';
const count = (number) => formatNumber(number, { locale: locale.value });
const block = computed(() => props.opening.register);
/** What comes on a day: how far off each is, and the first that has not gone by is said large. */
const ahead = computed(() => (props.opening.days ?? []).map((one) => ({ key: one.key, name: words(one.title), days: daysBetween(today(), one.day) })));
const soonest = computed(() => ahead.value.find(({ days }) => days >= 0) ?? ahead.value[0]);
const far = (days) => howFar(days, { t, tn });
const isRows = computed(() => block.value.kind === 'table');
const LIST = computed(() => ((props.opening.drawing?.rows?.length ?? 0) > 6 ? 8 : 4));
const all = computed(() => (isRows.value && props.opening.isCounted ? block.value.all ?? block.value.rows.length : null));

const HUES = { act: ['coral', 'orchid'], watch: ['amber', 'sky'], good: ['teal', 'azure'], unknown: ['graphite'] };
const REST = ['violet', 'azure', 'petrol'];
const stands = computed(() => {
    const seen = {};

    return (props.opening.stands ?? []).map((one, at) => {
        const of = HUES[one.tone] ?? REST, nth = seen[one.tone] ?? 0;
        seen[one.tone] = nth + 1;

        return { key: String(at), name: words(one.said), value: String(one.rows.length), hue: of[nth % of.length], tone: one.tone, rows: one.rows };
    });
});
const grave = computed(() => (props.opening.needs ? null : props.opening.first && props.opening.days ? null : props.opening.asks ? { name: props.opening.asks === block.value ? t('enterprise.ground.firstOf') : words(props.opening.asks.title), rows: props.opening.asks.rows, all: allOf(props.opening.asks), by: props.opening.asks.columns[0].key, columns: props.opening.asks.columns.filter(({ key }) => props.opening.says?.includes(key)) } : ['act', 'watch'].map((tone) => stands.value.find((one) => one.tone === tone)).find(Boolean) ?? null));
const name = computed(() => block.value.columns?.[0].key);
/** Why the first of them comes first, in the words of the column that says it. */
const underFirst = computed(() => block.value.columns.filter(({ key }) => props.opening.says?.includes(key)).map(({ key }) => words(props.opening.first?.cells[key])).filter(Boolean).join(t('enterprise.ground.apart')));
/** What the view says of each of them under its name: with whom, how much, by when. */
const underOf = ({ cells }) => (grave.value.columns ?? []).map(({ key, type }) => { const cell = cells[key]; return cell == null ? null : type === 'day' ? formatDate(cell, locale.value) : type === 'figure' ? written(cell, { t, tn, locale: locale.value }) : words(cell); }).filter(Boolean).join(t('enterprise.ground.apart'));
const lead = computed(() => ({ label: words(block.value.title), value: null, course: [] }));
const hue = computed(() => (props.opening.drawing?.block?.columns ? hueOfFigure(props.opening.drawing.by ?? block.value.columns.find(({ type, is_main: isMain }) => type === 'figure' && isMain)?.key ?? '') : 'violet'));
</script>

<template>
  <Gripping :form="opening.needs || grave ? 'step' : 'plain'" :wide="7" :rows="[216, 160]" class="register">
    <template #lead="{ grips }">
      <Tile rank="lead" :title="words(block.title)" :wide="12" :grips="grips">
        <p v-if="all !== null" class="register__all big">{{ count(all) }}</p>
        <template v-if="opening.first">
          <p class="register__soon register__soon--long"><OpenableName :to="opening.first.link"><bdi :dir="runs(words(opening.first.cells[name]), locale)">{{ isolateFigures(words(opening.first.cells[name])) }}</bdi></OpenableName></p>
          <p v-if="opening.days && underFirst" class="register__under">{{ isolateFigures(underFirst) }}</p>
          <DayLine v-if="opening.days" class="register__days register__drawing" :items="ahead" :label="words(block.title)" :today="t('legal.when.today')" :write="far" :height="220" />
          <OpeningDrawing v-else class="register__drawing" :drawing="opening.drawing" :lead="lead" :hue="hue" />
        </template>
        <template v-else-if="soonest">
          <p class="register__soon big">{{ soonest.name }}</p>
          <p class="register__far">{{ far(soonest.days) }}</p>
          <DayLine class="register__days" :items="ahead" :label="words(block.title)" :today="t('legal.when.today')" :write="far" :height="250" />
        </template>
        <Split v-else-if="stands.length > 1" class="register__drawing" :parts="stands" :label="words(block.title)" :height="112" />
        <DotCount v-else-if="!opening.drawing" class="register__drawing" :count="all" :lines="10" />
        <OpeningDrawing v-else class="register__drawing" :drawing="opening.drawing" :lead="lead" :hue="hue" />
      </Tile>
    </template>
    <template v-if="opening.needs || grave" #beside="{ grips }">
      <OpeningNeeds v-if="opening.needs" :block="opening.needs.key === block.key ? { ...opening.needs, title: t('enterprise.ground.firstOf') } : opening.needs" :grips="grips" />
      <Tile v-else :title="grave.name" rank="signal" :wide="12" :to="grave.rows[0].link" :grips="grips">
        <!-- How many they are stands in the band of the lead. -->
        <p v-if="grave.by && grave.all !== all" class="register__grave big">{{ count(grave.all) }}</p>
        <ul class="register__first"><li v-for="row in grave.rows.slice(0, LIST)" :key="row.key" :dir="runs(words(row.cells[grave.by ?? name]), locale)"><OpenableName :to="row.link">{{ isolateFigures(words(row.cells[grave.by ?? name])) }}</OpenableName><small v-if="grave.columns?.length">{{ isolateFigures(underOf(row)) }}</small></li></ul>
      </Tile>
    </template>
  </Gripping>
</template>

<style scoped>
.register__all { margin: 0; font-size: var(--type-7); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.register__soon { margin: 0; font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.register__soon--long { font-size: var(--type-5); line-height: var(--leading-head); }
.register__soon :deep(a) { color: inherit; text-decoration: none; }
.register__soon :deep(a:hover) { text-decoration: underline; }
.register__far { margin: var(--space-2) 0 0; color: var(--text-2); font-size: var(--type-3); }
.register__under { max-inline-size: 60ch; margin: var(--space-2) 0 0; color: var(--text-2); font-size: var(--type-2); line-height: var(--leading-body); }
.register__days { margin-block-start: var(--space-5); }
.register__drawing { margin-block-start: auto; padding-block-start: var(--space-5); }
.register :deep(.stage__track) { block-size: 30px; }
.register :deep(.stage__fill) { border-radius: var(--corner-inner); }
.register__grave { margin: 0 0 var(--space-3); font-size: var(--type-4); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.register__first { display: grid; gap: var(--space-2); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.register__first small { display: block; margin-block-start: var(--space-1); font-size: var(--type-0); font-weight: var(--weight-text); }
.register__first li + li { padding-block-start: var(--space-3); }
.register__first li:first-child { font-size: var(--type-2); font-weight: var(--weight-name); }
.register__first :deep(a) { color: inherit; text-decoration: none; }
.register__first :deep(a:hover) { text-decoration: underline; }
@media (max-width: 640px) { .register__all { font-size: var(--type-6); } }
</style>
