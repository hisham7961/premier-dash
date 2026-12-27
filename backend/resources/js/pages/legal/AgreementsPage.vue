<script setup>
/*
 * Loans, shared costs, fees, royalties and dividends between related parties, and what each still
 * lacks to stand behind it.
 */
import { computed } from 'vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import EachCompany from '../../components/legal/EachCompany.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useLegalEntity } from '../../composables/useLegalScope.js';
import { useLegalList } from '../../composables/useLegalList.js';
import { useAgreementActs } from '../../components/legal/crossBorder/useAgreementActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { companyOf, underItsCompany, withCompany } from '../../lib/everyCompany.js';
import { counted } from '../../lib/legalRisk.js';
import { formatList } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { periodText } from '../../lib/records.js';
import { agreementName, termFacts } from '../../lib/agreements.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_obligations'));

const { entity, entityId } = useLegalEntity();
const register = useLegalList((whose, params, signal) => api.agreements(whose, params, signal), [], ['form'], { several: true });
const { resource: list, rows, meta, every } = register;
const page = (row) => ({ path: `/legal/cross-border/agreements/${row.id}`, query: underItsCompany(row, every.value) });
const each = computed(() => [
    { key: 'to_review', label: t('legal.crossBorder.agreement.lead'), tone: 'warning' },
    { key: 'count', label: t('legal.crossBorder.agreement.list') },
]);

const dialog = useDialog(() => list.load());
const { opening } = dialog;
const acts = useAgreementActs(dialog, entityId);

const columns = computed(() => withCompany([
    { key: 'title', label: t('legal.crossBorder.agreement.name'), primary: true, width: '30%' },
    { key: 'party', label: t('legal.crossBorder.agreement.party') },
    { key: 'terms', label: t('legal.crossBorder.agreement.sideLabel') },
    { key: 'status', label: t('legal.crossBorder.agreement.standing') },
], every.value, t('legal.frame.company')));
const lacking = (row) => formatList(row.missing.map((purpose) => t(`legal.crossBorder.agreement.purpose.${purpose}`)), locale.value);
const nameOf = (party) => (party === null ? t('legal.crossBorder.agreement.nobody') : party.name ?? t('legal.crossBorder.party.withheld'));

const notes = computed(() => [
    meta.value.names_withheld ? t('legal.shared.namesWithheld') : null,
    meta.value.amounts_withheld ? t('legal.shared.amountsWithheld') : null,
    inLocale(meta.value, 'note', locale.value),
].filter(Boolean));
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity several :follows="['form']">
    <CrossBorderTabs />

    <ResourceState :resource="list" :rows="5">
      <EachCompany v-if="every" :meta="meta" :address="register.address" :figures="each" />
      <LeadFigure v-else :label="t('legal.crossBorder.agreement.lead')" :metric="counted(meta.to_review)" kind="count">
        <p class="scope">{{ isolateFigures(tn('legal.crossBorder.agreement.outOf', rows.length)) }}</p>
        <template #answer>
          <UiButton v-if="mayWrite && rows.length > 0" class="record" size="sm" :loading="opening === 'record'" @click="acts.record(entity?.functional_currency)">{{ t('legal.crossBorder.agreement.record') }}</UiButton>
        </template>
      </LeadFigure>

      <PageSection :title="t('legal.crossBorder.agreement.list')" :framed="rows.length > 0">
        <DataTable v-if="rows.length > 0" :columns="columns" :rows="rows" :row-to="page">
          <template #cell-company="{ row }"><bdi>{{ companyOf(row, locale) }}</bdi></template>
          <template #cell-title="{ row }">
            <router-link :to="page(row)" class="name" @click.stop><bdi>{{ agreementName(row, t) }}</bdi></router-link>
            <span v-if="!row.title_withheld" class="under">{{ t(`legal.crossBorder.agreement.kind.${row.kind}`) }}</span>
          </template>
          <template #cell-party="{ row }">
            <div>
              <bdi>{{ nameOf(row.party) }}</bdi>
              <span class="under">{{ isolateFigures(periodText(row, { t, locale })) }}</span>
            </div>
          </template>
          <template #cell-terms="{ row }">
            <div>
              {{ t(`legal.crossBorder.agreement.side.${row.our_side}`) }}
              <span v-for="term in termFacts(row, { t, locale }).slice(0, 2)" :key="term.key" class="under">{{ isolateFigures(term.value) }}</span>
            </div>
          </template>
          <template #cell-status="{ row }">
            <div>
              <StatusChip :tone="row.status === 'documented' ? 'positive' : 'warning'" :label="t(`legal.crossBorder.agreement.status.${row.status}`)" />
              <span v-if="row.missing.length > 0" class="under">{{ lacking(row) }}</span>
            </div>
          </template>
        </DataTable>
        <NothingYet v-else :text="t('legal.crossBorder.agreement.none')">
          <UiButton v-if="mayWrite && !every" size="sm" :loading="opening === 'record'" @click="acts.record(entity?.functional_currency)">{{ t('legal.crossBorder.agreement.record') }}</UiButton>
        </NothingYet>
        <TablePager v-if="meta.last_page > 1" :meta="meta" @page="register.set({ page: $event })" @per-page="register.set({ per_page: $event })" />
      </PageSection>
      <ListNotes :notes="notes" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0; }
.record { margin-block-start: var(--space-3); }
.name { color: var(--text); font-weight: 500; text-decoration: none; }
.name:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
</style>
