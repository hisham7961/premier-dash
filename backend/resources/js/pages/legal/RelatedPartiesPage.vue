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
import LegalDialog from '../../components/legal/LegalDialog.vue';
import Gripping from '../../components/layout/Gripping.vue';
import Tile from '../../components/layout/Tile.vue';
import PartyPlates from '../../components/legal/crossBorder/PartyPlates.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import LinkRows from '../../components/legal/crossBorder/LinkRows.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import MoneyText from '../../components/MoneyText.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import Paper from '../../components/legal/Paper.vue';
import ResourceState from '../../components/ResourceState.vue';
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
import { formatDate, formatNumber } from '../../lib/format.js';
import { inLocale } from '../../lib/bilingual.js';
import { FLOWS, asFigure, ofItsBooks, withoutBooks } from '../../lib/crossBorder.js';
import { unavailableText } from '../../lib/metric.js';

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
const open = computed(() => parties.value.filter((party) => !party.is_confirmed));

const named = computed(() => !meta.value?.names_withheld);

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
    <template v-if="mayWrite && parties.length > 0" #actions>
      <UiButton variant="primary" :loading="opening === 'party'" @click="acts.declare()">{{ t('legal.crossBorder.party.declare') }}</UiButton>
    </template>
    <CrossBorderTabs />

    <ResourceState :resource="register" :rows="5">
      <Gripping v-if="parties.length > 0" form="step" :rows="[110, 100]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="t('legal.crossBorder.party.lead')" :period="formatNumber(parties.length, { locale })" :wide="12" :grips="grips">
            <PartyPlates class="lead" :parties="parties" :bookless="bookless !== null" />
            <p class="lead__note">{{ inLocale(meta, 'note', locale) }}</p>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile :rank="open.length > 0 ? 'signal' : null" :hue="open.length > 0 ? null : 'teal'" :title="t(open.length > 0 ? 'legal.folder.notReviewed' : 'legal.folder.reviewed')" :wide="12" :grips="grips">
            <p v-if="open.length === 0" class="many">{{ formatNumber(parties.length, { locale }) }}</p>
            <template v-else>
              <p>{{ isolateFigures(tn('legal.crossBorder.party.unconfirmed', open.length)) }}</p>
              <ul class="open">
                <li v-for="party in open" :key="party.id">
                  <bdi>{{ nameOf(party) }}</bdi>
                  <UiButton v-if="mayWrite" size="sm" variant="ghost" :aria-label="`${t('legal.shared.confirm')}: ${nameOf(party)}`" @click="acts.confirm(proposal(party))">{{ t('legal.shared.confirm') }}</UiButton>
                </li>
              </ul>
            </template>
          </Tile>
        </template>
      </Gripping>

      <NothingYet v-if="parties.length === 0" :text="t('legal.crossBorder.party.none')">
        <UiButton v-if="mayWrite" size="sm" :loading="opening === 'party'" @click="acts.declare()">{{ t('legal.crossBorder.party.declare') }}</UiButton>
      </NothingYet>

      <Paper v-if="meta.proposals.length > 0" :title="t('legal.crossBorder.supply.proposals')" :subtitle="t('legal.crossBorder.supply.proposalsNote')">
        <BoxedRegion><DatedRecords :records="meta.proposals.map(proposal)" :may-write="mayWrite" proposed @confirm="acts.confirm" @end="acts.refuse" /></BoxedRegion>
      </Paper>
    </ResourceState>

    <Paper :title="t('legal.crossBorder.link.title')" :subtitle="inLocale(links.data.value?.meta, 'note', locale)">
      <template #actions>
        <UiButton v-if="mayWrite && links.data.value?.data.length > 0" size="sm" :loading="opening === 'link'" @click="acts.askLink()">{{ t('legal.crossBorder.link.ask') }}</UiButton>
      </template>
      <ResourceState :resource="links" :rows="2">
        <LinkRows :links="links.data.value.data" :acts="acts" :may-ask="mayWrite" :may-approve="auth.can('legal.approve_actions')" :opening="opening === 'link'" />
      </ResourceState>
    </Paper>

    <Paper v-if="parties.length > 0" :title="t('legal.crossBorder.party.transactions')" :subtitle="bookless ? null : inLocale(done.data.value?.meta, 'note', locale)">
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
    </Paper>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.many { margin: 0 0 var(--space-2); font-size: var(--figure-large); font-weight: var(--weight-lead); line-height: var(--leading-tight); }
.lead { padding-block: var(--space-2) var(--space-4); }
.lead__note { margin: auto 0 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-3); }
.open { display: grid; gap: var(--space-2); margin: var(--space-3) 0 0; padding: 0; list-style: none; font-size: var(--type-2); font-weight: var(--weight-name); line-height: var(--leading-body); }
.open li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 0 var(--space-3); overflow-wrap: anywhere; }
.filters { margin-block-end: var(--space-3); }
.record { color: var(--text); font-weight: var(--weight-word); text-decoration: none; }
a.record:hover { color: var(--brand-ink); text-decoration: underline; }
.under { display: block; font-size: var(--type-0); line-height: var(--leading-body); color: var(--text-muted); }
.go { color: var(--brand-ink); text-decoration-line: underline; font-size: var(--type-1); font-weight: var(--weight-word); }
@media (min-width: 641px) {
    .framed {
        overflow: hidden;
        background: var(--surface);
        border-radius: var(--radius-lg);
    }
}
</style>
