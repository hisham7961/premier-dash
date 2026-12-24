<script setup>
/*
 * What a version is about: what is still open with what is in the way first, the plan in a few words, what is given
 * up for it, its days, places and sums, and what the compliance center says of each place.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FactList from '../../legal/FactList.vue';
import LawCard from '../LawCard.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { lastsFrom, STEP_TONES, sumsOf } from '../../../lib/strategy/plans.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAct } from '../../../composables/useAct.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi } from '../../../composables/useStrategyView.js';

const props = defineProps({
    plan: { type: Object, required: true },
    /** `usePlanForms`, where this reader writes on the version. */
    forms: { type: Object, default: null },
});

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const { busy, refusals, run } = useAct();
const word = (key, values) => t(`strategy.plans.frame.${key}`, values);
const version = computed(() => props.plan.version);
const list = (all) => (all.length > 0 ? formatList(all, locale.value) : null);

const inTheWay = computed(() => (version.value.open ?? []).filter((one) => one.is_in_the_way));
const open = computed(() => (version.value.open ?? []).filter((one) => !one.is_in_the_way));
const facts = computed(() => [
    { key: 'summary', label: word('summary'), value: version.value.summary ?? word('notWritten'), sentence: !version.value.summary },
    { key: 'because', label: word('because'), value: version.value.because },
    { key: 'trade', label: word('tradeOff'), value: version.value.trade_off },
    { key: 'question', label: word('question'), value: version.value.question?.question },
    { key: 'days', label: word('days'), value: lastsFrom(version.value.starts_on, version.value.ends_on, (key, values) => t(`strategy.plans.${key}`, values), locale.value) ?? word('noDays'), sentence: true },
    { key: 'owner', label: word('owner'), value: version.value.owner?.name ?? word('nobody'), sentence: !version.value.owner },
    { key: 'places', label: word('places'), value: list(version.value.countries.map((code) => countryName(code, locale.value))), sentence: true },
    { key: 'offers', label: word('offers'), value: list(version.value.offers.map((one) => sentenceOf(one, locale.value))) },
    { key: 'segments', label: word('segments'), value: list(version.value.segments.map((one) => sentenceOf(one, locale.value))) },
    {
        key: 'budget', label: word('budget'), sentence: true,
        value: version.value.budget === null ? word('budgetWithheld') : version.value.budget.length > 0 ? formatList(sumsOf(version.value.budget, locale.value), locale.value) : word('noBudget'),
        note: version.value.budget?.length > 1 ? word('notAdded') : null,
    },
    { key: 'instead', label: word('insteadOf'), value: props.plan.instead_of?.name, to: props.plan.instead_of ? `/strategy/plans/${props.plan.instead_of.id}` : null },
].filter(({ value }) => value));

const steps = computed(() => (version.value.steps ?? []).map((one) => ({ key: one.key, name: sentenceOf(one.name, locale.value), about: one.said.map((line) => sentenceOf(line, locale.value)), state: word(`steps.${one.state}`), tone: STEP_TONES[one.state] })));
const law = computed(() => Object.entries(version.value.law ?? {}));

/** The plan put into words by a model. They are read here and kept nowhere. */
const words = ref(null);
const putIntoWords = () => run(async () => {
    const { data } = await center.post(`/plans/${props.plan.id}/words`, { language: locale.value, version: version.value.version });
    words.value = data.words ?? { none: true };
});
</script>

<template>
  <div class="frame">
    <SaidLines v-if="inTheWay.length > 0" :said="inTheWay" :title="word('inTheWay')" tone="danger" />
    <CenterRegion :title="word('title')">
      <template #actions>
        <UiButton v-if="auth.can('strategy.use_ai')" size="sm" :loading="busy" @click="putIntoWords">{{ word('words') }}</UiButton>
        <UiButton v-if="forms" size="sm" :loading="forms.dialog.opening.value === 'frame'" @click="forms.frame()">{{ word('change') }}</UiButton>
      </template>
      <RefusalNote :reasons="refusals" />
      <blockquote v-if="words?.text" class="frame__words" :lang="words.language" :dir="words.language === 'ar' ? 'rtl' : 'ltr'">
        <p v-for="(line, index) in words.text.split('\n').filter(Boolean)" :key="index">{{ line }}</p>
        <footer>{{ isolateFigures(word('wordsBy', { at: formatDateTime(words.writtenAt, locale) })) }}</footer>
      </blockquote>
      <p v-else-if="words?.none" class="frame__none">{{ word('noWords') }}</p>
      <FactList :facts="facts" />
    </CenterRegion>
    <SaidLines v-if="open.length > 0" :said="open" :title="word('open')" />
    <CenterRegion v-if="steps.length > 0" :title="word('stepsTitle')" :subtitle="word('stepsNote')"><RowList :rows="steps" /></CenterRegion>
    <CenterRegion :title="word('law')" :subtitle="word('lawNote')" :is-empty="() => law.length === 0" :empty="word('noPlaces')">
      <div class="frame__law"><LawCard v-for="[country, standing] in law" :key="country" :standing="standing" :title="countryName(country, locale)" /></div>
    </CenterRegion>
  </div>
</template>

<style scoped>
.frame { display: grid; grid-template-columns: minmax(0, 1fr); gap: 28px; }
.frame__law { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 18rem), 1fr)); align-items: start; gap: 14px; }
.frame__words { margin: 0 0 14px; padding: 14px 18px; background: var(--surface-sunken); border-radius: var(--radius-lg); }
.frame__words p { margin: 0 0 8px; max-width: 75ch; font-size: 14.5px; line-height: 1.8; color: var(--text); }
.frame__words footer, .frame__none { font-size: 13px; line-height: 1.7; color: var(--text-muted); }
</style>
