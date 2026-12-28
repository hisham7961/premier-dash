<script setup>
/*
 * One provider: what it can tell, what it asks of the owner, what it does not tell, and the beginning of the way to
 * connect it.
 *
 * Seven boxes of one size stood under each other and the page began with none of them. What it can tell is the question
 * it is opened with, so that is the figure at the head; everything else is a part of the one sheet, in the order the way
 * to connect it is walked. What every kind of data agrees on about how it comes is said once over the table.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import AlertBanner from '../../../components/AlertBanner.vue';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import LeadArea from '../../../components/layout/LeadArea.vue';
import PlainForm from '../../../components/legal/PlainForm.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StatusChip from '../../../components/StatusChip.vue';
import WhatItAsks from '../../../components/enterprise/connect/WhatItAsks.vue';
import { ACCOUNT, CONNECTOR, HEALTH, settingFields } from '../../../lib/enterprise/connecting.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { inLocale } from '../../../lib/bilingual.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../../stores/enterprise.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { opensPart } from '../../../lib/pages.js';

const { t, tn, locale } = useI18n();
const word = (key, values) => t(`enterprise.center.provider.${key}`, values);
const route = useRoute();
const router = useRouter();
const api = useEnterpriseApi();
const auth = useAuthStore();
const store = useEnterpriseStore();
const named = (one) => inLanguage(locale.value, one.name, one.name_ar);

const told = useEnterpriseResource(async (ask) => {
    const [connector, accounts] = await Promise.all([ask(`/connectors/${route.params.provider}`), ask('/accounts')]);

    return { connector: connector.data, accounts: accounts.data.filter(({ provider }) => provider.key === connector.data.key) };
}, { also: () => route.params.provider });
const connector = computed(() => told.data.value?.connector ?? null);
const mayConnect = computed(() => opensPart(auth.pageOf('enterprise.provider'), 'connect'));
const back = (row) => (row.days_back === null ? word('noEnd') : tn('enterprise.center.provider.days', row.days_back, { n: formatNumber(row.days_back, { locale: locale.value }) }));
const datasets = computed(() => connector.value.datasets.map((one) => ({ ...one, id: one.key, name: named(one), new: word(`newBy.${one.new_by}`), back: isolateFigures(back(one)) })));

/* What nearly every kind of data of this provider says about how it comes, and how far back, is said once over them. */
const COLUMNS = computed(() => [{ key: 'name', label: t('enterprise.center.reading.kind') }, { key: 'new', label: word('every') }, { key: 'back', label: word('back') }]);
const grid = computed(() => sameForAll(COLUMNS.value, datasets.value, {
    of: (row, key) => row[key] ?? null,
    said: (column, value, isUsualOne) => t(isUsualOne ? 'enterprise.ground.usualRow' : 'enterprise.ground.everyRow', { label: column.label, value }),
}));
const isQuiet = (row, key) => !grid.value.columns.some((one) => one.key === key) || isUsual(row[key] ?? null, grid.value.usual[key]);
const forAll = computed(() => grid.value.forAll.map((one) => isolateFigures(one)));
const columns = computed(() => [
    { key: 'name', label: t('enterprise.center.reading.kind'), primary: true },
    ...grid.value.columns.filter(({ key }) => key !== 'name').map((one) => ({ ...one, nothing: (row) => isQuiet(row, one.key) })),
]);
/** What the page is opened to learn: how much this provider can tell, before anything is asked of the reader. */
const finding = computed(() => (connector.value.can_be_connected ? word('canSay') : t('enterprise.center.catalogue.cannot')));
const gaps = computed(() => { const { gaps: en, gaps_ar: ar } = connector.value.connect ?? { gaps: [], gaps_ar: [] }; return locale.value === 'ar' && ar.length > 0 ? ar : en; });
const documents = computed(() => [...new Set(Object.values(connector.value.connect?.documents ?? {}))]);
/** Only one that is on has readings to be judged by. Of every other its own state says more. */
const standing = (one) => (one.state === 'active' && one.stands ? { state: say(one.stands, locale.value), tone: HEALTH[one.stands.code] } : { state: inLanguage(locale.value, one.state_label, one.state_label_ar), tone: ACCOUNT[one.state] });
const accounts = computed(() => told.data.value.accounts.map((one) => ({ key: one.id, name: one.name, to: `/enterprise/integrations/accounts/${one.id}`, ...standing(one) })));
const costs = computed(() => [{ key: 'cost', label: t('enterprise.center.catalogue.cost'), value: connector.value.costs ? inLanguage(locale.value, connector.value.costs.en, connector.value.costs.ar) : t('enterprise.center.catalogue.noCost'), sentence: true }]);

/* What the provider needs beside a name is asked for here too: it is the same step, and an account with everything needs no second look at it. */
const fields = computed(() => [{ key: 'name', type: 'text', label: word('name'), hint: word('nameHint'), required: true, wide: true }, ...settingFields(connector.value, named).map((one) => ({ ...one, required: false }))]);
const begin = ({ name, ...settings }) => api.post('/accounts', { provider: connector.value.key, name, settings: Object.fromEntries(Object.entries(settings).filter(([, value]) => value)) });
function begun(answer) {
    useUiStore().toast(word('begun'), 'success');
    router.push({ path: `/enterprise/integrations/accounts/${answer.data.id}/connect`, query: { entity: String(store.company.id) } });
}
</script>

<template>
  <ResourceState :resource="told" :rows="8" page>
    <EnterprisePage :title="named(connector)" :subtitle="t(`enterprise.center.catalogue.areas.${connector.area}`)">
      <template #actions><StatusChip :tone="CONNECTOR[connector.state] ?? 'neutral'" :label="inLanguage(locale, connector.state_label, connector.state_label_ar)" /></template>
      <AlertBanner v-if="connector.why" tone="info" :title="connector.can_be_connected ? null : t('enterprise.center.catalogue.cannot')" :body="isolateFigures(inLanguage(locale, connector.why, connector.why_ar))" />

      <LeadArea :label="word('tellsTitle')" :metric="{ state: 'ok', value: datasets.length }" kind="count"
                :facts="accounts.length > 0 ? [{ key: 'have', label: word('have'), metric: { state: 'ok', value: accounts.length }, kind: 'count' }] : []">
        <template #change><p class="reads">{{ finding }}</p></template>
      </LeadArea>
      <!-- One sheet, its parts in the order the way to connect it is walked, rather than seven boxes of one size. -->
      <Sheet :title="named(connector)" :notes="forAll">
        <SheetPart v-if="accounts.length > 0" :title="word('have')"><RowList :rows="accounts" bare /></SheetPart>
        <template v-if="connector.can_be_connected">
          <SheetPart :title="word('tellsTitle')" flush>
            <DataTable :columns="columns" :rows="datasets">
              <template #cell-name="{ row }"><span class="name">{{ row.name }}</span></template>
              <!-- Where a kind says no more than the line over the table, it is read out and not printed. -->
              <template #cell-new="{ row }"><span :class="isQuiet(row, 'new') ? 'asUsual' : null">{{ row.new }}</span></template>
              <template #cell-back="{ row }"><span :class="isQuiet(row, 'back') ? 'asUsual' : null">{{ row.back }}</span></template>
            </DataTable>
          </SheetPart>
          <SheetPart v-if="gaps.length > 0" :title="word('gaps')"><ul class="gaps"><li v-for="gap in gaps" :key="gap">{{ isolateFigures(gap) }}</li></ul></SheetPart>
          <SheetPart :title="word('asksTitle')"><WhatItAsks :connector="connector" :besides="costs" with-needs /></SheetPart>
          <SheetPart :title="word('beginTitle')" :note="mayConnect ? word('beginSays') : null">
            <PlainForm v-if="mayConnect" :action="word('begin')" :fields="fields" :send="begin" :about="connector.key" @done="begun">
              <p class="whose">{{ word('whose') }}: <strong>{{ inLocale(store.company, 'name', locale) }}</strong>. {{ word('whoseHint') }}</p>
            </PlainForm>
            <p v-else class="quiet">{{ word('mayNot') }}</p>
          </SheetPart>
        </template>
        <SheetPart v-if="connector.by_file_named.length > 0" :title="t('enterprise.center.catalogue.byFile')">
          <p class="whose">{{ connector.by_file_named.map(named).join(locale === 'ar' ? '، ' : ', ') }}. {{ t('enterprise.center.catalogue.fileSays') }} <OpenableLink to="/enterprise/integrations/files">{{ t('enterprise.center.catalogue.file') }}</OpenableLink></p>
        </SheetPart>
        <SheetPart v-if="documents.length > 0" :title="word('documents')" :note="connector.connect.read_on ? word('readOn', { day: formatDate(connector.connect.read_on, locale) }) : null">
          <ul class="gaps"><li v-for="address in documents" :key="address"><a :href="address" target="_blank" rel="noopener noreferrer"><bdi dir="ltr">{{ address }}</bdi></a></li></ul>
        </SheetPart>
      </Sheet>
    </EnterprisePage>
  </ResourceState>
</template>

<style scoped>
/* The sentence that explains the figure stands under it as a reading, never as the heading (SYSTEM, 28 December). */
.reads { margin: 0; max-inline-size: 60ch; color: var(--text-3); font-size: var(--type-1); line-height: var(--leading-body); }
.name { font-weight: 500; }
.whose { margin: 0; max-width: 72ch; font-size: var(--type-1); line-height: var(--leading-body); }
.whose a { font-weight: 500; color: var(--brand-ink); text-decoration-line: underline; }
.quiet { margin: 0; font-size: var(--type-1); color: var(--text-muted); }
/* Said once over the table, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
.gaps { display: grid; gap: var(--space-1); margin: 0; padding-inline-start: var(--space-4); list-style: disc; font-size: var(--type-1); line-height: var(--leading-body); }
.gaps a { color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
</style>
