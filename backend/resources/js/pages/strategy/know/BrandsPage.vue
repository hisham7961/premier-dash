<script setup>
/* The brands of the company and what it sells under them. */
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BrandList from '../../../components/strategy/know/BrandList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OfferList from '../../../components/strategy/know/OfferList.vue';
import OfferRecord from '../../../components/strategy/know/OfferRecord.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import { provideKnow, useOpened } from '../../../composables/useKnow.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useI18n } from '../../../i18n/index.js';
import { useRegisterForms } from '../../../composables/useRegisterForms.js';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const here = route.path;
const know = provideKnow();
const opened = useOpened('offer');
const forms = useRegisterForms(know);
const list = ref(null);
const dialog = useDialog(() => list.value?.reload());

const word = (key) => t(`strategy.know.brands.${key}`);
const tab = computed((before) => (route.path === here ? (route.query.tab === 'offers' || opened.id.value !== null ? 'offers' : 'brands') : before ?? 'brands'));
const tabs = computed(() => ['brands', 'offers'].map((value) => ({ value, label: word(`tabs.${value}`) })));
const go = (value) => router.replace({ path: here, query: { ...route.query, tab: value === 'offers' ? value : undefined, state: undefined, q: undefined, kind: undefined, page: undefined, offer: undefined } });
</script>

<template>
  <StrategyPage :title="word('title')" :subtitle="word('subtitle')">
    <template #actions>
      <UiButton v-if="know.may.value.profile && opened.id.value === null" variant="primary" :loading="dialog.opening.value !== null" @click="dialog.ask(tab === 'offers' ? forms.addOffer() : forms.addBrand)">{{ t(`strategy.know.form.${tab === 'offers' ? 'addOffer' : 'addBrand'}`) }}</UiButton>
    </template>
    <ResourceState :resource="know.choices" :rows="6">
      <OfferRecord v-if="opened.id.value" :id="opened.id.value" @back="opened.close()" />
      <div v-else class="tabs">
        <SegmentedTabs :model-value="tab" :options="tabs" :aria-label="word('title')" @update:model-value="go" />
        <OfferList v-if="tab === 'offers'" ref="list" />
        <BrandList v-else ref="list" />
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.tabs { display: grid; gap: var(--space-4); min-width: 0; }
.tabs > :deep(.seg) { justify-self: start; }
</style>
