<script setup>
/*
 * The last time a whole version was tried out: whether it still covers what the version says now,
 * each case that came out wrong, and the rules nobody wrote a case for.
 */
import { computed } from 'vue';
import OpenableName from '../../OpenableName.vue';
import CaseRows from './CaseRows.vue';
import DotCount from '../../layout/DotCount.vue';
import Tile from '../../layout/Tile.vue';
import UiButton from '../../UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { formatDateTime, formatNumber } from '../../../lib/format.js';
import { isolateFigures } from '../../figureText.js';
import { useI18n } from '../../../i18n/index.js';

const props = defineProps({
    /** The run, or null where nobody tried it. */
    run: { type: Object, default: null },
    mayTry: { type: Boolean, default: false },
    busy: { type: Boolean, default: false },
    /** What the piece looks like where it stands: its grips and its width. */
    look: { type: Object, default: () => ({}) },
});
defineEmits(['again']);

const { t, tn, locale } = useI18n();
const n = (value) => formatNumber(value, { locale: locale.value });
const wrong = computed(() => (props.run?.results ?? [])
    .map((row) => ({ ...row, cases: row.cases.filter(({ passed }) => !passed) }))
    .filter(({ cases }) => cases.length > 0));
const all = computed(() => props.run.cases_passed + props.run.cases_failed);
const verdict = computed(() => (props.run.is_current ? props.run.verdict : 'outdated'));
/** Teal only where it covers what the version says now and all of it came out right. */
const hue = computed(() => (props.run ? { passed: 'teal', failed: 'coral', outdated: 'amber' }[verdict.value] ?? 'graphite' : 'graphite'));
</script>

<template>
  <Tile :hue="hue" :title="t('legal.law.triedOut')" v-bind="look">
    <template v-if="mayTry" #acts><UiButton size="sm" :loading="busy" @click="$emit('again')">{{ t(run ? 'legal.law.tryAgain' : 'legal.law.tryOut') }}</UiButton></template>
    <div v-if="run" class="tried">
      <p class="tried__says">{{ t(`legal.law.verdict.${verdict}`) }}</p>
      <DotCount v-if="all > 0" :count="run.cases_passed" :of="all" :lines="3" hue="chalk" />
      <p class="tried__of"><b>{{ isolateFigures(t('legal.source.comparedOf', { n: n(run.cases_passed), total: n(all) })) }}</b> {{ t('legal.law.casesRight') }}</p>
      <p v-if="run.rules_without_cases > 0">{{ t('legal.law.withoutCases') }}: <b>{{ n(run.rules_without_cases) }}</b></p>
      <p>{{ isolateFigures(t('legal.law.byOn', { name: asWritten(run.ran_by), date: formatDateTime(run.ran_at, locale) })) }}</p>
    </div>
    <p v-else class="tried">{{ t('legal.law.neverTried') }}</p>
    <div v-for="row in wrong" :key="row.rule_id" class="wrong">
      <h3>
        <OpenableName :to="{ name: 'legal.rule', params: { version: row.version_id } }"><bdi>{{ inLocale(row, 'title', locale) }}</bdi></OpenableName>
        <span>{{ tn('legal.law.casesWrong', row.cases.length) }}</span>
      </h3>
      <CaseRows :cases="row.cases" />
    </div>
    <template #foot><p class="tried">{{ t('legal.law.triedOutNote') }}</p></template>
  </Tile>
</template>

<style scoped>
.tried { display: grid; align-content: start; gap: var(--space-2); margin: 0; max-inline-size: 40rem; font-size: var(--type-1); line-height: var(--leading-body); }
.tried p { margin: 0; }
.tried .tried__says { font-size: var(--type-5); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.tried b { font-weight: var(--weight-name); }
.wrong { --table-ground: transparent; --table-inset: 0px; margin-block-start: var(--space-3); }
.wrong h3 { display: flex; flex-wrap: wrap; align-items: baseline; gap: var(--space-1) var(--space-2); margin: 0 0 var(--space-2); font-size: var(--type-1); line-height: var(--leading-body); }
.wrong a { color: inherit; text-decoration-line: underline; }
.wrong span { font-size: var(--type-1); font-weight: var(--weight-name); }
</style>
