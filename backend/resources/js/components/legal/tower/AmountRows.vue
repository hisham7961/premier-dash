<script setup>
/*
 * Amounts of money, each of one kind and closed on its figure: what it is, in which currency and as
 * at which day. Opened, it says what it rests on, how the companies were brought into one currency,
 * and each company's own amount or why it has none. Each of those opens in turn on what it is made of.
 *
 * No two of them are ever added. A tax the books recorded and a tax a rule works out are two answers
 * to two questions, and so are a penalty somebody imposed and one that is only possible.
 */
import { computed, ref } from 'vue';
import AmountParts from './AmountParts.vue';
import FigureValue from '../../FigureValue.vue';
import FoldedRow from '../compliance/FoldedRow.vue';
import { isolateFigures } from '../../figureText.js';
import ListNotes from '../ListNotes.vue';
import { useI18n } from '../../../i18n/index.js';
import { useUsualState } from '../../../composables/useUsualState.js';
import { inLocale } from '../../../lib/bilingual.js';
import { amountsShown } from '../../../lib/controlTower.js';
import { hasFigure } from '../../../lib/entitiesCompared.js';
import { formatDate } from '../../../lib/format.js';
import { inOneLine, periodName } from '../../../lib/legalDuty.js';
import { basisText, isEstimate, isRange, unavailableText } from '../../../lib/metric.js';

const props = defineProps({
    figures: { type: Object, required: true },
    companies: { type: Array, required: true },
    /** What the tower is narrowed to: its amounts are opened over the same place. */
    view: { type: Object, default: () => ({}) },
});

const { t, tn, locale } = useI18n();

/** A rate that is days old moved nothing on its own, and a reader should know which day it is from. */
function howConverted({ conversion }) {
    if (!conversion || conversion.state === 'nothing_to_convert') return null;
    const age = conversion.oldest_rate_age_days;

    return [inLocale(conversion, 'said', locale.value), age > 0 && tn('legal.tower.ratesAged', age)].filter(Boolean).join(' ');
}

/** What has been opened, so that its parts are asked for then and stay when it is closed again. */
const opened = ref(new Set());

const amounts = computed(() => amountsShown(props.figures, props.companies).map(({ key, label, of, from }) => {
    const metric = props.figures[key];
    const meta = metric.meta ?? {};
    const together = hasFigure(metric);

    return {
        key,
        metric,
        together,
        // Not added is how most of them stand, so it is said once and only the sum that exists is printed.
        state: together ? null : t('legal.tower.notAdded'),
        label: t(`legal.tower.${label}`),
        about: inOneLine([
            inLocale(meta, 'amount_is_said', locale.value),
            meta.period && periodName(meta.period.key, { t, locale: locale.value }),
            meta.as_of && t('legal.tower.asOfLine', { date: formatDate(meta.as_of, locale.value) }),
        ], locale.value),
        basis: isEstimate(metric) || isRange(metric) ? basisText(metric, t, locale.value) : null,
        why: together ? null : unavailableText(metric, t, locale.value),
        converted: howConverted(meta),
        opens: t(from ? 'legal.tower.madeOf.openForecast' : 'legal.tower.madeOf.open'),
        companies: props.companies.filter((company) => of(company) || hasFigure(from?.(company))).map((company) => ({
            id: company.id,
            key: `${key}-${company.id}`,
            to: company.link,
            name: inLocale(company, 'name', locale.value),
            metric: of(company),
            why: !of(company) || hasFigure(of(company)) ? null : unavailableText(of(company), t, locale.value),
            opens: hasFigure((from ?? of)(company)),
        })),
    };
}));

const { isSaid, usual } = useUsualState(() => amounts.value);
</script>

<template>
  <div v-if="amounts.length > 0" class="amounts">
    <FoldedRow v-for="amount in amounts" :key="amount.key">
      <template #what>
        {{ amount.label }}
        <span class="about">{{ isolateFigures(amount.about) }}</span>
      </template>
      <template #stands>
        <strong v-if="amount.together" class="figure"><FigureValue :metric="amount.metric" /></strong>
        <template v-else-if="isSaid(amount)">{{ amount.state }}</template>
        <span v-else class="sr-only">{{ amount.state }}</span>
      </template>

      <p v-for="line in [amount.why, amount.basis, amount.converted].filter(Boolean)" :key="line" class="line">{{ isolateFigures(line) }}</p>

      <dl v-if="amount.companies.length > 0" class="each">
        <div v-for="company in amount.companies" :key="company.id" class="each__row">
          <dt><router-link :to="company.to"><bdi>{{ company.name }}</bdi></router-link></dt>
          <dd v-if="company.why" class="each__why">{{ isolateFigures(company.why) }}</dd>
          <dd v-else-if="company.metric"><FigureValue :metric="company.metric" /></dd>
          <dd v-if="company.opens" class="each__made">
            <details @toggle="$event.target.open && opened.add(company.key)">
              <summary><span class="sr-only"><bdi>{{ company.name }}</bdi> </span>{{ amount.opens }}</summary>
              <AmountParts v-if="opened.has(company.key)" :entity="company.id" :amount="amount.key" :view="view" />
            </details>
          </dd>
        </div>
      </dl>
    </FoldedRow>
    <ListNotes v-if="usual.length > 0" :notes="usual" />
  </div>
</template>

<style scoped>
.about { display: block; font-size: var(--type-1); font-weight: 400; line-height: var(--leading-body); color: var(--text-3); }
.figure { font-size: var(--type-3); font-weight: 400; color: var(--text); }
.line { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.each { display: grid; gap: var(--space-3); margin: 0; font-size: var(--type-1); }
.each__row { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 0 var(--space-5); }
.each dt { flex: 0 1 18rem; min-width: 0; }
.each dd { margin: 0; font-variant-numeric: tabular-nums; }
.each .each__made { flex: 1 1 100%; font-variant-numeric: normal; }
.each__made summary { display: flex; align-items: center; width: fit-content; min-height: 44px; color: var(--text-3); cursor: pointer; }
.each__made summary:hover { color: var(--text); }
.each .each__why { flex: 1 1 18rem; max-width: 40rem; line-height: var(--leading-body); color: var(--text-3); }
.each a { color: var(--text); }
</style>
