<script setup>
/* The budgets of a company: what waits for a second person, what is being written, what holds, and those that have no version yet. */
import { computed } from 'vue';
import { useRouter } from 'vue-router';
import ApprovalsLink from '../../../components/enterprise/ApprovalsLink.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import MoneyText from '../../../components/MoneyText.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import UiButton from '../../../components/UiButton.vue';
import { heapsOf, usePlanningWords } from '../../../lib/enterprise/planning.js';
import { useBudgetForms } from './useBudgetForms.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';

const router = useRouter();
const { word, say, entity, toneOf, signed, titled, amount, span, inWords } = usePlanningWords();
const api = useEnterpriseApi();
const answer = useEnterpriseResource((ask) => ask('/budgets'));
const meta = computed(() => answer.data.value?.meta ?? {});
const years = (one) => span([one.starts_on, one.ends_on].map((day) => day.slice(0, 7)));
const lines = computed(() => (answer.data.value?.data ?? []).map((one) => ({
    key: one.id, one, name: titled(one), to: { path: `/enterprise/budgets/${one.id}`, query: entity.value }, state: say(one.state.title), tone: toneOf(one), quote: one.why,
    about: [years(one), word('version', { n: one.number }), ...signed(one), one.holds && one.holds.id !== one.id ? word('holdsNow', { n: one.holds.number, amount: amount(one.holds.total, one) }) : null],
})));
const byHand = computed(() => (meta.value.by_hand ?? []).map((one) => ({ key: one.key, one, name: titled(one), about: [say(one.period_type.title), word('byHandSince', { from: years({ ...one, ends_on: one.starts_on }) })] })));

const dialog = useDialog(answer.load);
const { write, revise } = useBudgetForms(dialog, api, ({ data }) => router.push({ path: `/enterprise/budgets/${data.id}`, query: entity.value }));
</script>

<template>
  <EnterprisePage :title="word('pages.budgets')" :subtitle="word('subtitle')">
    <template v-if="meta.may_plan" #actions><UiButton :disabled="dialog.opening.value !== null" @click="write">{{ word('write') }}</UiButton></template>
    <ResourceState :resource="answer" :rows="5">
      <NothingYet v-if="lines.length + byHand.length === 0" :text="word('none')">{{ word('noneMeans') }}</NothingYet>
      <PageSection v-for="group in heapsOf(lines)" :key="group.key" :title="group.rows[0].state">
        <RowList :rows="group.rows">
          <template #aside="{ row }"><MoneyText :value="row.one.total" :currency="row.one.currency" :decimals="row.one.decimals" tone="neutral" /></template>
        </RowList>
        <ApprovalsLink v-if="group.key === 'asked'" />
      </PageSection>
      <PageSection v-if="byHand.length" :title="word('byHand')" :subtitle="word('byHandMeans')">
        <RowList :rows="byHand">
          <template #aside="{ row }"><MoneyText :value="row.one.total" :currency="row.one.currency" :decimals="row.one.decimals" tone="neutral" /></template>
          <template #acts="{ row }"><UiButton v-if="meta.may_plan" size="sm" variant="secondary" :aria-label="`${word('revise')}: ${inWords(row.one.figure)}`" @click="revise(row.one.about)">{{ word('revise') }}</UiButton></template>
        </RowList>
      </PageSection>
      <p v-if="meta.not_yours" class="quiet">{{ word('notYours', { n: meta.not_yours }) }}</p>
      <OpenableLink :to="{ path: '/enterprise/treasury', query: { view: 'treasury.plan', ...entity } }">{{ word('openPlan') }}</OpenableLink>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.quiet { margin: 0; color: var(--text-muted); font-size: var(--type-1); }
</style>
