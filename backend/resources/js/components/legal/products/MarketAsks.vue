<script setup>
/*
 * What the approved rules of one market ask of this product, and what its file shows for each: what
 * is still open first.
 */
import { computed } from 'vue';
import FindingRows from '../FindingRows.vue';
import ListNotes from '../ListNotes.vue';
import NothingYet from '../NothingYet.vue';
import PageSection from '../../PageSection.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { languageName } from '../../../lib/countries.js';
import { plainDecimal, requirementTone } from '../../../lib/legalProducts.js';
import { useI18n } from '../../../i18n/index.js';
import { isolateFigures } from '../../figureText.js';

const props = defineProps({ file: { type: Object, required: true } });
const { t, tn, locale } = useI18n();

const ORDER = ['not_met', 'lapsed', 'not_recorded', 'unknown', 'for_a_person', 'met', 'does_not_apply'];
const asks = computed(() => props.file.requirements);
const rows = computed(() => [...asks.value.rows].sort((a, b) => ORDER.indexOf(a.state) - ORDER.indexOf(b.state)).map((row) => ({
    key: row.rule_version_id,
    name: inLocale(row, 'title', locale.value),
    about: about(row),
    state: t(`legal.products.file.states.${row.state}`),
    tone: requirementTone(row.state),
    says: [inLocale(row, 'finding_text', locale.value), ...whyOpen(row)].filter(Boolean).join(' '),
})));
const contested = computed(() => asks.value.ambiguous.map((row) => t('legal.products.file.contested', { rules: row.rule_key })));

/** What more there is to say of a question left open than that nobody has answered it. */
const whyOpen = ({ state, gaps }) => (state === 'unknown'
    ? [...new Set(gaps.filter(({ reason }) => reason !== 'nobody_recorded_it').map((gap) => inLocale(gap, 'text', locale.value)))]
    : []);

/** What the rule names, in the reader's words: an element of a label, a language, an ingredient. */
function about({ subject, names, limit, unit }) {
    if (!names) return null;

    const words = {
        label_element: () => t(`legal.products.element.${names}`, {}, names),
        label_language: () => languageName(names, locale.value),
        party: () => t(`legal.products.role.${names}`, {}, names),
        safety_document: () => t(`legal.products.file.safetyKind.${names}`, {}, names),
    }[subject]?.() ?? names;
    if (limit === null) return asWritten(words);

    return `${asWritten(words)}: ${unit === 'percent' ? t('legal.products.file.limit', { n: plainDecimal(limit) }) : asWritten(`${plainDecimal(limit)} ${unit}`)}`;
}
</script>

<template>
  <PageSection
    :title="t('legal.products.file.asks')"
    :subtitle="asks.researched ? isolateFigures(asks.outstanding > 0 ? tn('legal.products.file.asksNote', asks.outstanding) : t('legal.products.file.asksDone')) : null"
  >
    <NothingYet v-if="!asks.researched" :text="t('legal.products.file.asksUnknown')" />
    <FindingRows v-else :rows="rows" />
  </PageSection>
  <ListNotes :notes="contested" />
</template>
