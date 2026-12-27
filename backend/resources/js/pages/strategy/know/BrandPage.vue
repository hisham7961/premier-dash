<script setup>
/*
 * One brand: what the company is to it, country by country, and the paper that proves it; what is sold
 * under it and where it is found. No role is concluded from sales, and one without a paper says so.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import ChangeHistory from '../../../components/strategy/know/ChangeHistory.vue';
import DataTable from '../../../components/DataTable.vue';
import DecisionBar from '../../../components/strategy/DecisionBar.vue';
import EvidenceList from '../../../components/strategy/EvidenceList.vue';
import FactList from '../../../components/legal/FactList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import OpenedRecord from '../../../components/strategy/know/OpenedRecord.vue';
import PageSection from '../../../components/PageSection.vue';
import RecordHead from '../../../components/strategy/know/RecordHead.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import StatusChip from '../../../components/StatusChip.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { asWritten, inLocale } from '../../../lib/bilingual.js';
import { countryName } from '../../../lib/countries.js';
import { formatDate, formatDateTime, formatFacts } from '../../../lib/format.js';
import { provideKnow } from '../../../composables/useKnow.js';
import { registerActs, useRegisterForms } from '../../../composables/useRegisterForms.js';
import { shortAddress } from '../../../lib/strategy/know.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useStrategyApi, useStrategyResource } from '../../../composables/useStrategyView.js';

const { t, locale } = useI18n();
const route = useRoute();
const know = provideKnow();
const api = useStrategyApi();
const forms = useRegisterForms(know);
const id = computed((before) => route.params.brand ?? before);
const brand = useStrategyResource((ask) => ask(`/brands/${id.value}`), { also: () => id.value });
const dialog = useDialog(() => brand.load());
const word = (key, more) => t(`strategy.know.brand.${key}`, more);

const one = computed(() => brand.data.value?.data ?? null);
const name = computed(() => (one.value ? inLocale(one.value, 'name', locale.value) : word('title')));
const may = computed(() => know.may.value.profile);
const acts = computed(() => (may.value ? registerActs(one.value.state, t) : []));
const act = (key, body) => api.post('/brands/decisions', { what: key, ids: [one.value.id], ...(body.reason ? { because: body.reason } : {}) });

const facts = computed(() => [
    { key: 'other', label: word('otherName'), value: locale.value === 'ar' ? (one.value.name_ar ? one.value.name : null) : one.value.name_ar },
    { key: 'books', label: word('books'), value: word(one.value.is_in_the_books ? 'inBooks' : 'notInBooks'), sentence: true },
    { key: 'public', label: t('strategy.know.fact.public'), value: t(`strategy.know.fact.${one.value.is_public ? 'isPublic' : 'isNotPublic'}`), sentence: true },
    { key: 'by', label: t('strategy.know.fact.statedBy'), value: one.value.stated_by?.name },
    { key: 'decided', label: t('strategy.know.fact.decided'), value: one.value.decided_by ? formatFacts([asWritten(one.value.decided_by.name), formatDateTime(one.value.decided_at, locale.value)], locale.value) : null, sentence: true },
    { key: 'because', label: t('strategy.know.fact.because'), value: one.value.because },
    { key: 'note', label: t('strategy.know.form.note'), value: one.value.note },
]);

const roles = computed(() => one.value.rights.map((role) => ({
    key: role.id, role, name: formatFacts([know.nameOf('roles', role.role), role.country ? countryName(role.country, locale.value) : word('everywhere')], locale.value),
    about: [
        role.from || role.to ? word(role.from && role.to ? 'fromTo' : role.from ? 'from' : 'to', { from: formatDate(role.from, locale.value), to: formatDate(role.to, locale.value) }) : null,
        role.is_proven && role.proof ? word('proof', { title: asWritten(inLocale(role.proof, 'title', locale.value)) }) : word(role.is_proven ? 'proofNotOpen' : role.has_lapsed ? 'proofLapsed' : 'noProof'),
        role.stated_by ? word('saidBy', { name: asWritten(role.stated_by.name) }) : null,
        role.withdrawn_at ? word('withdrawn', { day: formatDateTime(role.withdrawn_at, locale.value) }) : null,
    ],
    quote: role.note, state: word(role.withdrawn_at ? 'isWithdrawn' : role.is_proven ? 'isProven' : role.has_lapsed ? 'hasLapsed' : 'notProven'), tone: role.withdrawn_at ? 'neutral' : role.is_proven ? 'positive' : 'warning',
})));

const offerColumns = computed(() => [{ key: 'name', label: t('strategy.know.offers.name'), primary: true, prose: true }, { key: 'kind', label: t('strategy.know.offers.kind') }, { key: 'sku', label: t('strategy.know.offers.sku'), mono: true }, { key: 'state', label: t('strategy.know.offers.state') }]);
const assets = computed(() => one.value.assets.map((asset) => ({
    key: asset.id, to: `/strategy/assets?asset=${asset.id}`, name: asset.address ? shortAddress(asset.address) : inLocale(asset, 'name', locale.value),
    about: [formatFacts([know.nameOf('asset_kinds', asset.kind), ['alias', 'keyword'].includes(asset.kind) ? null : know.nameOf('asset_roles', asset.role), asset.country ? countryName(asset.country, locale.value) : null], locale.value)],
    state: know.nameOf('states', asset.state), tone: TONES[asset.state] ?? 'neutral',
})));
const TONES = { proposed: 'warning', confirmed: 'positive' };
</script>

<template>
  <StrategyPage :title="name">
    <OpenedRecord :resource="brand">
      <ResourceState :resource="know.choices">
        <div v-if="one" class="parts">
          <RecordHead :name="one.role ? know.nameOf('roles', one.role) : word('noRole')" :about="word('roleIs')" :state="one.state" :state-name="know.nameOf('states', one.state)" :why="one.why">
            <div class="acts">
              <UiButton v-if="may" class="acts__first" @click="dialog.ask(forms.changeBrand(one))">{{ t('strategy.know.record.change') }}</UiButton>
              <DecisionBar :acts="acts" :act="act" @done="brand.load()" />
            </div>
          </RecordHead>
          <PageSection :title="word('roles')" :subtitle="word('rolesNote')">
            <template v-if="may && one.state === 'confirmed'" #actions><UiButton size="sm" :loading="dialog.opening.value !== null" @click="dialog.ask(forms.giveRole(one))">{{ t('strategy.know.form.giveRole') }}</UiButton></template>
            <RowList v-if="roles.length > 0" :rows="roles">
              <template #within="{ row }"><OpenableLink v-if="row.role.proof?.link" class="way" :to="row.role.proof.link">{{ word('openProof') }}</OpenableLink></template>
              <template v-if="may" #acts="{ row }">
                <template v-if="!row.role.withdrawn_at">
                  <UiButton size="sm" variant="ghost" :aria-label="`${t('strategy.know.form.changeRole')}: ${row.name}`" @click="dialog.ask(forms.changeRole(one, row.role))">{{ t('strategy.know.form.changeRole') }}</UiButton>
                  <UiButton size="sm" variant="ghost" :aria-label="`${t('strategy.know.form.endRole')}: ${row.name}`" @click="dialog.ask(forms.endRole(one, row.role))">{{ t('strategy.know.form.endRole') }}</UiButton>
                </template>
              </template>
            </RowList>
            <NothingYet v-else :text="word('noRoles')" />
          </PageSection>
          <PageSection :title="word('offers')">
            <template v-if="may && one.state === 'confirmed'" #actions><UiButton size="sm" @click="dialog.ask(forms.addOffer({ strategy_brand_id: one.id }))">{{ t('strategy.know.form.addOffer') }}</UiButton></template>
            <DataTable v-if="one.offers.length > 0" :columns="offerColumns" :rows="one.offers" :most="10" :row-to="(row) => `/strategy/brands?tab=offers&offer=${row.id}`">
              <template #cell-name="{ row }"><router-link class="name" :to="`/strategy/brands?tab=offers&offer=${row.id}`" @click.stop><bdi>{{ inLocale(row, 'name', locale) }}</bdi></router-link></template>
              <template #cell-kind="{ row }">{{ know.nameOf('offer_kinds', row.kind) }}</template>
              <template #cell-state="{ row }"><StatusChip :tone="TONES[row.state] ?? 'neutral'" :label="know.nameOf('states', row.state)" /></template>
            </DataTable>
            <NothingYet v-else :text="word('noOffers')" />
          </PageSection>
          <PageSection :title="word('assets')">
            <template v-if="know.may.value.assets && one.state === 'confirmed'" #actions><UiButton size="sm" @click="dialog.ask(forms.addAsset({ strategy_brand_id: one.id }))">{{ t('strategy.know.form.addAsset') }}</UiButton></template>
            <RowList v-if="assets.length > 0" :rows="assets" />
            <NothingYet v-else :text="word('noAssets')" />
          </PageSection>
          <PageSection :title="word('about')"><FactList :facts="facts" /></PageSection>
          <PageSection :title="t('strategy.parts.evidence.open')"><EvidenceList :evidence="one.evidence" /></PageSection>
          <PageSection :title="t('strategy.know.history.title')"><ChangeHistory :changes="one.history" /></PageSection>
        </div>
      </ResourceState>
    </OpenedRecord>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.parts { display: grid; gap: var(--space-5); min-width: 0; }
.acts { display: flex; flex-wrap: wrap; align-items: flex-start; gap: var(--space-2); }
@media (pointer: coarse) { .acts__first { min-height: 44px; } }
.way { justify-self: start; font-size: var(--type-1); font-weight: 500; color: var(--brand-ink); }
.name { font-weight: 500; color: var(--text); overflow-wrap: anywhere; }
</style>
