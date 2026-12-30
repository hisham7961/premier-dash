<script setup>
/* The files that explain what related parties charge one another, and which of them nobody approved. */
import { computed } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import NoteLine from '../../components/ui/NoteLine.vue';
import ResourceState from '../../components/ResourceState.vue';
import ResultInRange from '../../components/legal/crossBorder/ResultInRange.vue';
import Sheet from '../../components/layout/Sheet.vue';
import SheetPart from '../../components/layout/SheetPart.vue';
import StatusChip from '../../components/StatusChip.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { usePricingActs } from '../../components/legal/crossBorder/usePricingActs.js';
import { onSignal } from '../../lib/signal.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { formatDate, formatDateRange } from '../../lib/format.js';
import { asWritten, comma, inLocale } from '../../lib/bilingual.js';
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

const named = (row) => row.arrangement?.title ?? t(`legal.crossBorder.pricing.category.${row.category}`);
const party = (row) => row.party?.name ?? t('legal.crossBorder.party.withheld');
const drafts = computed(() => rows.value.filter(({ state }) => state === 'draft'));
/** The drawing shows the files nobody approved, and where every one is approved it shows those. */
const drawn = computed(() => (drafts.value.length > 0 ? drafts.value : rows.value).slice(0, 4));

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
      <LeadArea v-if="rows.length > 0" :label="t('legal.crossBorder.pricing.lead')" :metric="counted(drafts.length)" kind="count" :finding="tn('legal.crossBorder.pricing.outOf', rows.length)">
        <ul class="ranges">
          <li v-for="row in drawn" :key="row.id">
            <p class="ranges__what"><span><bdi>{{ named(row) }}</bdi>{{ comma(locale) }}<bdi>{{ party(row) }}</bdi></span> <b v-if="row.tested_result">{{ isolateFigures(measured(row.tested_result, row.range_unit)) }}</b></p>
            <ResultInRange :file="row" :small="drawn.length > 1" />
          </li>
        </ul>
        <template #beside="{ grips }">
          <Tile v-if="drafts.length > 0" class="fills" v-bind="onSignal(mayWrite || auth.can('tax.review_calculations'))" :title="t('legal.crossBorder.pricing.state.draft')" :to="`/legal/cross-border/transfer-pricing/${drafts[0].id}`" :grips="grips">
            <p class="large"><bdi>{{ party(drafts[0]) }}</bdi></p>
            <p class="says">{{ formatDateRange(drafts[0].period_from, drafts[0].period_to, locale) }}</p>
            <p v-if="drafts[0].drafted_by" class="says">{{ isolateFigures(t('legal.crossBorder.pricing.draftedBy', { who: asWritten(drafts[0].drafted_by), on: formatDate(drafts[0].drafted_at, locale) })) }}</p>
          </Tile>
          <Tile v-else :title="t('legal.crossBorder.pricing.state.approved')" hue="graphite" :grips="grips"><p class="large num">{{ rows.length }}</p></Tile>
        </template>
      </LeadArea>
      <NoteLine v-if="rows.length > 0" marked :notes="[inLocale(meta, 'note', locale)]" />

      <Sheet :title="t('legal.crossBorder.pricing.list')">
        <template #acts>
          <UiButton v-if="mayWrite && rows.length > 0" size="sm" :loading="opening === 'draft'" @click="acts.draft(period)">{{ t('legal.crossBorder.pricing.draft') }}</UiButton>
        </template>
        <SheetPart v-if="rows.length > 0" flush>
        <DataTable :columns="columns" :rows="rows" :row-to="(row) => `/legal/cross-border/transfer-pricing/${row.id}`">
          <template #cell-what="{ row }">
            <router-link :to="`/legal/cross-border/transfer-pricing/${row.id}`" class="name" @click.stop><bdi>{{ named(row) }}</bdi></router-link>
            <span class="under"><bdi>{{ party(row) }}</bdi></span>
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
        </SheetPart>
        <SheetPart v-else>
          <NothingYet :text="t('legal.crossBorder.pricing.none')">
            <UiButton v-if="mayWrite" size="sm" :loading="opening === 'draft'" @click="acts.draft(period)">{{ t('legal.crossBorder.pricing.draft') }}</UiButton>
          </NothingYet>
          <p class="basis">{{ inLocale(meta, 'note', locale) }}</p>
        </SheetPart>
      </Sheet>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.fills { flex: 1 1 auto; }
.ranges { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.ranges__what { display: flex; align-items: baseline; justify-content: space-between; gap: var(--space-3); margin: 0; font-size: var(--type-2); line-height: var(--leading-head); }
.ranges__what b { font-size: var(--figure-middle); font-weight: var(--weight-lead); }
.large { margin: 0; font-size: var(--figure-small); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.says, .basis { margin: var(--space-1) 0 0; font-size: var(--type-1); line-height: var(--leading-body); }
.basis { margin-block-start: var(--space-3); color: var(--text-2); }
.name { color: var(--text); font-weight: var(--weight-name); text-decoration: none; }
.name:hover { text-decoration: underline; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-2); }
</style>
