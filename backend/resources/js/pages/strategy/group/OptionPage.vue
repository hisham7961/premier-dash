<script setup>
/*
 * One use of capital: what it takes and at worst, why, what the plan makes of it, and what it rests on. A step here
 * notes what was decided. It pays, reserves and moves nothing, and says so before the step that sounds like it.
 */
import { computed } from 'vue';
import CenterFigure from '../../../components/strategy/CenterFigure.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import EvidenceList from '../../../components/strategy/EvidenceList.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ProjectFigures from '../../../components/strategy/ProjectFigures.vue';
import RecordState from '../../../components/legal/RecordState.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { decimalsOf, formatDecimal } from '../../../lib/money.js';
import { formatDate, formatDateTime, formatFacts } from '../../../lib/format.js';
import { isAvailable } from '../../../lib/metric.js';
import { monthOf, toneOf } from '../../../lib/strategy/group.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useCapitalForms } from '../../../composables/useCapitalForms.js';
import { useI18n } from '../../../i18n/index.js';
import { useRecordId } from '../../../composables/useLegalScope.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const center = useStrategyApi();
const id = useRecordId('option');
const word = (key, values) => t(`strategy.group.option.${key}`, values);
const read = useStrategyResource((ask) => ask(`/capital-options/${id.value}`), { also: () => id.value });
const one = computed(() => read.data.value?.data ?? null);
const forms = useCapitalForms(() => read.load());
const writes = computed(() => auth.can('strategy.prepare'));

const ACTS = { asked: { main: true }, went_ahead: { main: true, reason: true, body: 'aheadBody' }, withdrawn: { reason: true }, turned_down: { reason: true, danger: true } };
const acts = computed(() => (writes.value ? one.value.next.map((key) => ({ key, label: word(`steps.${key}`), ...ACTS[key], body: ACTS[key].body ? word(ACTS[key].body) : undefined })) : []));
const act = (to, { reason }) => center.post(`/capital-options/${one.value.id}/state`, { to, version: one.value.version, ...(reason ? { because: reason } : {}) });

const about = computed(() => formatFacts([t(`strategy.group.acts.${one.value.act}`), t(`strategy.group.subjects.${one.value.subject}`)], locale.value));
const amount = (value) => (value ? `${formatDecimal(value, { decimals: decimalsOf(value), locale: locale.value })} ${one.value.stated.currency}` : null);
const facts = computed(() => [
    { key: 'country', label: word('country'), value: countryName(one.value.country, locale.value), sentence: true },
    { key: 'activity', label: word('activity'), value: inLocale(one.value.activity_named, 'name', locale.value) },
    { key: 'begins', label: word('begins'), value: monthOf(one.value.begins_in, locale.value), sentence: true },
    ...(one.value.stated ? [
        { key: 'low', label: word('low'), value: amount(one.value.stated.low) }, { key: 'high', label: word('high'), value: amount(one.value.stated.high) },
        { key: 'basis', label: word('basis'), value: t(`strategy.parts.project.bases.${one.value.stated.basis}`), sentence: true }, { key: 'source', label: word('source'), value: one.value.stated.source },
    ] : []),
    { key: 'written', label: word('written'), value: word('by', { by: asWritten(one.value.written_by ?? ''), day: formatDate(one.value.written_at, locale.value) }), sentence: true },
    { key: 'asked', label: word('asked'), value: one.value.asked_at ? formatDateTime(one.value.asked_at, locale.value) : null, sentence: true },
]);
const isWorse = computed(() => isAvailable(one.value.need_at_worst) && one.value.need_at_worst.value !== one.value.need.value);
</script>

<template>
  <RecordState page :resource="read" :title="word('missing')" :body="word('missingBody')">
    <StrategyPage v-if="one" :title="one.title" :subtitle="about">
      <template v-if="writes && one.may_be_written" #actions><UiButton :loading="forms.dialog.opening.value !== null" @click="forms.write(one)">{{ word('change') }}</UiButton></template>
      <div class="stands"><StatusChip :tone="toneOf(one.state)" :label="t(`strategy.group.states.${one.state}`)" /><p v-if="one.state_because"><bdi>{{ one.state_because }}</bdi></p></div>
      <DecisionBar :acts="acts" :act="act" @done="read.load()" />
      <div class="takes">
        <CenterFigure lead :label="word('need')" :figure="{ kind: 'money', metric: one.need }" />
        <CenterFigure v-if="isWorse" :label="word('needAtWorst')" :figure="{ kind: 'money', metric: one.need_at_worst }" />
      </div>
      <PageSection :title="word('because')"><p class="because"><bdi>{{ one.because }}</bdi></p><FactList :facts="facts" /></PageSection>
      <PageSection v-if="one.worked_out" :title="word('worked')"><ProjectFigures :figures="one.worked_out" :name="asWritten(one.title)" /></PageSection>
      <PageSection v-else :title="word('worked')"><NothingYet :text="word(one.stated ? 'onlyAmount' : 'notSaid')" /></PageSection>
      <PageSection :title="word('evidence')"><EvidenceList :evidence="one.evidence" /></PageSection>
      <LegalDialog :dialog="forms.dialog" />
    </StrategyPage>
  </RecordState>
</template>

<style scoped>
.stands { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-2) var(--space-3); }
.stands p { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
.takes { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 20rem), 1fr)); gap: var(--space-4) var(--space-5); align-items: end; }
.because { margin: 0 0 var(--space-2); max-width: 70ch; font-size: var(--type-2); line-height: var(--leading-read); color: var(--text); overflow-wrap: anywhere; }
</style>
