<script setup>
/* Which part of which page of the center a widget shows. The page is asked once, for the names of its parts. */
import { computed, watch } from 'vue';
import ResourceState from '../../ResourceState.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { ON_A_DASHBOARD } from '../../../lib/enterprise/blocks.js';
import { enterprise } from '../../../api/enterprise.js';
import { enterpriseViews } from '../../../api/enterpriseViews.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';

const props = defineProps({
    view: { type: String, default: null },
    block: { type: String, default: null },
});
const emit = defineEmits(['choose']);
const { t, locale } = useI18n();
const word = (key) => t(`enterprise.ground.widget.${key}`);

/** For the first company that is open to whoever builds it: what a page is made of is the same for every one. */
const offered = useResource(async (signal) => {
    const company = (await enterprise.center(signal)).data.companies.find((one) => one.is_on && !one.closed)?.id ?? null;

    return { company, views: company === null ? [] : (await enterpriseViews.list({ companies: String(company) }, signal)).data.views };
}, { immediate: true });
const parts = useResource((signal) => enterpriseViews.show(props.view, { companies: String(offered.data.value.company) }, signal), { ready: () => Boolean(props.view && offered.data.value?.company) });
watch(() => [props.view, offered.data.value?.company], ([view, company]) => { parts.clear(); if (view && company) parts.load(); }, { immediate: true });

const views = computed(() => (offered.data.value?.views ?? []).map((one) => ({ value: one.key, label: sentenceOf(one.title, locale.value) })));
const blocks = computed(() => (parts.data.value?.data?.blocks ?? []).filter(({ kind }) => ON_A_DASHBOARD.includes(kind)).map((one) => ({ value: one.key, label: sentenceOf(one.title, locale.value) })));
</script>

<template>
  <ResourceState :resource="offered" :rows="2">
    <p v-if="views.length === 0" class="which__note">{{ word('noViews') }}</p>
    <div v-else class="which">
      <UiField :label="word('page')" for-id="widget-view">
        <UiSelect id="widget-view" :model-value="view ?? ''" :placeholder="word('choosePage')" :options="views" @update:model-value="emit('choose', { view: $event, block: null })" />
      </UiField>
      <ResourceState v-if="view" :resource="parts" :rows="1">
        <UiField :label="word('part')" for-id="widget-block">
          <UiSelect id="widget-block" :model-value="block ?? ''" :placeholder="word('choosePart')" :options="blocks" @update:model-value="emit('choose', { view, block: $event })" />
        </UiField>
        <p v-if="blocks.length === 0" class="which__note">{{ word('noParts') }}</p>
      </ResourceState>
    </div>
  </ResourceState>
</template>

<style scoped>
.which { display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: var(--space-3); }
.which__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
