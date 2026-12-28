<script setup>
/*
 * Who was declared to be related to this entity, what was done with them, and which of the owner's
 * entities may be read side by side.
 *
 * Every row was declared by a person. Two contacts with one name are not two halves of a group, so
 * nothing here is ever proposed from a name.
 */
import { computed } from 'vue';
import BoxedRegion from '../../components/legal/BoxedRegion.vue';
import CrossBorderTabs from '../../components/legal/crossBorder/CrossBorderTabs.vue';
import DataTable from '../../components/DataTable.vue';
import DatedRecords from '../../components/legal/DatedRecords.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadFigure from '../../components/LeadFigure.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LinkRows from '../../components/legal/crossBorder/LinkRows.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageSection from '../../components/PageSection.vue';
import ResourceState from '../../components/ResourceState.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import UiField from '../../components/UiField.vue';
import UiSelect from '../../components/UiSelect.vue';
import { crossBorder as api } from '../../api/endpoints.js';
import { useDialog } from '../../composables/useDialog.js';
import { useCompanyResource, useEntityResource, useFilingPeriod, useLegalEntity } from '../../composables/useLegalScope.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { usePartyActs } from '../../components/legal/crossBorder/usePartyActs.js';
import { useI18n } from '../../i18n/index.js';
import { useAuthStore } from '../../stores/auth.js';
import { isolateFigures } from '../../components/figureText.js';
import { counted } from '../../lib/legalRisk.js';
import { formatDate } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { FLOWS, asFigure, ofItsBooks, withoutBooks } from '../../lib/crossBorder.js';
import { unavailableText } from '../../lib/metric.js';
import { periodText, provenanceOf, provenanceTone } from '../../lib/records.js';

const { t, tn, locale } = useI18n();
const auth = useAuthStore();
const mayWrite = computed(() => auth.can('legal.manage_entities'));

const { entityId } = useLegalEntity();
const { period } = useFilingPeriod();
const span = () => ({ from: period.value.from, to: period.value.to });
const { query, params, setPage, setPerPage, setFilter } = useListQuery({
    defaults: { party: null, flow: null },
    onChange: () => done.load(),
});

const register = useEntityResource((entity, signal) => api.parties(entity, span(), signal), () => period.value.key);
const done = useEntityResource((entity, signal) => api.transactions(entity, { ...params(), ...span() }, signal), () => period.value.key);
const links = useCompanyResource((signal) => api.links(signal));

const parties = computed(() => register.data.value?.data ?? []);
const meta = computed(() => register.data.value?.meta ?? null);
const rows = computed(() => (done.data.value?.data ?? []).map((row) => ({ ...row, key: `${row.what}-${row.id}` })));
/* What was done with them is read from Odoo. Of a company that is not there it is not known, and is not nothing. */
const bookless = computed(() => withoutBooks(meta.value));

const dialog = useDialog(() => Promise.all([register.load(), done.load(), links.load()]));
const { opening } = dialog;
const acts = usePartyActs(dialog, entityId);

const nameOf = (party) => party.name ?? t('legal.crossBorder.party.withheld');
const open = computed(() => parties.value.filter((party) => !party.is_confirmed).length);

const named = computed(() => !meta.value?.names_withheld);

const columns = computed(() => [
    { key: 'name', label: t('legal.crossBorder.party.name'), primary: true, width: '32%' },
    { key: 'why', label: t('legal.crossBorder.party.why') },
    { key: 'done', label: t('legal.crossBorder.party.done') },
    { key: 'standing', label: t('legal.shared.standing') },
]);
const doneColumns = computed(() => [
    { key: 'document', label: t('legal.crossBorder.supply.document'), primary: true },
    { key: 'on', label: t('legal.shared.date'), nowrap: true },
    /* What this reader may not see is said once, below, and not in every row. */
    ...(named.value ? [{ key: 'party', label: t('legal.crossBorder.party.name') }] : []),
    { key: 'flow', label: t('legal.crossBorder.party.kind') },
    ...(done.data.value?.meta.amounts_withheld ? [] : [{ key: 'amount', label: t('legal.crossBorder.supply.amount'), numeric: true, nowrap: true }]),
]);

const whose = computed(() => [
    { value: '', label: t('legal.crossBorder.party.everybody') },
    ...parties.value.map((party) => ({ value: party.id, label: nameOf(party) })),
]);
const kinds = computed(() => [
    { value: '', label: t('legal.crossBorder.party.everything') },
    ...FLOWS.map((value) => ({ value, label: t(`legal.crossBorder.flow.${value}`) })),
]);
const proposal = (row) => ({ ...row, says: nameOf(row), note: t(`legal.crossBorder.party.basis.${row.basis}`) });

const notes = computed(() => [
    ofItsBooks(done.data.value?.meta, { t, locale: locale.value }),
    done.data.value?.meta.names_withheld ? t('legal.shared.namesWithheld') : null,
    done.data.value?.meta.amounts_withheld ? t('legal.shared.amountsWithheld') : null,
].filter(Boolean));
</script>

<template>
  <LegalPage :title="t('legal.crossBorder.title')" :subtitle="t('legal.crossBorder.subtitle')" entity period>
    <CrossBorderTabs />

    <ResourceState :resource="register" :rows="5">
      <LeadFigure :label="t('legal.crossBorder.party.lead')" :metric="counted(parties.length)" kind="count">
        <p v-if="open > 0" class="scope">{{ isolateFigures(tn('legal.crossBorder.party.unconfirmed', open)) }}</p>
        <p class="scope">{{ inLocale(meta, 'note', locale) }}</p>
        <template #answer>
          <UiButton v-if="mayWrite && parties.length > 0" class="declare" size="sm" :loading="opening === 'party'" @click="acts.declare()">{{ t('legal.crossBorder.party.declare') }}</UiButton>
        </template>
      </LeadFigure>

      <PageSection :title="t('legal.crossBorder.party.register')" :framed="parties.length > 0">
        <DataTable v-if="parties.length > 0" :columns="columns" :rows="parties" :row-to="(row) => `/legal/cross-border/related-parties/${row.id}`">
          <template #cell-name="{ row }">
            <router-link :to="`/legal/cross-border/related-parties/${row.id}`" class="record" @click.stop><bdi>{{ nameOf(row) }}</bdi></router-link>
            <span class="under">{{ isolateFigures(periodText(row, { t, locale })) }}</span>
          </template>
          <template #cell-why="{ row }">
            {{ t(`legal.crossBorder.party.basis.${row.basis}`) }}
            <span v-if="row.basis_note" class="under"><bdi>{{ row.basis_note }}</bdi></span>
          </template>
          <template #cell-done="{ row }">
            <ul v-if="row.dealings.length > 0" class="dealings">
              <li v-for="one in row.dealings" :key="`${one.flow}-${one.currency}`">
                <span class="under">{{ t(`legal.crossBorder.flow.${one.flow}`) }}</span>
                <MoneyText v-if="one.amount" :metric="asFigure(one.amount)" />
                <span v-else class="under">{{ isolateFigures(tn('legal.crossBorder.ledger.is', one.count)) }}</span>
              </li>
            </ul>
            <span v-else class="under">{{ t(bookless ? 'legal.crossBorder.supply.notSaid' : 'legal.crossBorder.party.nothingDone') }}</span>
          </template>
          <template #cell-standing="{ row }">
            <StatusChip :tone="provenanceTone(row)" :label="t(`legal.shared.${provenanceOf(row)}`)" />
          </template>
        </DataTable>
        <NothingYet v-else :text="t('legal.crossBorder.party.none')">
          <UiButton v-if="mayWrite" size="sm" :loading="opening === 'party'" @click="acts.declare()">{{ t('legal.crossBorder.party.declare') }}</UiButton>
        </NothingYet>
      </PageSection>

      <PageSection v-if="meta.proposals.length > 0" :title="t('legal.crossBorder.supply.proposals')" :subtitle="t('legal.crossBorder.supply.proposalsNote')">
        <BoxedRegion><DatedRecords :records="meta.proposals.map(proposal)" :may-write="mayWrite" proposed @confirm="acts.confirm" @end="acts.refuse" /></BoxedRegion>
      </PageSection>
    </ResourceState>

    <PageSection :title="t('legal.crossBorder.link.title')" :subtitle="inLocale(links.data.value?.meta, 'note', locale)">
      <template #actions>
        <UiButton v-if="mayWrite && links.data.value?.data.length > 0" size="sm" :loading="opening === 'link'" @click="acts.askLink()">{{ t('legal.crossBorder.link.ask') }}</UiButton>
      </template>
      <ResourceState :resource="links" :rows="2">
        <LinkRows :links="links.data.value.data" :acts="acts" :may-ask="mayWrite" :may-approve="auth.can('legal.approve_actions')" :opening="opening === 'link'" />
      </ResourceState>
    </PageSection>

    <PageSection v-if="parties.length > 0" :title="t('legal.crossBorder.party.transactions')" :subtitle="bookless ? null : inLocale(done.data.value?.meta, 'note', locale)">
      <NothingYet v-if="bookless" :text="unavailableText(bookless, t, locale)">
        <router-link to="/legal/cross-border/agreements" class="go">{{ t('legal.crossBorder.agreement.record') }}</router-link>
      </NothingYet>
      <FilterBar v-if="!bookless" class="filters">
        <UiField v-if="named" :label="t('legal.crossBorder.party.name')" for-id="dealings-party">
          <UiSelect id="dealings-party" :model-value="query.party ?? ''" :options="whose" @update:model-value="setFilter('party', $event || null)" />
        </UiField>
        <UiField :label="t('legal.crossBorder.party.kind')" for-id="dealings-flow">
          <UiSelect id="dealings-flow" :model-value="query.flow ?? ''" :options="kinds" @update:model-value="setFilter('flow', $event || null)" />
        </UiField>
      </FilterBar>
      <ResourceState v-if="!bookless" :resource="done" :rows="4">
        <div class="framed">
          <DataTable :columns="doneColumns" :rows="rows" row-key="key" :empty-text="t('legal.crossBorder.party.noTransactions')">
            <template #cell-document="{ row }">
              <router-link v-if="row.what === 'document'" :to="{ path: `/legal/cross-border/documents/${row.id}`, query: { entity: entityId } }" class="record"><bdi>{{ row.name }}</bdi></router-link>
              <bdi v-else class="record">{{ row.name }}</bdi>
              <span v-if="row.reference" class="under"><bdi>{{ row.reference }}</bdi></span>
            </template>
            <template #cell-on="{ row }">{{ formatDate(row.on, locale) }}</template>
            <template #cell-party="{ row }"><bdi>{{ nameOf(row.party) }}</bdi></template>
            <template #cell-flow="{ row }">
              {{ t(`legal.crossBorder.flow.${row.flow}`) }}
              <span v-if="row.reverses" class="under">{{ t('legal.crossBorder.party.reverses') }}</span>
            </template>
            <template #cell-amount="{ row }"><MoneyText :metric="asFigure(row.amount)" /></template>
          </DataTable>
        </div>
        <TablePager v-if="done.data.value.meta.total > 0" :meta="done.data.value.meta" @page="setPage" @per-page="setPerPage" />
        <ListNotes :notes="notes" />
      </ResourceState>
    </PageSection>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.scope { margin: 0 0 var(--space-2); }
.declare { margin-block-start: var(--space-3); }
.filters { margin-block-end: var(--space-3); }
.record { color: var(--text); font-weight: 500; text-decoration: none; }
a.record:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.go { color: var(--brand-ink); text-decoration-line: underline; font-size: var(--type-1); font-weight: 500; }
.dealings { display: grid; gap: var(--space-1); margin: 0; padding: 0; list-style: none; }
.dealings li { display: grid; grid-template-columns: 5rem auto; justify-content: start; align-items: baseline; gap: var(--space-2); }
@media (min-width: 641px) {
    .framed {
        overflow: hidden;
        background: var(--surface);
        border-radius: var(--radius-lg);
    }
}
</style>
