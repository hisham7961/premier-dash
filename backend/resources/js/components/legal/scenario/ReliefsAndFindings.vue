<script setup>
/*
 * What a rule might take off, with what would have to be shown for it, and what somebody looked up
 * about the place that no approved rule states.
 */
import { computed } from 'vue';
import PageSection from '../../PageSection.vue';
import { figure, isolateFigures } from '../../figureText.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { isAvailable } from '../../../lib/metric.js';
import { decimalSign } from '../../../lib/money.js';
import { share } from '../../../lib/scenarioTables.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    answer: { type: Object, required: true },
    reader: { type: Object, required: true },
});

const { t, locale } = useI18n();
const words = (row, key) => inLanguage(locale.value, row[key], row[`${key}_ar`]);

const several = (rows) => new Set(rows.map(({ jurisdiction_id: place }) => place)).size > 1;
const inPlace = (rows, row) => (several(rows) ? props.reader.placeOf(row.jurisdiction_id) : null);

const reliefs = computed(() => {
    const { options, verification, verification_ar: verificationAr } = props.answer.optimization;

    return {
        note: inLanguage(locale.value, verification, verificationAr),
        rows: options.map((one) => {
            const { reduced_rate_percent: rate, treaty, would_withhold: withheld } = one;

            return {
                key: [one.jurisdiction_id, one.rule_version_id ?? treaty.treaty_version_id, treaty?.treaty_rate_id].join('-'),
                title: words(one, 'title') ?? one.rule_key,
                place: inPlace(options, one),
                lines: [
                    rate !== null
                        ? t(treaty?.article ? 'legal.scenario.reliefs.underArticle' : 'legal.scenario.reliefs.reduced', {
                            rate: share(rate, props.reader),
                            article: figure(treaty?.article),
                        })
                        : one.is_full === true && t('legal.scenario.reliefs.full'),
                    withheld && isAvailable(withheld) && decimalSign(withheld.value) !== 0 && t('legal.scenario.reliefs.wouldWithhold', { amount: props.reader.money(withheld) }),
                    one.conditions.length > 0 && t('legal.scenario.reliefs.asks', { what: formatList(one.conditions.map((input) => words(input, 'label')), locale.value) }),
                ].filter(Boolean),
            };
        }),
    };
});

const findings = computed(() => props.answer.researched.map((one, at) => ({
    key: at,
    title: words(one, 'label'),
    place: inPlace(props.answer.researched, one),
    lines: [
        words(one, 'statement'),
        [
            t(one.source_locator ? 'legal.scenario.readIn' : 'legal.expansion.source.read', { date: formatDate(one.as_of, locale.value), where: nameIn(one.source_locator) }),
            one.needs_expert_verification && t('legal.expansion.unchecked'),
        ].filter(Boolean).join('. '),
    ].filter(Boolean),
})));
</script>

<template>
  <PageSection v-if="reliefs.rows.length > 0" :title="t('legal.scenario.reliefs.title')" :subtitle="reliefs.note">
    <ul class="said">
      <li v-for="row in reliefs.rows" :key="row.key">
        <strong>{{ nameIn(row.title) }}</strong> <bdi v-if="row.place" class="said__place">{{ row.place }}</bdi>
        <p v-for="line in row.lines" :key="line">{{ isolateFigures(line) }}</p>
      </li>
    </ul>
  </PageSection>
  <PageSection v-if="findings.length > 0" :title="t('legal.scenario.findings.title')" :subtitle="t('legal.scenario.findings.note')">
    <ul class="said">
      <li v-for="row in findings" :key="row.key">
        <strong>{{ nameIn(row.title) }}</strong> <bdi v-if="row.place" class="said__place">{{ row.place }}</bdi>
        <p v-for="line in row.lines" :key="line">{{ isolateFigures(line) }}</p>
      </li>
    </ul>
  </PageSection>
</template>

<style scoped>
.said { margin: 0; padding: var(--space-1) var(--space-4); list-style: none; background: var(--surface); border-radius: var(--radius-lg); }
.said li { padding-block: var(--space-3); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text); overflow-wrap: anywhere; }
.said li + li { border-block-start: 1px solid var(--border); }
.said strong { font-weight: 500; }
.said__place { font-size: var(--type-1); color: var(--text-muted); }
.said p { margin: var(--space-1) 0 0; max-width: 46rem; font-size: var(--type-1); color: var(--text-muted); }
</style>
