<script setup>
/*
 * One product in one market, for one of our entities: how it stands, what the market asks, and
 * everything on file to show for it.
 */
import { computed } from 'vue';
import { useRoute } from 'vue-router';
import CaseWork from '../../components/legal/products/CaseWork.vue';
import FileStanding from '../../components/legal/products/FileStanding.vue';
import LegalDialog from '../../components/legal/LegalDialog.vue';
import LegalPage from '../../components/legal/LegalPage.vue';
import MarketAsks from '../../components/legal/products/MarketAsks.vue';
import MarketClaims from '../../components/legal/products/MarketClaims.vue';
import MarketClasses from '../../components/legal/products/MarketClasses.vue';
import MarketLabel from '../../components/legal/products/MarketLabel.vue';
import MarketLimits from '../../components/legal/products/MarketLimits.vue';
import MarketPapers from '../../components/legal/products/MarketPapers.vue';
import MarketPeople from '../../components/legal/products/MarketPeople.vue';
import MarketSafety from '../../components/legal/products/MarketSafety.vue';
import ProductTabs from '../../components/legal/products/ProductTabs.vue';
import RecordState from '../../components/legal/RecordState.vue';
import UiButton from '../../components/UiButton.vue';
import { productFiles as api } from '../../api/endpoints.js';
import { useCompanyResource } from '../../composables/useLegalScope.js';
import { useDialog } from '../../composables/useDialog.js';
import { useFileActs } from '../../components/legal/products/useFileActs.js';
import { asWritten, inLocale } from '../../lib/bilingual.js';
import { useI18n } from '../../i18n/index.js';

const { t, locale } = useI18n();
const route = useRoute();
const id = computed(() => Number(route.params.file));

const resource = useCompanyResource((signal) => api.file(id.value, signal), () => id.value);
const file = computed(() => resource.data.value?.data ?? null);

const dialog = useDialog(() => resource.load());
const acts = useFileActs(dialog, file);
const { opening } = dialog;

const title = computed(() => (file.value
    ? t('legal.products.file.title', { product: asWritten(file.value.product?.name), market: inLocale(file.value.market, 'name', locale.value) })
    : t('legal.products.title')));
const subtitle = computed(() => (file.value
    ? t('legal.products.file.as', { role: t(`legal.products.role.${file.value.role}`), entity: asWritten(file.value.legal_entity) })
    : null));
</script>

<template>
  <LegalPage :title="title" :subtitle="subtitle">
    <template v-if="file" #actions>
      <router-link :to="`/legal/products/${file.product_id}`" class="back">{{ t('legal.products.file.allMarkets') }}</router-link>
      <UiButton v-if="acts.mayWrite" @click="acts.research()">{{ t('legal.products.file.updateResearch') }}</UiButton>
    </template>

    <ProductTabs />

    <RecordState :resource="resource" :title="t('legal.products.file.missing')" :body="t('legal.products.file.missingWhy')">
      <FileStanding :file="file" />
      <MarketAsks :file="file" :acts="acts" :opening="opening" />
      <CaseWork
        v-if="acts.mayAssign || file.tasks.length > 0"
        :title="t('legal.products.file.work')" :tasks="file.tasks" :may-write="acts.mayAssign" :opening="opening === 'task'" @add="acts.assign()" @done="resource.load()"
      />
      <MarketClasses :file="file" :acts="acts" />
      <MarketPapers :file="file" :acts="acts" :opening="opening" />
      <MarketPeople :file="file" :acts="acts" :opening="opening" />
      <MarketLabel :file="file" :acts="acts" :opening="opening" />
      <MarketClaims :file="file" :acts="acts" />
      <MarketSafety :file="file" :acts="acts" :opening="opening" />
      <MarketLimits :file="file" :acts="acts" />
    </RecordState>

    <LegalDialog :dialog="dialog" />
  </LegalPage>
</template>

<style scoped>
.back { color: var(--brand-ink); font-size: var(--type-1); font-weight: 500; text-decoration-line: underline; }
.back:hover { text-decoration: underline; }
</style>
