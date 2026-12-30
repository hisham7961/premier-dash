<script setup>
/*
 * What a rule might take off, with what would have to be shown for it, and what somebody looked up
 * about the place that no approved rule states.
 */
import { computed } from 'vue';
import SheetPart from '../../layout/SheetPart.vue';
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
  <SheetPart v-if="reliefs.rows.length > 0" beside :title="t('legal.scenario.reliefs.title')" :note="reliefs.note">
    <ul class="said">
      <li v-for="row in reliefs.rows" :key="row.key">
        <strong>{{ nameIn(row.title) }}</strong> <bdi v-if="row.place" class="said__place">{{ row.place }}</bdi>
        <p v-for="line in row.lines" :key="line">{{ isolateFigures(line) }}</p>
      </li>
    </ul>
  </SheetPart>
  <SheetPart v-if="findings.length > 0" beside :title="t('legal.scenario.findings.title')" :note="t('legal.scenario.findings.note')">
    <ul class="said">
      <li v-for="row in findings" :key="row.key">
        <strong>{{ nameIn(row.title) }}</strong> <bdi v-if="row.place" class="said__place">{{ row.place }}</bdi>
        <p v-for="line in row.lines" :key="line">{{ isolateFigures(line) }}</p>
      </li>
    </ul>
  </SheetPart>
</template>

<style scoped>
.said { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 19rem), 1fr)); gap: var(--space-4) var(--space-6); margin: 0; padding: 0; list-style: none; }
.said li { font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.said strong { font-size: var(--type-2); font-weight: var(--weight-name); }
.said__place, .said p { color: var(--text-2); }
.said p { margin: var(--space-1) 0 0; }
</style>
