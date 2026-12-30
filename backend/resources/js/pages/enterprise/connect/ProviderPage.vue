<script setup>
/*
 * What would this one tell me, and what do I need before I connect it?
 *
 * Every kind of data it tells leads, each with a bar as long as it goes back; the beginning of the way stands beside it, a
 * name and nothing more, for it asks nothing of the provider. Under them what the provider wants of the owner, step by step,
 * and what it does not tell. One that cannot be connected yet says why in the place of all this, with the way that is open.
 */
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import PlainForm from '../../../components/legal/PlainForm.vue';
import ResourceState from '../../../components/ResourceState.vue';
import RowList from '../../../components/legal/RowList.vue';
import Sheet from '../../../components/layout/Sheet.vue';
import SheetPart from '../../../components/layout/SheetPart.vue';
import StatusChip from '../../../components/StatusChip.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import WhatItAsks from '../../../components/enterprise/connect/WhatItAsks.vue';
import { ACCOUNT, CONNECTOR, HEALTH, settingFields } from '../../../lib/enterprise/connecting.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inLanguage } from '../../../lib/legalWords.js';
import { inLocale, inOneLine } from '../../../lib/bilingual.js';
import { isUsual, sameForAll } from '../../../lib/sameForAll.js';
import { isolateFigures } from '../../../components/figureText.js';
import { say } from '../../../lib/enterprise/hub.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useEnterpriseApi, useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useEnterpriseStore } from '../../../stores/enterprise.js';
import { useI18n } from '../../../i18n/index.js';
import { useUiStore } from '../../../stores/ui.js';
import { onSignal } from '../../../lib/signal.js';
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
/* How far back each kind goes, on one measure: the one that goes furthest is full, and one without an end is open at its end. */
const furthest = computed(() => Math.max(1, ...datasets.value.map(({ days_back: days }) => days ?? 0)));
const reach = (row) => (row.days_back === null ? 100 : Math.max(2, (row.days_back / furthest.value) * 100));
const gaps = computed(() => { const { gaps: en, gaps_ar: ar } = connector.value.connect ?? { gaps: [], gaps_ar: [] }; return locale.value === 'ar' && ar.length > 0 ? ar : en; });
const documents = computed(() => [...new Set(Object.values(connector.value.connect?.documents ?? {}))]);
const kindsByFile = computed(() => inOneLine(connector.value.by_file_named.map(named), locale.value));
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
      <Gripping v-if="connector.can_be_connected" form="step" :wide="7" :rows="mayConnect ? [170, 160] : [96, 64]">
        <template #lead="{ grips }">
          <Tile rank="lead" :title="word('tellsTitle')" :period="formatNumber(datasets.length, { locale })" :wide="12" :grips="grips">
            <ul class="kinds" :aria-label="word('back')">
              <li v-for="row in datasets" :key="row.key">
                <b class="kinds__name">{{ row.name }}</b><span class="kinds__back"><span class="quiet">{{ word('back') }}</span> {{ row.back }}</span>
                <span class="kinds__bar" aria-hidden="true"><i :class="{ 'is-endless': row.days_back === null }" :style="{ inlineSize: `${reach(row)}%` }" /></span>
                <!-- Where a kind says no more than the line under the bars it is read out and not printed. -->
                <span :class="isQuiet(row, 'new') ? 'asUsual' : 'kinds__new'">{{ word('every') }}: {{ row.new }}</span>
              </li>
            </ul>
            <p v-for="line in forAll" :key="line" class="quiet">{{ line }}</p>
            <p v-if="connector.why" class="quiet">{{ isolateFigures(inLanguage(locale, connector.why, connector.why_ar)) }}</p>
          </Tile>
        </template>
        <template #beside="{ grips }">
          <Tile v-bind="onSignal(mayConnect)" :title="word('beginTitle')" :wide="12" :grips="grips">
            <PlainForm v-if="mayConnect" :action="word('begin')" :fields="fields" :send="begin" :about="connector.key" @done="begun">
              <template #before-sending><p class="says">{{ word('whose') }}: <strong>{{ inLocale(store.company, 'name', locale) }}</strong>. {{ word('whoseHint') }} {{ word('beginSays') }}</p></template>
            </PlainForm>
            <p v-else class="says">{{ word('mayNot') }}</p>
          </Tile>
        </template>
      </Gripping>
      <Tile v-else rank="lead" :title="t('enterprise.center.catalogue.cannot')" :wide="12">
        <p class="why">{{ isolateFigures(inLanguage(locale, connector.why, connector.why_ar) ?? '') }}</p>
        <div v-if="connector.by_file_named.length > 0" class="byFile">
          <p>{{ t('enterprise.center.catalogue.byFile') }}: <strong>{{ kindsByFile }}</strong></p>
          <UiButton variant="primary" to="/enterprise/integrations/files">{{ t('enterprise.center.catalogue.file') }}</UiButton>
          <p class="quiet">{{ t('enterprise.center.catalogue.fileSays') }}</p>
        </div>
      </Tile>
      <Tile v-if="accounts.length > 0" hue="teal" :title="word('have')" :wide="12"><RowList :rows="accounts" bare /></Tile>
      <Sheet v-if="connector.can_be_connected || documents.length > 0" :title="word('asksTitle')" :quiet="!connector.can_be_connected">
        <SheetPart v-if="connector.can_be_connected"><WhatItAsks :connector="connector" :besides="costs" with-needs /></SheetPart>
        <SheetPart v-if="gaps.length > 0" :title="word('gaps')"><ul class="gaps"><li v-for="gap in gaps" :key="gap">{{ isolateFigures(gap) }}</li></ul></SheetPart>
        <SheetPart v-if="connector.can_be_connected && connector.by_file_named.length > 0" :title="t('enterprise.center.catalogue.byFile')">
          <p class="says">{{ kindsByFile }}. {{ t('enterprise.center.catalogue.fileSays') }} <OpenableLink to="/enterprise/integrations/files">{{ t('enterprise.center.catalogue.file') }}</OpenableLink></p>
        </SheetPart>
        <SheetPart v-if="documents.length > 0" :title="word('documents')" :note="connector.connect.read_on ? word('readOn', { day: formatDate(connector.connect.read_on, locale) }) : null">
          <ul class="papers"><li v-for="address in documents" :key="address"><a :href="address" target="_blank" rel="noopener noreferrer"><bdi dir="ltr">{{ address }}</bdi></a></li></ul>
        </SheetPart>
      </Sheet>
    </EnterprisePage>
  </ResourceState>
</template>

<style scoped>
.kinds { display: grid; gap: var(--space-4); margin: 0; padding: 0; list-style: none; }
.kinds li { display: grid; grid-template-columns: minmax(0, 1fr) auto; gap: var(--space-1) var(--space-3); align-items: baseline; }
.kinds__name { font-size: var(--type-2); font-weight: var(--weight-name); }
.kinds__back { font-size: var(--type-2); font-weight: var(--weight-name); }
.kinds__bar { grid-column: 1 / -1; block-size: 12px; overflow: hidden; background: color-mix(in srgb, var(--text) 10%, transparent); border-radius: var(--corner-pill); }
.kinds__bar i { display: block; block-size: 100%; background: var(--teal-hue); border-radius: inherit; }
.kinds__bar .is-endless { background: linear-gradient(to left, var(--teal-hue) 60%, transparent); }
[dir='rtl'] .kinds__bar .is-endless { background: linear-gradient(to right, var(--teal-hue) 60%, transparent); }
.kinds__new { grid-column: 1 / -1; }
.kinds__new, .quiet { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
.says { margin: 0; max-width: 72ch; font-size: var(--type-1); line-height: var(--leading-body); }
.says a { font-weight: var(--weight-name); color: inherit; text-decoration-line: underline; }
.why { margin: 0; max-width: 60ch; font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-body); }
.byFile { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3) var(--space-4); margin-block-start: var(--space-4); }
.byFile p { margin: 0; font-size: var(--type-2); }
/* Said once under the bars, so here it is for the ear alone. */
.asUsual { position: absolute; overflow: hidden; width: 1px; height: 1px; clip-path: inset(50%); }
.gaps, .papers { display: grid; gap: var(--space-2); margin: 0; padding-inline-start: var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); }
.papers { padding: 0; list-style: none; }
.papers a { color: var(--brand-ink); text-decoration-line: underline; overflow-wrap: anywhere; }
</style>
