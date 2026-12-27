<script setup>
/*
 * What money could be put into, beside the cash there is and the ceilings somebody set. The options stand in the
 * order they were written and are not ranked. Nothing is paid here: an option is approved with a plan.
 */
import { computed } from 'vue';
import CenterFigure from '../CenterFigure.vue';
import CompareTable from '../CompareTable.vue';
import FigureValue from '../../FigureValue.vue';
import OpenableLink from '../../legal/OpenableLink.vue';
import SaidLines from '../SaidLines.vue';
import { amountOf, planAt } from '../../../lib/strategy/plans.js';
import { isolateFigures } from '../../figureText.js';
import { sentenceOf, sentencesOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ drawn: { type: Object, required: true } });
const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.plans.capital.${key}`, values);
const FIGURES = [['net_cash', 'money'], ['lowest_cash', 'money'], ['payback_months', 'decimal'], ['npv', 'money'], ['roi', 'percent']];

const things = computed(() => props.drawn.options.map((one) => ({ key: String(one.item_id), name: one.name, note: sentenceOf(one.use.label, locale.value) })));
const lines = computed(() => [
    { key: 'amount', label: word('amount') }, { key: 'cash', label: word('beside') },
    ...FIGURES.map(([key, kind]) => ({ key, kind, label: t(`strategy.parts.project.figures.${key}`), note: ['net_cash', 'lowest_cash', 'npv'].includes(key) ? word('worstBelow') : null })),
    { key: 'approved', label: word('approved') },
]);
const optionOf = ({ key }) => props.drawn.options.find(({ item_id: id }) => String(id) === key);
/** Whether it fits what there is. Not known is said as not known. */
const besideOf = (one) => [
    word(one.is_more_than_the_cash === null ? 'cashNotKnown' : one.is_more_than_the_cash ? 'moreThanCash' : 'withinCash'),
    one.is_more_than_a_limit === null ? word('limitNotKnown') : one.is_more_than_a_limit ? word('moreThanLimit') : null,
].filter(Boolean);
</script>

<template>
  <div class="capital">
    <p class="capital__note">{{ sentenceOf(drawn.note, locale) }}</p>
    <CenterFigure v-if="drawn.cash" :label="word('cash')" :figure="drawn.cash" />
    <SaidLines v-if="drawn.missing.length > 0" :said="drawn.missing" :title="t('strategy.plans.map.missing')" />
    <CompareTable v-if="things.length > 0" :things="things" :lines="lines" :caption="word('caption')">
      <template #cell-amount="{ thing }">
        <span class="capital__cell"><strong>{{ isolateFigures(amountOf(optionOf(thing).amount, optionOf(thing), locale) ?? t('strategy.parts.notKnown')) }}</strong><small v-if="optionOf(thing).basis">{{ sentenceOf(optionOf(thing).basis.label, locale) }}<template v-if="optionOf(thing).source">: <bdi>{{ optionOf(thing).source }}</bdi></template></small></span>
      </template>
      <template #cell-cash="{ thing }"><span class="capital__cell"><span v-for="line in besideOf(optionOf(thing))" :key="line">{{ line }}</span></span></template>
      <template v-for="[key, kind] in FIGURES" :key="key" #[`cell-${key}`]="{ thing }">
        <span class="capital__cell">
          <template v-if="optionOf(thing).figures"><strong><FigureValue :metric="optionOf(thing).figures[key]" :kind="kind" /></strong><small v-if="optionOf(thing).worst?.[key]"><FigureValue :metric="optionOf(thing).worst[key]" :kind="kind" /></small></template>
          <span v-else>{{ word('notWorkedOut') }}</span>
        </span>
      </template>
      <template #cell-approved="{ thing }">
        <span class="capital__cell">
          <OpenableLink v-if="optionOf(thing).approved_with" class="capital__way" :to="planAt(optionOf(thing).approved_with.plan_id, { version: optionOf(thing).approved_with.version })"><bdi>{{ optionOf(thing).approved_with.plan }}</bdi></OpenableLink>
          <span v-for="line in sentencesOf([optionOf(thing).said, optionOf(thing).feasibility], locale)" :key="line">{{ isolateFigures(line) }}</span>
        </span>
      </template>
    </CompareTable>
  </div>
</template>

<style scoped>
.capital { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-3); }
.capital__note { margin: 0; max-width: 75ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.capital__cell { display: grid; justify-items: start; gap: var(--space-1); font-size: var(--type-1); line-height: var(--leading-body); }
.capital__cell small { font-size: var(--type-0); color: var(--text-muted); }
.capital__way { display: inline-flex; align-items: center; min-height: 40px; font-weight: 500; color: var(--brand-ink); }
</style>
