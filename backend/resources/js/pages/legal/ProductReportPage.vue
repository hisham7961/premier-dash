<script setup>
/*
 * One report that a product hurt somebody.
 *
 * What identifies the person is drawn only for a reader the server gave it to. Everybody else is told
 * that it exists and what it would take to read it.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import FactList from '../../components/legal/FactList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import RecordState from '../../components/legal/RecordState.vue';
import StandingLead from '../../components/legal/StandingLead.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { formatDate } from '../../lib/format.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { recallTone, reportTone, severityTone } from '../../lib/legalProducts.js';
import { useI18n } from '../../i18n/index.js';
import { useTerminologyStore } from '../../stores/terminology.js';

const { t, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();
const auth = useAuthStore();
const route = useRoute();
const id = computed(() => Number(route.params.report));

const resource = useCompanyResource((signal) => api.report(id.value, signal), () => id.value);
const report = computed(() => resource.data.value?.data ?? null);
const dialog = useDialog(() => resource.load());
const { opening } = dialog;
const acts = useCaseActs(dialog);

const mayMove = computed(() => auth.can('legal.manage_obligations') && auth.can('legal.view_adverse_events') && report.value?.may_move_to.length > 0);
const mayOpen = computed(() => auth.can('legal.manage_obligations'));

const date = (value) => (value ? formatDate(value, locale.value) : t('legal.shared.notRecorded'));
const facts = computed(() => [
    { key: 'product', label: terminology.term('product', t('legal.products.product')), value: report.value.product },
    { key: 'market', label: t('legal.products.market'), value: inLocale(report.value, 'market', locale.value) ?? t('legal.shared.notRecorded') },
    { key: 'batch', label: t('legal.products.one.batch'), value: report.value.batch ?? t('legal.shared.notRecorded') },
    { key: 'source', label: t('legal.products.reports.source'), value: t(`legal.products.reports.kindOfSource.${report.value.source}`) },
    { key: 'reported', label: t('legal.products.reports.reported'), value: date(report.value.reported_on) },
    { key: 'occurred', label: t('legal.products.reports.occurred'), value: date(report.value.occurred_on) },
]);

const PERSONAL = { narrative: 'narrative', patient_description: 'patient', reporter_name: 'reporterName', reporter_contact: 'reporterContact', assessment: 'assessment' };
const person = computed(() => Object.entries(PERSONAL).map(([key, name]) => ({
    key, label: t(`legal.products.reports.${name}`), value: report.value.personal[key] ?? t('legal.shared.notRecorded'),
})));

const move = () => dialog.ask({
    title: t('legal.products.reports.move'),
    fields: [
        { key: 'state', type: 'choice', label: t('legal.products.reports.moveTo'), options: report.value.may_move_to.map((value) => ({ value, label: t(`legal.products.reports.state.${value}`) })), required: true, wide: true },
        { key: 'assessment', type: 'long', label: t('legal.products.reports.assessment'), hint: t('legal.products.reports.assessmentHint'), when: ({ state }) => ['assessed', 'closed'].includes(state) },
    ],
    held: { assessment: report.value.personal.assessment },
    send: (body) => api.moveReport(id.value, body),
});
</script>

<template>
  <LegalPage :title="report ? t('legal.products.reports.one', { reference: asWritten(report.reference) }) : t('legal.products.tabs.reports')" :subtitle="t('legal.products.reports.subtitle')">
    <template v-if="report" #actions>
      <UiButton v-if="mayOpen" :loading="opening === 'recall'" @click="acts.openRecall({ product: { id: report.product_id, name: report.product }, report })">{{ t('legal.products.recalls.add') }}</UiButton>
      <UiButton v-if="mayMove" variant="primary" @click="move">{{ t('legal.products.reports.move') }}</UiButton>
    </template>

    <ProductTabs />

    <RecordState :resource="resource" :title="t('legal.products.reports.missing')" :body="t('legal.products.reports.missingWhy')">
      <StandingLead :label="t('legal.shared.status')" :standing="t(`legal.products.reports.state.${report.state}`)" :tone="reportTone(report.state)">
        <template #answer>
          <StatusChip class="severity" :tone="severityTone(report.severity)" :label="t(`legal.products.reports.howSerious.${report.severity}`)" />
        </template>
        <FactList :facts="facts" />
      </StandingLead>

      <PageSection :title="t('legal.products.reports.person')">
        <NothingYet v-if="report.personal_withheld" :text="t('legal.products.reports.personWithheld')" />
        <div v-else class="person"><FactList :facts="person" /></div>
      </PageSection>

      <PageSection v-if="report.recalls.length > 0" :title="t('legal.products.reports.recallsFrom')">
        <ul class="cases">
          <li v-for="recall in report.recalls" :key="recall.id">
            <router-link :to="`/legal/products/recalls/${recall.id}`" class="num">{{ recall.reference }}</router-link>
            <StatusChip :tone="recallTone(recall.state)" :label="t(`legal.products.recalls.state.${recall.state}`)" />
          </li>
        </ul>
      </PageSection>
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.severity { margin-block-start: 12px; }
.person { padding: 6px 16px; background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius-lg); }
.cases { display: grid; gap: 8px; margin: 0; padding: 0; list-style: none; }
.cases li { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; }
.cases a { font-weight: 600; color: var(--brand-ink); }
</style>
