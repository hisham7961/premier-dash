<script setup>
/* Looking something up over everything open to the reader: the records first, then what was reviewed, and what contradicts one another side by side. */
import { computed } from 'vue';
import KnownRow from './KnownRow.vue';
import NothingYet from '../../legal/NothingYet.vue';
import QuestionForm from './QuestionForm.vue';
import UiField from '../../UiField.vue';
import UiInput from '../../UiInput.vue';
import UiSelect from '../../UiSelect.vue';
import WorkforceRegion from '../WorkforceRegion.vue';
import { besideWhatDisagrees } from '../../../lib/workforce/memory.js';
import { useAddressFilters } from '../../../composables/useAddressFilters.js';
import { useWorkforceResource } from '../../../composables/useWorkforceView.js';
import { useI18n } from '../../../i18n/index.js';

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
    <p class="lead">{{ word('subtitle') }}</p>
    <QuestionForm id="known-about" :about="filters.about" :label="word('about')" :example="word('aboutHint')" :action="word('look')" :busy="isAsked && found.state.value === 'loading'" @ask="set({ about: $event })">
      <UiField :label="word('layer')" for-id="known-layer"><UiSelect id="known-layer" :model-value="filters.among" :options="layers" @update:model-value="set({ among: $event })" /></UiField>
      <UiField :label="word('since')" for-id="known-since"><UiInput id="known-since" type="date" :model-value="filters.since" @update:model-value="set({ since: $event })" /></UiField>
    </QuestionForm>
    <NothingYet v-if="!isAsked" :text="word('begin')" />
    <WorkforceRegion v-else framed :title="word('results')" :resource="found" :is-empty="(answer) => answer.data.length === 0" :empty="word('none')">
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
.lead { margin: 0; max-width: 78ch; font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
ul { list-style: none; margin: 0; padding: 0; }
.alone + .alone, .apart + .alone, .alone + .apart, .apart + .apart { border-block-start: 1px solid var(--border); }
.apart { border-inline-start: 3px solid var(--warning-text); }
.apart__title { margin: 0; padding: var(--space-3) var(--space-4) 0; font-size: var(--type-1); font-weight: 500; color: var(--warning-text); }
.apart__note { margin: 0; padding: 0 var(--space-4); font-size: var(--type-1); line-height: var(--leading-body); color: var(--text-muted); }
</style>
