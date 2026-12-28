<script setup>
/* The files that explain what related parties charge one another, and which of them nobody approved. */
import { computed } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { usePricingActs } from '../../components/legal/crossBorder/usePricingActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { formatDateRange } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { PRICING_TONES, measured } from '../../lib/crossBorder.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('tax.prepare_calculations'));

const { entityId } = useLegalEntity();
const { period } = useFilingPeriod();
const list = useEntityResource((entity, signal) => api.workpapers(entity, { from: period.value.from, to: period.value.to }, signal), () => period.value.key);
/* A version that was replaced is reached from the one that replaced it. */
const rows = computed(() => (list.data.value?.data ?? []).filter((row) => row.state !== 'superseded'));
const meta = computed(() => list.data.value?.meta ?? null);

const dialog = useDialog(() => list.load());
const { opening } = dialog;
const acts = usePricingActs(dialog, entityId);

const columns = computed(() => [
    { key: 'what', label: t('legal.crossBorder.pricing.categoryLabel'), primary: true, width: '32%' },
    { key: 'period', label: t('legal.crossBorder.pricing.period') },
    { key: 'method', label: t('legal.crossBorder.pricing.methodLabel') },
    { key: 'result', label: t('legal.crossBorder.pricing.result') },
    { key: 'state', label: t('legal.shared.standing') },
]);
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity period>
    <CrossBorderTabs />

    <ResourceState :resource="list" :rows="5">
      <LeadFigure :label="t('legal.crossBorder.pricing.lead')" :metric="counted(rows.filter((row) => row.state === 'draft').length)" kind="count">
        <p class="scope">{{ isolateFigures(tn('legal.crossBorder.pricing.outOf', rows.length)) }}</p>
        <p class="scope">{{ inLocale(meta, 'note', locale) }}</p>
        <template #answer>
          <UiButton v-if="mayWrite && rows.length > 0" class="draft" size="sm" :loading="opening === 'draft'" @click="acts.draft(period)">{{ t('legal.crossBorder.pricing.draft') }}</UiButton>
        </template>
      </LeadFigure>

      <PageSection :title="t('legal.crossBorder.pricing.list')" :framed="rows.length > 0">
        <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" :row-to="(row) => `/legal/cross-border/transfer-pricing/${row.id}`">
          <template #cell-what="{ row }">
            <router-link :to="`/legal/cross-border/transfer-pricing/${row.id}`" class="name" @click.stop><bdi>{{ row.arrangement?.title ?? t(`legal.crossBorder.pricing.category.${row.category}`) }}</bdi></router-link>
            <span class="under"><bdi>{{ row.party?.name ?? t('legal.crossBorder.party.withheld') }}</bdi></span>
          </template>
          <template #cell-period="{ row }">{{ formatDateRange(row.period_from, row.period_to, locale) }}</template>
          <template #cell-method="{ row }">
            <template v-if="row.method">{{ t(`legal.crossBorder.pricing.method.${row.method}`) }}</template>
            <span v-else class="under">{{ t('legal.crossBorder.pricing.notStated') }}</span>
          </template>
          <template #cell-result="{ row }">
            <template v-if="row.tested_result">{{ isolateFigures(measured(row.tested_result, row.range_unit)) }}</template>
            <span v-else class="under">{{ t('legal.crossBorder.pricing.notStated') }}</span>
          </template>
          <template #cell-state="{ row }">
            <div>
              <StatusChip :tone="PRICING_TONES[row.state]" :label="t(`legal.crossBorder.pricing.state.${row.state}`)" />
              <span class="under">{{ isolateFigures(t('legal.crossBorder.pricing.version', { n: row.version })) }}</span>
            </div>
          </template>
        </DataTable>
        <NothingYet v-else :text="t('legal.crossBorder.pricing.none')">
          <UiButton v-if="mayWrite" size="sm" :loading="opening === 'draft'" @click="acts.draft(period)">{{ t('legal.crossBorder.pricing.draft') }}</UiButton>
        </NothingYet>
      </PageSection>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
.draft { margin-block-start: var(--space-3); }
.name { color: var(--text); font-weight: 500; text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
</style>
