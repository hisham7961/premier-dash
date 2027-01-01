<script setup>
/* The brands of the company and what it sells under them. */
import { computed, nextTick, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import BrandList from '../../../components/strategy/know/BrandList.vue';
import LegalDialog from '../../../components/legal/LegalDialog.vue';
import OfferList from '../../../components/strategy/know/OfferList.vue';
import OfferRecord from '../../../components/strategy/know/OfferRecord.vue';
import ResourceState from '../../../components/ResourceState.vue';
import SegmentedTabs from '../../../components/SegmentedTabs.vue';
import StrategyPage from '../../../components/strategy/StrategyPage.vue';
import UiButton from '../../../components/UiButton.vue';
import UiIcon from '../../../components/UiIcon.vue';
import { provideKnow, useOpened } from '../../../composables/useKnow.js';
import { useDialog } from '../../../composables/useDialog.js';
import { useNarrow } from '../../../composables/useNarrow.js';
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
const add = computed(() => `strategy.know.form.${tab.value === 'offers' ? 'addOffer' : 'addBrand'}`);
const ask = () => dialog.ask(tab.value === 'offers' ? forms.addOffer() : forms.addBrand);
/** On a phone the search and what begins a brand are two marks at the end of the tabs, so that the first brand stands in the first third of the window. */
const narrow = useNarrow('row');
const isInRow = computed(() => narrow.value && opened.id.value === null);
const isSearching = ref(false);
const root = ref(null);
async function search() {
    isSearching.value = !isSearching.value;
    if (!isSearching.value) return;
    await nextTick();
    root.value?.querySelector("[type='search']")?.focus();
}
const go = (value) => router.replace({ path: here, query: { ...route.query, tab: value === 'offers' ? value : undefined, state: undefined, q: undefined, kind: undefined, page: undefined, offer: undefined } });
</script>

<template>
  <StrategyPage :title="word('title')" :subtitle="word('subtitle')">
    <template v-if="!isInRow" #actions>
      <UiButton v-if="know.may.value.profile && opened.id.value === null" variant="primary" :loading="dialog.opening.value !== null" @click="ask">{{ t(add) }}</UiButton>
    </template>
    <ResourceState :resource="know.choices" :rows="6">
      <OfferRecord v-if="opened.id.value" :id="opened.id.value" @back="opened.close()" />
      <div v-else ref="root" class="tabs">
        <div class="tabs__row">
          <SegmentedTabs :model-value="tab" :options="tabs" :aria-label="word('title')" @update:model-value="go" />
          <template v-if="narrow">
            <UiButton class="sign" :class="{ 'is-on': isSearching }" :aria-expanded="isSearching" :aria-label="t(`strategy.know.${tab}.search`)" @click="search"><UiIcon name="search" :size="18" /></UiButton>
            <UiButton v-if="know.may.value.profile" class="sign" variant="primary" :aria-label="t(add)" :title="t(add)" :loading="dialog.opening.value !== null" @click="ask"><UiIcon v-if="dialog.opening.value === null" name="plus" :size="20" /></UiButton>
          </template>
        </div>
        <OfferList v-if="tab === 'offers'" ref="list" :narrows="!narrow || isSearching" />
        <BrandList v-else ref="list" :narrows="!narrow || isSearching" />
      </div>
    </ResourceState>
    <LegalDialog :dialog="dialog" />
  </StrategyPage>
</template>

<style scoped>
.tabs { display: grid; gap: var(--space-4); min-width: 0; }
/* At a desk the two parts of the page and what narrows their list are one row, and the first brand stands right under it. */
@media (min-width: 641px) {
  .tabs { display: flex; flex-wrap: wrap; align-items: center; gap: var(--space-3); }
  .tabs > :deep(.list) { display: contents; }
  .tabs > :deep(.list > *), .tabs > :deep(.list > .answer > *) { flex: 1 1 100%; min-width: 0; }
  .tabs > :deep(.list > .filters) { flex: 1 1 24rem; }
}
.tabs__row { display: flex; align-items: center; gap: var(--space-2); min-width: 0; }
.tabs__row > :deep(.seg) { flex: 0 1 auto; min-width: 0; margin-inline-end: auto; }
.tabs__row > :deep(.seg .seg__item) { padding-inline: clamp(var(--space-3), 3vw, var(--space-4)); }
@media (max-width: 640px) { .tabs { gap: var(--space-2); } }
.sign { flex: none; inline-size: 44px; block-size: 44px; padding: 0; border-radius: var(--corner-pill); }
.sign.is-on { background: var(--up); }
</style>
