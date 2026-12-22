<script setup>
/*
 * What the rules would ask for: each duty that would fall on what was supposed or may, then what no
 * rule on file answers, then, closed, what would not apply.
 *
 * Where two situations are set beside each other their duties stand in that table, and only the rest
 * is said here.
 *
 * What nobody has written a rule for is a sentence and not a row: a row beside the duties would read
 * as one more of them, and leaving it out as nothing being asked.
 */
import { computed } from 'vue';
import ClosedList from './ClosedList.vue';
import FigureTable from './FigureTable.vue';
import ListNotes from '../ListNotes.vue';
import PageSection from '../../PageSection.vue';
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
const TONES = { yes: 'info', unknown: 'warning' };

const written = computed(() => props.answer.legal_impact.filter((entry) => entry.rule_version_id !== null));
const unwritten = computed(() => props.answer.legal_impact.filter((entry) => entry.rule_version_id === null));

const sideBySide = computed(() => props.answer.comparisons.length > 0);
const ruled = computed(() => (sideBySide.value ? [] : ['yes', 'unknown'].flatMap((answer) => written.value.filter(({ applies }) => applies === answer))));
// A limit that is not passed says so beside its own figures.
const ruledOut = computed(() => (sideBySide.value ? [] : [...written.value.filter((entry) => entry.applies === 'no' && !isALimitHere(entry)), ...props.answer.ruled_out]));

const several = (read) => new Set(ruled.value.map(read)).size > 1;
const issuers = computed(() => issuersOf(ruled.value, props.reader));

const table = computed(() => ({
    columns: [
        { key: 'what', label: t('legal.scenario.duty'), primary: true, prose: true },
        { key: 'about', label: t('legal.scenario.subject') },
        ...(several(({ jurisdiction_id: place }) => place) ? [{ key: 'place', label: t('legal.scenario.where') }] : []),
        { key: 'applies', label: t('legal.scenario.stands'), kind: 'answer' },
    ],
    rows: ruled.value.map((entry) => ({
        key: `${entry.jurisdiction_id}-${entry.rule_version_id}`,
        what: called(entry),
        under: [...termsOf(entry, props.answer, props.reader), issuers.value.of(entry)].filter(Boolean),
        about: inLanguage(locale.value, props.catalogue.meta.categories[entry.category]?.en, props.catalogue.meta.categories[entry.category]?.ar),
        place: props.reader.placeOf(entry.jurisdiction_id),
        applies: { tone: TONES[entry.applies], label: t(`legal.scenario.applies.${entry.applies}`) },
    })),
    // What is said of a limit stands beside its figures.
    notes: [...new Set([...ruled.value.filter((entry) => !isALimitHere(entry)).map((entry) => words(entry, 'note')), issuers.value.ofAll].filter(Boolean))],
}));

/** One sentence for each thing nobody has written a rule for, whichever places it is missing in. */
const silences = computed(() => [...new Set(unwritten.value.map((entry) => words(entry, 'note')))]);
</script>

<template>
  <PageSection v-if="ruled.length > 0 || ruledOut.length > 0" :title="t('legal.scenario.duties')">
    <FigureTable v-if="ruled.length > 0" :table="table" />
    <ClosedList :title="tn('legal.scenario.ruledOut', ruledOut.length)" :items="ruledOut.map((entry) => nameIn(called(entry)))" />
  </PageSection>
  <PageSection v-if="silences.length > 0" :title="t('legal.scenario.noRule')">
    <ListNotes :notes="silences" />
  </PageSection>
</template>
