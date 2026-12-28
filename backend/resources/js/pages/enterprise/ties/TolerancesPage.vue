<script setup>
/* What difference may pass, up to where one person decides alone, and what waits for a second person. */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import PageSection from '../../../components/PageSection.vue';
import RequestCard from '../../../components/enterprise/ties/RequestCard.vue';
import ResourceState from '../../../components/ResourceState.vue';
import UiButton from '../../../components/UiButton.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { entityOf } from '../../../lib/enterprise/money.js';
import { formatDate } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useMoneyActs } from '../../../composables/useMoneyActs.js';

const { t, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const answer = useEnterpriseResource((ask) => ask('/cases/tolerances'));
const rules = computed(() => (answer.data.value?.data.rules ?? []).map((one) => ({ ...one, id: one.key })));
const requests = computed(() => answer.data.value?.data.requests ?? []);
const { dialog, propose, approve, refuse } = useMoneyActs(answer.load);
const columns = () => [{ key: 'title', label: word('kind'), primary: true }, { key: 'now', label: word('mayPass') }, { key: 'since', label: word('approvedBy') }, { key: 'act', label: '' }];
</script>

<template>
  <EnterprisePage :title="t('enterprise.ties.pages.tolerances')" :subtitle="word('tolerancesSubtitle')">
    <ResourceState :resource="answer" :rows="6">
      <PageSection v-if="requests.length > 0" :title="word('waiting')">
        <RequestCard v-for="one in requests" :key="one.id" :request="one" @approve="approve" @refuse="refuse">
          <ViewFigure v-if="one.amount" :metric="one.amount" signed />
          <OpenableLink v-if="one.case" :to="{ path: `/enterprise/cases/${one.case}`, query: entityOf(route) }">{{ word('openCase') }}</OpenableLink>
        </RequestCard>
      </PageSection>
      <DataTable :columns="columns()" :rows="rules" framed>
        <template #cell-title="{ row }">{{ sentenceOf(row.title, locale) }}</template>
        <template #cell-now="{ row }">
          <template v-if="row.now"><ViewFigure :metric="row.now.amount" /><template v-if="row.now.percent"> {{ word('orPercent', { percent: row.now.percent }) }}</template></template>
          <span v-else class="none">{{ word(row.key === 'by_hand' ? 'nobodyAlone' : 'smallestCoin') }}</span>
        </template>
        <template #cell-since="{ row }"><template v-if="row.now">{{ row.now.approved_by }}, {{ formatDate(row.now.since, locale) }}</template><span v-else-if="!row.proposed" class="none">{{ word('notSet') }}</span></template>
        <template #cell-act="{ row }"><span v-if="row.proposed" class="none">{{ word('waitsForOther') }}</span><UiButton v-else size="sm" variant="secondary" @click="propose(row)">{{ word('propose.act') }}</UiButton></template>
      </DataTable>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </EnterprisePage>
</template>

<style scoped>
.none { font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
