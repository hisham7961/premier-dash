<script setup>
/*
 * What the rules would ask for: the duties that would fall on what was supposed, under their subjects, beside them those
 * nobody can settle yet with what each turns on, then what no rule on file answers, and, closed, what would not apply.
 *
 * Where two situations are set beside each other their duties stand in that table, and only the rest
 * is said here.
 *
 * What nobody has written a rule for is a sentence and not a row: a row beside the duties would read
 * as one more of them, and leaving it out as nothing being asked.
 */
import { computed } from 'vue';
import ClosedList from './ClosedList.vue';
import ListNotes from '../ListNotes.vue';
import SheetPart from '../../layout/SheetPart.vue';
import { isolateFigures } from '../../figureText.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { isALimitHere, issuersOf, termsOf } from '../../../lib/scenarioTables.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    answer: { type: Object, required: true },
    /** The catalogue of kinds: it names the subjects a duty is grouped by. */
    catalogue: { type: Object, required: true },
    reader: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();

const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const called = (row) => words(row, 'title') ?? row.rule_key;
const written = computed(() => props.answer.legal_impact.filter((entry) => entry.rule_version_id !== null));
const unwritten = computed(() => props.answer.legal_impact.filter((entry) => entry.rule_version_id === null));

const sideBySide = computed(() => props.answer.comparisons.length > 0);
const ruled = computed(() => (sideBySide.value ? [] : ['yes', 'unknown'].flatMap((answer) => written.value.filter(({ applies }) => applies === answer))));
// A limit that is not passed says so beside its own figures.
const ruledOut = computed(() => (sideBySide.value ? [] : [...written.value.filter((entry) => entry.applies === 'no' && !isALimitHere(entry)), ...props.answer.ruled_out]));

const several = (read) => new Set(ruled.value.map(read)).size > 1;
const issuers = computed(() => issuersOf(ruled.value, props.reader));

const isSeveral = computed(() => several(({ jurisdiction_id: place }) => place));
const subjectOf = ({ category }) => inLanguage(locale.value, props.catalogue.meta.categories[category]?.en, props.catalogue.meta.categories[category]?.ar);
const rowOf = (entry) => ({
    key: `${entry.jurisdiction_id}-${entry.rule_version_id}`,
    name: called(entry),
    says: [isSeveral.value && props.reader.placeOf(entry.jurisdiction_id), ...termsOf(entry, props.answer, props.reader), issuers.value.of(entry)].filter(Boolean),
});
const under = (answer) => ruled.value.filter(({ applies }) => applies === answer);
/** Those that would apply, under the subject they are about, the longest list first. */
const subjects = computed(() => {
    const all = new Map();
    for (const entry of under('yes')) all.set(entry.category, [...(all.get(entry.category) ?? []), entry]);

    return [...all.values()].sort((a, b) => b.length - a.length).map((entries) => ({ key: entries[0].category, name: subjectOf(entries[0]), rows: entries.map(rowOf) }));
});
const unsettled = computed(() => under('unknown').map((entry) => ({ ...rowOf(entry), about: subjectOf(entry) })));
// What is said of a limit stands beside its figures.
const notes = computed(() => [...new Set([...ruled.value.filter((entry) => !isALimitHere(entry)).map((entry) => words(entry, 'note')), issuers.value.ofAll].filter(Boolean))]);

/** One sentence for each thing nobody has written a rule for, whichever places it is missing in. */
const silences = computed(() => [...new Set(unwritten.value.map((entry) => words(entry, 'note')))]);
</script>

<template>
  <SheetPart v-if="ruled.length > 0 || ruledOut.length > 0" :title="t('legal.scenario.duties')">
    <div v-if="ruled.length > 0" class="duties" :class="{ 'duties--both': subjects.length > 0 && unsettled.length > 0 }">
      <div v-if="subjects.length > 0" class="duties__yes">
        <h3 class="duties__stands">{{ t('legal.scenario.applies.yes') }}</h3>
        <section v-for="subject in subjects" :key="subject.key">
          <h4 v-if="subject.name">{{ subject.name }}</h4>
          <ul><li v-for="row in subject.rows" :key="row.key"><b>{{ isolateFigures(nameIn(row.name)) }}</b><span v-for="line in row.says" :key="line">{{ isolateFigures(line) }}</span></li></ul>
        </section>
      </div>
      <div v-if="unsettled.length > 0" class="duties__open hue-amber">
        <h3 class="duties__stands">{{ t('legal.scenario.applies.unknown') }}</h3>
        <ul><li v-for="row in unsettled" :key="row.key"><b>{{ isolateFigures(nameIn(row.name)) }}</b><span v-for="line in [...row.says, row.about].filter(Boolean)" :key="line">{{ isolateFigures(line) }}</span></li></ul>
      </div>
    </div>
    <ListNotes :notes="notes" />
    <ClosedList :title="tn('legal.scenario.ruledOut', ruledOut.length)" :items="ruledOut.map((entry) => nameIn(called(entry)))" />
  </SheetPart>
  <SheetPart v-if="silences.length > 0" beside :title="t('legal.scenario.noRule')">
    <ListNotes :notes="silences" />
  </SheetPart>
</template>

<style scoped>
.duties { display: grid; gap: var(--space-6); font-size: var(--type-1); line-height: var(--leading-body); }
.duties__stands { margin: 0 0 var(--space-3); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.duties h4 { margin: 0 0 var(--space-2); font-size: var(--type-1); font-weight: var(--weight-word); color: var(--text-2); }
.duties section + section { margin-block-start: var(--space-5); }
.duties ul { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(100%, 17rem), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; padding: 0; list-style: none; }
.duties li { display: grid; align-content: start; }
.duties b { font-size: var(--type-2); font-weight: var(--weight-name); }
.duties li span { color: var(--text-2); }
/* What is not settled hangs on its own line, and a line is all it takes: nothing here is wrong. */
.duties__open { padding-inline-start: var(--space-5); border-inline-start: 3px solid var(--hue); }
.duties__open .duties__stands { color: var(--hue-ink); }
@container (min-width: 60rem) { .duties--both { grid-template-columns: minmax(0, 2fr) minmax(0, 1fr); } .duties--both .duties__open ul { grid-template-columns: minmax(0, 1fr); } }
</style>
