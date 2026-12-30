<script setup>
/* What a way takes besides money, two and two: its steps on their days and what could stop it, what is needed against what is there and by what the outcome is measured, the law and what all of it rests on. */
import { computed } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import EvidenceList from '../EvidenceList.vue';
import LawCard from '../LawCard.vue';
import NothingYet from '../../legal/NothingYet.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import StatusChip from '../../StatusChip.vue';
import Stretch from '../../marks/Stretch.vue';
import { asWritten } from '../../../lib/bilingual.js';
import { daysBetween } from '../../../lib/legalDuty.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatDateRange } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { measuredOf, nameOf } from '../../../lib/strategy/chances.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({ shown: { type: Object, required: true } });
const { t, tn, locale } = useI18n();
const word = (key, values) => t(`strategy.chances.paper.${key}`, values);
const content = computed(() => props.shown.content);

const ENOUGH = { true: ['positive', 'enough'], false: ['danger', 'short'], null: ['neutral', 'notKnown'] };
const capacity = computed(() => (content.value.capacity ?? []).map((one, id) => ({ id, what: one.what, needs: one.needs ?? t('strategy.parts.notKnown'), has: one.has ?? t('strategy.parts.notKnown'), enough: ENOUGH[String(one.is_enough ?? null)] })));
/** The steps on the days from the first beginning to the last end. */
const span = computed(() => {
    const days = (content.value.roadmap ?? []).flatMap((one) => [one.starts_on, one.ends_on]).filter(Boolean).sort();

    return days.length > 1 ? { from: days[0], days: daysBetween(days[0], days.at(-1)) + 1 } : null;
});
const placeOf = (one) => (span.value && one.starts_on && one.ends_on ? { insetInlineStart: `${(daysBetween(span.value.from, one.starts_on) / span.value.days) * 100}%`, inlineSize: `${((daysBetween(one.starts_on, one.ends_on) + 1) / span.value.days) * 100}%` } : null);
const steps = computed(() => (content.value.roadmap ?? []).map((one, id) => ({
    id, what: one.what, days: formatDateRange(one.starts_on, one.ends_on, locale.value), who: nameOf(props.shown.people, Number(one.person_id)) ?? word('roadmap.nobody'), done: one.done_when, place: placeOf(one),
})));
const LEVELS = { high: 'danger', medium: 'warning', low: 'neutral' };
const risks = computed(() => (content.value.risks ?? []).map((one, key) => ({ key, name: one.what, state: t(`strategy.chances.says.risk.${one.level}`), tone: LEVELS[one.level], about: [one.answer ? word('answer', { what: asWritten(one.answer) }) : word('noAnswer')] })));
const measures = computed(() => (content.value.measures ?? []).map((one) => ({
    key: one.key, name: one.name,
    about: [
        tn(`strategy.chances.work.${one.metric ? 'byItself' : 'byHand'}`, Number(one.over_days)),
        ...one.checkpoints.map((point) => word('checkpoint', { day: formatDate(point.on, locale.value), expected: measuredOf(point.expected, one.currency, locale.value), low: measuredOf(point.low, one.currency, locale.value), high: measuredOf(point.high, one.currency, locale.value) })),
    ],
})));
const tax = computed(() => content.value.tax ?? null);
const law = computed(() => props.shown.law);
</script>

<template>
  <div class="work">
    <CenterRegion class="work__steps" :title="word('roadmap.title')">
      <ol v-if="steps.length > 0" class="steps">
        <li v-for="step in steps" :key="step.id">
          <b><bdi>{{ step.what }}</bdi></b><span>{{ step.days }}</span>
          <span v-if="step.place" class="steps__days" dir="ltr" aria-hidden="true"><Stretch look="open" hue="violet" :round="6" :style="step.place" /></span>
          <small>{{ word('roadmap.who') }}: <bdi>{{ step.who }}</bdi></small><small v-if="step.done">{{ word('roadmap.done') }}: <bdi>{{ step.done }}</bdi></small>
        </li>
      </ol>
      <NothingYet v-else :text="word('roadmap.none')" />
    </CenterRegion>
  <CenterRegion :title="word('risks')">
    <RowList v-if="risks.length > 0" :rows="risks" /><NothingYet v-else :text="word('noRisks')" />
    <SaidLines v-if="content.stops?.length > 0" class="stops" :said="content.stops" :title="word('stops')" /><p v-else class="stops note">{{ isolateFigures(word('noStops')) }}</p>
  </CenterRegion>
    <CenterRegion :title="word('capacity.title')">
      <ul v-if="capacity.length > 0" class="has">
        <li v-for="row in capacity" :key="row.id"><b><bdi>{{ row.what }}</bdi></b><StatusChip :tone="row.enough[0]" :label="word(`capacity.${row.enough[1]}`)" /><span>{{ word('capacity.needs') }} <strong><bdi>{{ row.needs }}</bdi></strong></span><span>{{ word('capacity.has') }} <strong><bdi>{{ row.has }}</bdi></strong></span></li>
      </ul>
      <NothingYet v-else :text="word('capacity.none')" />
    </CenterRegion>
    <CenterRegion :title="word('measures')" :subtitle="word('measuresNote')"><RowList v-if="measures.length > 0" :rows="measures" /><NothingYet v-else :text="word('noMeasures')" /></CenterRegion>
  <CenterRegion :title="word('law')" :subtitle="word('lawNote')">
    <NothingYet v-if="law.withheld" :text="word('lawWithheld')" />
    <LawCard v-else :standing="law" :title="law.country ? t('strategy.chances.basis.lawOf', { country: countryName(law.country, locale) }) : null" />
    <div class="tax">
      <h3>{{ word('tax') }}</h3>
      <template v-if="tax"><StatusChip :tone="tax.is_settled ? 'positive' : 'warning'" :label="word(tax.is_settled ? 'taxSettled' : tax.is_settled === false ? 'taxOpen' : 'taxUnknown')" /><p><bdi>{{ tax.text }}</bdi></p></template>
      <p v-else>{{ word('noTax') }}</p>
    </div>
  </CenterRegion>
    <CenterRegion :title="word('evidence')"><EvidenceList :evidence="shown.evidence" /></CenterRegion>
  </div>
</template>

<style scoped>
.work { display: grid; grid-template-columns: minmax(0, 1fr); align-items: start; gap: var(--space-2); }
@media (min-width: 1100px) { .work { grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); align-items: stretch; } }
.steps, .has { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; font-size: var(--type-1); line-height: var(--leading-body); }
.steps li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: 0 var(--space-4); }
.steps b, .has b { font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.steps small { grid-column: 1 / -1; font-size: var(--type-1); color: var(--text-2); overflow-wrap: anywhere; }
.steps__days { grid-column: 1 / -1; position: relative; block-size: 22px; margin-block: var(--space-1); border-block-end: 2px solid var(--ring-rest); }
.steps__days :deep(svg) { position: absolute; inset-block-start: 0; block-size: 18px; }
.has li { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: var(--space-1) var(--space-4); }
.has span { color: var(--text-2); }
.has strong { font-size: var(--type-3); font-weight: var(--weight-figure); color: var(--text); }
.tax { display: grid; justify-items: start; gap: var(--space-2); margin-block-start: var(--space-4); }
.tax h3 { margin: 0; font-size: var(--type-2); font-weight: 500; }
.tax p, .note { margin: 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); }
.note { color: var(--text-3); }
.stops { margin-block-start: var(--space-3); }
</style>
