<script setup>
/*
 * The questions of the enterprise center on the what-if page: which one, about which company, and what was kept. The
 * address names all of it, so that a page of an area leads to its question and a colleague is sent the same.
 */
import { computed, ref, watch } from 'vue';
import AskTheBusiness from './AskTheBusiness.vue';
import BarField from '../../frame/BarField.vue';
import KeptScenario from './KeptScenario.vue';
import KeptScenarios from './KeptScenarios.vue';
import ResourceState from '../../ResourceState.vue';
import UiField from '../../UiField.vue';
import UiSelect from '../../UiSelect.vue';
import { enterprise } from '../../../api/enterprise.js';
import { sentenceOf } from '../../../lib/strategy/words.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useFilterStore } from '../../../stores/filters.js';
import { useI18n } from '../../../i18n/index.js';
import { useResource } from '../../../composables/useResource.js';
import { whatIfModels as api } from '../../../api/whatIfModels.js';

const { t, locale } = useI18n();
const filters = useFilterStore();
const word = (key, values) => t(`enterprise.whatif.${key}`, values);
const address = useAddressFilters(['model', 'scenario', 'companies']);
const center = useResource((signal) => enterprise.center(signal), { immediate: true });
const known = computed(() => (center.data.value?.data?.is_on ? center.data.value.data.companies.filter((one) => one.is_on && one.closed === null) : []));
const nameOf = (one) => (locale.value === 'ar' ? (one.name_ar ?? one.name) : one.name);

/** The company of the address, else the one that is chosen everywhere, else the first. */
const companies = computed(() => {
    if (known.value.length === 0) return null;
    const asked = address.asked.value.companies;
    const ids = asked === 'all' ? known.value.map(({ id }) => id) : (asked ?? '').split(',').map(Number).filter((id) => known.value.some((one) => one.id === id));
    const its = ids.length > 0 ? ids : [(known.value.find(({ id }) => id === filters.entity) ?? known.value[0]).id];

    return its.join(',');
});
const list = useResource((signal) => api.all(companies.value, signal), { ready: () => companies.value !== null });
watch(companies, (now) => { if (now !== null) list.load(); }, { immediate: true });

const models = computed(() => list.data.value?.data?.models ?? []);
const scenarios = computed(() => list.data.value?.data?.scenarios ?? []);
const model = computed(() => models.value.find(({ key }) => key === address.asked.value.model) ?? null);
const scenario = computed(() => Number(address.asked.value.scenario) || null);
const follows = ref(null);
const every = computed(() => known.value.map(({ id }) => id).join(','));
const questions = computed(() => [{ value: '', label: word('finance') }, ...models.value.map((one) => ({ value: one.key, label: sentenceOf(one.title, locale.value) }))]);
const whose = computed(() => [...known.value.map((one) => ({ value: String(one.id), label: nameOf(one) })), ...(known.value.length > 1 && model.value?.takes_several ? [{ value: every.value, label: word('allCompanies') }] : [])]);

function ask(key) {
    follows.value = null;
    const isAlone = models.value.find((one) => one.key === key)?.takes_several === false && companies.value.includes(',');
    address.set({ model: key || null, scenario: null, companies: isAlone ? companies.value.split(',')[0] : companies.value });
}
const open = (id) => address.set({ scenario: id, companies: companies.value });
const kept = (one) => { follows.value = null; list.load(); open(one.id); };
const another = (one) => { follows.value = one; address.set({ model: one.model, scenario: null, companies: one.companies.join(',') }); };
const gone = () => { address.set({ scenario: null }); list.load(); };

/** The finance question of the books stands on the page itself, below, while no other one is asked. */
defineExpose({ isAsking: computed(() => model.value !== null || scenario.value !== null) });
</script>

<template>
  <ResourceState v-if="known.length > 0" :resource="list" :rows="3">
    <div class="questions">
      <!-- What is asked is a choice of the whole page and stands in the bar, so that the first row belongs to the answer. -->
      <BarField :label="word('question')"><UiSelect :model-value="(scenario ? scenarios.find(({ id }) => id === scenario)?.model : model?.key) ?? ''" :options="questions" @update:model-value="ask" /></BarField>
      <KeptScenario v-if="scenario" :id="scenario" :companies="companies" :known="known" @back="address.set({ scenario: null })" @another="another" @gone="gone" />
      <AskTheBusiness v-else-if="model" :key="`${model.key} ${companies} ${follows?.id ?? ''}`" :model="model.key" :companies="companies" :scenarios="scenarios" :follows="follows" @kept="kept">
        <template v-if="whose.length > 1" #whose><UiField :label="word('company')"><UiSelect :model-value="companies" :options="whose" @update:model-value="(value) => address.set({ companies: value })" /></UiField></template>
      </AskTheBusiness>
      <KeptScenarios v-if="!scenario && (model || scenarios.length > 0)" :scenarios="scenarios" :companies="companies" @open="open" />
    </div>
  </ResourceState>
</template>

<style scoped>
.questions:empty { display: none; }
.questions { display: grid; gap: var(--space-4); }
</style>
