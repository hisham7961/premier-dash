<script setup>
/*
 * Reports that a product hurt somebody: how bad each was and how long it has waited, the worst that waits beside them, and under it
 * the list. It says that a report exists and where it stands, and nothing about the person.
 */
import { computed, ref } from 'vue';
import CaseList from '../../components/legal/products/CaseList.vue';
import DataTable from '../../components/DataTable.vue';
import HarmDays from '../../components/legal/products/HarmDays.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import NameCell from '../../components/legal/NameCell.vue';
import Register from '../../components/layout/Register.vue';
import StatusChip from '../../components/StatusChip.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useDialog } from '../../composables/useDialog.js';
import { formatDate } from '../../lib/format.js';
import { inLocale, inOneLine } from '../../lib/bilingual.js';
import { isolateFigures } from '../../components/figureText.js';
import { daysBetween } from '../../lib/legalDuty.js';
import { daysText, HARMS, reportTone, SERIOUS, severityTone } from '../../lib/legalProducts.js';
import { counted, today } from '../../lib/legalRisk.js';
import { useI18n } from '../../i18n/index.js';
import { useTerminologyStore } from '../../stores/terminology.js';

const { t, tn, locale } = useI18n();
const terminology = useTerminologyStore();
terminology.load();
const auth = useAuthStore();
const dialog = useDialog();
const { opening } = dialog;
const acts = useCaseActs(dialog);

const near = ref(null);
const isWaiting = ({ state }) => state !== 'closed';
const seriousness = (row) => t(`legal.products.reports.howSerious.${row.severity}`);
const standing = (row) => t(`legal.products.reports.state.${row.state}`);
const ago = (row) => isolateFigures(daysText(-daysBetween(row.reported_on, today()), { t, tn }));
/** What is known of a report besides its product, without a word for what nobody recorded. */
const about = (row) => inOneLine([inLocale(row, 'market', locale.value) ?? t('legal.products.reports.noMarket'), row.batch], locale.value);

/** What is counted of the rows is said only where all of them were sent. */
const facts = (rows, meta) => (meta.last_page === 1 ? [
    { key: 'serious', label: t('legal.products.reports.serious'), metric: counted(rows.filter(({ severity }) => SERIOUS.includes(severity)).length), kind: 'count' },
    { key: 'untouched', label: t('legal.products.reports.untouched'), metric: counted(rows.filter(({ state }) => state === 'recorded').length), kind: 'count' },
] : []);
/** The worst of those that wait, and of two that are as bad the one that came first. */
const worst = (rows) => rows.filter(isWaiting).sort((a, b) => HARMS.indexOf(a.severity) - HARMS.indexOf(b.severity) || a.reported_on.localeCompare(b.reported_on))[0] ?? null;
const first = (rows, meta) => (meta.last_page === 1 ? worst(rows) : null);

const columns = computed(() => [
    { key: 'product', label: terminology.term('product', t('legal.products.product')), primary: true, width: '44%' },
    { key: 'severity', label: t('legal.products.reports.severity'), sortable: true },
    { key: 'state', label: t('legal.shared.status') },
    { key: 'reported_on', label: t('legal.products.reports.reported'), sortable: true, nowrap: true },
]);
</script>

<template>
  <LegalPage :title="t('legal.products.tabs.reports')" :subtitle="t('legal.products.reports.subtitle')">
    <template v-if="auth.can('legal.manage_obligations')" #actions>
      <UiButton variant="primary" :loading="opening === 'report'" @click="acts.recordReport()">{{ t('legal.products.reports.add') }}</UiButton>
    </template>

    <CaseList v-slot="{ rows, meta, isOpen, setSort }" :label="t('legal.products.tabs.reports')" :load="api.reports" :none-open="t('legal.products.reports.noneOpen')" :none="t('legal.products.reports.none')">
      <LeadArea form="step" :label="t(isOpen ? 'legal.products.openReports' : 'legal.products.reports.all')" :metric="counted(meta.total)" kind="count" :facts="facts(rows, meta)">
        <HarmDays v-model:near="near" :rows="rows" :label="t('legal.products.reports.drawn')" />
        <template v-if="first(rows, meta)" #beside="{ grips }">
          <Tile
            v-for="one in [first(rows, meta)]" :key="one.id" :title="t('legal.products.reports.first')" :to="`/legal/products/reports/${one.id}`"
            :hue="SERIOUS.includes(one.severity) ? 'coral' : 'amber'" :grips="grips" :wide="12"
          >
            <div class="worst" @pointerenter="near = one.id" @pointerleave="near = null">
              <p class="worst__how">{{ seriousness(one) }}</p>
              <p class="worst__since"><b>{{ ago(one) }}</b> {{ standing(one) }}</p>
              <p class="worst__what"><b><bdi>{{ one.product }}</bdi></b> <span>{{ about(one) }}</span></p>
            </div>
          </Tile>
        </template>
      </LeadArea>

      <Register :label="t('legal.products.reports.all')" :noun="t('legal.products.reports.listed')" :held="null" opening="line">
        <DataTable :columns="columns" :rows="rows" :sort="meta.sort" :direction="meta.direction" :row-to="(row) => `/legal/products/reports/${row.id}`" @sort="setSort">
          <template #cell-product="{ row }"><NameCell :to="`/legal/products/reports/${row.id}`" :name="row.product" :under="[row.reference, about(row), t(`legal.products.reports.kindOfSource.${row.source}`)]" /></template>
          <template #cell-severity="{ row }"><StatusChip :tone="severityTone(row.severity)" :label="seriousness(row)" /></template>
          <template #cell-state="{ row }"><StatusChip :tone="reportTone(row.state)" :label="standing(row)" /></template>
          <template #cell-reported_on="{ row }"><span class="on">{{ formatDate(row.reported_on, locale) }}<small v-if="isWaiting(row)">{{ ago(row) }}</small></span></template>
        </DataTable>
      </Register>
    </CaseList>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
/* How bad and since when stand above, what it was at the foot, so that the block is held at both ends. */
.worst { display: flex; flex: 1; flex-direction: column; gap: var(--space-2); }
.worst p { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); overflow-wrap: anywhere; }
.worst .worst__how { font-size: var(--type-6); font-weight: var(--weight-lead); line-height: var(--leading-head); }
.worst__since b { margin-inline-end: var(--space-2); font-size: var(--type-4); font-weight: var(--weight-name); }
.worst .worst__what { display: grid; margin-block-start: auto; padding-block-start: var(--space-5); }
.worst__what b { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
.on { display: grid; }
.on small { font-size: var(--type-0); color: var(--text-2); }
</style>
