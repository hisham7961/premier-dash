<script setup>
/*
 * What missing the duties above could cost. Nothing here has happened, so no likelihood is drawn and
 * no penalty is one that somebody has imposed.
 */
import { computed } from 'vue';
import FigureTable from './FigureTable.vue';
import ListNotes from '../ListNotes.vue';
import SheetPart from '../../layout/SheetPart.vue';
import { isolateFigures } from '../../figureText.js';
import { inLanguage, nameIn, SEVERITY_TONES } from '../../../lib/legalRisk.js';
import { isAvailable, isRange, unavailableText } from '../../../lib/metric.js';
import { termsInWords } from '../../../lib/penaltyTerms.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    answer: { type: Object, required: true },
    reader: { type: Object, required: true },
});

const { t, tn, locale } = useI18n();

const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);
const priced = (risk) => isAvailable(risk.potential_penalty) || isRange(risk.potential_penalty);
const termsOf = (rules) => rules.map((rule) => `${nameIn(words(rule, 'title') ?? rule.rule_key)}: ${termsInWords(rule.terms, { t, tn, locale: locale.value })}`);

const table = computed(() => {
    const { risks } = props.answer;
    const several = new Set(risks.map(({ jurisdiction_id: place }) => place)).size > 1;

    return {
        columns: [
            { key: 'what', label: t('legal.risk.risk'), primary: true, prose: true },
            ...(several ? [{ key: 'place', label: t('legal.scenario.where') }] : []),
            { key: 'severity', label: t('legal.risk.severityLabel'), kind: 'answer' },
            ...(risks.some(priced) ? [{ key: 'penalty', label: t('legal.risk.penalty'), kind: 'money' }] : []),
        ],
        rows: risks.map((risk, at) => ({
            key: at,
            what: words(risk, 'title'),
            under: termsOf(risk.penalties),
            place: props.reader.placeOf(risk.jurisdiction_id),
            severity: { tone: SEVERITY_TONES[risk.severity], label: t(`legal.risk.severity.${risk.severity}`) },
            penalty: risk.potential_penalty,
        })),
    };
});

/** Where no rule states a penalty for any of them that is one sentence, not one for each place. */
const everyReasonIs = (risks, reason) => risks.every(({ potential_penalty: penalty }) => penalty.reason === reason);
const whyUnpriced = (risks) => {
    if (everyReasonIs(risks, 'no_legal_coverage')) return [t('legal.scenario.noPenalty')];
    if (everyReasonIs(risks, 'not_permitted')) return [t('legal.scenario.penaltiesWithheld')];

    return risks.map((risk) => unavailableText(risk.potential_penalty, t, locale.value));
};

/** Each reason once, whichever of the risks it is given for. */
const notes = computed(() => {
    const { risks } = props.answer;
    const unpriced = risks.filter((risk) => !priced(risk));

    return [...new Set([
        ...risks.map((risk) => words(risk, 'severity_note')),
        ...(risks.some(priced) ? [] : whyUnpriced(unpriced)),
    ])].filter(Boolean);
});

const general = computed(() => termsOf(props.answer.penalties_naming_no_duty ?? []));
</script>

<template>
  <SheetPart v-if="answer.risks.length > 0" :beside="table.columns.length < 3" :flush="table.columns.length > 2" :title="t('legal.scenario.risks')" :note="t('legal.scenario.risksNote')">
    <FigureTable :table="table" />
    <template v-if="general.length > 0">
      <h4 class="under">{{ t('legal.scenario.generalPenalties') }}</h4>
      <ul class="penalties"><li v-for="line in general" :key="line">{{ isolateFigures(line) }}</li></ul>
    </template>
    <ListNotes :notes="notes" />
  </SheetPart>
</template>

<style scoped>
.under { margin: var(--space-3) 0 0; padding-inline: var(--table-inset, 0px); font-size: var(--type-1); line-height: var(--leading-body); font-weight: var(--weight-name); }
.penalties { margin: 0; padding: 0; padding-inline: var(--table-inset, 0px); list-style: none; font-size: var(--type-1); line-height: var(--leading-read); color: var(--text); }
</style>
