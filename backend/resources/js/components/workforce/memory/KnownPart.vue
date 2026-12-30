<script setup>
/* Looking something up over everything open to the reader: the records first, then what was reviewed, and what contradicts one another side by side. */
import { computed } from 'vue';
import KnownRow from './KnownRow.vue';
import QuestionForm from './QuestionForm.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { besideWhatDisagrees } from '../../../lib/workforce/memory.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

defineProps({
    /** What is remembered, by name: something to ask about for a reader who has no question yet. */
    subjects: { type: Array, default: () => [] },
});

const { t } = useI18n();
const word = (key) => t(`workforce.memory.known.${key}`);
const { filters, set } = useAddressFilters(['about', 'among', 'since']);
const isAsked = computed(() => filters.value.about !== '');
const found = useWorkforceResource(
    (ask) => ask('/knowledge/known', { about: filters.value.about, layers: filters.value.among ? [filters.value.among] : null, not_before: filters.value.since }),
    { also: () => filters.value, ready: () => isAsked.value },
);
const layers = computed(() => [{ value: '', label: word('everywhere') }, ...['company', 'work', 'employee', 'person', 'public'].map((value) => ({ value, label: t(`workforce.memory.layer.${value}`) }))]);
const groups = computed(() => besideWhatDisagrees(found.data.value?.data ?? []));
</script>

<template>
  <div class="part">
    <QuestionForm id="known-about" :title="t('workforce.memory.parts.known')" :says="word('subtitle')" :begin="isAsked ? null : word('begin')" :subjects="subjects" :about="filters.about" :label="word('about')" :example="word('aboutHint')" :action="word('look')" :busy="isAsked && found.state.value === 'loading'" @ask="set({ about: $event })">
      <UiField :label="word('layer')" for-id="known-layer"><UiSelect id="known-layer" :model-value="filters.among" :options="layers" @update:model-value="set({ among: $event })" /></UiField>
      <UiField :label="word('since')" for-id="known-since"><UiInput id="known-since" type="date" :model-value="filters.since" @update:model-value="set({ since: $event })" /></UiField>
    </QuestionForm>
    <WorkforceRegion v-if="isAsked" :title="word('results')" :resource="found" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
      <template v-for="group in groups" :key="group.key">
        <section v-if="group.items.length > 1" class="apart" :aria-label="word('disagree')">
          <p class="apart__title">{{ word('disagree') }}</p>
          <p class="apart__note">{{ word('disagreeNote') }}</p>
          <ul><KnownRow v-for="one in group.items" :key="one.key" :known="one" /></ul>
        </section>
        <ul v-else class="alone"><KnownRow :known="group.items[0]" /></ul>
      </template>
    </WorkforceRegion>
  </div>
</template>

<style scoped>
.part { display: grid; grid-template-columns: minmax(0, 1fr); gap: var(--space-4); }
ul { list-style: none; margin: 0; padding: 0; }
.apart ul { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr)); gap: 0 var(--space-6); }
.apart { padding: var(--space-4); background: var(--up); border-radius: var(--corner-inner); }
.apart__title { margin: 0;  font-size: var(--type-1); font-weight: 500; color: var(--warning-text); }
.apart__note { margin: 0; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
