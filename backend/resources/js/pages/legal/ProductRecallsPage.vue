<script setup>
/*
 * Cases of taking a product back, or of correcting it where it is: how far each came on the one way all of them go, and which batches
 * they are about. The list is the drawing. Recording a case tells nobody.
 */
import { onMounted, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import CaseList from '../../components/legal/products/CaseList.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import DotCount from '../../components/layout/DotCount.vue';
import LeadArea from '../../components/layout/LeadArea.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import RecallBatches from '../../components/legal/products/RecallBatches.vue';
import RecallWays from '../../components/legal/products/RecallWays.vue';
import Tile from '../../components/layout/Tile.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useAuthStore } from '../../stores/auth.js';
import { useCaseActs } from '../../components/legal/products/useCaseActs.js';
import { useDialog } from '../../composables/useDialog.js';
import { inLocale } from '../../lib/bilingual.js';
import { counted } from '../../lib/legalRisk.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const auth = useAuthStore();
const dialog = useDialog();
const { opening } = dialog;
const acts = useCaseActs(dialog);

// The page of a lot leads here with the article and the batch it told of. Only the form opens: a person fills it in and sends it.
const route = useRoute();
const router = useRouter();
onMounted(async () => {
    const { new: isNew, product, batch, ...rest } = route.query;
    if (!isNew || !auth.can('legal.manage_obligations') || !/^\d+$/.test(product ?? '')) return;

    await router.replace({ query: rest });
    const its = (await api.product(product).catch(() => null))?.data;
    await acts.openRecall({ product: its ? { id: its.id, name: its.name } : null, report: { batch }, seen: batch ? t('legal.products.recalls.seen', { batch }) : null });
});

/** One or two cases say a line each, and what stands beside them no more: the two rows are only as high as that. */
const FEW = [170, 126];

/** The case that is looked at, in the ways or among the batches. */
const near = ref(null);
const isWhole = (meta) => meta.last_page === 1;
/** How many of them are open is known where all of them were sent. */
const facts = (rows, meta, isOpen) => (!isOpen && isWhole(meta) ? [{ key: 'open', label: t('legal.products.openRecalls'), metric: counted(rows.filter((row) => !row.is_settled).length), kind: 'count' }] : []);
/** The markets the open cases reach, the one most of them reach first, a dot for each case. */
const where = (rows) => {
    const places = new Map();
    rows.filter((row) => !row.is_settled).forEach((row) => row.markets.forEach((one) => {
        const place = places.get(one.id) ?? { id: one.id, name: inLocale(one, 'name', locale.value), cases: [] };
        places.set(one.id, { ...place, cases: [...place.cases, row.id] });
    }));

    return [...places.values()].sort((a, b) => b.cases.length - a.cases.length);
};
</script>

<template>
  <LegalPage :title="t('legal.products.tabs.recalls')" :subtitle="t('legal.products.recalls.subtitle')">
    <template v-if="auth.can('legal.manage_obligations')" #actions>
      <UiButton variant="primary" :loading="opening === 'recall'" @click="acts.openRecall()">{{ t('legal.products.recalls.add') }}</UiButton>
    </template>

    <CaseList v-slot="{ rows, meta, isOpen, setSort }" :label="t('legal.products.tabs.recalls')" :load="api.recalls" :none-open="t('legal.products.recalls.noneOpen')" :none="t('legal.products.recalls.none')">
      <LeadArea form="step" stacked :rows="rows.length < 3 ? FEW : undefined" :label="t(isOpen ? 'legal.products.openRecalls' : 'legal.products.recalls.all')" :metric="counted(meta.total)" kind="count" :facts="facts(rows, meta, isOpen)">
        <RecallWays v-model:near="near" :rows="rows" :label="t('legal.products.tabs.recalls')" :sort="meta.sort" :direction="meta.direction" @sort="setSort" />
        <template v-if="rows.some((row) => !row.is_settled)" #beside="{ grips }">
          <RecallBatches v-model:near="near" :rows="rows.filter((row) => !row.is_settled)" :grips="grips" />
        </template>
        <template v-if="where(rows).length > 0" #others>
          <Tile :title="t('legal.products.recalls.where')" hue="sky" :wide="12">
            <ul class="where">
              <li v-for="place in where(rows)" :key="place.id" :class="{ 'is-quiet': near !== null && !place.cases.includes(near) }">
                <b>{{ place.name }}</b><DotCount :count="place.cases.length" :lines="1" />
              </li>
            </ul>
          </Tile>
        </template>
      </LeadArea>
    </CaseList>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.where { display: grid; grid-template-columns: fit-content(60%) minmax(0, 1fr); gap: var(--space-3) var(--space-4); margin: 0; padding: 0; list-style: none; }
.where li { display: grid; grid-column: 1 / -1; grid-template-columns: subgrid; align-items: center; transition: opacity var(--time-quick); }
.where li.is-quiet { opacity: 0.55; }
.where b { font-size: var(--type-4); font-weight: var(--weight-name); line-height: var(--leading-head); }
</style>
