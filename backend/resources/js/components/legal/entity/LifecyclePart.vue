<script setup>
/*
 * A company from the decision to form it to the day it is struck off: the work under way, what
 * stands behind its existence, whose business passed to whom, and everything that happened.
 */
import { computed } from 'vue';
import CaseSection from './CaseSection.vue';
import ChangesSection from './ChangesSection.vue';
import Desk from '../Desk.vue';
import Paper from '../Paper.vue';
import RecordRows from './RecordRows.vue';
import ResourceState from '../../ResourceState.vue';
import StandingSection from '../governance/StandingSection.vue';
import TimelineSection from './TimelineSection.vue';
import UiButton from '../../UiButton.vue';
import OpenableLink from '../OpenableLink.vue';
import { amount, nameOf, textOf } from '../../../lib/entityWords.js';
import { entityRecord as api } from '../../../api/endpoints.js';
import { formatDate, formatList } from '../../../lib/format.js';
import { inLanguage, nameIn } from '../../../lib/legalRisk.js';
import { useAbout, useEntityRecord } from '../../../composables/useEntityRecord.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useDecisionActs } from '../../../composables/useDecisionActs.js';
import { useI18n } from '../../../i18n/index.js';
import { useLifecycleActs } from '../../../composables/useLifecycleActs.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const { company, may } = useEntityRecord();
const { dialog, open, promote, succeed, withdrawSuccession } = useLifecycleActs();
const { draft } = useDecisionActs();

const work = useAbout((entity, signal) => api.lifecycle(entity, signal));
const data = computed(() => work.data.value.data);
const plan = computed(() => work.data.value.meta.plans.find(({ kind }) => kind === (data.value.kind === 'planned' ? 'incorporation' : 'dissolution')));
const mayOpen = computed(() => may.write && data.value.status !== 'dissolved' && !data.value.cases.some(({ kind, state }) => kind === plan.value.kind && state === 'open'));

/** Registrations an authority still holds open. The steps left are in the list of steps already. */
const inTheWay = computed(() => (data.value.closing?.registrations ?? []).map((row) => [nameOf(row.kind_name, locale.value), nameIn(row.number)].filter(Boolean).join(' ')));
/** What a closing waits for is worth reading only while somebody is closing the company. */
const isClosing = computed(() => data.value.cases.some(({ kind, state }) => kind === 'dissolution' && state === 'open') || data.value.status === 'liquidating');

const successions = useAbout((entity, signal) => api.successions(entity, signal));
const passed = (standing) => (successions.data.value?.data ?? []).filter((row) => (row.withdrawn_at === null) === standing).map((row) => ({
    key: row.id, record: row,
    name: row.withheld ? t('legal.succession.companyWithheld') : nameOf(row.company, locale.value),
    about: t(`legal.succession.was.${row.side}`, { on: formatDate(row.effective_on, locale.value) }),
    state: nameOf(row.structure, locale.value), tone: 'neutral',
    facts: [
        { key: 'effect', label: t('legal.succession.effect'), value: textOf(row.effect, locale.value), sentence: true },
        { key: 'decision', label: t('legal.record.decision'), value: row.decision ? (row.decision.masked ? t('legal.decision.titleWithheld') : inLanguage(locale.value, row.decision.title, row.decision.title_ar)) : null },
        { key: 'paid', label: t('legal.succession.consideration'), value: row.consideration ? amount(row.consideration.amount, row.consideration.currency, locale.value) : null },
        { key: 'conditions', label: t('legal.succession.conditions'), value: row.conditions.length > 0 ? formatList(row.conditions, locale.value) : null },
        { key: 'why', label: t('legal.record.whyOver'), value: row.withdrawal_reason },
    ],
}));
</script>

<template>
  <ResourceState :resource="work" :rows="4">
    <CaseSection v-for="(one, at) in data.cases.filter(({ state }) => state === 'open')" :key="one.id" :one="one" :leads="at === 0" />

    <Paper v-if="data.formation" :title="t('legal.lifecycle.formation')" :subtitle="textOf(work.data.value.meta.note, locale)">
      <div class="forming">
        <p v-if="data.formation.ready" class="forming__says">{{ t('legal.lifecycle.readyToRegister') }}</p>
        <ul v-else class="forming__why"><li v-for="reason in data.formation.reasons" :key="reason.key">{{ textOf(reason, locale) }}</li></ul>
        <div v-if="may.write" class="forming__acts">
          <UiButton v-if="data.formation.ready" size="sm" variant="primary" :loading="dialog.opening.value === 'promote'" @click="promote(company, data.formation.proof)">{{ t('legal.lifecycle.promote.action') }}</UiButton>
          <UiButton v-else-if="data.formation.decision === null" size="sm" :loading="dialog.opening.value === 'draft'" @click="draft(['incorporation'])">{{ t('legal.lifecycle.writeDecision') }}</UiButton>
          <OpenableLink v-else class="forming__go" :to="{ name: 'legal.decision', params: { act: data.formation.decision.id }, query: { entity: company.id } }">{{ t('legal.decision.open') }}</OpenableLink>
        </div>
      </div>
    </Paper>

    <Paper v-if="mayOpen && plan.kind === 'incorporation'" :title="nameOf(plan, locale)" :subtitle="t('legal.lifecycle.open.incorporation')">
      <template #actions><UiButton size="sm" @click="open(plan)">{{ t('legal.lifecycle.open.action') }}</UiButton></template>
    </Paper>

    <Paper v-if="isClosing && inTheWay.length > 0" :title="t('legal.lifecycle.inTheWay')" :subtitle="t('legal.lifecycle.inTheWayBody')">
      <ul class="forming forming__why"><li v-for="one in inTheWay" :key="one">{{ one }}</li></ul>
    </Paper>
  </ResourceState>

  <Desk>
    <TimelineSection />
    <!-- What a planned company still needs to exist is said above, and it has no standing to change. -->
    <template v-if="company.kind !== 'planned'" #side>
      <StandingSection />

  <ResourceState v-if="company.kind !== 'planned'" :resource="successions" :rows="1">
    <RecordRows :title="t('legal.succession.title')" :subtitle="t('legal.succession.body')" :rows="passed(true)" :earlier="passed(false)" :empty="t('legal.succession.none')">
      <template v-if="may.write" #actions>
        <UiButton size="sm" :loading="dialog.opening.value === 'succeed'" @click="succeed(successions.data.value.meta.structures, () => draft(['reorganisation']))">{{ t('legal.succession.add') }}</UiButton>
      </template>
      <template v-if="may.write" #acts="{ row }">
        <UiButton size="sm" variant="ghost" @click="withdrawSuccession(row.record, row.name)">{{ t('legal.record.never.action') }}</UiButton>
      </template>
    </RecordRows>
  </ResourceState>
    </template>
  </Desk>

  <!-- An engagement opens what happened to a company, and not who wrote what in its record here. -->
  <ChangesSection v-if="!auth.isFromOutside" />

  <template v-if="work.data.value">
    <CaseSection v-for="one in data.cases.filter(({ state }) => state !== 'open')" :key="one.id" :one="one" />

    <!-- Few companies are ever closed, so the way to start on it comes last. -->
    <Paper v-if="mayOpen && plan.kind === 'dissolution'" :title="nameOf(plan, locale)" :subtitle="`${t('legal.lifecycle.open.dissolution')} ${textOf(work.data.value.meta.note, locale)}`">
      <template #actions><UiButton size="sm" @click="open(plan)">{{ t('legal.lifecycle.open.action') }}</UiButton></template>
    </Paper>
  </template>
</template>

<style scoped>
.forming { font-size: var(--type-1); line-height: var(--leading-body); }
.forming__says { margin: 0; color: var(--text); }
.forming__why { margin: 0; list-style: none; color: var(--text); }
.forming__why { padding: 0; }
.forming__acts { margin-block-start: var(--space-2); }
.forming__go { font-weight: var(--weight-word); color: var(--brand-ink); }
</style>
