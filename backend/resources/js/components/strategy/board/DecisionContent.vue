<script setup>
/*
 * One version of a question, as it is weighed. The options come first, beside each other; then the choice and why, with how
 * far the question reaches; then what the answer rests on: what is assumed and what counts for how much.
 */
import { computed, ref } from 'vue';
import CenterRegion from '../CenterRegion.vue';
import EvidenceDialog from '../EvidenceDialog.vue';
import FactList from '../../legal/FactList.vue';
import NothingYet from '../../legal/NothingYet.vue';
import OptionsBeside from './OptionsBeside.vue';
import RowList from '../../legal/RowList.vue';
import SaidLines from '../SaidLines.vue';
import UiButton from '../../UiButton.vue';
import { amountOf, optionName, sharesOf } from '../../../lib/strategy/board.js';
import { daysOf, sentenceOf, shareOf } from '../../../lib/strategy/words.js';
import { formatDate } from '../../../lib/format.js';
import { formatPercent } from '../../../lib/money.js';
import { isolateFigures } from '../../figureText.js';
import { saidIn } from '../../../lib/bilingual.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    version: { type: Object, default: null },
    /** Where what it rests on is read, for the version that stands now. */
    evidence: { type: String, default: null },
    material: { type: Object, default: null },
    mayWrite: { type: Boolean, default: false },
});
const emit = defineEmits(['ask']);

const { t, locale } = useI18n();
const word = (key, values) => t(`strategy.board.version.${key}`, values);
const rests = ref(null);
const isHidden = computed(() => props.version?.options.some((one) => one.money_withheld) ?? false);
/** What somebody may not see they do not write over: the server refuses it, and no button offers it. */
const writes = computed(() => props.mayWrite && !isHidden.value);

const nameOf = (list, key) => props.material?.options(list).find(({ value }) => value === key)?.label ?? null;
const reach = computed(() => [{ key: 'question', label: word('question'), value: props.version.question }, { key: 'scope', label: word('scope'), value: props.version.scope }, { key: 'baseline', label: word('baseline'), value: props.version.baseline }]);
const assumed = computed(() => (props.version.assumptions ?? []).map((one) => ({
    key: one.key, name: one.text, about: [one.source ? word('source', { what: `\u2068${one.source}\u2069` }) : one.basis === 'assumed' ? word('noSource') : null], state: t(`strategy.parts.project.bases.${one.basis}`), tone: one.basis === 'assumed' ? 'warning' : 'neutral',
})));
const weighs = computed(() => {
    const own = props.version.weights ?? {};
    const shares = sharesOf(own);

    return Object.keys(own).map((key) => ({ key, label: t(`strategy.board.criteria.${key}`), value: shareOf(shares[key], locale.value), sentence: true }));
});
const chosen = computed(() => {
    const { measure } = props.version;
    const tolerated = measure ? formatPercent(measure.tolerance, { locale: locale.value, decimals: Number(measure.tolerance) % 1 === 0 ? 0 : 2 }) : null;
    const before = measure?.before;

    return [
        { key: 'chosen', label: word('chosen'), value: optionName(props.version, props.version.chosen) },
        { key: 'because', label: word('because'), value: props.version.because },
        { key: 'who', label: word('responsible'), value: props.version.responsible?.name },
        { key: 'until', label: word('holdsUntil'), value: props.version.holds_until ? formatDate(props.version.holds_until, locale.value) : null, sentence: true },
        {
            key: 'measure', label: word('measure'), sentence: true,
            value: measure ? word(measure.higher_is_better ? 'atLeast' : 'atMost', { what: `\u2068${saidIn(measure.name, locale.value)}\u2069`, amount: amountOf(measure.expected, measure, locale.value), days: daysOf({ start: measure.from, end: measure.to }, locale.value) }) : props.version.measure_withheld ? t('strategy.board.notOpen') : null,
            note: measure ? [word('tolerance', { percent: tolerated }), before ? (before.value === null ? sentenceOf(before.why_none, locale.value) ?? word('beforeUnknown') : word('before', { amount: amountOf(before.value, measure, locale.value), days: daysOf({ start: before.from, end: before.to }, locale.value) })) : null].filter(Boolean).join(' ') : null,
        },
    ];
});
const isChosen = computed(() => chosen.value.some(({ value }) => value));
</script>

<template>
  <CenterRegion v-if="!version" :title="word('options')">
    <NothingYet :text="word('nothingWritten')"><UiButton v-if="mayWrite" size="sm" variant="primary" @click="emit('ask', 'option')">{{ t('strategy.board.form.optionAdd') }}</UiButton></NothingYet>
  </CenterRegion>
  <template v-else>
    <SaidLines v-if="version.void_because?.said.length > 0" tone="danger" :title="word('void')" :said="version.void_because.said" />
    <CenterRegion :title="word('options')" :subtitle="word('optionsNote')">
      <template v-if="writes" #actions><UiButton size="sm" @click="emit('ask', 'option')">{{ t('strategy.board.form.optionAdd') }}</UiButton></template>
      <OptionsBeside :version="version" :name-of="nameOf" :may-write="writes" :sees-money="material?.seesMoney.value === true" @ask="(...about) => emit('ask', ...about)" />
      <p v-if="isHidden && mayWrite" class="note">{{ word('hidden') }}</p>
    </CenterRegion>
    <div class="pair">
      <CenterRegion :title="word('choice')">
        <template v-if="writes" #actions><UiButton size="sm" :aria-label="t('strategy.board.options.of', { act: word(isChosen ? 'change' : 'choose'), what: word('choice') })" @click="emit('ask', 'choice')">{{ word(isChosen ? 'change' : 'choose') }}</UiButton></template>
        <FactList v-if="isChosen" :facts="chosen" />
        <NothingYet v-else :text="word('notChosen')" />
      </CenterRegion>
      <CenterRegion :title="word('reach')">
        <template #actions>
          <UiButton v-if="evidence" size="sm" variant="ghost" @click="rests = evidence">{{ word('evidence') }}</UiButton>
          <UiButton v-if="writes" size="sm" :aria-label="t('strategy.board.options.of', { act: word('change'), what: word('question') })" @click="emit('ask', 'wording')">{{ word('change') }}</UiButton>
        </template>
        <FactList :facts="reach" />
        <p v-if="!version.scope || !version.baseline" class="note">{{ word(version.scope ? 'noBaseline' : version.baseline ? 'noScope' : 'noReach') }}</p>
      </CenterRegion>
    </div>
    <div class="pair">
      <CenterRegion :title="word('assumptions')" :subtitle="word('assumptionsNote')">
        <template v-if="writes" #actions><UiButton size="sm" :aria-label="t('strategy.board.options.of', { act: word(assumed.length > 0 ? 'change' : 'write'), what: word('assumptions') })" @click="emit('ask', 'assumptions')">{{ word(assumed.length > 0 ? 'change' : 'write') }}</UiButton></template>
        <RowList v-if="assumed.length > 0" :rows="assumed" />
        <NothingYet v-else :text="word('noAssumptions')" />
      </CenterRegion>
      <CenterRegion :title="word('weights')">
        <template v-if="writes && material?.criteria.value.length > 0" #actions><UiButton size="sm" :aria-label="t('strategy.board.options.of', { act: word('change'), what: word('weights') })" @click="emit('ask', 'weights')">{{ word('change') }}</UiButton></template>
        <p v-if="weighs.length === 0" class="note">{{ word('usualWeights') }}</p>
        <template v-else><FactList :facts="weighs" /><p class="note">{{ isolateFigures(word('weightsBecause')) }} <bdi>{{ version.weights_because }}</bdi></p></template>
      </CenterRegion>
    </div>
  </template>
  <EvidenceDialog :path="rests" :what="version?.question" @close="rests = null" />
</template>

<style scoped>
.pair { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 24rem), 1fr)); gap: var(--space-4); }
.note { margin: var(--space-2) 0 0; max-width: 46rem; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
</style>
