<script setup>
/*
 * Who makes our products and who answers for them, each once, with their sites and the certificates
 * of each site. Which product each one is for is said in that product's market file.
 */
import { computed } from 'vue';
import FactList from '../../components/legal/FactList.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useChoices } from '../../composables/useChoices.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { countryName } from '../../lib/countries.js';
import { formatDate } from '../../lib/format.js';
import { holderOf } from '../../lib/holders.js';
import { today } from '../../lib/legalRisk.js';
import { useI18n } from '../../i18n/index.js';

const CERTIFICATES = ['good_manufacturing_practice', 'quality_management', 'factory_licence', 'halal_site', 'other'];

const { t, locale } = useI18n();
const auth = useAuthStore();
const choices = useChoices();
const mayWrite = computed(() => auth.can('legal.manage_documents'));

const { query, params, setPage, setPerPage, setFilter } = useListQuery({ defaults: { search: null }, onChange: () => list.load() });
const list = useCompanyResource((signal) => api.parties(params(), signal));
const parties = computed(() => list.data.value?.data ?? []);
const meta = computed(() => list.data.value?.meta ?? {});
const notes = computed(() => (meta.value.names_withheld ? [t('legal.shared.namesWithheld')] : []));

const dialog = useDialog(() => list.load());
const { opening } = dialog;

/* A name this reader may not see gives its place to where it is: that much is open to them. */
const where = (thing) => (thing.country_code ? countryName(thing.country_code, locale.value) : t('legal.shared.withheld'));
const partyName = (party) => (party.withheld ? where(party) : party.name);
const siteName = (site) => {
    if (!site.withheld) return site.name;

    return site.country_code ? said('siteIn', { country: where(site) }) : where(site);
};
const said = (key, values) => t(`legal.products.parties.${key}`, values);
const paper = (party) => choices.paper(party.legal_entity_id);

const certificateFacts = (row) => [
    { key: 'number', label: t('legal.products.file.number'), value: row.number },
    { key: 'by', label: said('issuedBy'), value: row.issued_by },
    { key: 'scope', label: said('scope'), value: row.scope },
    { key: 'on', label: said('issuedOn'), value: row.issued_on ? formatDate(row.issued_on, locale.value) : null },
    { key: 'until', label: t('legal.products.file.expiresOn'), value: row.expires_on ? formatDate(row.expires_on, locale.value) : null },
    { key: 'withdrawn', label: said('withdrawnOn'), value: row.withdrawn_on ? formatDate(row.withdrawn_on, locale.value) : null },
];

const addParty = () => dialog.ask(async () => ({
    title: said('add'),
    body: said('addIntro'),
    fields: [
        await choices.holder(),
        { key: 'name', type: 'text', label: t('legal.products.file.party'), required: true, wide: true },
        choices.country(),
        { key: 'registration_number', type: 'text', label: said('registration') },
    ],
    send: ({ holder, ...body }) => {
        const { legal_entity_id: entity, company_id } = holderOf(holder);

        return api.recordParty(entity, { ...body, company_id });
    },
}), 'party');

const addSite = (party) => dialog.ask({
    title: said('addSite'),
    fields: [
        { key: 'name', type: 'text', label: said('siteName'), required: true, wide: true },
        choices.country({ start: party.country_code ?? '' }),
        { key: 'address', type: 'long', label: said('address') },
    ],
    send: (body) => api.recordSite(party.id, body),
});

const addCertificate = (party, site) => dialog.ask({
    title: said('addCertificate'),
    size: 'lg',
    fields: [
        { key: 'kind', type: 'choice', label: t('legal.shared.kind'), options: CERTIFICATES.map((value) => ({ value, label: said(`kind.${value}`) })), required: true },
        { key: 'standard_reference', type: 'text', label: t('legal.products.file.standard'), required: true },
        { key: 'number', type: 'text', label: t('legal.products.file.number'), required: true },
        { key: 'issued_by', type: 'text', label: said('issuedBy'), required: true },
        { key: 'issued_on', type: 'date', label: said('issuedOn') },
        { key: 'expires_on', type: 'date', label: t('legal.products.file.expiresOn') },
        { key: 'scope', type: 'long', label: said('scope') },
        paper(party),
    ],
    send: (body) => api.recordCertificate(site.id, body),
});

const withdraw = (certificate) => dialog.ask({
    title: said('withdrawTitle'),
    body: said('withdrawIntro'),
    action: said('withdraw'),
    danger: true,
    fields: [{ key: 'withdrawn_on', type: 'date', label: said('withdrawnOn'), start: today(), required: true, wide: true }],
    send: (body) => api.withdrawCertificate(certificate.id, body),
});
</script>

<template>
  <LegalPage :title="t('legal.products.tabs.parties')" :subtitle="t('legal.products.parties.subtitle')">
    <template v-if="mayWrite" #actions>
      <UiButton variant="primary" :loading="opening === 'party'" @click="addParty">{{ t('legal.products.parties.add') }}</UiButton>
    </template>

    <ProductTabs />

    <FilterBar v-if="!meta.names_withheld">
      <SearchField id="parties-search" :model-value="query.search" :label="t('app.search')" :placeholder="t('legal.products.parties.search')" @update:model-value="setFilter('search', $event)" />
    </FilterBar>

    <ResourceState :resource="list" :rows="5">
      <NothingYet v-if="parties.length === 0" :text="t(query.search ? 'legal.products.parties.noneFound' : 'legal.products.parties.none')" />
      <ul v-else class="parties">
        <li v-for="party in parties" :key="party.id" class="party">
          <div class="party__head">
            <div>
              <h2><bdi>{{ partyName(party) }}</bdi></h2>
              <p v-if="!party.withheld && (party.country_code || party.registration_number)" class="quiet">
                <span v-if="party.country_code">{{ countryName(party.country_code, locale) }}</span>
                <bdi v-if="party.registration_number">{{ party.registration_number }}</bdi>
              </p>
            </div>
            <UiButton v-if="mayWrite" size="sm" variant="ghost" @click="addSite(party)">{{ t('legal.products.parties.addSite') }}</UiButton>
          </div>

          <div v-for="site in party.sites" :key="site.id" class="site">
            <div class="party__head">
              <div>
                <h3><bdi>{{ siteName(site) }}</bdi></h3>
                <p v-if="!site.withheld && (site.country_code || site.address)" class="quiet">
                  <span v-if="site.country_code">{{ countryName(site.country_code, locale) }}</span>
                  <bdi v-if="site.address">{{ site.address }}</bdi>
                </p>
              </div>
              <UiButton v-if="mayWrite" size="sm" variant="ghost" @click="addCertificate(party, site)">{{ t('legal.products.parties.addCertificate') }}</UiButton>
            </div>
            <p v-if="site.certificates.length === 0" class="quiet">{{ t('legal.products.parties.noCertificates') }}</p>
            <details v-for="row in site.certificates" :key="row.id" class="certificate">
              <summary>
                <span class="certificate__name">{{ row.standard_reference ?? t(`legal.products.parties.kind.${row.kind}`) }}</span>
                <StatusChip :tone="row.in_force ? 'positive' : 'danger'" :label="t(`legal.products.parties.${row.in_force ? 'inForce' : 'notInForce'}`)" />
              </summary>
              <FactList :facts="certificateFacts(row)" />
              <UiButton v-if="mayWrite && !row.withdrawn_on" size="sm" variant="ghost" @click="withdraw(row)">{{ t('legal.products.parties.withdraw') }}</UiButton>
            </details>
          </div>
        </li>
      </ul>
      <ListNotes :notes="notes" />
      <TablePager v-if="meta.last_page > 1" :meta="meta" @page="setPage" @per-page="setPerPage" />
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.parties {
    margin: 0;
    padding: 0;
    list-style: none;
    background: var(--surface);
    border: 1px solid var(--border);
    border-radius: var(--radius-lg);
}
.party { padding: 16px; }
.party + .party { border-block-start: 1px solid var(--border); }
.party__head { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 6px 16px; }
.party h2 { margin: 0; font-size: 15.5px; line-height: 24px; font-weight: 600; color: var(--text); }
.party h3 { margin: 0; font-size: 14px; line-height: 22px; font-weight: 600; color: var(--text); }
.quiet { display: flex; flex-wrap: wrap; gap: 0 12px; margin: 0; font-size: 13px; line-height: 1.7; color: var(--text-muted); }
.site { margin-block-start: 12px; padding-block-start: 12px; border-block-start: 1px solid var(--border); }
.certificate { margin-block-start: 6px; }
.certificate summary { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; padding-block: 4px; cursor: pointer; font-size: 13.5px; }
.certificate summary::before {
    content: '';
    width: 6px;
    height: 6px;
    margin-inline-end: 2px;
    border-inline-end: 1.5px solid var(--text-muted);
    border-block-end: 1.5px solid var(--text-muted);
    transform: rotate(45deg);
}
.certificate[open] summary::before { transform: rotate(225deg); }
.certificate__name { font-weight: 500; color: var(--text); }
</style>
