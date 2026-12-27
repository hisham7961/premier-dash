<script setup>
/*
 * The last time a whole version was tried out: whether it still covers what the version says now,
 * each case that came out wrong, and the rules nobody wrote a case for.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import CaseRows from './CaseRows.vue';
import FactList from '../FactList.vue';
import PageSection from '../../PageSection.vue';
import StatusChip from '../../StatusChip.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { TRIAL_TONES } from '../../../lib/legalLaw.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The run, or null where nobody tried it. */
    run: { type: Object, default: null },
    mayTry: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
});
defineEmits(['again']);

const { t, tn, locale } = useI18n();
const n = (value) => formatNumber(value, { locale: locale.value });
const facts = computed(() => [
    { key: 'when', label: t('legal.law.triedBy'), sentence: true, value: t('legal.law.byOn', { name: asWritten(props.run.ran_by), date: formatDateTime(props.run.ran_at, locale.value) }) },
    { key: 'cases', label: t('legal.law.casesRight'), value: t('legal.source.comparedOf', { n: n(props.run.cases_passed), total: n(props.run.cases_passed + props.run.cases_failed) }) },
    { key: 'without', label: t('legal.law.withoutCases'), value: props.run.rules_without_cases > 0 ? n(props.run.rules_without_cases) : null },
]);
const wrong = computed(() => (props.run?.results ?? [])
    .map((row) => ({ ...row, cases: row.cases.filter(({ passed }) => !passed) }))
    .filter(({ cases }) => cases.length > 0));
const state = computed(() => (props.run.is_current
    ? { tone: TRIAL_TONES[props.run.verdict] ?? 'neutral', label: t(`legal.law.verdict.${props.run.verdict}`) }
    : { tone: 'warning', label: t('legal.law.verdict.outdated') }));
</script>

<template>
  <PageSection :title="t('legal.law.triedOut')" :subtitle="t('legal.law.triedOutNote')">
    <template v-if="mayTry" #actions><UiButton size="sm" :loading="busy" @click="$emit('again')">{{ t(run ? 'legal.law.tryAgain' : 'legal.law.tryOut') }}</UiButton></template>
    <div v-if="run" class="boxed">
      <p class="state"><StatusChip v-bind="state" /></p>
      <FactList :facts="facts" />
    </div>
    <p v-else class="none">{{ t('legal.law.neverTried') }}</p>
    <div v-for="row in wrong" :key="row.rule_id" class="wrong">
      <h3>
        <OpenableName :to="{ name: 'legal.rule', params: { version: row.version_id } }"><bdi>{{ inLocale(row, 'title', locale) }}</bdi></OpenableName>
        <span>{{ tn('legal.law.casesWrong', row.cases.length) }}</span>
      </h3>
      <CaseRows :cases="row.cases" />
    </div>
  </PageSection>
</template>

<style scoped>
.boxed { padding: var(--space-1) var(--space-4) var(--space-2); background: var(--surface); border-radius: var(--radius-lg); }
.state { margin: var(--space-2) 0 var(--space-1); }
.none { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.wrong { margin-block-start: var(--space-3); }
.wrong h3 { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.wrong a { color: var(--brand-ink); text-decoration-line: underline; }
.wrong span { font-size: var(--type-1); font-weight: 500; color: var(--text-muted); }
</style>
