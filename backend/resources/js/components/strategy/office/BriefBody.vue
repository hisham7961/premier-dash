<script setup>
/*
 * A brief as this reader may read it: how many points there are of each gravity, which narrows them, then what was found,
 * part by part in two columns that are read one after the other, and the lines over time beyond the first. Told, nothing changed, not known and not open to them are four answers, and
 * none of them is drawn as another.
 */
import { computed } from 'vue';
import BriefLines from './BriefLines.vue';
import BriefPoints from './BriefPoints.vue';
import CenterRegion from '../CenterRegion.vue';
import FactList from '../../legal/FactList.vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import NotKnown from './NotKnown.vue';
import SourceTable from '../guard/SourceTable.vue';
import { formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { gravityOf, sectionsOf } from '../../../lib/strategy/office.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    brief: { type: Object, required: true },
    work: { type: Object, default: null },
    /** The points a piece above has told already, by their keys. */
    told: { type: Array, default: () => [] },
});

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.office.brief.${key}`, values);
/** The gravity the points are narrowed to, where one is pressed. The page may hold it, for a drawing above. */
const gravity = defineModel('gravity', { type: String, default: null });
const sections = computed(() => {
    const { told, ...others } = sectionsOf(props.brief.sections);

    return { ...others, told: told.map((one) => ({ ...one, facts: one.facts.filter((fact) => !props.told.includes(fact.key) && (gravity.value === null || gravityOf(fact) === gravity.value)) })).filter((one) => one.facts.length > 0 || (gravity.value === null && (one.more > 0 || one.some_are_withheld))) };
});
/** Two columns of about the same length. The order holds: the first is read to its end, then the second. */
const columns = computed(() => {
    const weight = ({ facts }) => 2 + facts.length;
    const all = sections.value.told.reduce((sum, one) => sum + weight(one), 0);
    let above = 0;
    const [one, two] = [[], []];
    for (const section of sections.value.told) {
        (above + weight(section) / 2 <= all / 2 || one.length === 0 ? one : two).push(section);
        above += weight(section);
    }

    return [one, two].filter((column) => column.length > 0);
});
const named = (all) => formatList(all.map(({ title }) => sentenceOf(title, locale.value)), locale.value);
const rest = computed(() => ['unchanged', 'withheld'].filter((key) => sections.value[key].length > 0).map((key) => ({
    key, label: word(key === 'unchanged' ? 'nothingChanged' : 'withheld'), value: named(sections.value[key]), sentence: true,
})));
const sources = computed(() => props.brief.rests_on?.sources ?? []);
</script>

<template>
  <div v-if="columns.length > 0" class="told" :class="{ 'told--two': columns.length > 1 }">
    <div v-for="(column, at) in columns" :key="at" class="told__column">
      <CenterRegion v-for="one in column" :key="one.section" :title="sentenceOf(one.title, locale)" :withheld="one.some_are_withheld">
        <BriefPoints v-if="one.facts.length > 0" :facts="one.facts" :evidence="brief.evidence" :work="work" :most="gravity === null ? 6 : 50" />
        <p v-if="one.more > 0 && gravity === null" class="none">{{ isolateFigures(tn('strategy.office.brief.morePoints', one.more)) }}</p>
      </CenterRegion>
    </div>
  </div>
  <CenterRegion v-if="brief.lines.flatMap(({ lines }) => lines).length > 1" :title="word('lines')" :subtitle="word('linesNote')"><BriefLines :lines="brief.lines" /></CenterRegion>
  <NotKnown :not-known="brief.not_known" />
  <FactList v-if="rest.length > 0" :facts="rest" />
  <FoldedPart :label="word('madeFrom')">
    <SourceTable v-if="sources.length > 0" :sources="sources" />
    <p v-else class="none">{{ word('noSources') }}</p>
  </FoldedPart>
  <p v-if="brief.withheld" class="none">{{ word('somethingWithheld') }}</p>
</template>

<style scoped>
.told, .told__column { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); align-content: start; min-width: 0; }
@media (min-width: 1100px) { .told--two { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); } }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
