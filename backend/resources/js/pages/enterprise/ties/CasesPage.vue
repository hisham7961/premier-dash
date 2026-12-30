<script setup>
/*
 * Where two sides of the money do not agree. What is missing and what is over stand along their days, the case to look at first beside them;
 * under that the rows: amounts that stand on both sides of each other laid together, then the others.
 */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CaseTable from '../../../components/enterprise/ties/CaseTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import FacingRows from '../../../components/enterprise/ties/FacingRows.vue';
import FilterBar from '../../../components/legal/FilterBar.vue';
import FirstCase from '../../../components/enterprise/ties/FirstCase.vue';
import Gripping from '../../../components/layout/Gripping.vue';
import OpenableLink from '../../../components/legal/OpenableLink.vue';
import Reflection from '../../../components/marks/Reflection.vue';
import Register from '../../../components/layout/Register.vue';
import ResourceState from '../../../components/ResourceState.vue';
import StateBlock from '../../../components/StateBlock.vue';
import Stretch from '../../../components/marks/Stretch.vue';
import TablePager from '../../../components/TablePager.vue';
import Tile from '../../../components/layout/Tile.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiSelect from '../../../components/UiSelect.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { entityOf, facingCases, isUnsettled } from '../../../lib/enterprise/money.js';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { inOneLine } from '../../../lib/bilingual.js';
import { isolateFigures } from '../../../components/figureText.js';
import { listOver } from '../../../composables/centerList.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseApi, useEnterpriseResource, useEnterpriseView } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';
import { useOpenable } from '../../../composables/useOpenable.js';
import { useAuthStore } from '../../../stores/auth.js';
import { useUiStore } from '../../../stores/ui.js';
import { written } from '../../../lib/enterprise/figures.js';

const { t, tn, locale } = useI18n();
const route = useRoute();
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const api = useEnterpriseApi();
const list = listOver(useEnterpriseView, useEnterpriseResource)((ask, { per_page: size, ...own }) => ask('/cases', { ...own, ...(size ? { size } : {}) }), ['kind', 'state', 'currency', 'sort']);
const { rows, meta, filters, set } = list;

const kinds = computed(() => [{ value: '', label: word('everyKind') }, ...(meta.value?.kinds ?? []).filter(({ key, count }) => count > 0 || key === filters.value.kind)
    .map(({ key, title, count }) => ({ value: key, label: `${sentenceOf(title, locale.value)} (${formatNumber(count, { locale: locale.value })})` }))]);
const states = computed(() => (meta.value?.states ?? []).map(({ key, title }) => ({ value: key === 'unsettled' ? '' : key, label: sentenceOf(title, locale.value) })));
const currencies = computed(() => [{ value: '', label: word('anyCurrency') }, ...[...new Set([filters.value.currency, ...(meta.value?.open ?? []).map(({ amount }) => amount.currency)].filter(Boolean))].sort().map((value) => ({ value, label: value }))]);
const sorts = computed(() => ['', 'age', 'moved'].map((value) => ({ value, label: word(`sorts.${value || 'amount'}`) })));
/** The amounts that may pass are a page of their own with a right of its own. */
const opens = useOpenable();
const mayPass = computed(() => opens({ path: '/enterprise/cases/tolerances', query: entityOf(route) }) !== null);
const pages = computed(() => (meta.value && meta.value.total > 25 ? { ...meta.value, per_page: 25 } : null));
const nameOf = ({ about }) => (about.key ? about.name : tn('enterprise.ties.ofADay', about.number, { day: formatDate(about.day, locale.value) }));
const to = ({ id }) => ({ path: `/enterprise/cases/${id}`, query: entityOf(route) });

/** One currency is drawn at a time: the chosen one, otherwise the one most cases here are in. */
const drawnIn = computed(() => {
    const count = (currency) => rows.value.filter(({ difference }) => difference.currency === currency).length;

    return filters.value.currency || [...new Set(rows.value.map(({ difference }) => difference.currency))].sort((one, other) => count(other) - count(one))[0] || null;
});
const drawn = computed(() => rows.value.filter(({ difference }) => difference.currency === drawnIn.value && difference.value !== null)
    .map((one) => ({ id: one.id, days: one.days, value: Number(one.difference.value), waits: !isUnsettled(one), says: inOneLine([
        nameOf(one), word(one.difference.value < 0 ? 'overSide' : 'missingSide'), tn('enterprise.ties.days', one.days), written(one.difference, { t, tn, locale: locale.value }),
    ], locale.value) })));
const sums = computed(() => [...(meta.value?.open ?? [])].sort((one, other) => (other.amount.currency === drawnIn.value) - (one.amount.currency === drawnIn.value)));
const laid = computed(() => facingCases(rows.value));
const first = computed(() => (filters.value.sort === '' ? laid.value.pairs[0]?.expected ?? null : null) ?? rows.value.find(isUnsettled) ?? null);
const firstPair = computed(() => laid.value.pairs.find(({ expected }) => expected === first.value) ?? null);
const near = ref([]);
const router = useRouter();
const key = computed(() => [{ hue: 'coral', word: 'missingSide' }, { hue: 'azure', word: 'overSide' }].filter(({ hue }) => drawn.value.some(({ value }) => (value < 0) === (hue === 'azure'))));
const mayDecide = computed(() => useAuthStore().can('enterprise.reconcile'));
const looking = ref(false);
async function look() {
    looking.value = true;
    try {
        await api.post('/cases/look');
        useUiStore().toast(word('looking'), 'success');
    } catch {
        useUiStore().toast(word('lookFailed'), 'danger');
    } finally {
        looking.value = false;
    }
}
</script>

<template>
  <EnterprisePage :title="t('enterprise.ties.pages.cases')" :subtitle="word('subtitle')">
    <template #actions>
      <UiButton v-if="mayPass" variant="ghost" :to="{ path: '/enterprise/cases/tolerances', query: entityOf(route) }">{{ word('pages.tolerances') }}</UiButton>
      <UiButton v-if="mayDecide" variant="secondary" :loading="looking" @click="look">{{ word('look') }}</UiButton>
    </template>
    <ResourceState :resource="list.resource" :rows="6" page>
      <StateBlock v-if="list.isFirst.value" state="empty" :title="word('noneOpen')" :body="word('noneOpenMeans')"><UiButton variant="secondary" :to="{ path: '/enterprise/money', query: entityOf(route) }">{{ word('follow') }}</UiButton></StateBlock>
      <template v-else>
        <Gripping v-if="rows.length > 0" form="step" stacked :wide="8" :rows="[300]">
          <template #lead="{ grips }">
            <Tile rank="lead" :title="word('doesNotAgree')" :wide="12" :grips="grips">
              <dl v-if="sums.length > 0" class="sums">
                <div v-for="(one, index) in sums" :key="one.amount.currency ?? 'pieces'" :class="{ 'is-first': index === 0 }">
                  <dt>{{ isolateFigures(tn('enterprise.ties.openCases', one.count)) }}</dt>
                  <dd><ViewFigure :metric="one.amount" /></dd>
                </div>
                <div v-if="meta.explained > 0"><dt><Stretch class="sums__waits" look="open" hue="aqua" :round="5" />{{ word('onItsWay') }}</dt><dd>{{ formatNumber(meta.explained, { locale }) }}</dd></div>
              </dl>
              <ul class="key"><li v-for="one in key" :key="one.hue"><i :class="`hue-${one.hue}`" aria-hidden="true" />{{ word(one.word) }}</li></ul>
              <Reflection v-model:near="near" :items="drawn" :days="(n) => tn('enterprise.ties.days', n)" :now="word('today')" :label="t('enterprise.ties.pages.cases')" @choose="(id) => router.push(to({ id }))" />
              <p class="told">{{ isolateFigures([sums.length > 1 ? word('drawnIn', { currency: drawnIn }) : null, pages ? word('drawnOf', { n: formatNumber(drawn.length, { locale }), all: formatNumber(meta.total, { locale }) }) : null].filter(Boolean).join(' ')) }}</p>
            </Tile>
          </template>
          <template v-if="first" #beside="{ grips }"><FirstCase :pair="firstPair" :first="first" :may-decide="mayDecide" :to="to" :name-of="nameOf" :grips="grips" /></template>
        </Gripping>
        <Register :label="t('enterprise.ties.pages.cases')" :noun="word('casesNoun')" :held="meta?.total ?? null" opening="line">
          <template #bar>
            <FilterBar>
              <UiField :label="word('kind')" for-id="cases-kind"><UiSelect id="cases-kind" :model-value="filters.kind" :options="kinds" @update:model-value="set({ kind: $event })" /></UiField>
              <UiField :label="word('state')" for-id="cases-state"><UiSelect id="cases-state" :model-value="filters.state" :options="states" @update:model-value="set({ state: $event })" /></UiField>
              <UiField :label="word('currency')" for-id="cases-currency"><UiSelect id="cases-currency" :model-value="filters.currency" :options="currencies" @update:model-value="set({ currency: $event })" /></UiField>
              <UiField :label="word('sort')" for-id="cases-sort"><UiSelect id="cases-sort" :model-value="filters.sort" :options="sorts" @update:model-value="set({ sort: $event })" /></UiField>
            </FilterBar>
          </template>
          <StateBlock v-if="rows.length === 0" state="empty" :title="word('noneFits')" stays><UiButton size="sm" @click="list.clear()">{{ word('showAll') }}</UiButton></StateBlock>
          <div v-else class="rows">
            <FacingRows v-if="laid.pairs.length > 0" v-model:near="near" :pairs="laid.pairs" :to="to" :name-of="nameOf" />
            <CaseTable v-if="laid.others.length > 0" v-model:near="near" :cases="laid.others" :order="filters.sort" />
          </div>
          <template #foot>
            <TablePager v-if="pages && rows.length > 0" :meta="pages" :per-page-options="[25, 50]" @page="(page) => set({ page })" @per-page="(size) => set({ per_page: size })" />
            <p class="ways">{{ word('order') }} <OpenableLink :to="{ path: '/enterprise/money', query: entityOf(route) }">{{ word('follow') }}</OpenableLink></p>
          </template>
        </Register>
      </template>
    </ResourceState>
  </EnterprisePage>
</template>

<style scoped>
.sums { display: flex; flex-wrap: wrap; align-items: end; gap: var(--space-2) var(--space-6); margin: var(--space-4) 0 0; }
.sums dt { display: flex; align-items: center; gap: var(--space-2); font-size: var(--type-1); color: var(--text-2); }
.sums dd { margin: 0; font-size: var(--type-4); font-weight: var(--weight-figure); line-height: var(--leading-tight); }
.sums .is-first dd { font-size: var(--type-6); }
.sums__waits { inline-size: 10px; block-size: 10px; }
.key { display: flex; flex-wrap: wrap; gap: var(--space-1) var(--space-5); margin: var(--space-5) 0 var(--space-3); padding: 0; list-style: none; font-size: var(--type-1); color: var(--text-2); }
.key li { display: flex; align-items: center; gap: var(--space-2); }
.key i { inline-size: 10px; block-size: 10px; border-radius: var(--corner-pill); background: var(--hue); }
.told { margin: var(--space-3) 0 0; font-size: var(--type-1); color: var(--text-2); }
.told:empty { display: none; }
.rows { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-2); }
.ways { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-1) var(--space-4); margin: var(--space-2) 0 0; font-size: var(--type-1); color: var(--text-2); }
.ways a { display: inline-flex; align-items: center; min-block-size: 40px; color: var(--text); text-decoration-line: underline; font-weight: var(--weight-name); }
@media (max-width: 640px) { .sums .is-first { inline-size: 100%; } .sums .is-first dd { font-size: var(--type-5); } }
</style>
