<script setup>
/*
 * What a version is about: what is in the way stands first, then why the plan is made, what is given up for it and where it
 * reaches, beside what is still open; under them what the compliance center says of each place.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import FactList from '../../legal/FactList.vue';
import LawCard from '../LawCard.vue';
import ModelWords from '../ModelWords.vue';
import RefusalNote from '../../legal/RefusalNote.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import Tile from '../../layout/Tile.vue';
import TileGrid from '../../layout/TileGrid.vue';
import UiButton from '../../UiButton.vue';
import { countryName } from '../../../lib/countries.js';
import { formatDateTime, formatList } from '../../../lib/format.js';
import { STEP_TONES } from '../../../lib/strategy/plans.js';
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
    { key: 'summary', label: word('summary'), value: version.value.summary ? null : word('notWritten'), sentence: true },
    { key: 'because', label: word('because'), value: version.value.because },
    { key: 'trade', label: word('tradeOff'), value: version.value.trade_off },
    { key: 'question', label: word('question'), value: version.value.question?.question },
    { key: 'places', label: word('places'), value: list(version.value.countries.map((code) => countryName(code, locale.value))), sentence: true },
    { key: 'offers', label: word('offers'), value: list(version.value.offers.map((one) => sentenceOf(one, locale.value))) },
    { key: 'segments', label: word('segments'), value: list(version.value.segments.map((one) => sentenceOf(one, locale.value))) },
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
    <TileGrid>
      <Tile :title="word('title')" :wide="open.length > 0 ? 7 : 12">
        <template #acts>
          <UiButton v-if="auth.can('strategy.use_ai')" size="sm" :loading="busy" @click="putIntoWords">{{ word('words') }}</UiButton>
          <UiButton v-if="forms" size="sm" :loading="forms.dialog.opening.value === 'frame'" @click="forms.frame()">{{ word('change') }}</UiButton>
        </template>
        <RefusalNote :reasons="refusals" />
        <ModelWords v-if="words?.text" :words="words" :by="word('wordsBy', { at: formatDateTime(words.writtenAt, locale) })" />
        <p v-else-if="words?.none" class="frame__none">{{ word('noWords') }}</p>
        <FactList :facts="facts" />
      </Tile>
      <Tile v-if="open.length > 0" hue="violet" :title="word('open')" :wide="5"><SaidLines class="frame__open" :said="open" /></Tile>
      <Tile v-if="steps.length > 0" :title="word('stepsTitle')" :wide="12"><p class="frame__none">{{ word('stepsNote') }}</p><RowList :rows="steps" /></Tile>
    </TileGrid>
    <CenterRegion :title="word('law')" :subtitle="word('lawNote')" :is-empty="() => law.length === 0" :empty="word('noPlaces')">
      <div class="frame__law"><LawCard v-for="[country, standing] in law" :key="country" :standing="standing" :title="countryName(country, locale)" /></div>
    </CenterRegion>
  </div>
</template>

<style scoped>
.frame { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.frame__open { color: inherit; }
.frame__open.said { font-size: var(--type-2); }
.frame__open :deep(li + li) { padding-block-start: var(--space-1); }
.frame__law { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 22rem), 1fr)); align-items: start; gap: var(--space-6) var(--space-7); }
.frame__none { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
