<script setup>
/*
 * Who makes our products and who answers for them, and whether what their sites hold is still in force.
 *
 * The certificates lead along their days. A site with none in force waits beside them, where the next one is recorded; without such a
 * site nothing stands there. Under them each party once with its sites, a certificate a line that opens to the rest of what is on record.
 * Which product each one is for is said in that product's market file.
 */
import { computed } from 'vue';
import EndsAlong from '../../components/legal/products/EndsAlong.vue';
import FactList from '../../components/legal/FactList.vue';
import FilterBar from '../../components/legal/FilterBar.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import ListNotes from '../../components/legal/ListNotes.vue';
import NothingYet from '../../components/legal/NothingYet.vue';
import PageComing from '../../components/layout/PageComing.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import ResourceState from '../../components/ResourceState.vue';
import SearchField from '../../components/legal/SearchField.vue';
import SitesWhere from '../../components/legal/products/SitesWhere.vue';
import StatusChip from '../../components/StatusChip.vue';
import TablePager from '../../components/TablePager.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useChoices } from '../../composables/useChoices.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useListQuery } from '../../composables/useListQuery.js';
import { countryName } from '../../lib/countries.js';
import { calledBy, inOneLine } from '../../lib/bilingual.js';
import { formatDate, formatNumber } from '../../lib/format.js';
import { holderOf } from '../../lib/holders.js';
import { counted, today } from '../../lib/legalRisk.js';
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
const certificateName = (row) => row.standard_reference ?? said(`kind.${row.kind}`);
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
    about: partyName(party),
    fields: [
        { key: 'name', type: 'text', label: said('siteName'), required: true, wide: true },
        choices.country({ start: party.country_code ?? '' }),
        { key: 'address', type: 'long', label: said('address') },
    ],
    send: (body) => api.recordSite(party.id, body),
});

const addCertificate = (party, site) => dialog.ask({
    title: said('addCertificate'),
    about: siteName(site),
    note: partyName(party),
    size: 'lg',
    fields: [
        { key: 'kind', type: 'choice', label: t('legal.shared.kind'), options: CERTIFICATES.map((value) => ({ value, label: said(`kind.${value}`) })), required: true },
        { key: 'standard_reference', type: 'text', label: t('legal.products.file.standard'), required: true },
        { key: 'number', type: 'text', label: t('legal.products.file.number'), required: true },
        { key: 'issued_by', type: 'text', label: said('issuedBy'), required: true },
        // Its last day is what this page is opened for.
        { key: 'expires_on', type: 'date', label: t('legal.products.file.expiresOn'), rest: false },
        { key: 'issued_on', type: 'date', label: said('issuedOn') },
        { key: 'scope', type: 'long', label: said('scope') },
        paper(party),
    ],
    send: (body) => api.recordCertificate(site.id, body),
});

const withdraw = (certificate, site) => dialog.ask({
    title: said('withdrawTitle'),
    about: inOneLine([certificateName(certificate), certificate.number].filter(Boolean), locale.value),
    note: siteName(site),
    body: said('withdrawIntro'),
    action: said('withdraw'),
    danger: true,
    fields: [{ key: 'withdrawn_on', type: 'date', label: said('withdrawnOn'), start: today(), required: true, wide: true }],
    send: (body) => api.withdrawCertificate(certificate.id, body),
});

const sites = computed(() => parties.value.flatMap((party) => party.sites.map((site) => ({ party, site }))));
const certificates = computed(() => sites.value.flatMap(({ party, site }) => site.certificates.map((row) => ({ party, site, row }))));
const inForce = computed(() => certificates.value.filter(({ row }) => row.in_force).length);
/** The sites nothing in force speaks for: none was ever recorded, or it ran out or was withdrawn. */
const bare = computed(() => sites.value.filter(({ site }) => !site.certificates.some((row) => row.in_force)));

const daysTo = (day) => Math.round((Date.parse(day) - Date.parse(today())) / 86_400_000);
const ends = computed(() => certificates.value.filter(({ row }) => row.expires_on && !row.withdrawn_on).map(({ party, site, row }) => ({
    key: String(row.id), name: certificateName(row), under: party.withheld ? siteName(site) : inOneLine([siteName(site), partyName(party)], locale.value), days: daysTo(row.expires_on), on: row.expires_on,
})).sort((a, b) => a.days - b.days));
const facts = computed(() => [
    { key: 'sites', label: said('sites'), metric: counted(sites.value.length), kind: 'count' },
    // All of them in one country is a word beside their count, and no drawing of its own.
    places.value.length === 1 && { key: 'where', label: said('where'), text: places.value[0].name, isWord: true },
    certificates.value.length > inForce.value && { key: 'over', label: said('notInForce'), metric: counted(certificates.value.length - inForce.value), kind: 'count', tone: 'danger' },
].filter(Boolean));
/** The countries the sites stand in, the most first; what names none is said as not recorded. */
const places = computed(() => [...Map.groupBy(sites.value, ({ site }) => site.country_code ?? '')].map(([code, held]) => ({
    code, many: held.length, name: code ? countryName(code, locale.value) : t('legal.shared.notRecorded'),
})).sort((a, b) => b.many - a.many));
const placeOf = (thing) => (thing.withheld || !thing.country_code ? null : countryName(thing.country_code, locale.value));
</script>

<template>
  <LegalPage :title="t('legal.products.tabs.parties')" :subtitle="t('legal.products.parties.subtitle')">
    <template v-if="mayWrite && list.blocked.value" #actions>
      <UiButton variant="primary" :loading="opening === 'party'" @click="addParty">{{ said('add') }}</UiButton>
    </template>
    <ProductTabs>
      <FilterBar v-if="!meta.names_withheld && (parties.length > 0 || query.search)">
        <SearchField id="parties-search" :model-value="query.search" :label="t('app.search')" :placeholder="said('search')" @update:model-value="setFilter('search', $event)" />
      </FilterBar>
    </ProductTabs>

    <ResourceState :resource="list">
      <template #coming="{ state, closed }"><PageComing :state="state" :told="closed" form="step" @retry="list.load()" /></template>
      <NothingYet v-if="parties.length === 0" :text="said(query.search ? 'noneFound' : 'none')">
        <UiButton v-if="mayWrite" :variant="query.search ? 'secondary' : 'primary'" :loading="opening === 'party'" @click="addParty">{{ said('add') }}</UiButton>
      </NothingYet>
      <template v-else>
        <LeadArea v-if="sites.length > 0" form="step" stacked :label="said('certificates')" :metric="counted(inForce)" kind="count" :facts="facts">
          <EndsAlong v-if="ends.length > 0" :items="ends" :label="said('certificates')" />
          <template v-if="meta.last_page > 1" #foot><ListNotes :notes="[said('ofPage')]" /></template>
          <template v-if="bare.length > 0 || places.length > 1" #beside="{ grips }">
            <Tile v-if="bare.length > 0" :rank="mayWrite ? 'signal' : null" :hue="mayWrite ? null : 'coral'" :title="said('bare')" :grips="grips" :wide="12">
              <ul class="bare">
                <li v-for="({ party, site }, i) in bare" :key="site.id">
                  <p><b><bdi>{{ siteName(site) }}</bdi></b><span v-if="!party.withheld"><bdi>{{ partyName(party) }}</bdi></span></p>
                  <UiButton v-if="mayWrite" size="sm" :variant="i === 0 ? 'primary' : 'secondary'" :aria-label="calledBy(said('addCertificate'), siteName(site))" @click="addCertificate(party, site)">{{ said('addCertificate') }}</UiButton>
                </li>
              </ul>
            </Tile>
            <SitesWhere v-else :places="places" :grips="grips" />
          </template>
          <template v-if="bare.length > 0 && places.length > 1" #others><SitesWhere :places="places" /></template>
        </LeadArea>

        <Tile :title="said('listed')" :period="formatNumber(meta.total ?? parties.length, { locale })" :wide="12">
          <template v-if="mayWrite" #acts><UiButton size="sm" :loading="opening === 'party'" @click="addParty">{{ said('add') }}</UiButton></template>
          <ul class="parties">
            <li v-for="party in parties" :key="party.id" class="party">
              <div class="party__who">
                <h3><bdi>{{ partyName(party) }}</bdi></h3>
                <p class="quiet"><span v-if="placeOf(party)">{{ placeOf(party) }}</span> <bdi v-if="!party.withheld && party.registration_number">{{ party.registration_number }}</bdi></p>
                <UiButton v-if="mayWrite" size="sm" variant="ghost" class="party__add" :aria-label="calledBy(said('addSite'), partyName(party))" @click="addSite(party)">{{ said('addSite') }}</UiButton>
              </div>
              <ul v-if="party.sites.length > 0" class="sites">
                <li v-for="site in party.sites" :key="site.id">
                  <div class="site">
                    <h4><bdi>{{ siteName(site) }}</bdi></h4>
                    <p class="quiet"><span v-if="placeOf(site) && site.country_code !== party.country_code">{{ placeOf(site) }}</span> <bdi v-if="!site.withheld && site.address">{{ site.address }}</bdi></p>
                    <UiButton v-if="mayWrite" size="sm" variant="ghost" class="site__add" :aria-label="calledBy(said('addCertificate'), siteName(site))" @click="addCertificate(party, site)">{{ said('addCertificate') }}</UiButton>
                  </div>
                  <p v-if="site.certificates.length === 0" class="quiet">{{ said('noCertificates') }}</p>
                  <details v-for="row in site.certificates" :key="row.id" class="certificate">
                    <summary>
                      <b><bdi>{{ certificateName(row) }}</bdi></b>
                      <StatusChip :tone="row.in_force ? 'positive' : 'danger'" :label="said(row.in_force ? 'inForce' : 'notInForce')" />
                      <span v-if="row.withdrawn_on || row.expires_on" class="quiet">{{ row.withdrawn_on ? said('withdrawnOn') : t('legal.products.file.expiresOn') }} {{ formatDate(row.withdrawn_on ?? row.expires_on, locale) }}</span>
                    </summary>
                    <FactList :facts="certificateFacts(row)" />
                    <UiButton v-if="mayWrite && !row.withdrawn_on" size="sm" @click="withdraw(row, site)">{{ said('withdraw') }}</UiButton>
                  </details>
                </li>
              </ul>
            </li>
          </ul>
          <template v-if="notes.length > 0 || meta.last_page > 1" #foot>
            <ListNotes :notes="notes" />
            <TablePager v-if="meta.last_page > 1" :meta="meta" @page="setPage" @per-page="setPerPage" />
          </template>
        </Tile>
      </template>
    </ResourceState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.bare, .parties, .sites { margin: 0; padding: 0; list-style: none; }
.bare { display: grid; gap: var(--space-3); }
.bare li { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: var(--space-2) var(--space-4); }
.bare p { display: grid; margin: 0; line-height: var(--leading-body); overflow-wrap: anywhere; }
.bare b { font-size: var(--type-2); font-weight: var(--weight-name); }
.bare span { font-size: var(--type-1); }
.quiet { display: flex; flex-wrap: wrap; gap: 0 var(--space-3); margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-2); }
.party { display: grid; gap: var(--space-4) var(--space-6); padding-block: var(--space-5); border-block-start: 1px solid var(--line); }
.party:first-child { padding-block-start: 0; border-block-start: 0; }
.party:last-child { padding-block-end: 0; }
.party h3 { margin: 0; font-size: var(--type-3); font-weight: var(--weight-name); line-height: var(--leading-body); overflow-wrap: anywhere; }
.party h4 { margin: 0; font-size: var(--type-2); font-weight: var(--weight-name); overflow-wrap: anywhere; }
.party__add { margin-inline-start: calc(-1 * var(--space-3)); }
.sites { display: grid; align-content: start; gap: var(--space-5); }
.site { display: grid; grid-template-columns: minmax(0, 1fr) auto; align-items: center; gap: 0 var(--space-4); }
.site__add { grid-area: 1 / 2 / span 2; }
.certificate summary { display: flex; flex-wrap: wrap; align-items: baseline; gap: 0 var(--space-3); padding-block: var(--space-2); cursor: pointer; }
.certificate b { font-size: var(--type-1); font-weight: var(--weight-name); }
.certificate[open] { padding-block-end: var(--space-3); }
@media (min-width: 900px) { .party { grid-template-columns: minmax(0, 5fr) minmax(0, 7fr); } }
</style>
