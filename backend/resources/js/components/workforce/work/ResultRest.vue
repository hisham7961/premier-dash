<script setup>
/*
 * What a result holds after what leads it: what differs or is advised, the notices behind their count, and its parts with their
 * figures, tables and sources, one at a time where there are several; at the end what it rests on. On its own page, in a review, and where another one is read beside it.
 */
import { computed, ref } from 'vue';
import FoldedPart from '../../legal/FoldedPart.vue';
import ResultAnswer from './ResultAnswer.vue';
import ResultBasis from './ResultBasis.vue';
import ResultPart from './ResultPart.vue';
import SegmentedTabs from '../../SegmentedTabs.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { wantsAWord } from '../../../lib/workforce/resultSays.js';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    result: { type: Object, required: true },
    /** `known` of `figuresOf(result)`. */
    figures: { type: Array, required: true },
    /** The one of them that has been said above, or null. */
    leading: { type: Object, default: null },
});
const { t, locale } = useI18n();
const word = (key, values) => t(`workforce.work.result.${key}`, values);
/** What wants a word of its reader stands open; what is only to be known is behind its count. */
const open = computed(() => ({ ...props.result, answer: [], findings: props.result.findings.filter(wantsAWord) }));
const says = computed(() => open.value.findings.length > 0 || props.result.advice.length > 0 || props.result.words !== null);
const notices = computed(() => ({ answer: [], advice: [], words: null, findings: props.result.findings.filter((one) => !wantsAWord(one)) }));
/** The line that closes them says the one that is worth a look where there is one, and that it is. */
const gravest = computed(() => { const one = notices.value.findings.find(({ severity }) => severity === 'notable'); return one ? `${word('severity.notable')}: ${saidIn(one.words, locale.value)}` : saidIn(notices.value.findings[0]?.words, locale.value); });
/** What was asked of each skill, with what it gave; the figure that leads has been said. */
const parts = computed(() => {
    const { figures: all, tables, sources } = props.result;
    const keys = [...new Set([...(props.result.parts ?? []).map(({ key }) => key), ...all.map(({ part }) => part), ...tables.map(({ part }) => part)])];

    return keys.map((key) => ({
        key, title: saidIn(props.result.parts?.find((one) => one.key === key)?.title, locale.value) ?? word('figures'), sources: sources.filter(({ part }) => part === key),
        figures: props.figures.filter((one) => one.part === key && one !== props.leading), tables: tables.filter(({ part }) => part === key),
    })).filter(({ figures: known, tables: held }) => known.length > 0 || held.length > 0);
});
/** A part without a table is a few figures: such parts stand beside each other, right under what leads. */
const small = computed(() => parts.value.filter(({ tables }) => tables.length === 0));
const large = computed(() => parts.value.filter(({ tables }) => tables.length > 0));
/** Several parts with tables are read one at a time, in one piece that names them all. */
const chosen = ref(null);
const shown = computed(() => large.value.find(({ key }) => key === chosen.value) ?? large.value[0] ?? null);
const choices = computed(() => large.value.map(({ key, title }) => ({ value: key, label: isolateFigures(title) })));
const rest = computed(() => ({ ...props.result, sources: props.result.sources.filter(({ part }) => !parts.value.some(({ key }) => key === part)) }));
const hasRest = computed(() => ['sources', 'opened', 'coverage', 'assumptions'].some((key) => (rest.value[key]?.length ?? 0) > 0) || props.result.sources.length === 0);
</script>

<template>
  <div class="rest">
    <div v-if="says || small.length > 0" class="rest__row">
      <ResultPart v-for="{ key, ...one } in small" :key="key" v-bind="one" :reasons="result.unknown" />
      <ResultAnswer v-if="says" :result="open" :level="2" />
    </div>
    <FoldedPart v-if="notices.findings.length > 0" :label="`${word('findings')} (${notices.findings.length})`" :says="isolateFigures(gravest)"><ResultAnswer bare :result="notices" /></FoldedPart>
    <ResultPart v-if="shown" :title="choices.length > 1 ? word('parts') : shown.title" :figures="shown.figures" :tables="shown.tables" :sources="shown.sources" :reasons="result.unknown">
      <template v-if="choices.length > 1" #choice><SegmentedTabs :model-value="shown.key" :options="choices" :aria-label="word('parts')" @update:model-value="chosen = $event" /></template>
    </ResultPart>
    <div class="rest__end" :class="{ 'rest__end--two': $slots.beside }">
      <slot name="beside" />
      <div class="rest__side">
        <WorkforceRegion v-if="hasRest" :title="word('basis')"><p v-if="result.figures.length === 0 && result.tables.length === 0" class="rest__none">{{ word('noFigures') }}</p><p v-if="result.sources.length === 0" class="rest__none">{{ word('noSources') }}</p><ResultBasis rest :result="rest" /></WorkforceRegion>
        <slot name="under" />
      </div>
    </div>
  </div>
</template>

<style scoped>
.rest { display: flex; flex-direction: column; gap: var(--space-3); min-width: 0; }
.rest__end, .rest__side { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); align-content: start; align-items: start; }
.rest__row { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 380px), 1fr)); gap: var(--space-3); }
.rest__row > * { grid-column: auto; }
.rest__none { margin: 0; font-size: var(--type-1); color: var(--text-2); }
@media (min-width: 1100px) { .rest__end--two { grid-template-columns: minmax(0, 7fr) minmax(0, 5fr); } }
</style>
