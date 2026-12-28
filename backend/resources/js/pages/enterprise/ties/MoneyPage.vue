<script setup>
/* Begin with a number and follow the money, or see how much of it hangs together. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import DataTable from '../../../components/DataTable.vue';
import EnterprisePage from '../../../components/enterprise/EnterprisePage.vue';
import NothingYet from '../../../components/legal/NothingYet.vue';
import PageSection from '../../../components/PageSection.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SideLine from '../../../components/enterprise/ties/SideLine.vue';
import UiButton from '../../../components/UiButton.vue';
import UiField from '../../../components/UiField.vue';
import UiInput from '../../../components/UiInput.vue';
import ViewFigure from '../../../components/enterprise/ViewFigure.vue';
import { formatDate, formatNumber } from '../../../lib/format.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useEnterpriseResource } from '../../../composables/useEnterpriseView.js';
import { useI18n } from '../../../i18n/index.js';

const { t, locale } = useI18n();
const [route, router] = [useRoute(), useRouter()];
const word = (key, values) => t(`enterprise.ties.${key}`, values);
const typed = ref(String(route.query.number ?? ''));
const number = computed(() => String(route.query.number ?? '').trim());
const found = useEnterpriseResource((ask) => (number.value === '' ? Promise.resolve({ data: [] }) : ask('/money/find', { number: number.value })), { also: () => [number.value] });
const sides = computed(() => found.data.value?.data ?? []);
const agreed = useEnterpriseResource((ask) => ask('/money/agreed'));
const rows = computed(() => (agreed.data.value?.data ?? []).map((one, id) => ({ ...one, id })));
const count = (value) => formatNumber(value, { locale: locale.value });
const search = () => router.replace({ path: route.path, query: { ...route.query, number: typed.value.trim() || undefined } });
const columns = () => [
    { key: 'dataset', label: word('what'), primary: true }, { key: 'amount', label: word('all'), numeric: true }, { key: 'tied', label: word('tied'), numeric: true }, { key: 'cannot', label: word('cannotBe'), numeric: true },
];
</script>

<template>
  <EnterprisePage :title="t('enterprise.ties.pages.money')" :subtitle="word('moneySubtitle')">
    <form class="find" role="search" @submit.prevent="search">
      <UiField :label="word('number')" for-id="money-number" :hint="word('numberHint')"><UiInput id="money-number" v-model="typed" dir="auto" maxlength="120" /></UiField>
      <UiButton type="submit">{{ word('find') }}</UiButton>
    </form>
    <PageSection v-if="number !== ''" :title="word('found')">
      <ResourceState :resource="found" :rows="2">
        <NothingYet v-if="sides.length === 0" :text="word('notFound')" />
        <ul v-else class="found"><li v-for="side in sides" :key="`${side.kind.key}${side.origin}${side.key}`"><SideLine :side="side" /></li></ul>
      </ResourceState>
    </PageSection>
    <PageSection :title="word('agreedTitle')" :subtitle="agreed.data.value ? word('agreedNote', { from: formatDate(agreed.data.value.meta.from, locale), to: formatDate(agreed.data.value.meta.to, locale) }) : null">
      <ResourceState :resource="agreed" :rows="5">
        <NothingYet v-if="rows.length === 0" :text="word('nothingAsked')" />
        <DataTable v-else :columns="columns()" :rows="rows" framed>
          <template #cell-dataset="{ row }">{{ sentenceOf(row.dataset.title, locale) }}</template>
          <template #cell-amount="{ row }"><span class="sum"><ViewFigure v-if="row.amount" :metric="row.amount" /><small>{{ count(row.count) }}</small></span></template>
          <template #cell-tied="{ row }"><span class="sum"><ViewFigure v-if="row.tied_amount" :metric="row.tied_amount" /><small>{{ count(row.tied) }}</small></span></template>
          <template #cell-cannot="{ row }"><span v-if="row.cannot > 0" class="sum"><ViewFigure v-if="row.cannot_amount" :metric="row.cannot_amount" /><small>{{ count(row.cannot) }}</small><small v-if="row.why">{{ sentenceOf(row.why, locale) }}</small></span><span v-else class="none">{{ word('nothingOfThem') }}</span></template>
        </DataTable>
      </ResourceState>
    </PageSection>
  </EnterprisePage>
</template>

<style scoped>
.find { display: flex; flex-wrap: wrap; align-items: flex-end; gap: var(--space-3); margin-bottom: var(--space-4); }
.find > :first-child { flex: 0 1 340px; }
.found { list-style: none; margin: 0; padding: 0; }
.found li { padding: var(--space-3) 0; border-top: 1px solid var(--border); }
.found li:first-child { border-top: 0; }
.sum { display: grid; gap: var(--space-1); }
.sum small, .none { font-size: var(--type-1); color: var(--text-muted); }
</style>
